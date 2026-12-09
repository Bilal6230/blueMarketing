<?php

namespace Tests\Feature;

use App\Models\DailyVoucherApproval;
use App\Services\Finance\DailyVoucherApprovalWorkflow;
use App\Services\Finance\VoucherApprovalMutationGuard;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class LabourDrApprovalMembershipTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('customer_ledger',function(Blueprint $t){
            $t->id(); $t->unsignedBigInteger('project_id'); $t->string('transaction_type');
            $t->integer('payment_type'); $t->decimal('amount_in',14,2); $t->decimal('amount_out',14,2);
            $t->boolean('is_active'); $t->integer('is_approve');
        });
        Schema::create('project_voucher_display_numbers',function(Blueprint $t){
            $t->id(); $t->unsignedBigInteger('project_id'); $t->string('source_kind');
            $t->unsignedBigInteger('source_id'); $t->string('series');
        });
        Schema::create('project_head_subheads',function(Blueprint $t){$t->id();$t->unsignedBigInteger('project_id');});
        Schema::create('ledgers',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('customer_ledger_id');$t->unsignedBigInteger('project_head_subheads_id');
            $t->string('type');$t->integer('type_id');$t->integer('voucher_number');
            $t->decimal('amount_in',14,2);$t->decimal('amount_out',14,2);$t->boolean('is_active');
        });
        Schema::create('labour_ledgers',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('project_id');$t->unsignedBigInteger('customer_ledger_id');
            $t->unsignedBigInteger('labour_id');$t->decimal('amount',14,2);$t->boolean('is_active');$t->timestamps();$t->softDeletes();
        });

        DB::table('customer_ledger')->insert(['id'=>11,'project_id'=>1,'transaction_type'=>'CP','payment_type'=>1,
            'amount_in'=>0,'amount_out'=>'150.50','is_active'=>0,'is_approve'=>0]);
        DB::table('project_voucher_display_numbers')->insert(['project_id'=>1,'source_kind'=>'customer_ledger','source_id'=>11,'series'=>'DR']);
        DB::table('project_head_subheads')->insert(['id'=>12,'project_id'=>1]);
        DB::table('ledgers')->insert(['customer_ledger_id'=>11,'project_head_subheads_id'=>12,'type'=>'CP','type_id'=>1,
            'voucher_number'=>1,'amount_in'=>0,'amount_out'=>'150.50','is_active'=>0]);
        DB::table('labour_ledgers')->insert([
            ['project_id'=>1,'customer_ledger_id'=>11,'labour_id'=>1,'amount'=>'100.25','is_active'=>0],
            ['project_id'=>1,'customer_ledger_id'=>11,'labour_id'=>2,'amount'=>'50.25','is_active'=>0],
            ['project_id'=>1,'customer_ledger_id'=>99,'labour_id'=>2,'amount'=>'5.00','is_active'=>0],
        ]);
    }

    // Focused integration of the central posting-state transition. Public
    // decision authorization/notifications are covered by the existing workflow.
    private function decidePostingState(bool $active): void
    {
        $approval=new DailyVoucherApproval();
        $approval->forceFill(['project_id'=>1,'source_id'=>11,'source_table'=>'customer_ledger','voucher_type'=>'DR']);
        DB::transaction(function() use($approval,$active){
            (new \ReflectionMethod(DailyVoucherApprovalWorkflow::class,'setPostingState'))
                ->invoke(new DailyVoucherApprovalWorkflow(),$approval,$active,1);
        });
    }

    public function test_approval_activates_only_exact_worker_members_with_the_cash_source(): void
    {
        $this->decidePostingState(true);
        $this->assertDatabaseHas('customer_ledger',['id'=>11,'is_active'=>1,'is_approve'=>1]);
        $this->assertDatabaseHas('ledgers',['customer_ledger_id'=>11,'is_active'=>1]);
        $this->assertSame(2,DB::table('labour_ledgers')->where('customer_ledger_id',11)->where('is_active',1)->count());
        $this->assertDatabaseHas('labour_ledgers',['customer_ledger_id'=>99,'is_active'=>0]);
    }

    public function test_rejection_leaves_all_worker_members_unpaid(): void
    {
        $this->decidePostingState(false);
        $this->assertDatabaseHas('customer_ledger',['id'=>11,'is_active'=>0,'is_approve'=>2]);
        $this->assertDatabaseHas('ledgers',['customer_ledger_id'=>11,'is_active'=>0]);
        $this->assertSame(0,DB::table('labour_ledgers')->where('customer_ledger_id',11)->where('is_active',1)->count());
        $this->assertSame(2,DB::table('labour_ledgers')->where('customer_ledger_id',11)->whereNull('deleted_at')->count());
    }

    public function test_member_amount_mismatch_cannot_activate_financial_rows(): void
    {
        DB::table('labour_ledgers')->where('customer_ledger_id',11)->where('labour_id',2)->update(['amount'=>'50.24']);
        try {
            $this->decidePostingState(true);
            $this->fail('Mismatched labour payment was approved.');
        } catch(\DomainException $e) {
            $this->assertSame('LABOUR_APPROVAL_MEMBER_TOTAL_MISMATCH',$e->getMessage());
        }
        $this->assertDatabaseHas('customer_ledger',['id'=>11,'is_active'=>0]);
        $this->assertDatabaseHas('ledgers',['customer_ledger_id'=>11,'is_active'=>0]);
        $this->assertSame(0,DB::table('labour_ledgers')->where('customer_ledger_id',11)->where('is_active',1)->count());
    }

    public function test_foreign_project_member_cannot_be_activated(): void
    {
        DB::table('labour_ledgers')->where('customer_ledger_id',11)->where('labour_id',2)->update(['project_id'=>2]);
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('LABOUR_APPROVAL_MEMBERSHIP_STATE_INVALID');
        $this->decidePostingState(true);
    }

    public function test_generic_cash_correction_cannot_detach_labour_members(): void
    {
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('worker allocations must remain linked');
        (new VoucherApprovalMutationGuard())->assertNoPendingCorrection(1,11);
    }
}
