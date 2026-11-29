<?php

namespace Tests\Unit\Finance;

use PHPUnit\Framework\TestCase;

final class RolePermissionArchiveConsistencyContractTest extends TestCase
{
    public function test_role_editor_and_audit_both_ignore_archived_assignments(): void
    {
        $root = dirname(__DIR__,3);
        $controller = file_get_contents($root.'/app/Http/Controllers/RoleController.php');
        $audit = file_get_contents($root.'/app/Console/Commands/AuditRolePermissionCoverage.php');

        self::assertStringContainsString("private function activePermissionNames(Role \$role)", $controller);
        self::assertStringContainsString("Schema::hasColumn('role_has_permissions', 'deleted_at')", $controller);
        self::assertStringContainsString("->whereNull('rp.deleted_at')", $controller);
        self::assertStringContainsString("'permissions' => \$this->activePermissionNames(\$role)", $controller);
        self::assertStringContainsString("'permissions' => \$grants", $controller);
        self::assertStringContainsString("->whereIn('name',\$this->activePermissionNames(\$role))", $controller);

        self::assertStringContainsString("Schema::hasColumn('role_has_permissions','deleted_at')", $audit);
        self::assertStringContainsString("->whereNull('rp.deleted_at')", $audit);
        self::assertStringContainsString("\$activeQuery->pluck('p.name')", $audit);
    }

    public function test_successful_save_requires_actual_persisted_grants_to_match_selection(): void
    {
        $root = dirname(__DIR__,3);
        $controller = file_get_contents($root.'/app/Http/Controllers/RoleController.php');
        $view = file_get_contents($root.'/resources/views/admin/role.blade.php');

        self::assertStringContainsString("private function assertSavedPermissions(Role \$role, array \$expected)", $controller);
        self::assertSame(2, substr_count($controller, "\$this->assertSavedPermissions(\$role, \$data['permissions'])"));
        self::assertStringContainsString("sort(\$expected)", $controller);
        self::assertStringContainsString("sort(\$actual)", $controller);
        self::assertStringContainsString('throw \\Illuminate\\Validation\\ValidationException::withMessages(', $controller);
        self::assertStringContainsString('DB::transaction(function () use ($role,$data)', $controller);
        self::assertStringContainsString('openEditor(updated)', $view);
    }

    public function test_archive_relation_does_not_hard_delete_grants(): void
    {
        $root = dirname(__DIR__,3);
        $archive = file_get_contents($root.'/app/Relations/ArchivesPivotRows.php');
        self::assertStringContainsString("->update(['deleted_at' => now()])", $archive);
        self::assertStringContainsString("'deleted_at' => null", $archive);
    }
}
