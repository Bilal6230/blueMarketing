<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Models\EmployeeTask;
use App\Models\PersonalAccessToken;
use App\Notifications\EmployeeTaskNotification;
use App\Services\Communication\MobilePush;
use App\Services\Communication\NotificationRealtime;
use App\Jobs\DeliverMobileInboxPush;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

final class MobileEmployeeWorkflowTest extends TestCase
{
    private User $actor;
    private User $manager;
    private const BASE = '/api/v1/mobile/';

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('sqlite',config('database.default'));
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        config(['broadcasting.default'=>'null','mobile_push.enabled'=>false,'cache.default'=>'array']);
        Schema::create('projects',fn(Blueprint $t)=>[$t->id(),$t->string('project'),$t->boolean('is_active'),$t->softDeletes()]);
        Schema::create('users',function(Blueprint $t){$t->id();$t->string('name');$t->string('email');$t->string('password')->nullable();$t->unsignedBigInteger('project_id');$t->integer('status_id');$t->timestamps();$t->softDeletes();});
        Schema::create('roles',fn(Blueprint $t)=>[$t->id(),$t->string('name'),$t->string('guard_name')]);
        Schema::create('model_has_roles',fn(Blueprint $t)=>[$t->unsignedBigInteger('role_id'),$t->string('model_type'),$t->unsignedBigInteger('model_id')]);
        Schema::create('employee_profiles',function(Blueprint $t){$t->id();$t->unsignedBigInteger('project_id');$t->unsignedBigInteger('user_id')->nullable();$t->string('name');$t->string('employee_code');$t->boolean('is_active');});
        Schema::create('employee_tasks',function(Blueprint $t){
            $t->id();foreach(['project_id','assigned_to','employee_profile_id','created_by','recurrence_id','timer_actor_id'] as $key)$t->unsignedBigInteger($key)->nullable();
            $t->string('title');$t->text('description')->nullable();$t->string('priority')->default('medium');$t->string('status')->default('new');
            foreach(['start_date','due_date'] as $key)$t->date($key)->nullable();
            foreach(['completed_at','scheduled_for','timer_started_at'] as $key)$t->dateTime($key)->nullable();
            $t->text('completion_note')->nullable();$t->json('execution_history')->nullable();$t->integer('tracked_seconds')->default(0);
            $t->timestamps();$t->softDeletes();
        });
        Schema::create('notifications',fn(Blueprint $t)=>[$t->uuid('id')->primary(),$t->string('type'),$t->morphs('notifiable'),$t->text('data'),$t->timestamp('read_at')->nullable(),$t->timestamps()]);
        Schema::create('punches',function(Blueprint $t){$t->id();$t->unsignedBigInteger('project_id');$t->unsignedBigInteger('user_id')->nullable();$t->unsignedBigInteger('employee_profile_id')->nullable();$t->dateTime('punch_in');$t->dateTime('punch_out')->nullable();$t->unsignedBigInteger('post_by')->nullable();$t->timestamps();});
        Schema::create('leads',function(Blueprint $t){$t->id();$t->unsignedBigInteger('project_id');$t->string('first_name');$t->string('last_name');$t->string('phone_number')->nullable();$t->string('mobile_number')->nullable();$t->string('nic_number')->nullable();$t->boolean('is_active');$t->integer('follow_status');$t->string('crm_priority')->nullable();$t->dateTime('follow_up')->nullable();$t->timestamps();$t->softDeletes();});
        Schema::create('lead_user',fn(Blueprint $t)=>[$t->unsignedBigInteger('lead_id'),$t->unsignedBigInteger('user_id'),$t->string('crm_access_level')->nullable()]);
        Schema::create('works',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('lead_id');$t->unsignedBigInteger('user_id');$t->integer('type')->nullable();
            foreach(['comment','activity_type','purpose','response','next_action','activity_attachment'] as $key)$t->text($key)->nullable();
            foreach(['activity_at','follow_up'] as $key)$t->dateTime($key)->nullable();
            $t->integer('call_status')->nullable();$t->integer('call_duration')->nullable();$t->timestamps();
        });
        Schema::create('personal_access_tokens',function(Blueprint $t){
            $t->id();$t->morphs('tokenable');$t->string('name');$t->string('token',64)->unique();$t->text('abilities')->nullable();
            $t->timestamp('last_used_at')->nullable();$t->timestamp('expires_at')->nullable();$t->timestamps();$t->softDeletes();
        });
        $before=Schema::getTables();
        (require database_path('migrations/2026_12_24_130000_add_mobile_push_registration_to_access_tokens.php'))->up();
        self::assertSame(array_column($before,'name'),array_column(Schema::getTables(),'name'));
        DB::table('projects')->insert([['id'=>1,'project'=>'A','is_active'=>1],['id'=>2,'project'=>'B','is_active'=>1],['id'=>3,'project'=>'Inactive','is_active'=>0]]);
        DB::table('users')->insert([
            ['id'=>7,'name'=>'Employee A','email'=>'a@example.test','project_id'=>1,'status_id'=>1],
            ['id'=>8,'name'=>'Manager','email'=>'b@example.test','project_id'=>1,'status_id'=>1],
            ['id'=>9,'name'=>'Foreign','email'=>'c@example.test','project_id'=>2,'status_id'=>1],
            ['id'=>10,'name'=>'Inactive','email'=>'d@example.test','project_id'=>1,'status_id'=>0],
        ]);
        DB::table('employee_profiles')->insert([
            ['id'=>20,'project_id'=>1,'user_id'=>7,'name'=>'Employee A','employee_code'=>'STF-1','is_active'=>true],
            ['id'=>21,'project_id'=>2,'user_id'=>7,'name'=>'Foreign Profile','employee_code'=>'STF-2','is_active'=>true],
        ]);
        foreach([[1,1,7,null],[2,1,8,null],[3,2,7,null],[4,1,null,20],[5,1,null,21]] as [$id,$project,$user,$profile]){
            DB::table('employee_tasks')->insert(['id'=>$id,'project_id'=>$project,'assigned_to'=>$user,'employee_profile_id'=>$profile,
                'created_by'=>8,'title'=>'Task '.$id,'status'=>'new','due_date'=>now()->subDay()->toDateString()]);
        }
        $this->actor=User::findOrFail(7);$this->manager=User::findOrFail(8);
        $gate=new \Illuminate\Auth\Access\Gate($this->app,fn()=>$this->actor);
        $gate->before(fn($user,$ability)=> in_array($ability,['read employee task','read attendance','read lead','update lead','create calllog'],true)
            || ((int)$user->id===8 && in_array($ability,['create employee task','update employee task'],true)));
        $this->app->instance(\Illuminate\Contracts\Auth\Access\Gate::class,$gate);
        Gate::clearResolvedInstance(\Illuminate\Contracts\Auth\Access\Gate::class);
    }

    private function authenticate(?User $user=null,array $abilities=['mobile:employee']): void
    {
        Sanctum::actingAs($user??$this->actor,$abilities);
    }

    private function loginToken(User $user): PersonalAccessToken
    {
        $token=$user->createToken('blue_marketing_android',['mobile:employee']);
        $this->withToken($token->plainTextToken);
        return $token->accessToken;
    }

    private function item(User $user,int $task,?string $revision=null,string $priority='medium',string $title='Task received',string $message='Private task contents'): string
    {
        $id=(string)Str::uuid();
        $user->notifications()->create(['id'=>$id,'type'=>EmployeeTaskNotification::class,
            'data'=>['project_id'=>1,'task_id'=>$task,'title'=>$title,'message'=>$message,'internal_secret'=>'Unrelated internal metadata',
                'type'=>'task.assigned','priority'=>$priority,'revision'=>$revision??(string)Str::uuid(),
                'activity_at'=>now()->utc()->format('Y-m-d\TH:i:s.u\Z')],'read_at'=>null]);
        return $id;
    }

    public function test_own_tasks_pagination_detail_and_project_boundary(): void
    {
        $this->authenticate();
        $this->getJson(self::BASE.'tasks?project_id=1')->assertOk()->assertJsonPath('meta.total',2)
            ->assertJsonPath('data.0.id',4)->assertJsonPath('data.1.id',1);
        $this->getJson(self::BASE.'tasks/summary?project_id=1')->assertOk()->assertJsonPath('data.pending',2)->assertJsonPath('data.overdue',2);
        $this->getJson(self::BASE.'tasks/4?project_id=1')->assertOk()->assertJsonPath('data.assigned_to','Employee A');
        $this->getJson(self::BASE.'tasks/2?project_id=1')->assertNotFound();
        $this->getJson(self::BASE.'tasks/5?project_id=1')->assertNotFound();
        $this->getJson(self::BASE.'tasks/3?project_id=2')->assertForbidden();
        $this->patchJson(self::BASE.'tasks/2/status',['project_id'=>1,'status'=>'completed'])->assertNotFound();
        $this->patchJson(self::BASE.'tasks/1/status',['project_id'=>1,'status'=>'cancelled'])->assertUnprocessable();
    }

    public function test_web_and_mobile_task_action_and_inbox_parity(): void
    {
        // A web assignment already exists in the same database inbox.
        $id=$this->item($this->actor,1);
        $this->authenticate();
        $this->getJson(self::BASE.'notifications/'.$id.'?project_id=1')->assertOk()->assertJsonPath('data.id',$id);
        $this->getJson(self::BASE.'notifications?project_id=1')->assertOk()->assertJsonPath('meta.unread_count',1)
            ->assertJsonPath('data.0.id',$id)->assertJsonPath('data.0.target.id',1);
        $this->patchJson(self::BASE.'notifications/'.$id.'/read',['project_id'=>1,'read'=>true])->assertOk()->assertJsonPath('data.unread_count',0);
        $this->assertNotNull(DB::table('notifications')->where('id',$id)->value('read_at'));
        $this->patchJson(self::BASE.'tasks/1/status',['project_id'=>1,'status'=>'completed'])->assertUnprocessable();
        $this->patchJson(self::BASE.'tasks/1/status',['project_id'=>1,'status'=>'completed','completion_note'=>'Done','proof'=>'Reference'])->assertUnprocessable();
        $this->patchJson(self::BASE.'tasks/1/status',['project_id'=>1,'status'=>'completed','completion_note'=>'Done','proof'=>'Reference','delay_reason'=>'Late'])
            ->assertOk()->assertJsonPath('data.status','completed')->assertJsonPath('data.history.0.actor','Employee A');
        $this->assertSame('completed',EmployeeTask::find(1)->status);
        $this->assertDatabaseCount('notifications',2);
        $this->assertDatabaseHas('notifications',['notifiable_id'=>8]);
        $this->patchJson(self::BASE.'tasks/1/status',['project_id'=>1,'status'=>'completed'])
            ->assertOk()->assertJsonPath('data.status','completed');
        $this->assertDatabaseCount('notifications',2);
    }

    public function test_timer_serialization_idempotency_and_running_task_guard(): void
    {
        $this->authenticate();$key=(string)Str::uuid();
        $body=['project_id'=>1,'action'=>'start','request_key'=>$key];
        $this->postJson(self::BASE.'tasks/1/timer',$body)->assertOk()->assertJsonPath('data.status','in_progress');
        $this->postJson(self::BASE.'tasks/1/timer',$body)->assertOk();
        $this->postJson(self::BASE.'tasks/4/timer',['project_id'=>1,'action'=>'start','request_key'=>(string)Str::uuid()])->assertUnprocessable();
        $this->patchJson(self::BASE.'tasks/1/status',['project_id'=>1,'status'=>'completed','completion_note'=>'Done','proof'=>'Reference','delay_reason'=>'Late'])->assertUnprocessable();
        $this->postJson(self::BASE.'tasks/1/timer',['project_id'=>1,'action'=>'pause','request_key'=>(string)Str::uuid()])->assertOk()->assertJsonPath('data.timer_started_at',null);
        $this->assertCount(2,EmployeeTask::find(1)->execution_history);
    }

    public function test_task_clock_matches_date_only_deadline_and_elapsed_across_actions(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-24 01:34:30', 'Asia/Karachi'));
        DB::table('employee_tasks')->where('id', 1)->update(['due_date'=>'2026-12-24', 'tracked_seconds'=>30]);
        DB::table('employee_tasks')->where('id', 4)->update(['due_date'=>'2026-12-24', 'status'=>'completed']);
        $this->authenticate();
        $this->getJson(self::BASE.'tasks?project_id=1')->assertOk()
            ->assertJsonPath('data.0.remaining_seconds', null)
            ->assertJsonPath('data.0.overdue', false)
            ->assertJsonPath('data.1.server_now', '2026-12-23T20:34:30.000000Z')
            ->assertJsonPath('data.1.deadline_at', '2026-12-24T19:00:00.000000Z')
            ->assertJsonPath('data.1.remaining_seconds', 80730)
            ->assertJsonPath('data.1.elapsed_seconds', 30);
        $detail = self::BASE.'tasks/1?project_id=1';
        $this->postJson(self::BASE.'tasks/1/timer', ['project_id'=>1,'action'=>'start','request_key'=>(string)Str::uuid()])
            ->assertOk()->assertJsonPath('data.elapsed_seconds',30)
            ->assertJsonPath('data.timer_started_at','2026-12-23T20:34:30.000000Z')
            ->assertJsonPath('data.status','in_progress');
        $this->travel(25)->seconds();
        $this->getJson($detail)->assertOk()->assertJsonPath('data.elapsed_seconds',55)
            ->assertJsonPath('data.remaining_seconds',80705)->assertJsonPath('data.overdue',false);
        $this->postJson(self::BASE.'tasks/1/timer',['project_id'=>1,'action'=>'pause','request_key'=>(string)Str::uuid()])
            ->assertOk()->assertJsonPath('data.timer_started_at',null)->assertJsonPath('data.elapsed_seconds',55);
        $this->travel(25)->seconds();
        $this->getJson($detail)->assertOk()->assertJsonPath('data.elapsed_seconds',55)
            ->assertJsonPath('data.remaining_seconds',80680);
        $this->travelTo(\Carbon\Carbon::parse('2026-12-25 00:00:00','Asia/Karachi'));
        $this->getJson($detail)->assertOk()->assertJsonPath('data.remaining_seconds',0)
            ->assertJsonPath('data.overdue',true)->assertJsonPath('data.display_status','overdue');
        DB::table('employee_tasks')->where('id',1)->update(['due_date'=>null]);
        $this->getJson($detail)->assertOk()->assertJsonPath('data.deadline_at',null)
            ->assertJsonPath('data.remaining_seconds',null)->assertJsonPath('data.overdue',false);
        $this->travelBack();
    }

    public function test_web_task_list_renders_separate_running_and_deadline_clocks(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-24 01:34:30', 'Asia/Karachi'));
        DB::table('employee_tasks')->where('id',1)->update([
            'due_date'=>'2026-12-24','status'=>'in_progress','tracked_seconds'=>30,
            'timer_started_at'=>'2026-12-24 01:34:05','timer_actor_id'=>7,
        ]);
        // Render the real authorized route and Blade body without the unrelated
        // dashboard/navigation settings tables in this disposable fixture.
        $layout=sys_get_temp_dir().'/task-clock-view-'.Str::uuid();
        mkdir($layout.'/admin/layouts',0700,true);
        file_put_contents($layout.'/admin/layouts/master.blade.php','@yield("content") @stack("style") @stack("script")');
        $this->app['view']->getFinder()->prependLocation($layout);
        try {
            $this->actingAs($this->actor,'web');
            $response=$this->withCredentials()->withCookie('selected_action','1')->get('/admin/employee-tasks');
            $response->assertOk()->assertSee('data-task-clock-now="2026-12-23T20:34:30.000000Z"',false)
                ->assertSee('data-task-clock-id="1"',false)
                ->assertSee('data-task-clock-start="2026-12-23T20:34:05.000000Z"',false)
                ->assertSee('data-task-clock-deadline="2026-12-24T19:00:00.000000Z"',false)
                ->assertSee('data-task-clock-elapsed-value>00:00:55</span>',false)
                ->assertSee('data-task-clock-deadline-value>22:25:30</span>',false)
                ->assertDontSee('data-task-clock-id="2"',false)
                ->assertDontSee('data-task-clock-id="3"',false)
                ->assertDontSee('data-task-clock-id="5"',false);
        } finally {
            unlink($layout.'/admin/layouts/master.blade.php');
            rmdir($layout.'/admin/layouts'); rmdir($layout.'/admin'); rmdir($layout);
            $this->travelBack();
        }
    }

    public function test_attendance_machine_records_are_read_only_on_mobile_and_browser(): void
    {
        $this->authenticate();
        DB::table('punches')->insert(['project_id'=>1,'employee_profile_id'=>20,'punch_in'=>now()->subDay()->toDateTimeString(),'punch_out'=>now()->subDay()->addHour()->toDateTimeString()]);
        DB::table('punches')->insert(['project_id'=>1,'user_id'=>8,'punch_in'=>now()->toDateTimeString()]);
        $this->getJson(self::BASE.'attendance/staff/history?project_id=1')->assertOk()->assertJsonPath('meta.total',1);
        $this->getJson(self::BASE.'attendance/staff/today?project_id=1')->assertOk()
            ->assertJsonPath('data.status','not_checked_in')->assertJsonPath('data.can_check_in',false)->assertJsonPath('data.can_check_out',false);
        $this->getJson(self::BASE.'attendance/staff/today?project_id=2')->assertForbidden();
        $before=DB::table('punches')->orderBy('id')->get()->toArray();
        foreach ([1,2] as $project) {
            $this->postJson(self::BASE.'attendance/staff/check-in',['project_id'=>$project,'user_id'=>8])
                ->assertForbidden()->assertJsonPath('error_key','attendance_machine_only');
            $this->postJson(self::BASE.'attendance/staff/check-out',['project_id'=>$project])
                ->assertForbidden()->assertJsonPath('error_key','attendance_machine_only');
        }
        $this->assertEquals($before,DB::table('punches')->orderBy('id')->get()->toArray());
        // Simulate an existing machine-linked record, not a manual employee submission.
        DB::table('punches')->insert(['project_id'=>1,'employee_profile_id'=>20,'punch_in'=>now()->toDateTimeString()]);
        $this->getJson(self::BASE.'attendance/staff/today?project_id=1')->assertOk()->assertJsonPath('data.status','checked_in')
            ->assertJsonPath('data.can_check_in',false)->assertJsonPath('data.can_check_out',false);
        $before=DB::table('punches')->orderBy('id')->get()->toArray();
        $this->postJson(self::BASE.'attendance/staff/check-out',['project_id'=>1])->assertForbidden();
        $this->actingAs($this->actor,'web');
        $this->postJson('/admin/punch',['user_id'=>7])->assertForbidden();
        $this->postJson('/admin/punch',['user_id'=>8])->assertForbidden();
        $this->assertEquals($before,DB::table('punches')->orderBy('id')->get()->toArray());
        $this->assertDatabaseCount('notifications',0);
        $this->authenticate();
        $this->getJson(self::BASE.'attendance/staff/summary?project_id=1&date_from='.now()->subDay()->toDateString())
            ->assertOk()->assertJsonPath('data.recorded_days',2)->assertJsonPath('data.completed_punches',1)->assertJsonPath('data.open_punches',1);
        $this->assertStringNotContainsString('action="/admin/punch"',file_get_contents(resource_path('views/admin/dashboard.blade.php')));
    }

    public function test_dashboard_leads_and_notifications_are_own_and_current_project_only(): void
    {
        DB::table('leads')->insert([
            ['id'=>1,'project_id'=>1,'first_name'=>'Own','last_name'=>'Lead','is_active'=>1,'follow_status'=>2,'follow_up'=>now()->toDateTimeString()],
            ['id'=>2,'project_id'=>1,'first_name'=>'Other','last_name'=>'Lead','is_active'=>1,'follow_status'=>2,'follow_up'=>now()->toDateTimeString()],
            ['id'=>3,'project_id'=>2,'first_name'=>'Foreign','last_name'=>'Lead','is_active'=>1,'follow_status'=>2,'follow_up'=>now()->toDateTimeString()],
        ]);
        DB::table('lead_user')->insert([['lead_id'=>1,'user_id'=>7],['lead_id'=>2,'user_id'=>8],['lead_id'=>3,'user_id'=>7]]);
        $this->item($this->actor,1);$foreign=$this->item($this->manager,2);$this->item($this->actor,2);
        $this->authenticate();
        $this->getJson(self::BASE.'crm/leads?project_id=1')->assertOk()->assertJsonPath('meta.total',1);
        $this->getJson(self::BASE.'crm/leads/2?project_id=1')->assertNotFound();
        $this->getJson(self::BASE.'crm/leads/3?project_id=2')->assertForbidden();
        $this->getJson(self::BASE.'dashboard?project_id=1')->assertOk()
            ->assertJsonPath('data.crm.total_leads',1)->assertJsonPath('data.tasks.pending',2)->assertJsonPath('data.unread_notifications',1);
        $this->getJson(self::BASE.'notifications/unread-count?project_id=1')->assertOk()->assertJsonPath('data.unread_count',1);
        $this->patchJson(self::BASE.'notifications/'.$foreign.'/read',['project_id'=>1,'read'=>true])->assertNotFound();
        $this->postJson(self::BASE.'notifications/read-all',['project_id'=>1])->assertOk()->assertJsonPath('data.updated',1);
        $this->assertNull(DB::table('notifications')->where('id',$foreign)->value('read_at'));
    }

    public function test_crm_follow_up_scope_matches_summary_before_pagination_and_preserves_record_access(): void
    {
        $this->travelTo(\Carbon\Carbon::parse('2026-12-24 12:00:00', 'Asia/Karachi'));
        // id, project, assigned user, active, status, PKT follow-up
        foreach ([
            [1,1,7,1,2,'2026-12-24 09:00:00'], // overdue today
            [2,1,7,1,3,'2026-12-24 15:00:00'], // due later today
            [3,1,7,1,6,'2026-12-23 23:00:00'], // overdue yesterday
            [4,1,7,1,2,'2026-12-25 09:00:00'], // future
            [5,1,7,1,5,'2026-12-24 09:00:00'], // closed
            [6,1,7,0,2,'2026-12-24 09:00:00'], // inactive
            [7,1,8,1,2,'2026-12-24 09:00:00'], // unauthorized coworker's lead
            [8,2,7,1,2,'2026-12-24 09:00:00'], // foreign project
            [9,1,7,1,2,null], // unscheduled
            [10,1,7,1,2,'2026-12-24 12:00:00'], // exact now, not overdue
        ] as [$id,$project,$assignee,$active,$status,$followUp]) {
            DB::table('leads')->insert(['id'=>$id,'project_id'=>$project,'first_name'=>'Lead '.$id,
                'last_name'=>'Scope','is_active'=>$active,'follow_status'=>$status,'follow_up'=>$followUp,'crm_priority'=>$id===1?'high':null]);
            DB::table('lead_user')->insert(['lead_id'=>$id,'user_id'=>$assignee]);
        }
        $this->authenticate();
        $this->getJson(self::BASE.'crm/summary?project_id=1')->assertOk()
            ->assertJsonPath('data.today_followups',3)->assertJsonPath('data.overdue_followups',2);
        $this->getJson(self::BASE.'crm/leads?project_id=1&follow_up_scope=due_today&per_page=1')
            ->assertOk()->assertJsonPath('meta.total',3)->assertJsonPath('meta.last_page',3)
            ->assertJsonPath('data.0.id',1)->assertJsonPath('data.0.follow_status',2)
            ->assertJsonPath('data.0.follow_status_label','Interested')->assertJsonPath('data.0.crm_priority','high')
            ->assertJsonPath('data.0.follow_up_status','Overdue');
        $this->getJson(self::BASE.'crm/leads?project_id=1&follow_up_scope=due_today&per_page=1&page=2')
            ->assertOk()->assertJsonPath('data.0.id',10)->assertJsonPath('data.0.follow_up_status','Due Today')->assertJsonPath('data.0.crm_priority',null);
        $this->getJson(self::BASE.'crm/leads?project_id=1&follow_up_scope=overdue')
            ->assertOk()->assertJsonPath('meta.total',2)->assertJsonPath('data.0.id',3)
            ->assertJsonPath('data.1.id',1);
        $this->getJson(self::BASE.'crm/leads?project_id=1&follow_up_scope=overdue&search=Lead%201')
            ->assertOk()->assertJsonPath('meta.total',1)->assertJsonPath('data.0.id',1);
        $this->getJson(self::BASE.'crm/leads?project_id=2&follow_up_scope=overdue')->assertForbidden();
        $this->getJson(self::BASE.'crm/leads?project_id=1&follow_up_scope=unknown')->assertUnprocessable();
        $this->getJson(self::BASE.'crm/leads/1?project_id=1')->assertOk()
            ->assertJsonPath('data.follow_status',2)->assertJsonPath('data.follow_status_label','Interested')
            ->assertJsonPath('data.follow_up_status','Overdue')->assertJsonPath('data.crm_priority','high');
    }

    public function test_mobile_lead_followup_and_structured_activity_reuse_record_permissions(): void
    {
        DB::table('leads')->insert([
            ['id'=>1,'project_id'=>1,'first_name'=>'Own','last_name'=>'Lead','is_active'=>1,'follow_status'=>2,'follow_up'=>now()->toDateTimeString()],
            ['id'=>2,'project_id'=>1,'first_name'=>'Observer','last_name'=>'Lead','is_active'=>1,'follow_status'=>2,'follow_up'=>now()->toDateTimeString()],
        ]);
        DB::table('lead_user')->insert([['lead_id'=>1,'user_id'=>7,'crm_access_level'=>'full'],['lead_id'=>2,'user_id'=>7,'crm_access_level'=>'observer']]);
        $this->authenticate();
        $date=now()->addHour()->toDateTimeString();
        $this->postJson(self::BASE.'crm/leads/1/follow-up',['project_id'=>1,'follow_up_date'=>now()->subHour()->toDateTimeString()])->assertUnprocessable();
        $this->postJson(self::BASE.'crm/leads/2/follow-up',['project_id'=>1,'follow_up_date'=>$date])->assertForbidden();
        $this->postJson(self::BASE.'crm/leads/1/follow-up',['project_id'=>1,'follow_up_date'=>$date,'status'=>2,'remarks'=>'Call later'])
            ->assertOk()->assertJsonPath('data.follow_up',$date);
        $this->postJson(self::BASE.'crm/leads/1/activities',['project_id'=>1,'activity_type'=>'call','purpose'=>'Enquiry','response'=>'Interested',
            'activity_at'=>now()->subMinute()->toDateTimeString(),'comment'=>'Discussed plot','call_status'=>2,'call_duration'=>60,
            'next_action'=>'Call later','follow_up'=>$date])->assertOk();
        $this->assertDatabaseHas('works',['lead_id'=>1,'user_id'=>7,'activity_type'=>'call','call_duration'=>60]);
        $this->getJson(self::BASE.'crm/leads/1/history?project_id=1')->assertOk()->assertJsonPath('data.0.activity_type','call');
    }

    public function test_web_assignment_action_feeds_same_mobile_inbox(): void
    {
        $this->actingAs($this->manager);
        $response=$this->withCredentials()->withCookie('selected_action','1')->postJson('/admin/employee-tasks',[
            'employee_profile_id'=>20,'title'=>'New task from web','description'=>'Test assignment','priority'=>'high','status'=>'new',
        ]);
        $response->assertOk();
        $task=EmployeeTask::where('title','New task from web')->firstOrFail();
        $this->authenticate();
        $this->getJson(self::BASE.'notifications?project_id=1')->assertOk()->assertJsonPath('meta.unread_count',1)
            ->assertJsonPath('data.0.target.id',$task->id)->assertJsonPath('data.0.event','task.assigned');
        $this->getJson(self::BASE.'tasks/'.$task->id.'?project_id=1')->assertOk()->assertJsonPath('data.title','New task from web');
    }

    public function test_inactive_and_integration_token_denied(): void
    {
        $this->authenticate(User::findOrFail(10));$this->getJson(self::BASE.'tasks')->assertForbidden();
        $this->authenticate($this->actor,['crm:integration']);$this->getJson(self::BASE.'tasks')->assertForbidden();
    }

    public function test_device_binding_rotation_removal_and_generic_provider_delivery(): void
    {
        $access=$this->loginToken($this->actor);
        $this->postJson(self::BASE.'devices',['token'=>'test-device-token','platform'=>'android'])->assertOk()->assertJsonPath('data.push_enabled',false);
        $access->refresh();$this->assertNotSame('test-device-token',$access->mobile_push_token);
        $this->assertStringNotContainsString('mobile_push_token',$access->toJson());
        $this->postJson(self::BASE.'devices',['token'=>'rotated-device-token','platform'=>'android'])->assertOk();
        $this->assertSame(hash('sha256','rotated-device-token'),$access->fresh()->mobile_push_token_hash);

        // Windows/Laragon may not have a discoverable system openssl.cnf.
        // Use a temporary test-only config and key; never rely on developer/server credentials.
        $opensslConfig=tempnam(sys_get_temp_dir(),'bm-openssl-');
        $file=tempnam(sys_get_temp_dir(),'bm-fcm-');
        try {
            file_put_contents($opensslConfig,"[req]\ndistinguished_name = req_distinguished_name\n[req_distinguished_name]\nCN = BlueMarketing Test\n");
            $options=['config'=>$opensslConfig,'private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA];
            $key=openssl_pkey_new($options);
            $this->assertNotFalse($key,'Failed to generate a disposable RSA key.');
            $this->assertTrue(openssl_pkey_export($key,$pem,null,$options),'Failed to export the disposable RSA key.');
            file_put_contents($file,json_encode(['project_id'=>'fixture-fcm','client_email'=>'fixture@example.test','private_key'=>$pem]));
            config(['mobile_push.enabled'=>true,'mobile_push.service_account_file'=>$file]);
            Http::fake(['https://oauth2.googleapis.com/token'=>Http::response(['access_token'=>'fake-oauth'],200),
                'https://fcm.googleapis.com/*'=>Http::response(['name'=>'fake-message'],200)]);
            Queue::fake();
            $id=$this->item($this->actor,1);
            app(NotificationRealtime::class)->changed($this->actor);
            Queue::assertPushed(DeliverMobileInboxPush::class);
            app(MobilePush::class)->deliver(7);
            app(MobilePush::class)->deliver(7);
            Http::assertSentCount(2); // OAuth and one FCM request; no duplicate push.
            Http::assertSent(fn($request)=>str_contains($request->url(),'fcm.googleapis.com')
                && $request['message']['data']['notification_id']===$id
                && $request['message']['token']==='rotated-device-token'
                && $request['message']['notification']['title']==='Smart Developer ERP'
                && $request['message']['android']['notification']['tag']==='sde-inbox-'.$id.'-'.$request['message']['data']['revision']
                && $request['message']['android']['priority']==='high'
                && $request['message']['android']['notification']['channel_id']==='smart_developer_erp_alerts'
                && $request['message']['android']['notification']['sound']==='default'
                && $request['message']['android']['notification']['default_sound']===true
                && $request['message']['android']['notification']['notification_priority']==='PRIORITY_HIGH'
                && !str_contains($request->body(),'Private task contents'));
            $previousState=json_decode($access->fresh()->mobile_push_state,true);
            $this->postJson(self::BASE.'devices',['token'=>'rotated-device-token','platform'=>'android','notification_channel_version'=>3])->assertUnprocessable();
            $this->postJson(self::BASE.'devices',['token'=>'rotated-device-token','platform'=>'android','notification_channel_version'=>2])->assertOk();
            $state=json_decode($access->fresh()->mobile_push_state,true);
            $this->assertSame(2,$state['notification_channel_version']);
            $this->assertSame($previousState['projects'],$state['projects']);
            $this->assertSame($previousState['registered_at'],$state['registered_at']);
            app(MobilePush::class)->deliver(7);
            Http::assertSentCount(2); // Same installation upgrade did not replay.
            foreach (['urgent'=>'high','high'=>'high','medium'=>'medium','low'=>'normal'] as $priority=>$group) {
                $this->travel(2)->seconds();
                $next=$this->item($this->actor,1,null,$priority,'<b>Review site plan</b>',"Please review the updated plan.\n<em>Reply by Friday.</em>");
                app(MobilePush::class)->deliver(7);
                Http::assertSent(fn($request)=>str_contains($request->url(),'fcm.googleapis.com')
                    && $request['message']['data']['notification_id']===$next
                    && $request['message']['data']['priority']===$priority
                    && $request['message']['android']['notification']['channel_id']==='smart_developer_erp_priority_'.$group
                    && $request['message']['android']['notification']['visibility']==='PRIVATE'
                    && $request['message']['notification']['title']==='Review site plan'
                    && $request['message']['notification']['body']==='Please review the updated plan. Reply by Friday.'
                    && count($request['message']['data'])===4
                    && !str_contains($request->body(),'Unrelated internal metadata')
                    && !str_contains($request->body(),'Private task contents'));
            }
            Http::assertSentCount(6);
            $this->travel(2)->seconds();
            $this->item($this->actor,2,null,'urgent','Unauthorized coworker record','Do not deliver this');
            $this->item($this->actor,3,null,'urgent','Unauthorized foreign project record','Do not deliver this');
            app(MobilePush::class)->deliver(7);
            Http::assertSentCount(6); // No coworker or foreign project contents.
            $this->travel(2)->seconds();
            $longTitle=str_repeat('a',150);
            $longBody=str_repeat('b',250);
            $long=$this->item($this->actor,1,null,'medium',$longTitle,$longBody);
            app(MobilePush::class)->deliver(7);
            Http::assertSent(fn($request)=>str_contains($request->url(),'fcm.googleapis.com')
                && $request['message']['data']['notification_id']===$long
                && mb_strlen($request['message']['notification']['title'])===100
                && mb_strlen($request['message']['notification']['body'])===220);
            Http::assertSentCount(7);
            $this->deleteJson(self::BASE.'devices/current')->assertOk();
            $this->assertNull($access->fresh()->mobile_push_token);
            $this->postJson(self::BASE.'devices',['token'=>'new-token','platform'=>'android'])->assertOk();
            $this->postJson(self::BASE.'auth/logout')->assertOk();
            $this->assertNull(PersonalAccessToken::withTrashed()->find($access->id)->mobile_push_token);
            $this->assertNotNull(PersonalAccessToken::withTrashed()->find($access->id)->deleted_at);
        } finally { unlink($file); unlink($opensslConfig); }
    }
}
