<?php
namespace Tests\Unit;
use PHPUnit\Framework\TestCase;
final class IntegratedScheduleAmendmentContractTest extends TestCase
{
    public function test_replacement_requires_version_reason_and_payment_guard(): void
    {
        $s=file_get_contents(__DIR__.'/../../app/Services/Booking/IntegratedPaymentSchedule.php');
        foreach(['assertNoPaymentActivity($booking)','hash_equals','AMENDMENT_REASON_REQUIRED','self::reconcile','payment_schedule_amendment','transactionLevel()'] as $token)self::assertStringContainsString($token,$s);
        $v=file_get_contents(__DIR__.'/../../resources/views/admin/booking/edit.blade.php');
        self::assertStringContainsString('admin.booking.edit-payment-plan',$v);
    }
}
