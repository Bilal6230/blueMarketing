<?php

namespace Tests\Feature\Finance;

use App\Http\Controllers\StockController;
use App\Models\User;
use App\Services\Finance\StockMoney;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class StockRupeePostingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::dropAllTables();
        Schema::create('projects', function (Blueprint $t) { $t->id(); $t->text('financial_account_mappings'); });
        foreach (['head_accountings','subhead_accountings'] as $table) {
            Schema::create($table, function (Blueprint $t) { $t->id(); $t->string('name'); $t->boolean('is_active')->default(true); $t->softDeletes(); $t->timestamps(); });
            DB::table($table)->insert([['id'=>1,'name'=>'Stock'],['id'=>2,'name'=>'Supplier'],['id'=>3,'name'=>'Site'],['id'=>4,'name'=>'Labour']]);
        }
        Schema::create('project_head_subheads', function (Blueprint $t) {
            $t->id(); $t->bigInteger('project_id'); $t->bigInteger('head_accounting_id'); $t->bigInteger('subhead_accounting_id'); $t->bigInteger('customer_id')->nullable(); $t->bigInteger('plot_id')->nullable(); $t->softDeletes(); $t->timestamps();
        });
        DB::table('projects')->insert(['id'=>1,'financial_account_mappings'=>json_encode(['stock.inventory'=>101])]);
        foreach ([1,2,3,4] as $i) DB::table('project_head_subheads')->insert(['id'=>100+$i,'project_id'=>1,'head_accounting_id'=>$i,'subhead_accounting_id'=>$i]);
        Schema::create('stock_parties', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('type'); $t->boolean('is_active')->default(true); $t->string('head_account')->nullable(); $t->string('sub_head_account')->nullable(); $t->softDeletes(); $t->timestamps();
        });
        // Intentionally stale legacy account fields point to Labour, but exact
        // project-party FK maps the selected supplier to account 102.
        DB::table('stock_parties')->insert([
            ['id'=>7,'name'=>'Cement Supplier','type'=>'Supplier','head_account'=>'4','sub_head_account'=>'4'],
            ['id'=>8,'name'=>'Site','type'=>'Site','head_account'=>'4','sub_head_account'=>'4'],
        ]);
        Schema::create('stock_party_project_accounts', function (Blueprint $t) { $t->id(); $t->bigInteger('project_id'); $t->bigInteger('stock_party_id'); $t->bigInteger('project_head_subhead_id'); });
        DB::table('stock_party_project_accounts')->insert([['project_id'=>1,'stock_party_id'=>7,'project_head_subhead_id'=>102],['project_id'=>1,'stock_party_id'=>8,'project_head_subhead_id'=>103]]);
        Schema::create('stock_items', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('unit'); $t->bigInteger('default_rate_minor'); $t->softDeletes(); $t->timestamps(); });
        DB::table('stock_items')->insert(['id'=>9,'name'=>'Cement','unit'=>'Bag','default_rate_minor'=>1000]);
        Schema::create('stock_project_item_definitions', function (Blueprint $t) { $t->id(); $t->bigInteger('project_id'); $t->bigInteger('item_id'); $t->string('name'); $t->string('unit'); $t->bigInteger('default_rate_minor'); $t->boolean('is_active')->default(true); $t->softDeletes(); $t->timestamps(); });
        DB::table('stock_project_item_definitions')->insert(['project_id'=>1,'item_id'=>9,'name'=>'Cement','unit'=>'Bag','default_rate_minor'=>140000]);
        Schema::create('stock_project_item_balances', function (Blueprint $t) { $t->id(); $t->bigInteger('project_id'); $t->bigInteger('item_id'); $t->decimal('on_hand_qty', 16, 3); $t->timestamps(); });
        Schema::create('ledger_voucher_counters', function (Blueprint $t) {
            $t->unsignedBigInteger('project_id'); $t->string('voucher_type',16); $t->unsignedBigInteger('last_number')->default(0);
            $t->timestamps(); $t->primary(['project_id','voucher_type']);
        });
        Schema::create('stock_counters', function (Blueprint $t) { $t->id(); $t->string('key')->unique(); $t->bigInteger('next_number'); $t->timestamps(); });
        foreach (['stock_entries','stock_bills'] as $table) {
            Schema::create($table, function (Blueprint $t) use ($table) {
                $t->id(); $t->bigInteger('project_id'); $t->bigInteger('party_id');
                if ($table === 'stock_entries') {
                    $t->string('slip_no')->unique(); $t->date('entry_date'); $t->string('flow'); $t->string('vehicle_no')->nullable(); $t->string('driver_name')->nullable(); $t->text('reason')->nullable(); $t->timestamp('billed_at')->nullable();
                } else {
                    $t->string('bill_no')->unique(); $t->date('bill_date'); $t->string('type'); $t->bigInteger('entry_id')->nullable(); $t->bigInteger('total_minor'); $t->text('narration')->nullable();
                }
                $t->bigInteger('created_by')->nullable(); $t->bigInteger('updated_by')->nullable(); $t->timestamps(); $t->softDeletes();
            });
        }
        foreach (['stock_entry_lines','stock_bill_lines','stock_movements'] as $table) {
            Schema::create($table, function (Blueprint $t) use ($table) {
                $t->id(); $t->bigInteger('project_id'); $t->bigInteger('item_id'); $t->decimal('qty',16,3); $t->bigInteger('rate_minor'); $t->bigInteger('amount_minor');
                if ($table === 'stock_movements') {
                    $t->date('movement_date'); $t->string('direction'); $t->string('source_type'); $t->bigInteger('source_id'); $t->bigInteger('source_line_id'); $t->bigInteger('party_id'); $t->bigInteger('created_by')->nullable();
                } else $t->bigInteger($table === 'stock_entry_lines' ? 'entry_id' : 'bill_id');
                $t->timestamps(); $t->softDeletes();
            });
        }
        Schema::create('journal_vouchers', function (Blueprint $t) { $t->id(); $t->bigInteger('project_id'); $t->string('type'); $t->bigInteger('voucher_number'); });
        Schema::create('customer_ledger', function (Blueprint $t) {
            $t->id(); $t->bigInteger('project_id'); $t->bigInteger('type_id'); $t->bigInteger('customer_id')->nullable(); $t->bigInteger('plot_id')->nullable(); $t->string('transaction_type'); $t->string('reference'); $t->date('date'); $t->text('description'); $t->decimal('amount_in',16,2); $t->decimal('amount_out',16,2); $t->integer('payment_type'); $t->boolean('is_active'); $t->boolean('is_approve'); $t->timestamps();
        });
        Schema::create('ledgers', function (Blueprint $t) {
            $t->id(); $t->bigInteger('project_head_subheads_id'); $t->bigInteger('customer_ledger_id'); $t->bigInteger('type_id'); $t->bigInteger('voucher_number'); $t->string('type'); $t->string('reference'); $t->date('date'); $t->text('detail'); $t->decimal('amount_in',16,2); $t->decimal('amount_out',16,2); $t->boolean('is_active'); $t->integer('status'); $t->bigInteger('create_by')->nullable(); $t->bigInteger('update_by')->nullable(); $t->timestamps();
        });
        $user = new User(); $user->id = 5; auth()->setUser($user);
    }

    private function requestFor(array $input, string $method = 'POST'): Request
    {
        $request = Request::create('/', $method, $input, ['selected_action'=>'1']);
        $this->app->instance('request', $request);
        return $request;
    }

    private function entry(string $direction, int $party, string $quantity): void
    {
        $response=(new StockController())->storeEntry($this->requestFor([
            'date'=>'2026-12-22','party_id'=>$party,'flow'=>$direction,
            'lines'=>[['item_id'=>9,'qty'=>$quantity,'rate'=>'1400.00']]
        ]));
        self::assertSame(200,$response->getStatusCode(),json_encode($response->getData(true)));
    }

    public function test_actual_stock_endpoints_post_full_rupee_totals_to_exact_party_accounts(): void
    {
        $this->entry('IN',7,'100');
        self::assertSame(14000000,(int)DB::table('stock_entry_lines')->value('amount_minor'));
        $this->assertDatabaseHas('ledgers',['project_head_subheads_id'=>101,'amount_in'=>140000,'amount_out'=>0]);
        $this->assertDatabaseHas('ledgers',['project_head_subheads_id'=>102,'amount_in'=>0,'amount_out'=>140000]);
        $this->entry('OUT',8,'30');
        $this->assertDatabaseHas('ledgers',['project_head_subheads_id'=>103,'amount_in'=>42000,'amount_out'=>0]);
        $this->assertDatabaseHas('ledgers',['project_head_subheads_id'=>101,'amount_in'=>0,'amount_out'=>42000]);
        $controller=new StockController();
        $preview=$controller->nextBill($this->requestFor(['type'=>'purchase'],'GET'))->getData(true)['data']['bill_no'];
        self::assertSame('B-1-00001',$preview);
        self::assertFalse(DB::table('ledger_voucher_counters')->where('project_id',1)->where('voucher_type','DOC:STOCKBILL')->exists());
        $response=$controller->storeBill($this->requestFor([
            'date'=>'2026-12-22','party_id'=>7,'type'=>'purchase',
            'lines'=>[['item_id'=>9,'qty'=>'20','rate'=>'1400']]
        ]));
        self::assertSame(200,$response->getStatusCode(),json_encode($response->getData(true)));
        self::assertSame($preview,$response->getData(true)['data']['bill_no']);
        self::assertSame(2800000,(int)DB::table('stock_bills')->value('total_minor'));
        $this->assertDatabaseHas('ledgers',['project_head_subheads_id'=>102,'amount_in'=>0,'amount_out'=>28000]);
        $this->assertDatabaseHas('ledgers',['project_head_subheads_id'=>101,'amount_in'=>28000,'amount_out'=>0]);
        self::assertSame(0,DB::table('ledgers')->where('project_head_subheads_id',104)->count());
        self::assertSame('B-1-00002',$controller->nextBill($this->requestFor(['type'=>'sale'],'GET'))->getData(true)['data']['bill_no']);
        self::assertSame(90.0,(float)DB::table('stock_project_item_balances')->value('on_hand_qty'));
        $metrics=(new \App\Services\Dashboard\ModuleMetrics())->stock(1);
        self::assertSame(126000.0,$metrics['value']);
        self::assertSame(1,$metrics['items']);
        self::assertSame(0.0,(new \App\Services\Dashboard\ModuleMetrics())->stock(2)['value']);
    }

    public function test_money_conversion_is_exact_and_supports_fractional_stock(): void
    {
        self::assertSame(140000, StockMoney::toMinor('1400'));
        self::assertSame('1400.00', StockMoney::toMajor(140000));
        self::assertSame(2883, StockMoney::lineAmount(2500,1153));
        self::assertSame('28.83', StockMoney::toMajor(2883));
    }
}
