<?php

namespace Tests\Unit\Finance;

use PHPUnit\Framework\TestCase;

final class DailyVoucherCommissionActionContractTest extends TestCase
{
    public function test_daily_directory_matches_commission_draft_and_reversal_grants(): void
    {
        $root = dirname(__DIR__, 3);
        $directory = file_get_contents($root.'/app/Http/Controllers/Finance/DailyVoucherDirectoryController.php');
        $controller = file_get_contents($root.'/app/Http/Controllers/CommissionVoucherController.php');
        $view = file_get_contents($root.'/resources/views/admin/finance/voucher/daily_directory.blade.php');
        self::assertIsString($directory);
        self::assertIsString($controller);
        self::assertIsString($view);
        self::assertStringContainsString('finance_posting_commission_sources', $directory);
        self::assertStringContainsString("can('finance cv delete')", $directory);
        self::assertStringContainsString("can('finance cv reverse')", $directory);
        self::assertStringContainsString("'delete_is_reverse'", $directory);
        self::assertStringContainsString("abort_unless(request()->boolean('reverse'),409", $controller);
        self::assertStringContainsString("abort_unless(auth()->user()?->can('finance cv reverse'),403)", $controller);
        self::assertStringContainsString('data-reverse="${row.delete_is_reverse?1:0}"', $view);
        self::assertStringContainsString('if(isCommissionReverse)data.reverse=1;', $view);
    }
}
