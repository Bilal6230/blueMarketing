<?php

namespace Tests\Feature;

use App\Services\Dashboard\ModuleMetrics;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class DashboardPendingEmployeeTasksTest extends TestCase
{
    public function test_dashboard_pending_includes_new_tasks_and_respects_project_and_staff_identity(): void
    {
        self::assertSame('sqlite', config('database.default'));
        self::assertSame(':memory:', DB::connection()->getDatabaseName());
        // Windows PHP may bundle SQLite before CONCAT() was introduced.
        // Explicitly fail if a future dashboard query depends on it, even on newer SQLite.
        DB::connection()->getPdo()->sqliteCreateFunction('concat', function (...$args) {
            throw new \RuntimeException('Legacy SQLite does not implement CONCAT');
        }, -1);
        Schema::create('users', fn (Blueprint $t) => [$t->id(),$t->string('name')]);
        Schema::create('employee_profiles', fn (Blueprint $t) => [$t->id(),$t->foreignId('user_id'),$t->foreignId('project_id')]);
        Schema::create('employee_tasks', function (Blueprint $t) {
            $t->id(); $t->foreignId('project_id'); $t->foreignId('assigned_to');
            $t->foreignId('employee_profile_id')->nullable(); $t->string('status');
            $t->date('due_date')->nullable(); $t->timestamp('completed_at')->nullable(); $t->softDeletes();
        });
        DB::table('users')->insert([['id'=>1,'name'=>'Staff One'],['id'=>2,'name'=>'Staff Two']]);
        DB::table('employee_profiles')->insert(['id'=>10,'user_id'=>1,'project_id'=>9]);
        DB::table('employee_tasks')->insert([
            ['project_id'=>9,'assigned_to'=>1,'employee_profile_id'=>null,'status'=>'new'],
            ['project_id'=>9,'assigned_to'=>2,'employee_profile_id'=>10,'status'=>'new'],
            ['project_id'=>9,'assigned_to'=>1,'employee_profile_id'=>null,'status'=>'pending'],
            ['project_id'=>9,'assigned_to'=>2,'employee_profile_id'=>null,'status'=>'rework'],
            ['project_id'=>9,'assigned_to'=>2,'employee_profile_id'=>null,'status'=>'completed'],
            ['project_id'=>8,'assigned_to'=>1,'employee_profile_id'=>null,'status'=>'new'],
        ]);
        // Due date is a full calendar day, including the final second.
        foreach ([
            ['2026-12-23','2026-12-22 23:59:59'],
            ['2026-12-23','2026-12-23 23:59:59'],
            ['2026-12-23','2026-12-24 00:00:00'],
            [null,'2026-12-23 15:00:00'],
            ['2026-12-23',null],
        ] as [$due,$completed]) {
            DB::table('employee_tasks')->insert(['project_id'=>9,'assigned_to'=>1,
                'employee_profile_id'=>null,'status'=>'completed','due_date'=>$due,'completed_at'=>$completed]);
        }
        $result = (new ModuleMetrics)->employeeTasks(9);
        $performance = collect($result['performance'])->keyBy('employee');
        self::assertSame(5, $performance['Staff One']['completed']);
        self::assertSame(2, $performance['Staff One']['on_time']);
        self::assertSame(0, $performance['Staff Two']['on_time']);
        $metrics = $result['metrics'];
        self::assertSame(3, $metrics['pending']);
        self::assertSame(2, $metrics['new']);
        self::assertSame(1, $metrics['rework']);
        self::assertSame(3, (new ModuleMetrics)->employeeTasks(9, 1)['metrics']['pending']);
        self::assertSame(1, (new ModuleMetrics)->employeeTasks(8)['metrics']['pending']);
    }
}
