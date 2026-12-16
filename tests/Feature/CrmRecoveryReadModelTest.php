<?php
namespace Tests\Feature;

use App\Support\Crm\RecoveryReadModel;
use Tests\TestCase;

final class CrmRecoveryReadModelTest extends TestCase
{
    private function schedule(): array
    {
        return [
            ['id'=>3,'name'=>'Third','date'=>'2026-12-16','amount'=>'100.20'],
            ['id'=>1,'name'=>'First','date'=>'2026-10-16','amount'=>'100.10'],
            ['id'=>2,'name'=>'Second','date'=>'2026-11-16','amount'=>'100.30'],
            ['id'=>4,'name'=>'Fourth','date'=>'2027-01-16','amount'=>'100.40'],
        ];
    }
    public function test_partial_paid_overdue_today_and_upcoming_reconcile_exactly(): void
    {
        $model=app(RecoveryReadModel::class);
        $row=$model->allocate($this->schedule(),'401.00','150.20','2026-12-16');
        self::assertSame(['Paid','Partial','Unpaid','Unpaid'],array_column($row['installments'],'status'));
        self::assertSame('50.20',$row['overdue']);
        self::assertSame('50.20',$row['aging']['1-30']);
        self::assertSame('100.20',$row['due_today']);
        self::assertSame('100.40',$row['upcoming']);
        self::assertSame('250.80',bcadd(bcadd($row['overdue'],$row['due_today'],2),$row['upcoming'],2));
    }
    public function test_overpayment_never_creates_negative_installments(): void
    {
        $row=app(RecoveryReadModel::class)->allocate($this->schedule(),'401.00','420.00','2026-12-16');
        self::assertSame('19.00',$row['credit']);
        self::assertSame(['0.00','0.00','0.00','0.00'],array_column($row['installments'],'remaining'));
    }
    public function test_schedule_mismatch_requires_review(): void
    {
        $this->expectException(\DomainException::class);
        app(RecoveryReadModel::class)->allocate($this->schedule(),'402.00','150.20','2026-12-16');
    }
    public function test_review_rows_excluded_from_aging(): void
    {
        $model=app(RecoveryReadModel::class);
        $row=$model->allocate($this->schedule(),'401.00','0.00','2026-12-16');
        $totals=$model->totals([$row,['aging'=>null]]);
        self::assertSame(1,$totals['review']);
        self::assertSame(2,$totals['count']);
        self::assertSame('100.10',$totals['aging']['61-90']);
        self::assertSame('100.30',$totals['aging']['1-30']);
    }
}
