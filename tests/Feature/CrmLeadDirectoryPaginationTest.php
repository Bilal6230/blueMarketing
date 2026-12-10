<?php

namespace Tests\Feature;

use App\Http\Controllers\LeadController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Mockery;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class CrmLeadDirectoryPaginationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Fail closed: never create fixtures in a persistent database.
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('project');
            $table->boolean('is_active');
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedBigInteger('project_id');
            $table->softDeletes();
        });
        Schema::create('leads', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->string('first_name');
            $table->string('last_name');
            $table->string('phone_number');
            $table->string('business')->nullable();
            $table->integer('follow_status')->nullable();
            $table->boolean('is_active');
            $table->timestamp('follow_up')->nullable();
            $table->timestamps();
        });
        Schema::create('lead_user', function (Blueprint $table) {
            $table->unsignedBigInteger('lead_id');
            $table->unsignedBigInteger('user_id');
            $table->softDeletes();
        });

        DB::table('projects')->insert([
            ['id' => 1, 'project' => 'Default', 'is_active' => 1],
            ['id' => 2, 'project' => 'Other', 'is_active' => 1],
            ['id' => 3, 'project' => 'Inactive', 'is_active' => 0],
        ]);
        DB::table('users')->insert([
            ['id' => 10, 'name' => 'Administrator', 'project_id' => 1],
            ['id' => 20, 'name' => 'Employee', 'project_id' => 1],
            ['id' => 30, 'name' => 'Another employee', 'project_id' => 1],
        ]);

        foreach (range(1, 35) as $id) {
            DB::table('leads')->insert([
                'id' => $id,
                'project_id' => $id === 34 ? 2 : ($id === 35 ? 3 : 1),
                'first_name' => $id === 30 ? 'Unique' : 'Lead',
                'last_name' => 'Record',
                'phone_number' => '0300' . str_pad((string) $id, 7, '0', STR_PAD_LEFT),
                'business' => $id === 30 ? 'Unique business' : 'Other business',
                'follow_status' => $id === 30 ? 2 : 6,
                'is_active' => $id !== 33,
                'follow_up' => '2026-10-01 12:00:00',
                'created_at' => '2026-09-01 12:00:00',
            ]);
        }
        DB::table('lead_user')->insert([
            ['lead_id' => 2, 'user_id' => 20, 'deleted_at' => null],
            ['lead_id' => 3, 'user_id' => 30, 'deleted_at' => null],
            ['lead_id' => 4, 'user_id' => 20, 'deleted_at' => '2026-10-01 12:00:00'],
            ['lead_id' => 34, 'user_id' => 20, 'deleted_at' => null],
        ]);

        // Assert the real controller query and pagination results independently of Blade layout.
        View::shouldReceive('make')->withArgs(fn ($name, $data, $merge = []) =>
            $name === 'admin.crm.lead_rows' && isset($data['data'])
        )->andReturnUsing(function ($name, $data) {
            $view = Mockery::mock(\Illuminate\Contracts\View\View::class);
            $view->shouldReceive('render')->andReturn(json_encode($data['data']->pluck('id')->all()));
            return $view;
        })->byDefault();
    }

    private function page(bool $superadmin, int $project, array $params = [], bool $canRead = true): array
    {
        $actor = Mockery::mock(User::class)->makePartial();
        $actor->forceFill(['id' => $superadmin ? 10 : 20, 'project_id' => 1]);
        $actor->shouldReceive('hasRole')->with('superadmin')->andReturn($superadmin);
        $actor->shouldReceive('can')->with('read lead')->andReturn($canRead);
        $this->actingAs($actor);
        $request = Request::create('/admin/crm/lead', 'GET', array_merge([
            'filter' => 'all', 'lead_rows' => 1,
        ], $params), ['selected_action' => (string) $project]);
        $request->setUserResolver(fn () => $actor);
        $this->app->instance('request', $request);
        $response = (new LeadController())->index($request)->getData(true);
        if (isset($response['html'])) $response['ids'] = json_decode($response['html'], true);
        return $response;
    }

    public function test_superadmin_gets_only_requested_page_and_total_including_unassigned(): void
    {
        $first = $this->page(true, 1);
        $this->assertSame(32, $first['total']);
        $this->assertSame(range(1, 25), $first['ids']);
        $second = $this->page(true, 1, ['lead_page' => 2]);
        $this->assertSame(range(26, 32), $second['ids']);
        $this->assertSame(2, $second['page']);
    }

    public function test_employee_sees_only_active_assignments_in_own_project(): void
    {
        $result = $this->page(false, 1);
        $this->assertSame([2], $result['ids']);
        $this->assertSame(1, $result['total']);
        $export = $this->page(false, 1, ['lead_export' => 1, 'lead_length' => 500]);
        $this->assertSame([2], $export['ids']);
    }

    public function test_employee_cannot_read_another_project_even_with_an_assignment(): void
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('');
        $this->page(false, 2, ['lead_export' => 1, 'lead_length' => 500]);
    }

    public function test_superadmin_cannot_read_inactive_project(): void
    {
        $this->expectException(HttpException::class);
        $this->page(true, 3);
    }

    public function test_missing_read_permission_is_rejected(): void
    {
        $this->expectException(HttpException::class);
        $this->page(false, 1, [], false);
    }

    public function test_filters_cover_records_beyond_current_page_and_apply_to_exports(): void
    {
        $params = ['lead_filters' => json_encode([1 => ['exclude' => false, 'values' => ['Unique Record']], 3 => ['Interested']])];
        $result = $this->page(true, 1, $params);
        $this->assertSame([30], $result['ids']);
        $this->assertSame(1, $result['total']);
        $export = $this->page(true, 1, $params + ['lead_export' => 1, 'lead_length' => 500]);
        $this->assertSame([30], $export['ids']);
        $empty = $this->page(true, 1, ['lead_filters' => json_encode([3 => []])]);
        $this->assertSame(0, $empty['total']);
        $this->assertSame([], $empty['ids']);
    }

    public function test_sorting_and_length_limits_apply_before_rows_are_rendered(): void
    {
        $result = $this->page(true, 1, ['lead_length' => 10, 'lead_dir' => 'desc']);
        $this->assertSame(range(32, 23), $result['ids']);
        $normal = $this->page(true, 1, ['lead_length' => 500]);
        $this->assertSame(100, $normal['length']);
        $export = $this->page(true, 1, ['lead_export' => 1, 'lead_length' => 500]);
        $this->assertSame(500, $export['length']);
        $this->assertSame(range(1, 32), $export['ids']);
    }
    public function test_checkbox_exclusion_applies_to_all_pages(): void
    {
        $result = $this->page(true, 1, [
            'lead_filters' => json_encode([1 => ['exclude' => true, 'values' => ['Lead Record']]]),
        ]);
        $this->assertSame([30], $result['ids']);
    }

    public function test_unassigned_checkbox_excludes_assigned_leads(): void
    {
        $result = $this->page(true, 1, [
            'lead_filters' => json_encode([5 => ['exclude' => false, 'values' => ['Unassigned']]]),
        ]);
        $this->assertSame(30, $result['total']);
        $this->assertNotContains(2, $result['ids']);
        $this->assertNotContains(3, $result['ids']);
    }
    public function test_name_choices_search_beyond_first_page_and_respect_assignment_scope(): void
    {
        $admin = $this->page(true, 1, ['lead_choices' => 1, 'lead_choice_search' => 'Unique']);
        $this->assertSame(['Unique Record'], $admin['values']);
        $employee = $this->page(false, 1, ['lead_choices' => 1, 'lead_choice_search' => 'Unique']);
        $this->assertSame([], $employee['values']);
    }
}
