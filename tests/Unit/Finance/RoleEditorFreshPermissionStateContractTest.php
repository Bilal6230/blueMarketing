<?php

namespace Tests\Unit\Finance;

use PHPUnit\Framework\TestCase;

final class RoleEditorFreshPermissionStateContractTest extends TestCase
{
    public function test_edit_loads_live_database_permissions_not_page_snapshot(): void
    {
        $root = dirname(__DIR__, 3);
        $controller = file_get_contents($root.'/app/Http/Controllers/RoleController.php');
        $view = file_get_contents($root.'/resources/views/admin/role.blade.php');

        self::assertStringContainsString("DB::table('role_has_permissions as rp')", $controller);
        self::assertStringContainsString("->where('rp.role_id', \$role->id)", $controller);
        self::assertStringContainsString("->where('p.guard_name', \$role->guard_name)", $controller);
        self::assertStringContainsString("'permissions' => \$grants", $controller);
        self::assertStringContainsString("no-store, no-cache", $controller);
        self::assertStringContainsString("route('role.show')", $view);
        self::assertStringContainsString("cache:false", $view);
        self::assertStringContainsString('openEditor(updated)', $view);
        self::assertStringNotContainsString('if(r)openEditor(r);', $view);
    }

    public function test_role_editor_still_saves_only_explicitly_selected_permissions(): void
    {
        $root = dirname(__DIR__, 3);
        $controller = file_get_contents($root.'/app/Http/Controllers/RoleController.php');
        $view = file_get_contents($root.'/resources/views/admin/role.blade.php');

        self::assertStringContainsString("role->syncPermissions(\$data['permissions'])", $controller);
        self::assertStringContainsString("permissions:Array.from(selected)", $view);
        self::assertStringContainsString("selected=new Set(role?role.permissions.filter(", $view);
        self::assertStringContainsString("RolePermissionCatalog::isLegacyVoucher", $controller);
        self::assertStringContainsString('loadingRoleId=null', $view);
    }
}
