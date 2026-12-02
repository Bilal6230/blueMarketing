<?php
namespace Tests\Feature;

use App\Services\Correspondence\{LegacyNoticeReceipt,NoticeBalanceCalculator};
use Tests\TestCase;

final class LegacyNoticeReceiptTest extends TestCase
{
    private function receipt(array $override=[]):object
    {
        return (object)($override+['id'=>1,'project_id'=>3,'customer_id'=>8,'plot_id'=>9,'transaction_type'=>'PPR','amount_in'=>'0.00','amount_out'=>'76000.00','payment_type'=>1,'is_active'=>1,'is_approve'=>1,'passing_status'=>null,'bank_post_at'=>null]);
    }
    private function legs():array
    {
        return [
            ['type'=>'PPR','project_id'=>3,'customer_id'=>null,'plot_id'=>null,'amount_in'=>'76000.00','amount_out'=>'0.00'],
            ['type'=>'PPR','project_id'=>3,'customer_id'=>8,'plot_id'=>9,'amount_in'=>'0.00','amount_out'=>'76000.00'],
        ];
    }
    public function test_approved_legacy_cash_requires_exact_balanced_receivable_legs():void
    {
        $this->assertSame('verified',LegacyNoticeReceipt::classify($this->receipt(),$this->legs(),'2026-12-02'));
        $this->assertSame('unresolved',LegacyNoticeReceipt::classify($this->receipt(),[],'2026-12-02'));
        $legs=$this->legs();$legs[1]['plot_id']=10;
        $this->assertSame('unresolved',LegacyNoticeReceipt::classify($this->receipt(),$legs,'2026-12-02'));
        $legs=$this->legs();$legs[0]['project_id']=4;
        $this->assertSame('unresolved',LegacyNoticeReceipt::classify($this->receipt(),$legs,'2026-12-02'));
        $legs=$this->legs();$legs[0]['amount_in']='75000.00';
        $this->assertSame('unresolved',LegacyNoticeReceipt::classify($this->receipt(),$legs,'2026-12-02'));
        foreach([['is_approve'=>0],['is_active'=>0],['amount_in'=>'100.00']] as $override)
            $this->assertSame('unresolved',LegacyNoticeReceipt::classify($this->receipt($override),$this->legs(),'2026-12-02'));
    }
    public function test_bank_receipts_require_clearance_and_approval():void
    {
        foreach([2,3] as $method){
            $base=['payment_type'=>$method,'passing_status'=>1,'bank_post_at'=>'2026-12-01 12:00:00'];
            $this->assertSame('verified',LegacyNoticeReceipt::classify($this->receipt($base),$this->legs(),'2026-12-02'));
            $this->assertSame('unresolved',LegacyNoticeReceipt::classify($this->receipt(['bank_post_at'=>null]+$base),$this->legs(),'2026-12-02'));
            $this->assertSame('unresolved',LegacyNoticeReceipt::classify($this->receipt(['passing_status'=>2]+$base),$this->legs(),'2026-12-02'));
            $this->assertSame('pending',LegacyNoticeReceipt::classify($this->receipt(['bank_post_at'=>'2026-12-03 12:00:00']+$base),$this->legs(),'2026-12-02'));
        }
    }
    public function test_report_amounts_for_booking_240_reference_fixture():void
    {
        $schedule=[['id'=>1,'due_date'=>'2026-06-23','amount'=>'500000.00']];
        for($i=1;$i<=48;$i++){
            $date=(new \DateTimeImmutable('2026-07-05'))->modify('+'.($i-1).' months')->format('Y-m-d');
            $schedule[]=['id'=>$i+1,'due_date'=>$date,'amount'=>$i===48?'75560.00':'75520.00'];
        }
        $receipts=[];
        foreach(['100000','300000','100000','76000','76000','76000','76000'] as $i=>$amount)
            $receipts[]=['id'=>$i+1,'amount'=>$amount,'effective_date'=>'2026-11-01','state'=>'verified'];
        $result=(new NoticeBalanceCalculator)->calculate('4125000.00',$schedule,$receipts,[],'2026-12-02',7);
        $this->assertSame(80400000,$result['paid_cents']);
        $this->assertSame(87760000,$result['due_cents']);
        $this->assertSame(7360000,$result['short_cents']);
        $this->assertSame(7552000,$result['upcoming_cents']);
    }
}
