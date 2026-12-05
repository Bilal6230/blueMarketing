<?php
namespace Tests\Unit;

use App\Services\Booking\CancellationAmounts;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class BookingCancellationAmountsTest extends TestCase
{
    public function test_partial_payment_is_not_full_sale_refund(): void
    {
        $r=CancellationAmounts::calculate('5000000','500000','charge_customer','25000');
        $this->assertSame('475000.00',$r['refund_payable']);
        $this->assertSame('4500000.00',$r['outstanding']);
    }
    public function test_unpaid_sale_has_no_refund(): void
    {
        $this->assertSame('0.00',CancellationAmounts::calculate('5000000','0','none','0')['refund_payable']);
    }
    public function test_profit_is_added_to_paid_amount(): void
    {
        $this->assertSame('525000.00',CancellationAmounts::calculate('5000000','500000','give_profit','25000')['refund_payable']);
    }
    public function test_deduction_above_paid_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        CancellationAmounts::calculate('5000000','500000','charge_customer','500001');
    }
}
