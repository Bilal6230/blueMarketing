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
        $actual=IntegratedPaymentSchedule::reconcile($data,'400.00');
        // Validator may reorder associative keys. Preserve strict value types
        // and row ordering while comparing associative row fields by key.
        $normalize=static function(array $value) use (&$normalize): array {
            foreach($value as &$item)if(is_array($item))$item=$normalize($item);
            unset($item);
            if(!array_is_list($value))ksort($value);
            return $value;
        };
        self::assertSame($normalize($data),$normalize($actual));
        $this->expectException(ValidationException::class);
        IntegratedPaymentSchedule::reconcile($data,'400.01');
    }
    public function test_schedule_reuses_booking_details_and_transaction(): void
    {
        $source=file_get_contents(__DIR__.'/../../app/Services/Booking/IntegratedPaymentSchedule.php');
        self::assertStringContainsString('BookingDetail::create',$source);
        self::assertStringContainsString('transactionLevel()',$source);
        self::assertStringContainsString("BookingVoucher::where(",$source);
        self::assertDoesNotMatchRegularExpression('/BookingVoucher::(?:create|insert|update|delete|save)\s*\(/',$source);
    }
}
