<?php

namespace Tests\Feature;

use App\Http\Controllers\ReportController;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Validation\ValidationException;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AllLeadsReportRenderingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->string('name')->nullable();
            $table->string('type')->nullable();
            $table->string('ext')->nullable();
            $table->string('category')->nullable();
            $table->timestamps();
        });
        DB::table('settings')->insert([
            ['key' => 'app_name', 'value' => 'Blue Marketing', 'name' => 'Application Name'],
            ['key' => 'app_favicon', 'value' => 'favicon.png', 'name' => 'Favicon'],
            ['key' => 'app_logo', 'value' => 'logo.png', 'name' => 'Logo'],
            ['key' => 'app_short_name', 'value' => 'BM', 'name' => 'Short Name'],
            ['key' => 'app_loading_gif', 'value' => 'loading.gif', 'name' => 'Loading'],
        ]);
        Schema::create('zones', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('areas', function (Blueprint $table) {
            $table->id();
            $table->boolean('is_active')->default(true);
        });
        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('project');
        });
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('guard_name');
            $table->timestamps();
        });
        Schema::create('model_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
        Schema::create('model_has_roles', function (Blueprint $table) {
            $table->unsignedBigInteger('role_id');
            $table->string('model_type');
            $table->unsignedBigInteger('model_id');
        });
        Schema::create('role_has_permissions', function (Blueprint $table) {
            $table->unsignedBigInteger('permission_id');
            $table->unsignedBigInteger('role_id');
        });
    }

    public function test_lead_without_project_or_follow_status_renders_safe_fallbacks(): void
    {
        $user = new User();
        $user->id = 1;
        $user->name = 'Report User';
        $this->actingAs($user);
        Gate::before(static fn () => false);

        $lead = new Lead();
        $lead->id = 10;
        $lead->is_active = 1;
        $lead->first_name = 'Projectless';
        $lead->last_name = 'Lead';
        $lead->project_id = null;
        $lead->project_name = null;
        $lead->follow_status = null;
        $lead->setRelation('users', collect());

        $validLead = new Lead();
        $validLead->id = 11;
        $validLead->is_active = 1;
        $validLead->first_name = 'Normal';
        $validLead->last_name = 'Lead';
        $validLead->project_id = 2;
        $validLead->project_name = 'Alpha Town';
        $validLead->follow_status = 2;
        $validLead->setRelation('users', collect());

        $response = new TestResponse(response()->view('admin.reports.admin_lead', [
            'title' => 'Lead SetUp',
            'data' => collect([$lead, $validLead]),
            'role' => collect(),
            'users' => collect(),
            'power' => 'user',
            'filter' => ['type' => null, 'user' => $user->id],
            'projects' => collect(),
            'errors' => new ViewErrorBag(),
        ]));

        $response->assertOk();
        $response->assertSee('No Project');
        $response->assertSee('Unknown');
        $response->assertSee('btn-secondary', false);
        $response->assertSee('badge-secondary', false);
        $response->assertSee('Alpha Town');
        $response->assertSee('Interested');
        $response->assertSee('btn-success', false);
        $response->assertSee('badge-parpal', false);
    }

    public function test_filter_javascript_reads_current_values_and_uses_route_url(): void
    {
        $blade = file_get_contents(resource_path('views/admin/reports/admin_lead.blade.php'));

        $this->assertStringContainsString('new URLSearchParams()', $blade);
        $this->assertStringContainsString("next.set('filter',\$mode.val())", $blade);
        $this->assertStringContainsString("next.set('user',\$user.val())", $blade);
        $this->assertStringContainsString('location.href=reportUrl', $blade);
        $this->assertStringContainsString('$mode.val(selectedMode)', $blade);
        $this->assertStringContainsString("route('report.lead.index')", $blade);
        $this->assertStringNotContainsString('window.location.origin+"/admin/report/leads?"', $blade);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('selectedFilterProvider')]
    public function test_server_rendered_page_preserves_selected_filter(?string $filter, string $selectedValue): void
    {
        $user = new User();
        $user->id = 9;
        $user->name = 'Selected User';
        $this->actingAs($user);
        Gate::before(static fn () => true);

        $response = new TestResponse(response()->view('admin.reports.admin_lead', [
            'title' => 'Lead SetUp',
            'data' => collect(),
            'role' => collect(),
            'users' => collect([$user]),
            'power' => 'user',
            'filter' => ['type' => $filter, 'user' => 9],
            'projects' => collect(),
            'errors' => new ViewErrorBag(),
        ]));

        $response->assertOk();
        $html = $response->getContent();

        // The scope popover builds its selects at runtime; verify the actual
        // server-provided state and summary rather than retired static options.
        $this->assertStringContainsString('const selectedMode='.json_encode($selectedValue).';', $html);
        $this->assertStringContainsString('$mode.val(selectedMode);', $html);
        $this->assertStringContainsString('$user.val("9");', $html);
        $this->assertStringContainsString('{"id":"9","label":"Selected User (#9)"}', $html);
        $labels=['all'=>'All leads','schedule'=>'Schedule now','today'=>'Added today'];
        $response->assertSee($labels[$selectedValue].' · Selected User');

    }

    public static function selectedFilterProvider(): array
    {
        return [
            'no filter' => [null, 'all'],
            'all leads' => ['all', 'all'],
            'scheduled leads' => ['schedule', 'schedule'],
            'today leads' => ['today', 'today'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('malformedFilterProvider')]
    public function test_array_filter_inputs_are_rejected(string $field, array $value): void
    {
        $request = Request::create('/admin/report/leads', 'GET', [$field => $value]);

        try {
            app(ReportController::class)->index($request);
            $this->fail('Expected malformed report filter input to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey($field, $exception->errors());
        }
    }

    public static function malformedFilterProvider(): array
    {
        return [
            'filter array' => ['filter', ['all']],
            'user array' => ['user', ['1']],
        ];
    }
}
