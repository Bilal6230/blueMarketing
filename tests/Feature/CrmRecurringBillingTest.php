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
    public function test_invalid_period_is_rejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        RecurringBilling::due('2027-01-01','monthly',-1);
    }
}
