<?php

namespace Tests\Unit\Finance;

use App\Services\Finance\OriginalLedgerReport;
use Tests\TestCase;

final class CanonicalTypedLedgerReportTest extends TestCase
{
    public function test_typed_report_exposes_standard_totals_without_reversing_posting_direction(): void
    {
        $rows = [
            ['project_head_subheads_id' => 10, 'amount_in' => '100.10', 'amount_out' => '0.00'],
            ['project_head_subheads_id' => 10, 'amount_in' => '0.00', 'amount_out' => '40.05'],
        ];
        $total = (new OriginalLedgerReport())->totals($rows, 'project_head_subheads_id')[0];
        self::assertSame('100.10', $total['total_debit']);
        self::assertSame('40.05', $total['total_credit']);
        self::assertSame('60.05', $total['balance_amount']);
    }
}
