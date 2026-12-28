<?php

namespace Tests\Feature;

use App\Http\Controllers\EmployeeDefinitionController;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class DuplicateEmployeeDefinitionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->string('name'); });
        Schema::create('projects', fn (Blueprint $t) => $t->id());
        DB::table('projects')->insert([['id'=>8], ['id'=>9]]);
        Schema::create('employee_definitions', function (Blueprint $t) {
            $t->id(); $t->foreignId('project_id'); $t->string('kind'); $t->string('code'); $t->string('name');
            $t->boolean('is_active'); $t->integer('created_by'); $t->integer('updated_by')->nullable(); $t->timestamps();
        });
        Schema::create('employee_definition_audits', function (Blueprint $t) {
            $t->id();$t->foreignId('project_id');$t->foreignId('employee_definition_id');$t->string('action');
            $t->text('new_values');$t->text('old_values')->nullable();$t->string('reason')->nullable();
            $t->integer('actor_id');$t->timestamp('created_at');
        });
        Schema::create('employee_employment_revisions', function (Blueprint $t) {
            $t->id(); foreach (['salary_proration_method','half_day_deduction','short_leave_method','short_leave_deduction'] as $column) $t->string($column);
        });
        foreach (['employee_profiles','employee_profile_audits'] as $table) Schema::create($table, fn (Blueprint $t) => $t->id());
    }

    private function request(int $project, array $input): Request
    {
        $request = Request::create('/employee-definitions', 'POST', $input, ['selected_action'=>(string) $project], [], ['HTTP_ACCEPT'=>'application/json']);
        $actor = \Mockery::mock(User::class)->makePartial();
        $actor->forceFill(['id'=>7,'project_id'=>$project]);
        $actor->shouldReceive('hasRole')->with('superadmin')->andReturn(false);
        $request->setUserResolver(fn () => $actor);
        auth()->setUser($actor); $this->app->instance('request', $request);
        return $request;
    }

    public function test_definition_names_are_unique_per_project_and_kind_on_create_and_rename(): void
    {
        $controller = app(EmployeeDefinitionController::class);
        $controller->storeDefinition($this->request(9, ['kind'=>'department','name'=>'Sales']));
        $controller->storeDefinition($this->request(8, ['kind'=>'department','name'=>'sales']));
        $controller->storeDefinition($this->request(9, ['kind'=>'designation','name'=>'sales']));
        $controller->storeDefinition($this->request(9, ['kind'=>'department','name'=>'Finance']));
        try {
            $controller->storeDefinition($this->request(9, ['kind'=>'department','name'=>'sales']));
            self::fail('case-insensitive duplicate department accepted');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('name', $e->errors());
        }
        try {
            $controller->storeDefinition($this->request(9, ['kind'=>'department','name'=>' sales ']));
            self::fail('duplicate department accepted');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('name', $e->errors());
        }
        try {
            $controller->updateDefinition($this->request(9, ['name'=>'SALES','is_active'=>1,'reason'=>'Rename']), 4);
            self::fail('duplicate department rename accepted');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('name', $e->errors());
        }
        self::assertDatabaseHas('employee_definitions',['id'=>4,'name'=>'Finance']);
        self::assertDatabaseCount('employee_definitions',4);
        self::assertDatabaseCount('employee_definition_audits',4);
    }

    public function test_legacy_duplicate_department_codes_are_flagged_without_rewriting_history(): void
    {
        DB::table('employee_definitions')->insert([
            ['id'=>1,'project_id'=>9,'kind'=>'department','code'=>'DEP-0001','name'=>'Sales','is_active'=>1,'created_by'=>7],
            ['id'=>4,'project_id'=>9,'kind'=>'department','code'=>'DEP-0004','name'=>'sales','is_active'=>1,'created_by'=>7],
            ['id'=>8,'project_id'=>8,'kind'=>'department','code'=>'DEP-0008','name'=>'SALES','is_active'=>1,'created_by'=>7],
            ['id'=>9,'project_id'=>9,'kind'=>'designation','code'=>'DES-0001','name'=>'Sales','is_active'=>1,'created_by'=>7],
        ]);
        $this->request(9, []);
        $view=app(EmployeeDefinitionController::class)->index();
        $this->assertSame([1=>['DEP-0004'],4=>['DEP-0001']],$view->getData()['duplicateDefinitions']);
        $this->assertDatabaseCount('employee_definitions',4);
        $this->assertDatabaseCount('employee_definition_audits',0);
        app(EmployeeDefinitionController::class)->updateDefinition($this->request(9,[
            'name'=>'Sales (Archived Team)','is_active'=>0,'reason'=>'Reviewed distinct historical team',
        ]),4);
        $this->assertDatabaseHas('employee_definitions',['id'=>4,'code'=>'DEP-0004','name'=>'Sales (Archived Team)','is_active'=>0]);
        $this->assertDatabaseCount('employee_definition_audits',1);
        $this->assertEmpty(app(EmployeeDefinitionController::class)->index()->getData()['duplicateDefinitions']);
        $this->assertDatabaseCount('employee_definitions',4);
    }
}
