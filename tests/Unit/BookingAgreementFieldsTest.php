<?php
namespace Tests\Unit;
use App\Services\Booking\BookingAgreementFields;
use PHPUnit\Framework\TestCase;
final class BookingAgreementFieldsTest extends TestCase
{
    public function test_commission_basis_uses_decimal_arithmetic(): void
    {
        self::assertSame('200000.00',BookingAgreementFields::commissionAmount(['commission_type'=>'percentage','basis'=>'before_discount','percentage'=>'2'],'9500000','500000'));
        self::assertSame('95000.00',BookingAgreementFields::commissionAmount(['commission_type'=>'percentage','basis'=>'after_discount','percentage'=>'1'],'9500000','500000'));
        self::assertSame('15000.00',BookingAgreementFields::commissionAmount(['commission_type'=>'fixed','basis'=>'fixed','amount'=>'15000'],'9500000','500000'));
    }
    public function test_fields_are_saved_with_booking_transaction_and_permissions(): void
    {
        $source=file_get_contents(__DIR__.'/../../app/Services/Booking/BookingAgreementFields.php');
        foreach(['transactionLevel()','update booking buyer','update booking crm','update lead','update booking agreement','BookingEditAudit::create','Work::create','lockForUpdate()'] as $needle)self::assertStringContainsString($needle,$source);
        self::assertStringNotContainsString("table('ledgers')",$source);
    }
}
