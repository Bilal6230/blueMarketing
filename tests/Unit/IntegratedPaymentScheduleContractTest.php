<?php
namespace Tests\Unit;
use App\Services\Booking\IntegratedPaymentSchedule;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;
final class IntegratedPaymentScheduleContractTest extends TestCase
{
    public function test_reconciles_advance_regular_and_additional_exactly(): void
    {
        $data=['advance'=>'100.01','start_date'=>'2026-12-03','frequency'=>3,
          'regular'=>[['date'=>'2027-03-03','amount'=>'200.02']],
          'additional'=>[['name'=>'Balloon','date'=>'2027-06-03','amount'=>'99.97']]];
        self::assertSame($data,IntegratedPaymentSchedule::reconcile($data,'400.00'));
        $this->expectException(ValidationException::class);
        IntegratedPaymentSchedule::reconcile($data,'400.01');
    }
    public function test_schedule_reuses_booking_details_and_transaction(): void
    {
        $source=file_get_contents(__DIR__.'/../../app/Services/Booking/IntegratedPaymentSchedule.php');
        self::assertStringContainsString('BookingDetail::create',$source);
        self::assertStringContainsString('transactionLevel()',$source);
        self::assertStringNotContainsString('BookingVoucher::',$source);
    }
}
