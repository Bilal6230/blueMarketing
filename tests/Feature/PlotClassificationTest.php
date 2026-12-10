<?php

namespace Tests\Feature;

use App\Http\Controllers\PlotClassificationController;
use App\Http\Controllers\PlotController;
use App\Models\Plot;
use App\Models\User;
use App\Support\PlotClassification;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class PlotClassificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing', app()->environment());
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        config()->set('database.connections.sqlite.foreign_key_constraints', true);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        Schema::create('projects', fn (Blueprint $t) => $t->id());
        Schema::create('zones', function (Blueprint $t) {
            $t->id(); $t->string('zone_name'); $t->boolean('is_active');
            $t->timestamps(); $t->softDeletes();
        });
        Schema::create('plots', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('project_id'); $t->string('name');
            $t->string('type')->default('1'); $t->string('size')->default('5');
            $t->string('unit')->default('1'); $t->decimal('amount', 14, 2)->default(0);
            $t->text('description')->nullable(); $t->boolean('is_corner')->default(false);
            $t->unsignedBigInteger('road_id')->default(1); $t->unsignedBigInteger('facing_id')->default(1);
            $t->boolean('is_active')->default(true); $t->boolean('sold')->default(false);
            $t->unsignedBigInteger('create_by')->default(1); $t->timestamps(); $t->softDeletes();
        });
        foreach (['roads', 'facings'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id(); $t->boolean('is_active')->default(true);
            });
            DB::table($table)->insert(['id' => 1]);
        }
        DB::table('projects')->insert([['id' => 5], ['id' => 6]]);
        DB::table('zones')->insert([
            ['id' => 11, 'zone_name' => 'Sector A', 'is_active' => 1, 'deleted_at' => null],
            ['id' => 12, 'zone_name' => 'Sector B', 'is_active' => 0, 'deleted_at' => null],
            ['id' => 13, 'zone_name' => 'Archived sector', 'is_active' => 1, 'deleted_at' => now()],
        ]);
        DB::table('plots')->insert(['id' => 100, 'project_id' => 5, 'name' => 'Existing plot', 'amount' => 12500]);
        $this->migration()->up();
        DB::statement('PRAGMA foreign_keys = ON');
        $this->assertEquals(1, DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
    }

    private function migration()
    {
        return require database_path('migrations/2026_12_10_120000_add_plot_classifications.php');
    }

    private function actor(int $project = 5, string $role = 'admin'): User
    {
        $user = new User();
        $user->id = 99;
        $user->project_id = $project;
        $user->setRelation('roles', collect([new Role(['name' => $role, 'guard_name' => 'web'])]));
        return $user;
    }

    private function selectedRequest(string $method, array $input = [], int $project = 5, ?User $actor = null): Request
    {
        $actor ??= $this->actor($project);
        $this->actingAs($actor);
        $request = Request::create('/admin/plot', $method, $input, ['selected_action' => (string) $project],
            [], ['HTTP_ACCEPT' => 'application/json']);
        $request->setUserResolver(fn () => $actor);
        $this->app->instance('request', $request);
        return $request;
    }

    private function flags(bool $sector, bool $block, int $project = 5): void
    {
        $response = (new PlotClassificationController())->saveSettings($this->selectedRequest('POST', [
            'plot_sector_enabled' => (int) $sector, 'plot_block_enabled' => (int) $block,
        ], $project));
        $this->assertSame(200, $response->getStatusCode());
    }

    private function createBlock(string $name = 'Block A', int $project = 5, bool $active = true): int
    {
        $response = (new PlotClassificationController())->store($this->selectedRequest('POST', [
            'name' => $name, 'is_active' => (int) $active,
            // Client project IDs must never control the write.
            'project_id' => 999,
        ], $project));
        $this->assertSame(201, $response->getStatusCode());
        return (int) $response->getData(true)['block']['id'];
    }

    private function plotInput(array $extra = []): array
    {
        return array_replace([
            'project_id' => 5, 'name' => 'TEST-CLASS-1', 'type' => '1', 'size' => '5',
            'unit' => '1', 'amount' => '1200.00', 'is_corner' => 0,
            'road_id' => 1, 'facing_id' => 1, 'is_active' => 1,
        ], $extra);
    }

    private function createPlot(array $extra = []): int
    {
        $result = (new PlotController())->store($this->selectedRequest('POST', $this->plotInput($extra)));
        $this->assertSame(201, $result->getStatusCode());
        return (int) $result->getData(true)['plot_id'];
    }

    private function updatePlot(int $id, array $extra = []): void
    {
        $result = (new PlotController())->update($this->selectedRequest('PUT', $this->plotInput(
            array_replace(['id' => $id], $extra))), new Plot());
        $this->assertSame(200, $result->getStatusCode());
    }

    private function assertFieldRejected(string $field, callable $action): void
    {
        try {
            $action();
            $this->fail('Expected validation failure for '.$field);
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    private function assertHttpRejected(int $status, callable $action): void
    {
        try {
            $action();
            $this->fail('Expected HTTP '.$status);
        } catch (HttpExceptionInterface $exception) {
            $this->assertSame($status, $exception->getStatusCode());
        }
    }

    private function assertConstraintRejected(callable $action): void
    {
        try {
            $action();
            $this->fail('Expected foreign-key constraint failure.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('FOREIGN KEY', strtoupper($exception->getMessage()));
        }
    }

    public function test_migration_defaults_off_and_preserves_existing_plots_and_amounts(): void
    {
        $this->assertSame(['sector' => false, 'block' => false], PlotClassification::flags(5));
        $this->assertDatabaseHas('plots', [
            'id' => 100, 'name' => 'Existing plot', 'amount' => 12500, 'sector_id' => null, 'block_id' => null,
        ]);
        $id = $this->createPlot();
        $this->assertDatabaseHas('plots', ['id' => $id, 'sector_id' => null, 'block_id' => null]);
    }

    public function test_independent_project_settings_and_optional_add_edit_assignments(): void
    {
        $this->flags(true, false);
        $this->assertSame(['sector' => true, 'block' => false], PlotClassification::flags(5));
        $this->assertSame(['sector' => false, 'block' => false], PlotClassification::flags(6));
        $this->assertHttpRejected(403, fn () => (new PlotClassificationController())->index($this->selectedRequest('GET')));
        $id = $this->createPlot(['sector_id' => 11]);
        $this->assertDatabaseHas('plots', ['id' => $id, 'sector_id' => 11, 'block_id' => null]);
        $this->flags(true, true);
        $block = $this->createBlock();
        $this->updatePlot($id, ['sector_id' => 11, 'block_id' => $block]);
        $plot = Plot::findOrFail($id);
        $this->assertSame('Sector A', $plot->sector->zone_name);
        $this->assertSame('Block A', $plot->block->name);
        $this->updatePlot($id, ['sector_id' => '', 'block_id' => null]);
        $this->assertDatabaseHas('plots', ['id' => $id, 'sector_id' => null, 'block_id' => null]);
        $another = $this->createPlot(['name' => 'TEST-CLASS-2']);
        $this->assertDatabaseHas('plots', ['id' => $another, 'sector_id' => null, 'block_id' => null]);
    }

    public function test_disabled_or_omitted_fields_cannot_erase_or_change_existing_assignments(): void
    {
        $this->flags(true, true);
        $block = $this->createBlock();
        $id = $this->createPlot(['sector_id' => 11, 'block_id' => $block]);
        $this->flags(false, true);
        $this->assertSame(['sector' => false, 'block' => true], PlotClassification::flags(5));
        $this->updatePlot($id, ['description' => 'Updated without sector']);
        $this->flags(false, false);
        $this->updatePlot($id, ['sector_id' => null, 'block_id' => '', 'description' => 'Hidden fields']);
        $this->assertDatabaseHas('plots', ['id' => $id, 'sector_id' => 11, 'block_id' => $block]);
        $this->assertFieldRejected('block_id', fn () => $this->updatePlot($id, ['block_id' => $block]));
        $this->assertFieldRejected('sector_id', fn () => $this->createPlot(['name' => 'Blocked', 'sector_id' => 11]));
        $this->flags(true, true);
        $this->assertDatabaseHas('plots', ['id' => $id, 'sector_id' => 11, 'block_id' => $block]);
        $this->assertDatabaseMissing('plots', ['name' => 'Blocked']);
    }

    public function test_invalid_inactive_archived_and_foreign_options_are_rejected(): void
    {
        $this->flags(true, true);
        $this->flags(true, true, 6);
        $foreign = $this->createBlock('Foreign block', 6);
        $inactive = $this->createBlock('Inactive block', 5, false);
        $this->assertSame([11, 12], PlotClassification::sectors(5)->pluck('id')->sort()->values()->map(fn ($id) => (int) $id)->all());
        foreach ([12, 13, 9999, 'invalid'] as $sector) {
            $this->assertFieldRejected('sector_id', fn () => $this->createPlot(['sector_id' => $sector]));
        }
        foreach ([$foreign, $inactive, 9999] as $block) {
            $this->assertFieldRejected('block_id', fn () => $this->createPlot(['block_id' => $block]));
        }
        $this->assertDatabaseCount('plots', 1);
    }

    public function test_inactive_existing_master_assignments_can_be_retained_but_not_newly_assigned(): void
    {
        $this->flags(true, true);
        $block = $this->createBlock();
        $id = $this->createPlot(['sector_id' => 11, 'block_id' => $block]);
        DB::table('zones')->where('id', 11)->update(['is_active' => 0]);
        (new PlotClassificationController())->update($this->selectedRequest('PUT', [
            'name' => 'Block A renamed', 'is_active' => 0,
        ]), $block);
        $this->updatePlot($id, ['sector_id' => 11, 'block_id' => $block]);
        $this->assertDatabaseHas('plots', ['id' => $id, 'sector_id' => 11, 'block_id' => $block]);
        $this->assertFieldRejected('sector_id', fn () => $this->createPlot(['name' => 'Other', 'sector_id' => 11]));
        $this->assertFieldRejected('block_id', fn () => $this->createPlot(['name' => 'Other', 'block_id' => $block]));
        $this->updatePlot($id, ['sector_id' => '', 'block_id' => '']);
        $this->assertDatabaseHas('plots', ['id' => $id, 'sector_id' => null, 'block_id' => null]);
    }

    public function test_block_crud_is_project_scoped_unique_and_protects_archived_assignments(): void
    {
        $this->flags(true, true);
        $this->flags(true, true, 6);
        $block = $this->createBlock();
        $foreign = $this->createBlock('Block A', 6);
        $controller = new PlotClassificationController();
        $this->assertDatabaseHas('blocks', ['id' => $block, 'project_id' => 5, 'create_by' => 99]);
        $this->assertFieldRejected('name', fn () => $this->createBlock('  block a  '));
        $rows = $controller->index($this->selectedRequest('GET'))->getData(true)['blocks'];
        $this->assertSame([$block], array_map('intval', array_column($rows, 'id')));
        foreach (['update', 'destroy'] as $method) {
            try {
                $controller->{$method}($this->selectedRequest('PUT', ['name' => 'Foreign edit', 'is_active' => 1]), $foreign);
                $this->fail('Foreign project block was mutable.');
            } catch (ModelNotFoundException $exception) {
                $this->assertNotNull($exception);
            }
        }
        $id = $this->createPlot(['block_id' => $block]);
        DB::table('plots')->where('id', $id)->update(['deleted_at' => now()]);
        $this->assertHttpRejected(409, fn () => $controller->destroy($this->selectedRequest('DELETE'), $block));
        $unused = $this->createBlock('Unused');
        $this->assertSame(200, $controller->destroy($this->selectedRequest('DELETE'), $unused)->getStatusCode());
        $this->assertDatabaseMissing('blocks', ['id' => $unused]);
        $this->assertDatabaseHas('blocks', ['id' => $foreign, 'project_id' => 6, 'name' => 'Block A']);
    }

    public function test_database_foreign_keys_reject_cross_project_blocks_and_master_deletion(): void
    {
        $this->flags(true, true);
        $this->flags(true, true, 6);
        $block = $this->createBlock();
        $foreign = $this->createBlock('Other block', 6);
        $id = $this->createPlot(['sector_id' => 11, 'block_id' => $block]);
        $this->assertConstraintRejected(fn () => DB::table('plots')->where('id', $id)->update(['block_id' => $foreign]));
        $this->assertConstraintRejected(fn () => DB::table('plots')->where('id', $id)->update(['sector_id' => 9999]));
        $this->assertConstraintRejected(fn () => DB::table('blocks')->where('id', $block)->delete());
        $this->assertConstraintRejected(fn () => DB::table('zones')->where('id', 11)->delete());
        $this->assertDatabaseHas('plots', ['id' => $id, 'sector_id' => 11, 'block_id' => $block]);
    }

    public function test_selected_project_and_settings_role_are_enforced(): void
    {
        $this->flags(true, true);
        $controller = new PlotClassificationController();
        $this->assertHttpRejected(403, fn () => $controller->index($this->selectedRequest('GET', [], 6, $this->actor(5))));
        $this->assertHttpRejected(403, fn () => $controller->saveSettings($this->selectedRequest('POST', [
            'plot_sector_enabled' => 1, 'plot_block_enabled' => 1,
        ], 5, $this->actor(5, 'employee'))));
        $this->assertHttpRejected(403, fn () => (new PlotController())->show($this->selectedRequest('POST', ['id' => 100], 5, $this->actor(6))));
        $this->assertSame(['sector' => false, 'block' => false], PlotClassification::flags(6));
        $this->flags(false, false);
        $this->assertHttpRejected(403, fn () => $controller->store($this->selectedRequest('POST', ['name' => 'Disabled', 'is_active' => 1])));
        $this->assertDatabaseCount('blocks', 0);
    }

    public function test_new_routes_keep_permissions_and_blade_templates_compile(): void
    {
        foreach ([
            'setting.plot-classification.save' => 'permission:update setting',
            'project.plot.blocks.index' => 'permission:read plot',
            'project.plot.blocks.store' => 'permission:create plot',
            'project.plot.blocks.update' => 'permission:update plot',
            'project.plot.blocks.destroy' => 'permission:delete plot',
        ] as $name => $permission) {
            $route = Route::getRoutes()->getByName($name);
            $this->assertNotNull($route, $name);
            $this->assertContains('auth', $route->gatherMiddleware());
            $this->assertContains($permission, $route->gatherMiddleware());
        }
        foreach (['admin/plots/index', 'admin/plots/classification-fields', 'admin/plots/block-manager', 'admin/setting'] as $view) {
            $source = file_get_contents(resource_path('views/'.$view.'.blade.php'));
            $this->assertNotFalse($source);
            $this->assertNotEmpty(token_get_all(Blade::compileString($source), TOKEN_PARSE), $view);
        }
    }

    public function test_migration_down_removes_only_new_schema_in_isolated_database(): void
    {
        $this->migration()->down();
        $this->assertFalse(Schema::hasColumn('plots', 'sector_id'));
        $this->assertFalse(Schema::hasColumn('plots', 'block_id'));
        $this->assertFalse(Schema::hasTable('blocks'));
        $this->assertFalse(Schema::hasColumn('projects', 'plot_sector_enabled'));
        $this->assertFalse(Schema::hasColumn('projects', 'plot_block_enabled'));
        $this->assertDatabaseHas('plots', ['id' => 100, 'name' => 'Existing plot', 'amount' => 12500]);
        $this->assertDatabaseHas('zones', ['id' => 11, 'zone_name' => 'Sector A']);
    }
}
