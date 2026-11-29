<?php

namespace Tests\Unit\Finance;

use PHPUnit\Framework\TestCase;

final class HiddenVoucherGrantCleanupContractTest extends TestCase
{
    public function test_cash_only_posting_and_draft_use_exact_ccr_cdr_create_rights(): void
    {
        $controller = file_get_contents(dirname(__DIR__,3).'/app/Http/Controllers/Finance/CashOnlyVoucherController.php');
        self::assertStringNotContainsString("->can('create voucher')", $controller);
        self::assertSame(2, substr_count($controller, "' create')"));
        self::assertStringContainsString("['CCR','CDR']", $controller);
    }

    public function test_attachment_route_and_reader_use_source_scoped_permissions(): void
    {
        $root = dirname(__DIR__,3);
        $routes = file_get_contents($root.'/routes/web.php');
        $controller = file_get_contents($root.'/app/Http/Controllers/Finance/CashOnlyVoucherController.php');
        self::assertStringContainsString("name('finance.voucher.cash-only.attachment')", $routes);
        self::assertStringNotContainsString("middleware('permission:read voucher|voucher approver')", $routes);
        self::assertStringContainsString("source.transaction_type", $controller);
        self::assertStringContainsString("'finance '.\$sourceModule.' view'", $controller);
        self::assertStringNotContainsString("->can('read voucher')", $controller);
    }

    public function test_sensitive_bank_linked_release_keeps_superadmin_gate_without_hidden_grant(): void
    {
        $root = dirname(__DIR__,3);
        foreach ([
            'app/Http/Controllers/Finance/BankManagementMutationController.php',
            'app/Http/Controllers/Finance/BankVoucherAllocationReleaseController.php',
        ] as $path) {
            $controller = file_get_contents($root.'/'.$path);
            self::assertStringContainsString('VoucherApproverAccess::isSuperAdmin(', $controller);
            self::assertStringNotContainsString("->can('delete voucher')", $controller);
        }
    }

    public function test_missing_attendance_permission_migration_does_not_grant_roles(): void
    {
        $migration = file_get_contents(dirname(__DIR__,3).
            '/database/migrations/2026_11_29_180000_register_missing_attendance_update_permission.php');
        self::assertStringContainsString("Permission::findOrCreate('update attendance', 'web')", $migration);
        self::assertStringNotContainsString('givePermissionTo(', $migration);
        self::assertStringNotContainsString('Schema::create(', $migration);
    }
}
