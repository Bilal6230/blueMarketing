<?php
namespace Tests\Feature;
use App\Support\Crm\RecurringBilling;
use Tests\TestCase;

final class CrmRecurringBillingTest extends TestCase
{
    public function test_month_end_anchor_does_not_drift(): void
    {
        self::assertSame('2028-02-29',RecurringBilling::due('2028-01-31','monthly',1));
        self::assertSame('2028-03-31',RecurringBilling::due('2028-01-31','monthly',2));
        self::assertSame('2027-02-28',RecurringBilling::due('2027-01-31','monthly',1));
    }
    public function test_quarterly_and_annual_periods(): void
    {
        self::assertSame('2027-04-30',RecurringBilling::due('2027-01-31','quarterly',1));
        self::assertSame('2029-02-28',RecurringBilling::due('2028-02-29','yearly',1));
        self::assertSame('2032-02-29',RecurringBilling::due('2028-02-29','yearly',4));
    }
    public function test_exact_partial_and_full_settlement(): void
    {
        self::assertSame('unpaid',RecurringBilling::settlement('25000.00','0.00')['payment_status']);
        $partial=RecurringBilling::settlement('25000.00','10000.25');
        self::assertSame('partially_paid',$partial['payment_status']);
        self::assertSame('14999.75',$partial['outstanding']);
        self::assertSame('paid',RecurringBilling::settlement('25000.00','25000.00')['payment_status']);
        $excess=RecurringBilling::settlement('25000.00','26000.01');
        self::assertSame('0.00',$excess['outstanding']);
        self::assertSame('1000.01',$excess['excess']);
    }

    public function test_invalid_period_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RecurringBilling::due('2027-01-01','monthly',-1);
    }
}
