<?php

namespace Tests\Unit\Finance;

use PHPUnit\Framework\TestCase;

final class BankIntakeSharedExportContractTest extends TestCase
{
    public function test_cheque_and_online_exports_page_the_same_authorized_filtered_data_routes(): void
    {
        $root = dirname(__DIR__, 3);
        $cheque = file_get_contents($root.'/resources/views/admin/finance/cheque/intake.blade.php');
        $online = file_get_contents($root.'/resources/views/admin/finance/online/intake.blade.php');
        $tools = file_get_contents($root.'/public/js/blue-modern-directory-tools.js');
        self::assertStringContainsString("table:'#cheque-register-table'", $cheque);
        self::assertStringContainsString("route('finance.cheques.data')", $cheque);
        self::assertStringContainsString('base.per_page=100', $cheque);
        self::assertStringContainsString('This export is limited to 5,000 filtered cheques', $cheque);
        self::assertStringContainsString('data-export="exclude">Slip', $cheque);
        self::assertStringContainsString("table:'#online-register-table'", $online);
        self::assertStringContainsString("route('finance.online.data')", $online);
        self::assertStringContainsString('base.per_page=100', $online);
        self::assertStringContainsString('This export is limited to 5,000 filtered online transactions', $online);
        self::assertStringContainsString('data-export="exclude">Proof', $online);
        self::assertStringContainsString("\$th.attr('data-export')==='exclude'", $tools);
    }
}
