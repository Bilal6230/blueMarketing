<?php

namespace Tests\Feature\Finance;

use App\Http\Controllers\Finance\VoucherController;
use Illuminate\Auth\GenericUser;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class PlotReceiptHistoryPlotColumnTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (DB::getDefaultConnection() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            $this->fail('Only isolated SQLite :memory: is permitted.');
        }
        Schema::dropAllTables();
        Schema::create('projects', function (Blueprint $t) {
            $t->id(); $t->boolean('is_active')->default(true);
        });
        Schema::create('leads', function (Blueprint $t) {
            $t->id(); $t->integer('project_id'); $t->string('first_name');
            $t->string('last_name')->nullable(); $t->string('business')->nullable();
        });
        Schema::create('plots', function (Blueprint $t) {
            $t->id(); $t->integer('project_id'); $t->string('name');
        });
        Schema::create('bookings', function (Blueprint $t) {
            $t->id(); $t->integer('project_id'); $t->integer('customer_id'); $t->integer('plot_id');
        });
        Schema::create('finance_plot_receipts', function (Blueprint $t) {
            $t->id(); $t->integer('project_id'); $t->integer('customer_id');
            $t->string('receipt_number'); $t->date('receipt_date'); $t->decimal('amount', 12, 2);
            $t->string('narration'); $t->boolean('is_active')->default(true); $t->softDeletes();
        });
        Schema::create('finance_plot_receipt_postings', function (Blueprint $t) {
            $t->id(); $t->integer('source_id'); $t->integer('posting_batch_id');
        });
        Schema::create('finance_posting_batches', function (Blueprint $t) {
            $t->id(); $t->integer('reversal_of_batch_id')->nullable();
        });
        Schema::create('finance_plot_receipt_allocations', function (Blueprint $t) {
            $t->id(); $t->integer('receipt_id'); $t->integer('booking_id'); $t->integer('plot_id');
            $t->boolean('is_active')->default(true);
        });
        Schema::create('finance_plot_approval_drafts', function (Blueprint $t) {
            $t->id(); $t->integer('project_id'); $t->string('voucher_type');
            $t->string('source_number'); $t->date('effective_date'); $t->string('status'); $t->text('payload_json');
        });
        Schema::create('customer_ledger', function (Blueprint $t) {
            $t->id(); $t->integer('project_id'); $t->integer('customer_id');
            $t->integer('plot_id')->nullable(); $t->string('transaction_type');
        });
        Schema::create('booking_vouchers', function (Blueprint $t) {
            $t->id(); $t->integer('project_id'); $t->integer('customer_id');
            $t->integer('booking_id')->nullable(); $t->integer('plot_id')->nullable();
            $t->integer('customer_ledger_id')->nullable(); $t->string('voucher_series');
            $t->integer('voucher_number'); $t->date('receipt_date'); $t->decimal('amount', 12, 2);
            $t->string('description'); $t->boolean('is_active')->default(true); $t->boolean('is_approve')->default(true);
        });
        DB::table('projects')->insert([['id'=>1],['id'=>2]]);
        DB::table('leads')->insert([
            ['id'=>1,'project_id'=>1,'first_name'=>'Test Customer'],
            ['id'=>2,'project_id'=>2,'first_name'=>'Other project customer'],
            ['id'=>3,'project_id'=>1,'first_name'=>'Another customer'],
        ]);
        DB::table('plots')->insert([
            ['id'=>11,'project_id'=>1,'name'=>'A-101'],
            ['id'=>12,'project_id'=>1,'name'=>'B-202'],
            ['id'=>13,'project_id'=>1,'name'=>'C-303'],
            ['id'=>21,'project_id'=>2,'name'=>'OTHER-PROJECT'],
        ]);
        DB::table('bookings')->insert([
            ['id'=>101,'project_id'=>1,'customer_id'=>1,'plot_id'=>11],
            ['id'=>102,'project_id'=>1,'customer_id'=>1,'plot_id'=>12],
            ['id'=>103,'project_id'=>1,'customer_id'=>3,'plot_id'=>13],
            ['id'=>104,'project_id'=>1,'customer_id'=>1,'plot_id'=>13],
            ['id'=>201,'project_id'=>2,'customer_id'=>2,'plot_id'=>21],
            ['id'=>202,'project_id'=>1,'customer_id'=>1,'plot_id'=>21], // corrupt cross-project plot
        ]);
    }

    private function history(int $project = 1): array
    {
        $request = Request::create('/admin/finance/voucher/plot-receipt/history', 'GET');
        $request->cookies->set('selected_action', (string) $project);
        $request->setRouteResolver(fn () => Route::getRoutes()->getByName('finance.voucher.plot-receipt.history'));
        $this->app->instance('request', $request);
        Auth::setUser(new class(['id' => 1]) extends GenericUser {
            public function can($ability): bool { return $ability === 'finance plot-receipt history'; }
        });
        $response = app(VoucherController::class)->plotReceiptHistory();
        self::assertSame(200, $response->getStatusCode());
        return collect($response->getData(true)['data'])->keyBy('number')->all();
    }

    public function test_original_receipts_show_their_exact_plot_even_for_repeat_customer_and_missing_booking(): void
    {
        $rows = [
            // Same customer, different plot: no fallback to a current customer holding.
            [1,1,101,11,1010,1,'Advance for A',true],
            [1,1,102,12,1011,2,'Installment for B',true],
            [1,1,101,null,1012,3,'Older exact booking link',false],
            [1,1,null,null,1013,4,'Missing evidence',true],
            [1,1,101,21,1014,5,'Incorrect cross-project direct plot',true],
            [1,1,103,null,1015,6,'Incorrect other customer booking',true],
            [1,1,null,12,1016,7,'Original directly linked historical plot',true],
            [2,2,201,21,1017,8,'Other project receipt',true],
            [1,1,103,null,1018,9,'Transferred historical owner with original ledger link',true],
            [1,1,101,null,1019,10,'Invalid historical cross-project ledger plot',true],
        ];
        foreach ($rows as [$project,$customer,$booking,$plot,$source,$number,$description,$approved]) {
            DB::table('booking_vouchers')->insert([
                'project_id'=>$project,'customer_id'=>$customer,'booking_id'=>$booking,'plot_id'=>$plot,
                'customer_ledger_id'=>$source,'voucher_series'=>'PPR','voucher_number'=>$number,
                'receipt_date'=>'2026-12-23','amount'=>'1234.56','description'=>$description,'is_approve'=>$approved,
            ]);
        }
        DB::table('customer_ledger')->insert([
            ['id'=>1018,'project_id'=>1,'customer_id'=>1,'plot_id'=>13,'transaction_type'=>'PPR'],
            ['id'=>1019,'project_id'=>1,'customer_id'=>1,'plot_id'=>21,'transaction_type'=>'PPR'],
        ]);
        $history = $this->history();
        self::assertCount(9,$history);
        self::assertSame('A-101',$history['PPR-1']['plot']);
        self::assertSame('B-202',$history['PPR-2']['plot']);
        self::assertSame('A-101',$history['PPR-3']['plot']);
        self::assertSame('',$history['PPR-4']['plot']);
        self::assertSame('',$history['PPR-5']['plot']);
        self::assertSame('',$history['PPR-6']['plot']);
        self::assertSame('B-202',$history['PPR-7']['plot']);
        self::assertSame('C-303',$history['PPR-9']['plot']);
        self::assertSame('',$history['PPR-10']['plot']);
        self::assertSame('approved',$history['PPR-1']['approval_status']);
        self::assertSame('pending',$history['PPR-3']['approval_status']);
        self::assertSame(1010,$history['PPR-1']['print_source_id']);
        self::assertSame('1234.56',$history['PPR-1']['amount']);
        self::assertSame('OTHER-PROJECT',$this->history(2)['PPR-8']['plot']);
        self::assertDatabaseCount('booking_vouchers',10);
    }

    public function test_posted_and_pending_receipts_resolve_only_exact_project_allocations(): void
    {
        DB::table('finance_plot_receipts')->insert([
            ['id'=>1,'project_id'=>1,'customer_id'=>1,'receipt_number'=>'PPR-1','receipt_date'=>'2026-12-23','amount'=>'100.00','narration'=>'Posted multi'],
            ['id'=>2,'project_id'=>1,'customer_id'=>1,'receipt_number'=>'PPR-2','receipt_date'=>'2026-12-23','amount'=>'200.00','narration'=>'No allocations'],
            ['id'=>3,'project_id'=>2,'customer_id'=>2,'receipt_number'=>'PPR-3','receipt_date'=>'2026-12-23','amount'=>'300.00','narration'=>'Foreign receipt'],
            ['id'=>4,'project_id'=>1,'customer_id'=>1,'receipt_number'=>'PPR-8','receipt_date'=>'2026-12-23','amount'=>'400.00','narration'=>'Reversed, former owner'],
        ]);
        foreach ([[1,101,11,true],[1,102,12,true],[1,101,11,true],[1,104,13,false],[4,103,13,true],
            [1,102,13,true],[1,202,21,true],[1,201,21,true],[3,201,21,true]] as [$receipt,$booking,$plot,$active]) {
            DB::table('finance_plot_receipt_allocations')->insert(['receipt_id'=>$receipt,'booking_id'=>$booking,'plot_id'=>$plot,'is_active'=>$active]);
        }
        DB::table('finance_plot_receipt_postings')->insert(['source_id'=>4,'posting_batch_id'=>41]);
        DB::table('finance_posting_batches')->insert(['id'=>42,'reversal_of_batch_id'=>41]);
        foreach ([
            [1,4,'pending',['customer_id'=>1,'allocations'=>[
                ['booking_id'=>'102','plot_id'=>'12'],['booking_id'=>101,'plot_id'=>11],['booking_id'=>102,'plot_id'=>12],
                ['booking_id'=>103,'plot_id'=>13],['booking_id'=>101,'plot_id'=>13],['booking_id'=>202,'plot_id'=>21],
                ['booking_id'=>201,'plot_id'=>21],['booking_id'=>'101invalid','plot_id'=>11], false,
            ]]],
            [1,5,'rejected',['customer_id'=>1,'allocations'=>[['booking_id'=>999,'plot_id'=>11]]]],
            [2,6,'pending',['customer_id'=>2,'allocations'=>[['booking_id'=>201,'plot_id'=>21]]]],
            [1,7,'pending',['customer_id'=>1,'allocations'=>'malformed']],
        ] as [$project,$number,$status,$payload]) {
            DB::table('finance_plot_approval_drafts')->insert([
                'project_id'=>$project,'voucher_type'=>'PPR','source_number'=>'PPR-'.$number,
                'effective_date'=>'2026-12-23','status'=>$status,'payload_json'=>json_encode($payload),
            ]);
        }
        $history = $this->history();
        self::assertCount(6,$history);
        self::assertSame('A-101, B-202',$history['PPR-1']['plot']);
        self::assertSame('',$history['PPR-2']['plot']);
        self::assertSame('B-202, A-101',$history['PPR-4']['plot']);
        self::assertSame('pending',$history['PPR-4']['approval_status']);
        self::assertSame('',$history['PPR-5']['plot']);
        self::assertSame('rejected',$history['PPR-5']['approval_status']);
        self::assertSame('',$history['PPR-7']['plot']);
        self::assertSame('C-303',$history['PPR-8']['plot']);
        self::assertTrue($history['PPR-8']['reversed']);
        self::assertFalse($history['PPR-8']['can_reverse']);
        self::assertSame('OTHER-PROJECT',$this->history(2)['PPR-6']['plot']);
        self::assertDatabaseCount('finance_plot_receipt_allocations',9);
        self::assertDatabaseCount('finance_plot_approval_drafts',4);
    }
}
