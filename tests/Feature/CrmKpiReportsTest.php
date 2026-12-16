<?php
namespace Tests\Feature;

use App\Support\Crm\KpiReports;
use Tests\TestCase;

final class CrmKpiReportsTest extends TestCase
{
    public function test_conversion_and_closed_win_denominators_are_distinct(): void
    {
        self::assertSame('20.00',KpiReports::rate(2,10));
        self::assertSame('50.00',KpiReports::rate(2,4));
        self::assertSame('33.33',KpiReports::rate(1,3));
    }

    public function test_empty_cohort_is_unavailable_not_zero_percent(): void
    {
        self::assertNull(KpiReports::rate(0,0));
        self::assertSame('0.00',KpiReports::rate(0,5));
    }
}
