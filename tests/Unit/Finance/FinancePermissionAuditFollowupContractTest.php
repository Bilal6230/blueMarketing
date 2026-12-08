<?php

namespace Tests\Unit\Finance;

use PHPUnit\Framework\TestCase;

final class FinancePermissionAuditFollowupContractTest extends TestCase
{
    public function test_shared_account_lookups_use_scoped_middleware_instead_of_legacy_read_voucher(): void
    {
        $root = dirname(__DIR__, 3);
        $routes = file_get_contents($root.'/routes/web.php');
        $middleware = file_get_contents($root.'/app/Http/Middleware/AuthorizeSharedFinanceAccountLookup.php');

        foreach (['get_accounts_by_project', 'get_subaccounts_by_project', 'get_account',
            'get-subaccount-details'] as $routeName) {
            $line = collect(explode("\n", $routes))->first(
                fn ($line) => str_contains($line, "name('".$routeName."')")
            );
            self::assertNotNull($line, $routeName);
            self::assertStringContainsString('AuthorizeSharedFinanceAccountLookup::class', $line, $routeName);
            self::assertStringNotContainsString('permission:read voucher', $line, $routeName);
        }
        self::assertStringContainsString('getSelectedTown()', $middleware);
        self::assertStringContainsString('FinanceActionPermission::MODULES', $middleware);
        self::assertStringContainsString("['view','create','edit']", $middleware);
        self::assertStringContainsString('abort_unless($allowed, 403)', $middleware);
    }

    public function test_clearance_source_types_are_filtered_by_actual_role_grants(): void
    {
        $root = dirname(__DIR__, 3);
        $controller = file_get_contents($root.'/app/Http/Controllers/Finance/PaymentClearanceController.php');
        $routes = file_get_contents($root.'/routes/web.php');
        self::assertSame(1, substr_count($controller, "->whereIn('transaction_type', \$this->readableSources())"));
        self::assertStringContainsString('$this->readableSources();', $controller);
        self::assertStringContainsString("finance cr view", $controller);
        self::assertStringContainsString("finance ppr view", $controller);
        self::assertStringContainsString("abort_if(\$types === [], 403)", $controller);
        foreach (['finance.payment_clearance.index','finance.payment_clearance.data'] as $name) {
            $line = collect(explode("\n", $routes))->first(fn ($line) => str_contains($line, "name('".$name."')"));
            self::assertStringNotContainsString('permission:read voucher', $line);
        }
    }

    public function test_payment_clearance_uses_shared_heading_directory_and_cell_skeleton(): void
    {
        $root = dirname(__DIR__, 3);
        $view = file_get_contents($root.'/resources/views/admin/finance/payment_clearance/index.blade.php');
        $adapter = file_get_contents($root.'/public/js/payment-clearance-directory.js');

        self::assertStringContainsString('bm-account-table', $view);
        self::assertStringContainsString("['Source','choices']", $view);
        self::assertStringContainsString('table-skeleton-rows', $view);
        self::assertStringNotContainsString('DataTable(', $view);
        self::assertStringNotContainsString('Apply Filters', $view);
        self::assertStringContainsString('financeVoucherComponents.createFilter', $adapter);
        self::assertStringContainsString('blueTableSkeleton.begin', $adapter);
        self::assertStringContainsString('blueModernDirectoryTools.mount', $adapter);
        self::assertStringContainsString('blueVoucherPagination.render', $adapter);
    }

    public function test_global_approvals_keep_privileged_actor_gate_and_new_directory_approve_grant(): void
    {
        $root = dirname(__DIR__,3);
        $controller = file_get_contents($root.'/app/Http/Controllers/Finance/VoucherController.php');
        $dashboard = file_get_contents($root.'/resources/views/admin/dashboard.blade.php');
        self::assertStringContainsString("finance directory approve", $controller);
        self::assertStringContainsString("can('direct-update')", $controller);
        self::assertStringContainsString("canAccessFinanceApprovalsForUser", $dashboard);
        self::assertStringNotContainsString("@can('read voucher')", $dashboard);
    }

    public function test_cheque_and_online_linked_delete_controls_keep_method_specific_rights(): void
    {
        $root = dirname(__DIR__, 3);
        foreach (['cheque', 'online'] as $method) {
            $blade = file_get_contents($root.'/resources/views/admin/finance/'.$method.'/intake.blade.php');
            self::assertStringContainsString("can('finance ".$method." delete')", $blade);
            self::assertStringNotContainsString("can('delete voucher')", $blade);
            self::assertStringContainsString('VoucherApproverAccess::isSuperAdmin(', $blade);
        }
    }
}
