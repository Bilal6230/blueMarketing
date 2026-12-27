<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Tasks\EmployeeTaskReport;
use App\Support\Crm\TaskClock;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

final class EmployeeTaskReportTest extends TestCase
{
    private string $layout;
    private bool $permission=true;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('sqlite',config('database.default'));
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        config(['cache.default'=>'array','app.timezone'=>'Asia/Karachi','broadcasting.default'=>'null']);
        $this->travelTo(Carbon::parse('2026-12-27 12:00:00','Asia/Karachi'));
        Schema::create('projects',fn(Blueprint $t)=>[$t->id(),$t->string('project'),$t->boolean('is_active'),$t->softDeletes()]);
        Schema::create('users',function(Blueprint $t){$t->id();$t->string('name');$t->string('email');$t->unsignedBigInteger('project_id');$t->integer('status_id');$t->timestamps();$t->softDeletes();});
        Schema::create('roles',fn(Blueprint $t)=>[$t->id(),$t->string('name'),$t->string('guard_name')]);
        Schema::create('model_has_roles',fn(Blueprint $t)=>[$t->unsignedBigInteger('role_id'),$t->string('model_type'),$t->unsignedBigInteger('model_id')]);
        Schema::create('permissions',fn(Blueprint $t)=>[$t->id(),$t->string('name'),$t->string('guard_name')]);
        Schema::create('model_has_permissions',fn(Blueprint $t)=>[$t->unsignedBigInteger('permission_id'),$t->string('model_type'),$t->unsignedBigInteger('model_id')]);
        Schema::create('role_has_permissions',fn(Blueprint $t)=>[$t->unsignedBigInteger('permission_id'),$t->unsignedBigInteger('role_id')]);
        Schema::create('employee_profiles',fn(Blueprint $t)=>[$t->id(),$t->unsignedBigInteger('project_id'),$t->unsignedBigInteger('user_id')->nullable(),$t->string('name'),$t->string('employee_code'),$t->boolean('is_active')]);
        Schema::create('pending_updates',function(Blueprint $t){$t->id();$t->string('table_name');$t->unsignedBigInteger('record_id');$t->json('new_values');$t->string('status');});
        Schema::create('employee_tasks',function(Blueprint $t){
            $t->id();foreach(['project_id','assigned_to','employee_profile_id','created_by','recurrence_id','timer_actor_id'] as $key)$t->unsignedBigInteger($key)->nullable();
            $t->string('title');$t->text('description')->nullable();$t->string('priority')->default('medium');$t->string('status')->default('new');
            foreach(['start_date','due_date'] as $key)$t->date($key)->nullable();
            foreach(['completed_at','scheduled_for','timer_started_at'] as $key)$t->dateTime($key)->nullable();
            $t->json('execution_history')->nullable();$t->integer('tracked_seconds')->default(0);$t->timestamps();$t->softDeletes();
        });
        Schema::create('employee_task_recurrences',function(Blueprint $t){$t->id();foreach(['project_id','assigned_to','employee_profile_id','created_by'] as $key)$t->unsignedBigInteger($key)->nullable();
            $t->string('title');$t->text('description')->nullable();$t->integer('due_after_days')->default(0);$t->string('priority');$t->integer('repeat_every');$t->string('repeat_unit');$t->dateTime('next_run_at');$t->dateTime('ends_at')->nullable();$t->dateTime('last_run_at')->nullable();$t->boolean('is_active');$t->timestamps();});
        DB::table('projects')->insert([['id'=>1,'project'=>'Local','is_active'=>1],['id'=>2,'project'=>'Foreign','is_active'=>1]]);
        foreach ([1=>'Owner',2=>'Monitor',3=>'Employee A',4=>'Other Employee',5=>'Foreign User'] as $id=>$name) {
            DB::table('users')->insert(['id'=>$id,'name'=>$name,'email'=>$id.'@example.test','project_id'=>$id===5?2:1,'status_id'=>1]);
        }
        DB::table('roles')->insert(['id'=>1,'name'=>'superadmin','guard_name'=>'web']);
        DB::table('model_has_roles')->insert(['role_id'=>1,'model_type'=>User::class,'model_id'=>1]);
        foreach([3=>'Staff A',4=>'Staff B',5=>'Foreign Profile'] as $id=>$name){
            DB::table('employee_profiles')->insert(['id'=>$id+10,'project_id'=>$id===5?2:1,'user_id'=>$id,'name'=>$name,'employee_code'=>'STF-'.$id,'is_active'=>true]);
        }
        DB::table('pending_updates')->insert(['table_name'=>'employee_task_team','record_id'=>1,'status'=>'approved','new_values'=>json_encode(['project_id'=>1,'manager_id'=>2,'employee_profile_ids'=>[13]])]);
        $gate=new \Illuminate\Auth\Access\Gate($this->app,fn()=>auth()->user());
        $gate->before(fn($user,$ability)=>$this->permission&&in_array($ability,['read employee task','create employee task'],true));
        $this->app->instance(\Illuminate\Contracts\Auth\Access\Gate::class,$gate);
        Gate::clearResolvedInstance(\Illuminate\Contracts\Auth\Access\Gate::class);
        $this->task(1, ['title'=>'Completed cleanly','status'=>'completed','due_date'=>'2026-12-24','completed_at'=>'2026-12-24 23:59:59']);
        $this->task(2, ['title'=>'Late after rework','status'=>'completed','due_date'=>'2026-12-24','completed_at'=>'2026-12-25 02:00:00',
            'execution_history'=>json_encode([
                ['at'=>'2026-12-24T19:10:00Z','event'=>'timer_stop','details'=>['seconds'=>1200]],
                ['at'=>'2026-12-25T01:00:00Z','event'=>'timer_manual','details'=>['seconds'=>600]],
                ['at'=>'2026-12-25T03:00:00Z','event'=>'status','details'=>['to'=>'rework','note'=>'Fix details']],
                ['at'=>'2026-12-25T04:00:00Z','event'=>'status','details'=>['to'=>'completed']],
            ]),'tracked_seconds'=>1800]);
        $this->task(3,['title'=>'Overdue recurring','due_date'=>'2026-12-25','recurrence_id'=>1,'scheduled_for'=>'2026-12-24 09:00:00']);
        $this->task(4,['title'=>'Other task secret','employee_profile_id'=>14,'assigned_to'=>4]);
        $this->task(5,['title'=>'Foreign task secret','project_id'=>2,'employee_profile_id'=>15,'assigned_to'=>5]);
        $this->task(6,['title'=>'Unknown timing','status'=>'completed','due_date'=>null,'completed_at'=>'2026-12-25 02:00:00']);
        DB::table('employee_task_recurrences')->insert(['id'=>1,'project_id'=>1,'employee_profile_id'=>13,'assigned_to'=>3,'title'=>'Schedule A','created_by'=>2,
            'priority'=>'medium','repeat_every'=>1,'repeat_unit'=>'days','next_run_at'=>'2026-12-26 09:00:00','is_active'=>true]);
        // Render the actual route and report Blade body, without unrelated settings tables.
        $this->layout=sys_get_temp_dir().'/task-reports-'.Str::uuid();
        mkdir($this->layout.'/admin/layouts',0700,true);
        file_put_contents($this->layout.'/admin/layouts/master.blade.php','@yield("content") @stack("style") @yield("js")');
        $this->app['view']->getFinder()->prependLocation($this->layout);
    }

    private function task(int $id,array $overrides): void
    {
        DB::table('employee_tasks')->insert($overrides+['id'=>$id,'project_id'=>1,'assigned_to'=>3,'employee_profile_id'=>13,
            'created_by'=>1,'title'=>'Task','priority'=>'medium','status'=>'new','start_date'=>'2026-12-24','due_date'=>'2026-12-28']);
    }

    protected function tearDown(): void
    {
        if(isset($this->layout)){unlink($this->layout.'/admin/layouts/master.blade.php');rmdir($this->layout.'/admin/layouts');rmdir($this->layout.'/admin');rmdir($this->layout);}
        $this->travelBack();
        parent::tearDown();
    }

    private function report(string $kind,array $filters=[],int $actor=2): array
    {
        return app(EmployeeTaskReport::class)->generate(User::findOrFail($actor),1,$kind,$filters+['from'=>'2026-12-24','to'=>'2026-12-27'],TaskClock::now());
    }

    public function test_all_report_routes_render_with_required_filters_and_exports(): void
    {
        $this->actingAs(User::findOrFail(2),'web')->withCredentials()->withCookie('selected_action','1');
        foreach(EmployeeTaskReport::TITLES as $id=>$name){
            $response=$this->get('/admin/reports/employee-tasks/'.$id.'?from=2026-12-24&to=2026-12-27');
            $response->assertOk()->assertSee($name)->assertSee('Report as of')
                ->assertSee('name="monitor"',false)->assertSee('name="employee"',false)
                ->assertSee('name="priority"',false)->assertSee('name="status"',false)
                ->assertSee('Excel')->assertSee('PDF')->assertSee('Print')
                ->assertDontSee('Other task secret')->assertDontSee('Foreign task secret')->assertDontSee('Foreign Profile');
        }
        $this->get('/admin/reports/employee-tasks/overdue?employee=14')->assertForbidden();
        $this->get('/admin/reports/employee-tasks/overdue?monitor=5')->assertForbidden();
        $this->getJson('/admin/reports/employee-tasks/overdue?from=2020-01-01&to=2026-12-27')->assertUnprocessable();
        $this->get('/admin/reports/employee-tasks/unknown')->assertNotFound();
        $this->withCookie('selected_action','2')->get('/admin/reports/employee-tasks/status')->assertForbidden();
        $this->permission=false;
        $this->withCookie('selected_action','1')->get('/admin/reports/employee-tasks/status')->assertForbidden();
    }

    public function test_performance_overdue_and_team_use_current_state_and_frozen_late_clock(): void
    {
        $this->assertSame(['Staff A (STF-3)',4,3,1,1,0,0,75.0,'02:00:00',1,1,'00:30:00',1],$this->report('performance')['rows'][0]);
        $late=$this->report('overdue')['rows'];
        $this->assertSame('Completed late',$late[0][5]);
        $this->assertSame('02:00:00',$late[0][6]);
        $this->assertSame('Open overdue',$late[1][5]);
        $this->assertSame('36:00:00',$late[1][6]);
        $team=$this->report('team')['rows'][0];
        $this->assertSame(['Monitor',4,1,1,3,1,0,0,'00:30:00',1],$team);
        $this->assertCount(1,$this->report('status',['status'=>'completed'])['rows']);
        $this->assertSame(3,$this->report('status',['status'=>'completed'])['rows'][0][2]);
    }

    public function test_actual_timer_intervals_split_at_midnight_and_manual_day_is_exact(): void
    {
        $rows=$this->report('timesheet')['rows'];
        $this->assertSame([['2026-12-24','Staff A (STF-3)',2,'Late after rework','00:10:00','00:00:00','00:10:00'],
            ['2026-12-25','Staff A (STF-3)',2,'Late after rework','00:10:00','00:10:00','00:20:00']],$rows);
        $month=$this->report('timesheet',['period'=>'month'])['rows'];
        $this->assertSame('2026-12',$month[0][0]);
        $this->assertSame('00:30:00',$month[0][6]);
        $this->assertSame([['2026-12','Staff A (STF-3)',1,'00:20:00','00:10:00','00:30:00']],$this->report('timesheet',['period'=>'month','group_by'=>'employee'])['rows']);
        $daily=$this->report('daily',['from'=>'2026-12-25','to'=>'2026-12-25'])['rows'];
        $this->assertSame('Yes',collect($daily)->firstWhere(2,2)[5]);
        $rework=$this->report('rework')['rows'][0];
        $this->assertSame('Fix details',$rework[5]);
        $this->assertSame('Completed',$rework[6]);
    }

    public function test_recurring_known_misses_and_revoked_team_never_leak(): void
    {
        $rows=$this->report('recurring')['rows'];
        $this->assertSame(1,$rows[0][3]);
        $this->assertSame(1,$rows[0][6]);
        $this->assertSame(2,$rows[1][10]);
        DB::table('pending_updates')->update(['status'=>'rejected']);
        foreach(EmployeeTaskReport::TITLES as $kind=>$name)$this->assertSame([],$this->report($kind)['rows']);
        $this->assertCount(1,$this->report('performance',[],3)['rows']);
        $this->assertCount(2,$this->report('performance',[],1)['rows']);
    }

    public function test_scheduler_retains_future_skipped_interval_evidence_without_guessing_old_history(): void
    {
        $generator=app(\App\Services\Tasks\RecurringTaskGenerator::class);
        $this->assertSame(1,$generator->generateDue()['generated']);
        $row=\App\Models\EmployeeTask::where('recurrence_id',1)->latest('id')->firstOrFail();
        $this->assertSame('recurrence_skipped',$row->execution_history[0]['event']);
        $this->assertSame(1,$row->execution_history[0]['details']['count']);
        // Changing cadence no longer changes previously recorded missed date.
        DB::table('employee_task_recurrences')->where('id',1)->update(['repeat_unit'=>'weeks']);
        $rows=$this->report('recurring',['from'=>'2026-12-26','to'=>'2026-12-26'])['rows'];
        $this->assertCount(1,$rows);
        $this->assertSame(1,$rows[0][11]);
        $this->assertSame(0,$rows[0][10]);
    }

    public function test_visible_employee_with_no_tasks_has_explicit_zero_performance(): void
    {
        DB::table('employee_tasks')->where('id',4)->delete();
        $rows=$this->report('performance',[],1)['rows'];
        $this->assertSame(['Staff B (STF-4)',0,0,0,0,0,0,'—','—',0,0,'—',0],$rows[1]);
        $this->assertCount(1,$this->report('performance',[],2)['rows']);
    }

    public function test_sql_cohort_dates_exclude_old_tasks_but_keep_legacy_and_actual_history(): void
    {
        $this->task(7,['start_date'=>null,'created_at'=>'2026-12-24 00:00:00','title'=>'Legacy in cohort']);
        $this->task(8,['start_date'=>'2026-12-23','title'=>'Old start with current work',
            'execution_history'=>json_encode([['event'=>'timer_manual','at'=>'2026-12-26T01:00:00Z','details'=>['seconds'=>60]]])]);
        $this->task(9,['start_date'=>null,'created_at'=>'2026-12-23 23:59:59','title'=>'Legacy outside']);
        $this->task(10,['start_date'=>null,'created_at'=>'2026-12-28 00:00:00','title'=>'Legacy following day']);
        $this->task(11,['start_date'=>'2026-12-23','status'=>'completed','completed_at'=>'2026-12-27 11:59:59','title'=>'Legacy completion without history']);
        $this->assertSame(5,$this->report('performance')['rows'][0][1]);
        $this->assertSame('00:01:00',collect($this->report('timesheet')['rows'])->firstWhere(2,8)[6]);
        $this->assertSame('Yes',collect($this->report('daily')['rows'])->firstWhere(2,11)[5]);
    }
    public function test_robin_new_task_reports_use_exact_native_filters_and_team_scope(): void
    {
        $actor=User::findOrFail(2);
        $this->actingAs($actor,'web');
        request()->cookies->set('selected_action','1');
        $catalog=app(\App\Services\Assistant\ErpDirectoryQueryCatalog::class);
        $plan=$catalog->resolve($actor,1,'query-task-reports',[
            'report'=>'timesheet','employee'=>'STF-3','monitor'=>'Monitor','from'=>'2026-12-01','to'=>'2026-12-27','period'=>'week',
        ]);
        self::assertTrue($plan['ready']);
        self::assertStringStartsWith('/admin/reports/employee-tasks/timesheet?', $plan['url']);
        parse_str(parse_url($plan['url'], PHP_URL_QUERY),$query);
        self::assertSame(['from'=>'2026-12-01','to'=>'2026-12-27','period'=>'week','employee'=>'13','monitor'=>'2'],$query);
        $outside=$catalog->resolve($actor,1,'query-task-reports',['report'=>'performance','employee'=>'Staff B']);
        self::assertFalse($outside['navigate']);
        self::assertSame(['employee'],$outside['missing']);
        $partial=$catalog->resolve($actor,1,'query-task-reports',['report'=>'overdue','from'=>'2026-12-01']);
        self::assertSame(['to date'],$partial['missing']);
        $this->permission=false;
        try { $catalog->resolve($actor,1,'query-task-reports',['report'=>'status','priority'=>'high']); self::fail('Missing task permission'); }
        catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) { self::assertSame(403,$e->getStatusCode()); }
    }

}
