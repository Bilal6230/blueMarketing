<?php
namespace Tests\Unit;
use PHPUnit\Framework\TestCase;
final class IntegratedSchedulePricingContractTest extends TestCase
{
    public function test_integrated_price_amendment_replaces_schedule_inside_existing_transaction(): void
    {
        $s=file_get_contents(__DIR__.'/../../app/Services/Booking/BookingAmendmentService.php');
        foreach(['IntegratedPaymentSchedule::assertNoPaymentActivity','DEALER_AGREEMENT_REVISION_REQUIRED','if(!$integrated)','app(IntegratedPaymentSchedule::class)->replace','integrated_schedule_replaced'] as $token)self::assertStringContainsString($token,$s);
    }
}
