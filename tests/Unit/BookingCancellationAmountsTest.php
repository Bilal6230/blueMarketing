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
    public function test_reversal_separates_sale_credit_from_actual_refund(): void
    {
        $summary=CancellationAmounts::calculate('5000000','500000','charge_customer','25000');
        $this->assertSame(['sale_debit'=>'5000000.00','customer_credit'=>'4975000.00','deduction_credit'=>'25000.00','profit_debit'=>'0.00','journal_total'=>'5000000.00'],CancellationAmounts::reversal($summary));
        $this->assertSame('475000.00',$summary['refund_payable']);
    }
    public function test_profit_increases_journal_total(): void
    {
        $r=CancellationAmounts::reversal(CancellationAmounts::calculate('5000000','500000','give_profit','25000'));
        $this->assertSame('5025000.00',$r['journal_total']);
        $this->assertSame('5025000.00',$r['customer_credit']);
        $this->assertSame('25000.00',$r['profit_debit']);
    }
    public function test_unpaid_final_sale_still_has_full_reversal(): void
    {
        $s=CancellationAmounts::calculate('5000000','0','none','0');
        $this->assertSame('5000000.00',CancellationAmounts::reversal($s)['customer_credit']);
        $this->assertSame('0.00',$s['refund_payable']);
    }
    public function test_deduction_above_paid_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        CancellationAmounts::calculate('5000000','500000','charge_customer','500001');
    }
}
