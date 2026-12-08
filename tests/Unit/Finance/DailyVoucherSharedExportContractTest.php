<?php

namespace Tests\Unit\Finance;

use PHPUnit\Framework\TestCase;

final class DailyVoucherSharedExportContractTest extends TestCase
{
    public function test_daily_voucher_exports_use_shared_tools_and_page_the_authorized_filtered_query(): void
    {
        $view = file_get_contents(dirname(__DIR__, 3).'/resources/views/admin/finance/voucher/daily_directory.blade.php');

        self::assertStringContainsString('$.blueModernDirectoryTools.mount({', $view);
        self::assertStringContainsString("table:'.daily-voucher-table'", $view);
        self::assertStringContainsString("const base=queryParams(),all=[]", $view);
        self::assertStringContainsString('start:offset,length:100', $view);
        self::assertStringContainsString('expected>=5000', $view);
        self::assertStringContainsString('row.approved_by||\'\'', $view);
    }
}
