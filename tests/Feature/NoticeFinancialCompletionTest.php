<?php
namespace Tests\Feature;

use App\Services\Correspondence\{NoticeFineTypes,NoticeReconciliation,NoticeBalanceCalculator};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
use DomainException;
use Tests\TestCase;

final class NoticeFinancialCompletionTest extends TestCase
{
    protected function setUp():void
    {
        parent::setUp();
        $this->assertSame('sqlite',DB::connection()->getDriverName());
        $this->assertSame(':memory:',DB::connection()->getDatabaseName());
        Schema::create('charge_types',function(Blueprint $t){$t->id();$t->string('name');});
        DB::table('charge_types')->insert([['id'=>1,'name'=>'Late fine'],['id'=>2,'name'=>'Service fee']]);
        config(['correspondence.project_fine_types'=>[],'correspondence.fine_type_ids'=>'']);
    }

    public function test_project_fine_classification_and_explicit_empty_mapping():void
    {
        config(['correspondence.project_fine_types'=>[1=>[1],2=>[]]]);
        $this->assertSame('fine',NoticeFineTypes::classify(1,1));
        $this->assertSame('other',NoticeFineTypes::classify(1,2));
        $this->assertSame('other',NoticeFineTypes::classify(2,1));
        config(['correspondence.fine_type_ids'=>'2']);
        $this->assertSame('fine',NoticeFineTypes::classify(3,2));
        $this->assertSame('fine',NoticeFineTypes::classify(1,1));
    }

    public function test_unmapped_and_invalid_fine_types_fail_closed():void
    {
        foreach([[[],1,'FINE_TYPE_MAPPING_REQUIRED'],[[1=>[99]],1,'FINE_TYPE_MAPPING_INVALID'],[[1=>['x']],1,'FINE_TYPE_MAPPING_INVALID'],[[1=>[]],99,'FINE_TYPE_MAPPING_INVALID']] as [$map,$type,$reason]){
            config(['correspondence.project_fine_types'=>$map]);
            try{NoticeFineTypes::classify(1,$type);$this->fail('Invalid classification accepted');}
            catch(DomainException $e){$this->assertSame($reason,$e->getMessage());}
        }
    }

    public function test_exact_statement_parity_including_advance_and_debits():void
    {
        NoticeReconciliation::assertStatement(['due_cents'=>10000,'paid_cents'=>15000],['debit'=>'0','credit'=>'150']);
        NoticeReconciliation::assertStatement(['due_cents'=>10000,'paid_cents'=>5000],['debit'=>'25','credit'=>'75']);
        $this->expectExceptionMessage('STATEMENT_BALANCE_MISMATCH');
        NoticeReconciliation::assertStatement(['due_cents'=>10000,'paid_cents'=>5000],['debit'=>'0','credit'=>'49.99']);
    }

    public function test_pending_reversed_and_future_receipts_do_not_reduce_short_amount():void
    {
        $r=(new NoticeBalanceCalculator)->calculate('1000.00',[['id'=>1,'due_date'=>'2026-12-01','amount'=>'1000.00']],[
            ['id'=>1,'amount'=>'200.00','state'=>'verified','effective_date'=>'2026-12-01'],
            ['id'=>2,'amount'=>'100.00','state'=>'pending','effective_date'=>'2026-12-01'],
            ['id'=>3,'amount'=>'100.00','state'=>'reversed','effective_date'=>'2026-12-01'],
            ['id'=>4,'amount'=>'100.00','state'=>'verified','effective_date'=>'2026-12-03'],
        ],[
            ['id'=>1,'kind'=>'fine','charged'=>'100.00','paid'=>'30.00'],
            ['id'=>2,'kind'=>'other','charged'=>'40.00','paid'=>'10.00'],
        ],'2026-12-02');
        $this->assertSame(20000,$r['paid_cents']);
        $this->assertSame(80000,$r['short_cents']);
        $this->assertSame(10000,$r['pending_cents']);
        $this->assertSame(7000,$r['fine_outstanding_cents']);
        $this->assertSame(3000,$r['other_outstanding_cents']);
        $this->assertSame(90000,$r['combined_due_cents']);
    }

    public function test_report_only_difference_is_explicit_and_no_ledger_rows_change():void
    {
        Schema::create('bookings',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('plot_id');$t->integer('customer_id');});
        Schema::create('booking_details',function(Blueprint $t){$t->id();$t->integer('booking_id');$t->date('due_date');$t->decimal('amount',16,2);$t->softDeletes();});
        Schema::create('customer_ledger',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->integer('plot_id');$t->integer('customer_id');$t->string('transaction_type');
            $t->integer('is_active');$t->date('date');$t->integer('is_approve');$t->integer('payment_type');$t->integer('passing_status');$t->date('bank_post_at')->nullable();$t->decimal('amount_in',16,2);$t->decimal('amount_out',16,2);
        });
        DB::table('bookings')->insert(['id'=>1,'project_id'=>1,'plot_id'=>1,'customer_id'=>1]);
        DB::table('booking_details')->insert(['booking_id'=>1,'due_date'=>'2026-12-01','amount'=>1000]);
        $base=['project_id'=>1,'plot_id'=>1,'customer_id'=>1,'transaction_type'=>'PPR','is_active'=>1,'date'=>'2026-12-01','is_approve'=>1,'payment_type'=>1,'passing_status'=>0,'bank_post_at'=>null,'amount_in'=>0,'amount_out'=>200];
        DB::table('customer_ledger')->insert([$base,array_replace($base,['is_approve'=>0,'amount_out'=>300]),array_replace($base,['project_id'=>2])]);
        $before=DB::table('customer_ledger')->get()->toJson();
        $report=NoticeReconciliation::report(1,1,'2026-12-02');
        $this->assertSame('500.00',$report['report_balance']);
        $this->assertSame('800.00',$report['approved_cleared_balance']);
        $this->assertSame('300.00',$report['difference']);
        $this->assertTrue($report['diagnostic_only']);
        $this->assertSame($before,DB::table('customer_ledger')->get()->toJson());
        $this->expectExceptionMessage('BOOKING_NOT_FOUND');
        NoticeReconciliation::report(2,1,'2026-12-02');
    }
}
