<?php
namespace Tests\Feature;
use App\Services\Correspondence\{NoticeBalanceCalculator,NoticeFinancialAudience};
use Tests\TestCase;

final class NoticeFinancialAudienceTest extends TestCase
{
    public function test_partial_payment_allocates_oldest_installment_first_and_aging_boundaries():void
    {
        $calculator=new NoticeBalanceCalculator;
        $result=$calculator->calculate('3000.00',[
            ['id'=>1,'due_date'=>'2026-09-03','amount'=>'1000.00'],
            ['id'=>2,'due_date'=>'2026-10-03','amount'=>'1000.00'],
            ['id'=>3,'due_date'=>'2026-11-02','amount'=>'1000.00'],
        ],[
            ['id'=>1,'amount'=>'1500.00','effective_date'=>'2026-11-01','state'=>'verified'],
            ['id'=>2,'amount'=>'200.00','effective_date'=>'2026-11-02','state'=>'pending'],
        ],[['id'=>1,'kind'=>'fine','charged'=>'100.00','paid'=>'30.00']], '2026-12-02');
        $row=$result+['evidence_status'=>'Verified'];
        $this->assertSame(150000,$result['short_cents']);
        $this->assertSame(20000,$result['pending_cents']);
        $this->assertSame(7000,$result['fine_outstanding_cents']);
        $this->assertSame('2026-10-03',$result['oldest_unpaid_date']);
        $this->assertSame(60,$result['overdue_days']);
        foreach([30,60,45] as $n)$this->assertTrue(NoticeFinancialAudience::matches($row,['min_overdue_days'=>$n]));
        foreach([61,90] as $n)$this->assertFalse(NoticeFinancialAudience::matches($row,['min_overdue_days'=>$n]));
        $this->assertTrue(NoticeFinancialAudience::matches($row,['short_cents'=>'1500.00']));
        $this->assertFalse(NoticeFinancialAudience::matches($row,['short_cents'=>'1500.01']));
    }
    public function test_review_required_and_paid_rows_never_match_overdue_filter():void
    {
        $blocked=['evidence_status'=>'Review required','short_cents'=>null,'overdue_days'=>null];
        $this->assertFalse(NoticeFinancialAudience::matches($blocked,['min_overdue_days'=>30]));
        $this->assertFalse(NoticeFinancialAudience::matches($blocked,['short_cents'=>'0']));
        $this->assertTrue(NoticeFinancialAudience::matches($blocked,['evidence_status'=>'Review required']));
        $this->assertFalse(NoticeFinancialAudience::matches(['evidence_status'=>'Verified','short_cents'=>0,'overdue_days'=>90],['min_overdue_days'=>30]));
    }
    public function test_due_today_is_not_overdue_and_unverified_receipt_is_rejected():void
    {
        $c=new NoticeBalanceCalculator;
        $schedule=[['id'=>1,'amount'=>'100.00','due_date'=>'2026-12-02']];
        $row=$c->calculate('100.00',$schedule,[],[],'2026-12-02')+['evidence_status'=>'Verified'];
        $this->assertSame(10000,$row['short_cents']);
        $this->assertSame(0,$row['overdue_days']);
        $this->assertFalse(NoticeFinancialAudience::matches($row,['min_overdue_days'=>1]));
        $this->expectExceptionMessage('NOTICE_UNRESOLVED_RECEIPT');
        $c->calculate('100.00',$schedule,[['id'=>1,'amount'=>'100.00','effective_date'=>'2026-12-01','state'=>'unresolved']],[],'2026-12-02');
    }
}
