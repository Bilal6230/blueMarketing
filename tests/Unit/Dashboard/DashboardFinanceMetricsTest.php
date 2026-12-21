<?php

namespace Tests\Unit\Dashboard;

use App\Services\Dashboard\ModuleMetrics;
use PHPUnit\Framework\TestCase;

final class DashboardFinanceMetricsTest extends TestCase
{
    public function test_mapped_balances_and_daily_movements(): void
    {
        $row = fn ($id, $head, $in, $out, $date) => [
            'project_head_subheads_id' => $id, 'head_accounting_id' => $head,
            'amount_in' => $in, 'amount_out' => $out, 'date' => $date,
        ];
        $today = '2026-12-21';
        $rows = [
            $row(10, 1, 100, 0, '2026-12-20'),
            $row(10, 1, 50.25, 10, $today),
            $row(20, 1, 70, 20, $today),
            $row(30, 9, 500, 100, $today),
            $row(40, 8, 900, 0, $today),
            $row(10, 1, 999, 0, '2026-12-22'),
        ];
        $service = new ModuleMetrics();
        $result = $service->financeFromRows($rows, [10], [20], [9], $today);
        $this->assertEquals(140.25, $result['cash_balance']);
        $this->assertEquals(50, $result['bank_balance']);
        $this->assertEquals(400, $result['receivables']);
        $this->assertEquals(50.25, $result['cash_receipts']);
        $this->assertEquals(10, $result['cash_payments']);
        $this->assertEquals(70, $result['bank_receipts']);
        $this->assertEquals(20, $result['bank_payments']);
        $rows[] = $row(10, 1, 0, 25, $today);
        $updated = $service->financeFromRows($rows, [10], [20], [9], $today);
        $this->assertEquals(115.25, $updated['cash_balance']);
        $this->assertEquals(35, $updated['cash_payments']);
    }
}
