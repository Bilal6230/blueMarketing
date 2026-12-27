<?php

namespace Tests\Unit\Finance;

use PHPUnit\Framework\TestCase;

final class FinalLegacyVoucherPermissionCleanupContractTest extends TestCase
{
    private function source(string $path): string
    {
        return file_get_contents(dirname(__DIR__, 3).'/'.$path);
    }

    public function test_booking_receipt_edit_is_authorized_using_persisted_voucher_series(): void
    {
        $view = $this->source('resources/views/admin/finance/voucher/plot_receipt_workspace.blade.php');
        $controller = $this->source('app/Http/Controllers/BookingController.php');
        $routes = $this->source('routes/web.php');

        self::assertStringNotContainsString("@can('update voucher')", $view);
        self::assertStringContainsString("@can('finance ppr edit')", $view);
        self::assertStringContainsString('pr-legacy-edit', $view);
        self::assertStringContainsString('FinanceActionPermission::sourceModule((int)$source->id)', $controller);
        self::assertStringContainsString("Auth::user()?->can('finance '.\$module.' edit')", $controller);

        $line = collect(explode("\n", $routes))->first(
            fn ($line) => str_contains($line, "name('finance.voucher.plot-receipt.legacy.update')")
        );
        self::assertNotNull($line);
        self::assertStringContainsString('permission:finance plot-receipt view', $line);
        self::assertStringNotContainsString("name('payment_schedule.cash.update')", $routes);
    }

    public function test_legacy_sidebar_shows_finance_links_only_for_their_own_view_grants(): void
    {
        $view = $this->source('resources/views/admin/layouts/sidebar.blade.php');
        self::assertStringNotContainsString("@can('read voucher')", $view);
        self::assertStringNotContainsString("@canany(['read voucher'", $view);
        foreach ([
            'online', 'cheque', 'directory', 'bank-deposit',
            'bank-withdrawal', 'plot-receipt', 'plot-purchase',
            'draft', 'jv', 'sv', 'cv',
        ] as $module) {
            self::assertStringContainsString('finance '.$module.' view', $view);
        }
        self::assertStringContainsString('VoucherAvailability::enabled', $view);
    }

    public function test_known_legacy_voucher_guards_are_absent_from_admin_views_and_routes(): void
    {
        foreach ([
            'resources/views/admin/finance/voucher/plot_receipt_workspace.blade.php',
            'resources/views/admin/layouts/sidebar.blade.php',
            'routes/web.php',
        ] as $path) {
            $source = $this->source($path);
            self::assertStringNotContainsString("@can('read voucher')", $source);
            self::assertStringNotContainsString("@can('update voucher')", $source);
            self::assertStringNotContainsString('permission:read voucher', $source);
        }
    }
}
