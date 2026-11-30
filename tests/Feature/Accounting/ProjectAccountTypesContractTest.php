<?php

namespace Tests\Feature\Accounting;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ProjectAccountTypesContractTest extends TestCase
{
    public function test_account_type_crud_routes_require_accounting_permissions(): void
    {
        $routes = [
            'accounting.types.index' => 'permission:read accounting',
            'accounting.types.store' => 'permission:create accounting',
            'accounting.types.update' => 'permission:update accounting',
            'accounting.types.destroy' => 'permission:delete accounting',
        ];

        foreach ($routes as $name => $permission) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, "Missing {$name}");
            $this->assertContains($permission, $route->gatherMiddleware());
        }
    }

    public function test_invalid_legacy_type_identifiers_are_presented_as_pending(): void
    {
        $this->assertSame('Pending', getAccountTypeName(null));
        $this->assertSame('Pending', getAccountTypeName(''));
        $this->assertSame('Pending', getAccountTypeName(0));
    }

    public function test_active_account_type_code_does_not_seed_or_display_legacy_placeholder(): void
    {
        $seeder = file_get_contents(database_path('seeders/AccountTypeSeeder.php'));
        $helper = file_get_contents(app_path('Helpers/AppHelper.php'));
        $controller = file_get_contents(app_path('Http/Controllers/AccountingController.php'));
        $view = file_get_contents(resource_path('views/admin/finance/accounting/head_accounts.blade.php'));
        $this->assertNotFalse($seeder);
        $this->assertStringNotContainsString('Please Update', $seeder);
        $this->assertStringNotContainsString('Please Update', $helper);
        $this->assertStringNotContainsString('Please Update', $controller);
        $this->assertStringContainsString('Pending', $view);
        $this->assertSame(1, substr_count($view, 'id="bm-manage-account-types"'));
        $this->assertLessThan(strpos($view, 'bm-account-card'), strpos($view, 'id="bm-manage-account-types"'));
    }

    public function test_global_default_types_are_editable_but_cannot_be_deleted(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/AccountTypeController.php'));
        $view = file_get_contents(resource_path('views/admin/finance/accounting/head_accounts.blade.php'));

        $this->assertStringContainsString('$type->project_id === null ||', $controller);
        $this->assertStringContainsString('Global types cannot be deleted.', $controller);
        $this->assertStringContainsString("if(t.global){", $view);
        $this->assertStringContainsString('bm-edit-type', $view);
        $this->assertStringContainsString("t.global?'Edit Global Type · All Projects':'Edit Project Type'", $view);
        $this->assertStringContainsString("title:'Global type cannot be deleted'", $view);
    }

    public function test_project_type_migration_preserves_global_defaults_and_cleans_legacy_placeholder(): void
    {
        $migration = file_get_contents(database_path('migrations/2026_11_30_140000_project_account_types_and_pending_assignments.php'));
        $this->assertIsString($migration);
        $this->assertStringContainsString("'project_id')->nullable()", $migration);
        $this->assertStringContainsString("'Please Update'", $migration);
        $this->assertStringContainsString("'acct_type' => null", $migration);
        $this->assertStringContainsString('project_head_account_types', $migration);
    }
}
