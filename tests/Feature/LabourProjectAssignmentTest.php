<?php

namespace Tests\Feature;

use App\Http\Controllers\LabourController;
use App\Models\Labour;
use App\Services\Dashboard\ModuleMetrics;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class LabourProjectAssignmentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('projects', fn (Blueprint $t) => $t->id());
        Schema::create('sites', function (Blueprint $t) {
            $t->id(); $t->foreignId('project_id'); $t->string('site_name'); $t->boolean('is_active')->default(true);
        });
        Schema::create('labours', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('father_name'); $t->string('cnic')->unique();
            $t->string('phone')->nullable(); $t->string('role')->nullable();
            $t->decimal('daily_wage', 10, 2); $t->integer('advance')->default(0);
            $t->date('join_date'); $t->string('status')->default('active'); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('labour_attendances', function (Blueprint $t) {
            $t->id(); $t->foreignId('project_id'); $t->foreignId('labour_id'); $t->foreignId('site_id')->nullable();
            $t->date('date'); $t->string('status'); $t->decimal('hours', 8, 2)->default(0);
            $t->decimal('ot_hours', 8, 2)->default(0); $t->decimal('rate', 10, 2)->default(0);
            $t->decimal('amount', 10, 2)->default(0); $t->foreignId('marked_by')->nullable();
            $t->string('voucher_status')->default('notcreated'); $t->string('paid_status')->default('unpaid'); $t->timestamps();
        });
        Schema::create('labour_ledgers', function (Blueprint $t) {
            $t->id(); $t->foreignId('project_id'); $t->foreignId('labour_id');
        });
        DB::table('projects')->insert([['id'=>8], ['id'=>9]]);
        DB::table('sites')->insert([
            ['id'=>10,'project_id'=>8,'site_name'=>'Site Eight'],
            ['id'=>20,'project_id'=>9,'site_name'=>'Site Nine'],
            ['id'=>21,'project_id'=>9,'site_name'=>'Site Nine B'],
        ]);
        foreach (['Historic Worker', 'Unassigned Worker'] as $i=>$name) {
            Labour::create(['name'=>$name,'father_name'=>'Parent','cnic'=>'cnic-'.$i,'join_date'=>'2026-12-01','daily_wage'=>1000]);
        }
        DB::table('labour_attendances')->insert([
            'project_id'=>8,'labour_id'=>1,'site_id'=>10,'date'=>'2026-12-01','status'=>'present',
        ]);
        $migration = require database_path('migrations/2026_12_24_110000_add_labour_project_assignments_column.php');
        $migration->up();
        self::assertFalse(Schema::hasTable('labour_project_assignments'));
        self::assertTrue(Schema::hasColumn('labours','project_assignments'));
    }

    private function request(int $projectId, array $data, string $method = 'POST'): Request
    {
        $request = Request::create('/admin/labours', $method, $data, ['selected_action'=>(string) $projectId]);
        $this->app->instance('request', $request);
        return $request;
    }

    public function test_migration_backfills_only_proven_history_and_new_worker_appears_before_first_attendance(): void
    {
        self::assertSame([1], Labour::query()->forProject(8)->pluck('id')->all());
        self::assertSame([], Labour::query()->forProject(9)->pluck('id')->all());
        $controller = app(LabourController::class);
        $result = $controller->store($this->request(9, [
            'name'=>'New Worker','father_name'=>'Parent Name','cnic'=>'new-unique','daily_wage'=>1200,'site_id'=>20,
        ]));
        self::assertStringContainsString('New Worker', $result->getData(true)['view']);
        self::assertStringNotContainsString('Historic Worker', $result->getData(true)['view']);
        self::assertSame(1, (new ModuleMetrics)->labour(9)['active']);
        $week = $controller->loadAttendanceWeek($this->request(9, [
            'week'=>'2026-W52','start_date'=>'2026-12-25','site_id'=>20,
        ], 'GET'))->getData(true)['view'];
        self::assertStringContainsString('Total Labours:1', $week);
        self::assertStringContainsString('New Worker', $week);
        self::assertStringNotContainsString('Historic Worker', $week);
        $otherSite = $controller->loadAttendanceWeek($this->request(9, [
            'week'=>'2026-W52','start_date'=>'2026-12-25','site_id'=>21,
        ], 'GET'))->getData(true)['view'];
        self::assertStringContainsString('Total Labours:0', $otherSite);
        $search = $controller->loadAttendanceWeek($this->request(9, [
            'week'=>'2026-W52','start_date'=>'2026-12-25','search'=>'Historic Worker',
        ], 'GET'))->getData(true)['view'];
        self::assertStringContainsString('Total Labours:0', $search);
        $controller->attendanceStore($this->request(9, [
            'labour_id'=>3,'date'=>'2026-12-24','status'=>'present','hours'=>8,'rate'=>1200,
        ]));
        self::assertDatabaseHas('labour_attendances',['labour_id'=>3,'project_id'=>9,'site_id'=>20,'amount'=>1200]);
    }

    public function test_multi_project_worker_assignment_is_preserved_and_not_serialized(): void
    {
        $controller = app(LabourController::class);
        $controller->store($this->request(9, [
            'assign_existing'=>1,'name'=>'Historic Worker','father_name'=>'Parent','cnic'=>'cnic-0','site_id'=>21,
        ]));
        $worker = Labour::findOrFail(1);
        self::assertSame(10,$worker->assignedSite(8));
        self::assertSame(21,$worker->assignedSite(9));
        self::assertArrayNotHasKey('project_assignments',$worker->toArray());
        self::assertSame([1], Labour::query()->forProject(9)->forAssignedSite(9,21)->pluck('id')->all());
        self::assertSame([], Labour::query()->forProject(9)->forAssignedSite(9,10)->pluck('id')->all());
        $controller->update($this->request(9, [
            'name'=>'Historic Worker','father_name'=>'Parent','cnic'=>'cnic-0','daily_wage'=>1000,'site_id'=>20,
        ],'PUT'),$worker);
        $worker->refresh();
        self::assertSame(10,$worker->assignedSite(8));
        self::assertSame(20,$worker->assignedSite(9));
        // Retried migration must preserve operator-approved site assignments.
        $migration = require database_path('migrations/2026_12_24_110000_add_labour_project_assignments_column.php');
        $migration->up();
        self::assertSame(20,$worker->refresh()->assignedSite(9));
    }

    public function test_mysql_json_paths_target_exact_object_keys(): void
    {
        // Compile production SQL without connecting to any live database.
        $mysql = new \Illuminate\Database\MySqlConnection(fn () => throw new \LogicException('No live DB'), 'compile_only');
        $query = $mysql->table('labours')
            ->whereJsonContainsKey('labours.project_assignments->9')
            ->where('labours.project_assignments->9->site_id', 21);
        $sql = $query->toSql();
        self::assertStringContainsString('json_contains_path', $sql);
        self::assertStringContainsString('$."9"', $sql);
        self::assertStringContainsString('$."9"."site_id"', $sql);
        self::assertSame([21], $query->getBindings());
    }

    public function test_cross_project_site_and_worker_rejected_and_existing_worker_assignment_preserves_identity(): void
    {
        $controller = app(LabourController::class);
        try {
            $controller->store($this->request(9, [
                'name'=>'No','father_name'=>'Parent','cnic'=>'bad','daily_wage'=>1200,'site_id'=>10,
            ]));
            self::fail('Cross-project site accepted');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('site_id', $e->errors());
        }
        try {
            $controller->attendanceStore($this->request(9, [
                'labour_id'=>1,'site_id'=>20,'date'=>'2026-12-24','status'=>'present','hours'=>8,'rate'=>1000,
            ]));
            self::fail('Cross-project attendance accepted');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            self::assertSame(Labour::class, $e->getModel());
        }
        $controller->store($this->request(9, [
            'assign_existing'=>1,'name'=>'Unassigned Worker','father_name'=>'Parent','cnic'=>'cnic-1','site_id'=>20,
        ]));
        self::assertSame(2, Labour::count());
        self::assertSame([2], Labour::query()->forProject(9)->pluck('id')->all());
        self::assertSame(1000.0, (float) Labour::findOrFail(2)->daily_wage);
        self::assertSame(1, (new ModuleMetrics)->labour(9)['active']);
    }
}
