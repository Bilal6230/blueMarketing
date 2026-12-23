<?php

namespace Tests\Feature\Finance;

use App\Http\Controllers\Finance\CashOnlyVoucherController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, DB, Schema};
use Tests\TestCase;

final class CdrCashBalanceBrowserEntryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('projects', fn(Blueprint $t) => $t->id());
        Schema::create('head_accountings', function(Blueprint $t){
            $t->id();$t->integer('acct_type');$t->boolean('is_active');
        });
        Schema::create('subhead_accountings',function(Blueprint $t){
            $t->id();$t->boolean('is_active');
        });
        Schema::create('project_head_subheads',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->integer('head_accounting_id');$t->integer('subhead_accounting_id');
            $t->integer('customer_id')->nullable();$t->integer('plot_id')->nullable();
        });
        Schema::create('project_cash_accounts',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->integer('account_mapping_id');$t->boolean('is_active');
        });
        Schema::create('ledgers', function(Blueprint $t){
            $t->id();$t->integer('project_head_subheads_id');$t->string('type');$t->date('date');
            $t->decimal('debit',15,2);$t->decimal('credit',15,2);$t->boolean('is_active');
        });
        Schema::create('draft_ledgers',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->string('transaction_type');$t->string('type');$t->integer('type_id');
            $t->date('date');$t->text('description');$t->text('detail');$t->integer('project_head_subheads_id');
            $t->integer('customer_id')->nullable();$t->integer('plot_id')->nullable();
            $t->decimal('debit',15,2);$t->decimal('credit',15,2);$t->integer('payment_type');
            $t->boolean('is_active');$t->boolean('is_approve');$t->integer('create_by');$t->integer('update_by');
            $t->string('status');$t->timestamps();
        });
        DB::table('projects')->insert(['id'=>1]);
        DB::table('head_accountings')->insert([['id'=>10,'acct_type'=>2,'is_active'=>1],['id'=>11,'acct_type'=>1,'is_active'=>1]]);
        DB::table('subhead_accountings')->insert([['id'=>100,'is_active'=>1],['id'=>101,'is_active'=>1]]);
        DB::table('project_head_subheads')->insert([
            ['id'=>90,'project_id'=>1,'head_accounting_id'=>10,'subhead_accounting_id'=>100],
            ['id'=>91,'project_id'=>1,'head_accounting_id'=>11,'subhead_accounting_id'=>101],
        ]);
        DB::table('project_cash_accounts')->insert(['project_id'=>1,'account_mapping_id'=>91,'is_active'=>1]);
        DB::table('ledgers')->insert([
            ['project_head_subheads_id'=>91,'type'=>'JV','date'=>'2020-01-01','debit'=>100,'credit'=>0,'is_active'=>1],
            ['project_head_subheads_id'=>91,'type'=>'CDR','date'=>'2020-01-01','debit'=>0,'credit'=>1000,'is_active'=>0],
        ]);
        $actor=new class extends User {
            public function can($abilities,$arguments=[]):bool{return $abilities==='finance cdr create';}
        };
        $actor->forceFill(['id'=>42]);
        $this->actingAs($actor);
    }

    private function requestAmount(string $amount): Request
    {
        $request=Request::create('/admin/finance/voucher/cash-only','POST',[
            'display_series'=>'CDR','voucher'=>'CDR-1','voucher_number'=>'CDR-1',
            'date'=>'2020-01-01','amount'=>$amount,'acct_type'=>2,'accounts_id'=>10,
            'subaccounts_id'=>100,'counter_account_id'=>91,'detail'=>'QA cash payment','payment_type'=>1,
        ],['selected_action'=>'1']);
        $this->app->instance('request',$request);
        return $request;
    }

    public function test_browser_save_and_draft_both_reject_one_paisa_over_active_cash_balance():void
    {
        $controller=app(CashOnlyVoucherController::class);
        foreach(['store','draft'] as $method){
            $response=$controller->{$method}($this->requestAmount('100.01'));
            self::assertSame(409,$response->getStatusCode());
            self::assertStringContainsString('Insufficient Cash Balance',$response->getData(true)['message']);
            self::assertSame(10000,$response->getData(true)['cash_available_cents']);
        }
        $this->assertDatabaseCount('ledgers',2);
        $this->assertDatabaseCount('draft_ledgers',0);
    }

    public function test_valid_draft_preserves_funds_and_does_not_post():void
    {
        $response=app(CashOnlyVoucherController::class)->draft($this->requestAmount('100.00'));
        self::assertSame(200,$response->getStatusCode());
        self::assertSame(10000,$response->getData(true)['cash_available_cents']);
        $this->assertDatabaseHas('draft_ledgers',['status'=>'draft','is_active'=>0,'debit'=>100,'credit'=>0]);
        $this->assertDatabaseCount('ledgers',2);
    }
}
