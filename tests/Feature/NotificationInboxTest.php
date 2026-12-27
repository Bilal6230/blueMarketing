<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\EmployeeTaskNotification;
use App\Services\Communication\NotificationInbox;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class NotificationInboxTest extends TestCase
{
    private User $actor;
    private bool $taskPermission = true;
    private bool $approvalPermission = true;
    private bool $ccrApprovalPermission = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('projects', function (Blueprint $t) { $t->id(); $t->boolean('is_active'); $t->softDeletes(); });
        Schema::create('users', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('project_id'); $t->integer('status_id'); $t->softDeletes(); });
        Schema::create('roles', function (Blueprint $t) { $t->id(); $t->string('name'); $t->string('guard_name'); });
        Schema::create('model_has_roles', function (Blueprint $t) { $t->unsignedBigInteger('role_id'); $t->string('model_type'); $t->unsignedBigInteger('model_id'); });
        Schema::create('notifications', function (Blueprint $t) { $t->uuid('id')->primary(); $t->string('type'); $t->morphs('notifiable'); $t->text('data'); $t->timestamp('read_at')->nullable(); $t->timestamps(); });
        Schema::create('employee_tasks', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('assigned_to'); $t->unsignedBigInteger('employee_profile_id')->nullable(); $t->softDeletes(); });
        Schema::create('employee_profiles', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('user_id'); });
        Schema::create('daily_voucher_approvals', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('assigned_approver_id'); $t->unsignedBigInteger('submitted_by'); $t->string('voucher_type'); });
        DB::table('projects')->insert([['id'=>1,'is_active'=>1],['id'=>2,'is_active'=>1]]);
        DB::table('users')->insert([['id'=>7,'project_id'=>1,'status_id'=>1],['id'=>8,'project_id'=>1,'status_id'=>1]]);
        DB::table('employee_tasks')->insert([['id'=>10,'project_id'=>1,'assigned_to'=>7],['id'=>11,'project_id'=>1,'assigned_to'=>8]]);
        DB::table('daily_voucher_approvals')->insert(['id'=>20,'project_id'=>1,'assigned_approver_id'=>7,'submitted_by'=>8,'voucher_type'=>'CCR']);
        $this->actor = User::query()->findOrFail(7);
        $gate = new \Illuminate\Auth\Access\Gate($this->app, fn () => $this->actor);
        $gate->before(fn ($user, $ability) => match ($ability) {
            'read employee task' => $this->taskPermission,
            'voucher approver' => $this->approvalPermission,
            'finance ccr view', 'finance ccr approve', 'finance ccr reject' => $this->ccrApprovalPermission,
            default => false,
        });
        $this->app->instance(\Illuminate\Contracts\Auth\Access\Gate::class, $gate);
        Gate::clearResolvedInstance(\Illuminate\Contracts\Auth\Access\Gate::class);
    }

    private function item(int $n, array $data = [], int $owner = 7, string $type = EmployeeTaskNotification::class): string
    {
        $id = sprintf('00000000-0000-4000-8000-%012d', $n);
        DB::table('notifications')->insert(['id'=>$id,'type'=>$type,'notifiable_type'=>$this->actor->getMorphClass(),
            'notifiable_id'=>$owner,'data'=>json_encode($data + ['project_id'=>1,'task_id'=>10,'title'=>'Fixture','message'=>'Test','url'=>'https://example.invalid']),
            'created_at'=>now(),'updated_at'=>now()]);
        return $id;
    }

    public function test_n01_authorized_count_and_pagination_ignore_foreign_and_unknown_rows(): void
    {
        for ($i=1;$i<=12;$i++) $this->item($i);
        $this->item(13, [], 8);
        $this->item(14, ['project_id'=>2]);
        $this->item(15, ['task_id'=>11]);
        $this->item(16, [], 7, 'Unknown');
        $this->item(17, ['approval_id'=>20], 7, 'App\\Notifications\\DailyVoucherApprovalRequested');
        $inbox = app(NotificationInbox::class);
        $page = $inbox->listing($this->actor,1,1,10,'all');
        $this->assertSame(13,$page['unread_count']);
        $this->assertCount(10,$page['data']);
        $this->assertSame(13,$page['total']);
        $this->assertCount(3,$inbox->listing($this->actor,1,2,10,'all')['data']);
        $this->assertStringNotContainsString('example.invalid',json_encode($page));
        $this->assertSame(13,$inbox->unreadCount($this->actor,1));
    }

    public function test_n01_read_unread_and_read_all_are_idempotent_and_scoped(): void
    {
        $id=$this->item(1);
        $foreign=$this->item(2,[],8);
        $this->item(3,['task_id'=>11]);
        $inbox=app(NotificationInbox::class);
        $inbox->update($this->actor,1,$id,true);
        $first=DB::table('notifications')->where('id',$id)->value('read_at');
        $this->assertNotNull($first);
        $inbox->update($this->actor,1,$id,true);
        $this->assertSame($first,DB::table('notifications')->where('id',$id)->value('read_at'));
        $this->assertSame(0,$inbox->unreadCount($this->actor,1));
        $inbox->update($this->actor,1,$id,false);
        $this->assertSame(1,$inbox->readAll($this->actor,1));
        $this->assertSame(0,$inbox->readAll($this->actor,1));
        $this->assertNull(DB::table('notifications')->where('id',$foreign)->value('read_at'));
    }

    public function test_n01_revoked_permissions_and_reassignment_hide_history_without_deletion(): void
    {
        $this->item(1);
        $this->item(2,['approval_id'=>20],7,'App\\Notifications\\DailyVoucherApprovalRequested');
        $inbox=app(NotificationInbox::class);
        $this->assertSame(2,$inbox->unreadCount($this->actor,1));
        $this->taskPermission=false;
        $this->approvalPermission=false;
        $this->assertSame(0,$inbox->unreadCount($this->actor,1));
        $this->taskPermission=true;
        DB::table('employee_tasks')->where('id',10)->update(['assigned_to'=>8]);
        $this->assertSame(0,$inbox->unreadCount($this->actor,1));
        $this->assertDatabaseCount('notifications',2);
    }

    public function test_voucher_inbox_uses_exact_approval_series_not_just_any_finance_grant(): void
    {
        $this->approvalPermission=false;
        $this->ccrApprovalPermission=true;
        $type='App\\Notifications\\DailyVoucherApprovalRequested';
        $this->item(1,['approval_id'=>20],7,$type);
        $inbox=app(NotificationInbox::class);
        $this->assertSame(1,$inbox->unreadCount($this->actor,1));
        DB::table('daily_voucher_approvals')->where('id',20)->update(['voucher_type'=>'DR']);
        $this->assertSame(0,$inbox->unreadCount($this->actor,1));
        DB::table('daily_voucher_approvals')->where('id',20)->update(['voucher_type'=>'unknown']);
        $this->assertSame(0,$inbox->unreadCount($this->actor,1));
    }

    public function test_n01_foreign_notification_mutation_denied(): void
    {
        $id=$this->item(1,[],8);
        try {
            app(NotificationInbox::class)->update($this->actor,1,$id,true);
            $this->fail('Expected denial');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(404,$e->getStatusCode());
        }
        $this->assertNull(DB::table('notifications')->where('id',$id)->value('read_at'));
    }

    public function test_n01_foreign_project_denied(): void
    {
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(NotificationInbox::class)->unreadCount($this->actor,2);
    }

    public function test_n01_inactive_actor_denied(): void
    {
        $this->actor->status_id=0;
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(NotificationInbox::class)->unreadCount($this->actor,1);
    }

    private function realtimeFixture(): \App\Services\Communication\NotificationRealtime
    {
        config(['broadcasting.default'=>'pusher','broadcasting.connections.pusher'=>[
            'key'=>'fixture-key','secret'=>'fixture-secret','app_id'=>'123','options'=>['cluster'=>'ap2']]]);
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        \Illuminate\Support\Facades\Http::fake(['https://api-ap2.pusher.com/*'=>\Illuminate\Support\Facades\Http::response([])]);
        return app(\App\Services\Communication\NotificationRealtime::class);
    }

    public function test_n06a_voucher_sync_is_opaque_scoped_and_after_commit(): void
    {
        $realtime=$this->realtimeFixture();
        DB::table('users')->insert(['id'=>9,'project_id'=>2,'status_id'=>1]);
        $other=User::query()->findOrFail(8);
        $foreign=User::query()->findOrFail(9);
        $expected=[$realtime->bootstrap($this->actor,1)['channel'],$realtime->bootstrap($other,1)['channel']];
        $foreignChannel=$realtime->bootstrap($foreign,2)['channel'];
        DB::beginTransaction();
        $realtime->voucherChanged(1);
        \Illuminate\Support\Facades\Http::assertNothingSent();
        DB::rollBack();
        \Illuminate\Support\Facades\Http::assertNothingSent();
        DB::transaction(function () use ($realtime) {
            $realtime->voucherChanged(1);
            \Illuminate\Support\Facades\Http::assertNothingSent();
        });
        \Illuminate\Support\Facades\Http::assertSentCount(1);
        \Illuminate\Support\Facades\Http::assertSent(function ($request) use ($expected,$foreignChannel) {
            $body=json_decode($request->body(),true);
            return $body['name']==='module.changed' && $body['data']==='{"module":"finance"}'
                && count($body['channels'])===2 && !array_diff($expected,$body['channels'])
                && !in_array($foreignChannel,$body['channels'],true);
        });
        $this->assertDatabaseCount('notifications',0);
    }

    public function test_n07_attendance_notification_deduplicates_and_rechecks_source_access(): void
    {
        config(['broadcasting.default'=>'null']);
        Schema::table('users', function (Blueprint $t) { $t->string('name')->nullable(); });
        Schema::create('punches', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('user_id')->nullable();
            $t->unsignedBigInteger('employee_profile_id')->nullable();
            $t->timestamp('punch_in'); $t->timestamp('punch_out')->nullable(); $t->timestamps();
        });
        $gate=app(\Illuminate\Contracts\Auth\Access\Gate::class);
        $allowed=true;
        $gate->before(function ($user,$ability) use (&$allowed) {
            return $ability==='read attendance' ? $allowed : null;
        });
        // Existing fixture gate denies unspecified abilities; install a focused gate.
        $gate=new \Illuminate\Auth\Access\Gate($this->app,fn()=> $this->actor);
        $gate->before(function ($user,$ability) use (&$allowed) { return $ability==='read attendance' && $allowed; });
        $this->app->instance(\Illuminate\Contracts\Auth\Access\Gate::class,$gate);
        Gate::clearResolvedInstance(\Illuminate\Contracts\Auth\Access\Gate::class);
        $punch=\App\Models\Punch::create(['project_id'=>1,'user_id'=>7,'punch_in'=>now()]);
        $service=app(\App\Services\Communication\AttendanceNotifications::class);
        DB::beginTransaction();
        $service->recorded($punch,'in');
        DB::rollBack();
        $this->assertDatabaseCount('notifications',0);
        $service->recorded($punch,'in');
        $service->recorded($punch,'in');
        $this->assertDatabaseCount('notifications',1);
        $punch->update(['punch_out'=>now()]);
        $service->recorded($punch,'out');
        $service->recorded($punch,'out');
        $this->assertDatabaseCount('notifications',2);
        $inbox=app(NotificationInbox::class);
        $this->assertSame(2,$inbox->unreadCount($this->actor,1));
        $this->assertSame(0,$inbox->unreadCount(User::findOrFail(8),1));
        $allowed=false;
        $this->assertSame(0,$inbox->unreadCount($this->actor,1));
    }

    public function test_n08_task_sync_targets_owners_and_reviewers_after_commit(): void
    {
        $realtime=$this->realtimeFixture();
        DB::table('users')->insert([
            ['id'=>9,'project_id'=>1,'status_id'=>1],
            ['id'=>10,'project_id'=>2,'status_id'=>1],
            ['id'=>11,'project_id'=>1,'status_id'=>0],
            ['id'=>12,'project_id'=>1,'status_id'=>1],
        ]);
        $gate=new \Illuminate\Auth\Access\Gate($this->app,fn()=> $this->actor);
        $gate->before(fn($user,$ability)=>match($ability) {
            'read employee task'=>(int)$user->id!==12,
            'update employee task'=>in_array((int)$user->id,[8,10],true),
            default=>false,
        });
        $this->app->instance(\Illuminate\Contracts\Auth\Access\Gate::class,$gate);
        Gate::clearResolvedInstance(\Illuminate\Contracts\Auth\Access\Gate::class);
        Schema::table('employee_profiles',fn(Blueprint $t)=>$t->boolean('is_active')->default(true));
        DB::table('employee_profiles')->insert(['id'=>20,'project_id'=>1,'user_id'=>7]);
        Schema::create('pending_updates',function(Blueprint $t){
            $t->id();$t->string('table_name');$t->unsignedBigInteger('record_id');$t->json('new_values');$t->string('status');
        });
        DB::table('pending_updates')->insert(['table_name'=>\App\Support\Crm\TaskTeamAccess::TYPE,'record_id'=>1,'status'=>'approved',
            'new_values'=>json_encode(['manager_id'=>8,'project_id'=>1,'employee_profile_ids'=>[20]])]);
        $expected=[$realtime->bootstrap($this->actor,1)['channel'],
            $realtime->bootstrap(User::findOrFail(8),1)['channel']];
        DB::beginTransaction();
        $realtime->taskChanged(1,[7,11,12]);
        \Illuminate\Support\Facades\Http::assertNothingSent();
        DB::rollBack();
        \Illuminate\Support\Facades\Http::assertNothingSent();
        DB::transaction(function() use ($realtime) {
            $realtime->taskChanged(1,[7,11,12]);
            \Illuminate\Support\Facades\Http::assertNothingSent();
        });
        \Illuminate\Support\Facades\Http::assertSentCount(1);
        \Illuminate\Support\Facades\Http::assertSent(function($request) use ($expected) {
            $body=json_decode($request->body(),true);
            return $body['name']==='module.changed' && $body['data']==='{"module":"tasks"}'
                && count($body['channels'])===2 && !array_diff($expected,$body['channels']);
        });
        $this->assertDatabaseCount('notifications',0);
    }

    public function test_recurrence_and_plot_model_changes_are_typed_scoped_and_committed_only(): void
    {
        $realtime=$this->realtimeFixture();
        DB::table('users')->insert([
            ['id'=>9,'project_id'=>1,'status_id'=>1],
            ['id'=>10,'project_id'=>2,'status_id'=>1],
            ['id'=>11,'project_id'=>1,'status_id'=>0],
        ]);
        DB::table('roles')->insert(['id'=>1,'name'=>'admin','guard_name'=>'web']);
        DB::table('model_has_roles')->insert(['role_id'=>1,'model_type'=>User::class,'model_id'=>7]);
        $gate=new \Illuminate\Auth\Access\Gate($this->app,fn()=> $this->actor);
        $gate->before(fn($user,$ability)=>match($ability){
            'create employee task','update employee task','read plot'=>in_array((int)$user->id,[7,10,11],true),
            default=>false,
        });
        $this->app->instance(\Illuminate\Contracts\Auth\Access\Gate::class,$gate);
        Gate::clearResolvedInstance(\Illuminate\Contracts\Auth\Access\Gate::class);
        Schema::create('employee_task_recurrences', function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('project_id');$t->string('title');$t->timestamps();
        });
        Schema::create('plots',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('project_id');$t->string('name');$t->timestamps();$t->softDeletes();
        });
        DB::beginTransaction();
        \App\Models\EmployeeTaskRecurrence::create(['project_id'=>1,'title'=>'Never published']);
        \App\Models\Plot::create(['project_id'=>1,'name'=>'Never published']);
        \Illuminate\Support\Facades\Http::assertNothingSent();
        DB::rollBack();
        \Illuminate\Support\Facades\Http::assertNothingSent();
        DB::transaction(function(){
            \App\Models\EmployeeTaskRecurrence::create(['project_id'=>1,'title'=>'Private schedule']);
            \App\Models\Plot::create(['project_id'=>1,'name'=>'Private plot']);
            \Illuminate\Support\Facades\Http::assertNothingSent();
        });
        \Illuminate\Support\Facades\Http::assertSentCount(2);
        $expected=[$realtime->bootstrap($this->actor,1)['channel']];
        $topics=[];
        foreach(\Illuminate\Support\Facades\Http::recorded() as [$request,$response]){
            $body=json_decode($request->body(),true);
            $this->assertSame('module.changed',$body['name']);
            $this->assertSame($expected,$body['channels']);
            $metadata=json_decode($body['data'],true);
            $this->assertSame(['module'],array_keys($metadata));
            $topics[]=$metadata['module'];
            $this->assertStringNotContainsString('Private',$request->body());
        }
        $this->assertEqualsCanonicalizing(['recurrences','plots'],$topics);
    }

    public function test_branding_media_reset_invalidation_is_global_and_opaque_after_commit(): void
    {
        $realtime=$this->realtimeFixture();
        DB::table('users')->insert([
            ['id'=>9,'project_id'=>2,'status_id'=>1],
            ['id'=>10,'project_id'=>2,'status_id'=>0],
        ]);
        DB::table('users')->where('id',8)->update(['deleted_at'=>now()]);
        Schema::create('settings',function(Blueprint $t){
            $t->id();$t->string('key')->unique();$t->text('value');$t->string('name');$t->string('type');
            $t->string('category');$t->timestamps();$t->softDeletes();
        });
        DB::beginTransaction();
        \App\Support\EmployeeAppBranding::reset('error');
        \Illuminate\Support\Facades\Http::assertNothingSent();
        DB::rollBack();
        \Illuminate\Support\Facades\Http::assertNothingSent();
        DB::transaction(function(){\App\Support\EmployeeAppBranding::reset('error');});
        $channels=[$realtime->bootstrap($this->actor,1)['channel'],$realtime->bootstrap(User::findOrFail(9),2)['channel']];
        \Illuminate\Support\Facades\Http::assertSentCount(1);
        \Illuminate\Support\Facades\Http::assertSent(function($request)use($channels){
            $body=json_decode($request->body(),true);
            return $body['name']==='module.changed'&&$body['data']==='{"module":"branding"}'
                &&$body['channels']===$channels;
        });
    }

    public function test_n10_lead_decision_history_is_scoped_to_requester_and_project(): void
    {
        Schema::create('leads',function(Blueprint $t){$t->id();$t->unsignedBigInteger('project_id');$t->boolean('is_active');});
        Schema::create('pending_updates',function(Blueprint $t){
            $t->id();$t->string('table_name');$t->unsignedBigInteger('record_id');
            $t->unsignedBigInteger('submitted_by');$t->string('status');
        });
        DB::table('leads')->insert([['id'=>30,'project_id'=>1,'is_active'=>1],['id'=>31,'project_id'=>2,'is_active'=>1]]);
        DB::table('pending_updates')->insert([
            ['id'=>40,'table_name'=>'leads','record_id'=>30,'submitted_by'=>7,'status'=>'rejected'],
            ['id'=>41,'table_name'=>'leads','record_id'=>31,'submitted_by'=>7,'status'=>'approved'],
        ]);
        $allowed=true;
        $gate=new \Illuminate\Auth\Access\Gate($this->app,fn()=> $this->actor);
        $gate->before(function($user,$ability) use (&$allowed){return $ability==='lead search' && $allowed;});
        $this->app->instance(\Illuminate\Contracts\Auth\Access\Gate::class,$gate);
        Gate::clearResolvedInstance(\Illuminate\Contracts\Auth\Access\Gate::class);
        $type='App\\Notifications\\LeadApprovalRecorded';
        $this->item(1,['pending_id'=>40,'event'=>'lead.rejected'],7,$type);
        $this->item(2,['pending_id'=>41,'event'=>'lead.approved'],7,$type);
        $this->item(3,['pending_id'=>40,'event'=>'lead.rejected'],8,$type);
        $this->item(4,['pending_id'=>40,'event'=>'lead.approved'],7,$type);
        $inbox=app(NotificationInbox::class);
        $result=$inbox->listing($this->actor,1,1,10,'all',['modules'=>['crm']]);
        $this->assertSame(1,$result['total']);
        $this->assertSame('lead.rejected',$result['data'][0]['event']);
        $this->assertSame(0,$inbox->unreadCount(User::findOrFail(8),1));
        $allowed=false;
        $this->assertSame(0,$inbox->unreadCount($this->actor,1));
    }

    public function test_n11_payroll_history_is_source_scoped_and_permission_checked(): void
    {
        Schema::create('employee_payroll_runs',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('project_id');$t->unsignedBigInteger('created_by');
        });
        Schema::create('employee_payroll_run_audits',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('project_id');$t->unsignedBigInteger('payroll_run_id');$t->string('action');
        });
        DB::table('employee_payroll_runs')->insert([
            ['id'=>50,'project_id'=>1,'created_by'=>7],['id'=>51,'project_id'=>2,'created_by'=>7],
        ]);
        DB::table('employee_payroll_run_audits')->insert([
            ['id'=>60,'project_id'=>1,'payroll_run_id'=>50,'action'=>'approved'],
            ['id'=>61,'project_id'=>2,'payroll_run_id'=>51,'action'=>'approved'],
            ['id'=>62,'project_id'=>1,'payroll_run_id'=>50,'action'=>'snapshot_created'],
        ]);
        $allowed=true;
        $gate=new \Illuminate\Auth\Access\Gate($this->app,fn()=> $this->actor);
        $gate->before(function($user,$ability) use (&$allowed){
            return $allowed && ($ability==='read payroll' || ($ability==='approve payroll' && (int)$user->id===8));
        });
        $this->app->instance(\Illuminate\Contracts\Auth\Access\Gate::class,$gate);
        Gate::clearResolvedInstance(\Illuminate\Contracts\Auth\Access\Gate::class);
        config(['broadcasting.default'=>'null']);
        $service=app(\App\Services\Communication\ErpApprovalNotifications::class);
        DB::beginTransaction();
        $service->recorded('payroll',1,60);
        DB::rollBack();
        $this->assertDatabaseCount('notifications',0);
        $service->recorded('payroll',1,60);
        $service->recorded('payroll',1,60);
        $service->recorded('payroll',1,61);
        $service->recorded('payroll',1,62);
        $this->assertDatabaseCount('notifications',2);
        $inbox=app(NotificationInbox::class);
        $this->assertSame(1,$inbox->unreadCount($this->actor,1));
        $this->assertSame(1,$inbox->unreadCount(User::findOrFail(8),1));
        $allowed=false;
        $this->assertSame(0,$inbox->unreadCount($this->actor,1));
    }

    public function test_n11b_legacy_finance_ownership_uses_source_not_payload(): void
    {
        Schema::create('project_head_subheads',function(Blueprint $t){$t->id();$t->unsignedBigInteger('project_id');});
        Schema::create('ledgers',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('project_head_subheads_id');
            $t->unsignedBigInteger('customer_ledger_id')->nullable();$t->string('type');
        });
        Schema::create('customer_ledger',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('project_id');$t->string('transaction_type');
        });
        Schema::create('draft_ledgers',function(Blueprint $t){$t->id();$t->unsignedBigInteger('project_id');});
        DB::table('project_head_subheads')->insert([['id'=>1,'project_id'=>1],['id'=>2,'project_id'=>2]]);
        DB::table('customer_ledger')->insert([['id'=>1,'project_id'=>1,'transaction_type'=>'CP'],['id'=>2,'project_id'=>2,'transaction_type'=>'CR']]);
        DB::table('ledgers')->insert([
            ['id'=>1,'project_head_subheads_id'=>1,'customer_ledger_id'=>1,'type'=>'CP'],
            ['id'=>2,'project_head_subheads_id'=>1,'customer_ledger_id'=>2,'type'=>'CP'],
            ['id'=>3,'project_head_subheads_id'=>2,'customer_ledger_id'=>null,'type'=>'JV'],
        ]);
        DB::table('draft_ledgers')->insert(['id'=>1,'project_id'=>2]);
        $source=fn($table,$id,$project)=>\App\Services\Communication\LegacyFinanceApprovalAccess::source(
            (object)['table_name'=>$table,'record_id'=>$id,'new_values'=>['project_id'=>$project]],$project);
        $this->assertSame('dr',$source('ledgers',1,1));
        $this->assertNull($source('ledgers',1,2));
        $this->assertNull($source('ledgers',2,1));
        $this->assertNull($source('ledgers',3,1));
        $this->assertSame('jv',$source('ledgers',3,2));
        $this->assertNull($source('customer_ledger',2,1));
        $this->assertNull($source('draft_ledgers',1,1));
        $this->assertSame('draft',$source('draft_ledgers',1,2));
        $this->assertNull($source('users',7,1));
    }

    public function test_n09_erp_module_invalidation_batches_and_excludes_revoked_users(): void
    {
        $realtime=$this->realtimeFixture();
        $users=[];
        for($id=100;$id<205;$id++) $users[]=['id'=>$id,'project_id'=>1,'status_id'=>1];
        $users[]=['id'=>205,'project_id'=>2,'status_id'=>1];
        $users[]=['id'=>206,'project_id'=>1,'status_id'=>0];
        DB::table('users')->insert($users);
        DB::table('users')->where('id',204)->update(['deleted_at'=>now()]);
        $gate=new \Illuminate\Auth\Access\Gate($this->app,fn()=> $this->actor);
        $gate->before(fn($user,$ability)=>$ability==='read payroll' && (int)$user->id!==103);
        $this->app->instance(\Illuminate\Contracts\Auth\Access\Gate::class,$gate);
        Gate::clearResolvedInstance(\Illuminate\Contracts\Auth\Access\Gate::class);
        DB::beginTransaction();
        $realtime->erpChanged(1,'read payroll');
        DB::rollBack();
        \Illuminate\Support\Facades\Http::assertNothingSent();
        DB::transaction(function()use($realtime){
            $realtime->erpChanged(1,'read payroll');
            \Illuminate\Support\Facades\Http::assertNothingSent();
        });
        \Illuminate\Support\Facades\Http::assertSentCount(2);
        $channels=[];
        foreach(\Illuminate\Support\Facades\Http::recorded() as [$request,$response]){
            $body=json_decode($request->body(),true);
            $this->assertSame('module.changed',$body['name']);
            $this->assertSame('{"module":"payroll"}',$body['data']);
            $this->assertLessThanOrEqual(100,count($body['channels']));
            $channels=array_merge($channels,$body['channels']);
        }
        $expected=User::query()->where('project_id',1)->where('status_id',1)->whereNull('deleted_at')
            ->where('id','!=',103)->get()->map(fn($user)=>$realtime->bootstrap($user,1)['channel'])->all();
        $this->assertCount(count($expected),array_unique($channels));
        $this->assertEqualsCanonicalizing($expected,$channels);
        $this->assertDatabaseCount('notifications',0);
    }

    public function test_n09_mixed_inbox_recovers_after_provider_unavailable_without_cross_project_leak(): void
    {
        $this->realtimeFixture();
        \Illuminate\Support\Facades\Http::fake(['https://api-ap2.pusher.com/*'=>\Illuminate\Support\Facades\Http::response([],503)]);
        $this->item(1);
        $this->item(2,['project_id'=>2]);
        $this->item(3,[],8);
        $this->item(4,['approval_id'=>20],7,'App\\Notifications\\DailyVoucherApprovalRequested');
        app(\App\Services\Communication\NotificationRealtime::class)->changed($this->actor);
        $inbox=app(NotificationInbox::class);
        $result=$inbox->listing($this->actor,1,1,10,'all');
        $this->assertSame(2,$result['unread_count']);
        $this->assertEqualsCanonicalizing(['tasks','finance'],array_column($result['data'],'module'));
        $this->assertSame(2,$inbox->readAll($this->actor,1));
        $this->assertSame(0,$inbox->unreadCount($this->actor,1));
        $this->assertDatabaseCount('notifications',4);
        $this->assertNull(DB::table('notifications')->where('notifiable_id',8)->value('read_at'));
    }

    public function test_n02_disabled_configuration_never_publishes(): void
    {
        $realtime=$this->realtimeFixture();
        config(['broadcasting.default'=>'null']);
        $this->assertSame(['enabled'=>false],$realtime->bootstrap($this->actor,1));
        $realtime->changed($this->actor);
        \Illuminate\Support\Facades\Http::assertNothingSent();
    }

    public function test_n02_private_channel_signature_and_no_secret_disclosure(): void
    {
        $realtime=$this->realtimeFixture();
        $data=$realtime->bootstrap($this->actor,1);
        $this->assertTrue($data['enabled']);
        $this->assertStringNotContainsString('fixture-secret',json_encode($data));
        $this->assertStringStartsWith('private-inbox-',$data['channel']);
        $this->assertSame(['auth'=>'fixture-key:'.hash_hmac('sha256','123.456:'.$data['channel'],'fixture-secret')],
            $realtime->authorizeChannel($this->actor,1,'123.456',$data['channel']));
        $other=User::query()->findOrFail(8);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $realtime->authorizeChannel($other,1,'123.456',$data['channel']);
    }

    public function test_n02_malformed_socket_and_inactive_actor_denied(): void
    {
        $realtime=$this->realtimeFixture();
        $channel=$realtime->bootstrap($this->actor,1)['channel'];
        try {
            $realtime->authorizeChannel($this->actor,1,'123.456:other',$channel);
            $this->fail('Expected denial');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403,$e->getStatusCode());
        }
        $this->actor->status_id=0;
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $realtime->authorizeChannel($this->actor,1,'123.456',$channel);
    }

    public function test_n02_publish_after_commit_and_rollback_suppression(): void
    {
        $realtime=$this->realtimeFixture();
        DB::beginTransaction();
        $realtime->changed($this->actor);
        \Illuminate\Support\Facades\Http::assertNothingSent();
        DB::rollBack();
        \Illuminate\Support\Facades\Http::assertNothingSent();
        DB::transaction(function () use ($realtime) {
            $realtime->changed($this->actor);
            \Illuminate\Support\Facades\Http::assertNothingSent();
        });
        \Illuminate\Support\Facades\Http::assertSentCount(1);
        $channel=$realtime->bootstrap($this->actor,1)['channel'];
        \Illuminate\Support\Facades\Http::assertSent(function ($request) use ($channel) {
            $body=$request->body();
            $data=json_decode($body,true);
            parse_str(parse_url($request->url(),PHP_URL_QUERY),$params);
            $signature=$params['auth_signature'] ?? '';
            unset($params['auth_signature']);
            ksort($params);
            return $data===['name'=>'inbox.changed','channels'=>[$channel],'data'=>'{}']
                && ($params['body_md5']??null)===md5($body)
                && hash_equals(hash_hmac('sha256',"POST\n/apps/123/events\n".http_build_query($params,'','&',PHP_QUERY_RFC3986),'fixture-secret'),$signature);
        });
    }

    public function test_n02_provider_failure_preserves_committed_notification(): void
    {
        $realtime=$this->realtimeFixture();
        \Illuminate\Support\Facades\Http::fake(['https://api-ap2.pusher.com/*'=>\Illuminate\Support\Facades\Http::response([],503)]);
        DB::transaction(function () use ($realtime) {
            $this->item(1);
            $realtime->changed($this->actor);
        });
        $this->assertDatabaseCount('notifications',1);
        \Illuminate\Support\Facades\Http::assertSentCount(1);
    }

    public function test_n05_priority_summary_is_authorized_and_independent_of_page(): void
    {
        $urgent=$this->item(1,['priority'=>'urgent']);
        DB::table('notifications')->where('id',$urgent)->update(['created_at'=>now()->subDay()]);
        for ($i=2;$i<=15;$i++) $this->item($i,['priority'=>'low']);
        $this->item(16,['priority'=>'urgent'],8);
        $inbox=app(NotificationInbox::class);
        $result=$inbox->listing($this->actor,1,1,10,'all');
        $this->assertSame('urgent',$result['highest_unread_priority']);
        $this->assertCount(15,$result['recent_alerts']);
        $this->assertSame('low',$result['data'][0]['priority']);
        $inbox->update($this->actor,1,$urgent,true);
        $this->assertSame('low',$inbox->listing($this->actor,1,1,10,'unread')['highest_unread_priority']);
        $inbox->readAll($this->actor,1);
        $this->assertNull($inbox->listing($this->actor,1,1,10,'all')['highest_unread_priority']);
    }

    public function test_n05_unknown_priority_defaults_to_medium(): void
    {
        $this->item(1,['priority'=>'invalid']);
        $result=app(NotificationInbox::class)->listing($this->actor,1,1,10,'all');
        $this->assertSame('medium',$result['data'][0]['priority']);
        $this->assertSame('medium',$result['highest_unread_priority']);
    }

    public function test_notification_event_and_chronological_order_are_authoritative(): void
    {
        $old=$this->item(1,['priority'=>'urgent','type'=>'task.completed']);
        DB::table('notifications')->where('id',$old)->update(['created_at'=>now()->subMinute()]);
        $new=$this->item(2,['priority'=>'low','type'=>'unregistered']);
        $rows=app(NotificationInbox::class)->listing($this->actor,1,1,10,'all')['data'];
        $this->assertSame($new,$rows[0]['id']);
        $this->assertSame('task.assigned',$rows[0]['event']);
        $this->assertSame($old,$rows[1]['id']);
        $this->assertSame('task.completed',$rows[1]['event']);
    }

    public function test_task_revision_activity_moves_old_notification_to_top(): void
    {
        $old=$this->item(1,['type'=>'task.updated','revision'=>'revision-2','activity_at'=>now()->addMinute()->utc()->format('Y-m-d\TH:i:s.u\Z')]);
        DB::table('notifications')->where('id',$old)->update(['created_at'=>now()->subDay()]);
        $this->item(2);
        $rows=app(NotificationInbox::class)->listing($this->actor,1,1,10,'all')['data'];
        $this->assertSame($old,$rows[0]['id']);
        $this->assertSame('revision-2',$rows[0]['revision']);
        $this->assertSame('task.updated',$rows[0]['event']);
        $this->assertStringContainsString('highlight_task=10',$rows[0]['url']);
    }

    public function test_n04_filters_preserve_global_unread_count_and_authorization(): void
    {
        $this->item(1,['priority'=>'urgent','title'=>'Urgent review']);
        $this->item(2,['priority'=>'low','title'=>'Other task']);
        $this->item(3,['priority'=>'urgent','title'=>'Urgent foreign'],8);
        $inbox=app(NotificationInbox::class);
        $result=$inbox->listing($this->actor,1,1,10,'all',['modules'=>['tasks'],'priorities'=>['urgent'],'search'=>'review','statuses'=>['unread']]);
        $this->assertSame(1,$result['total']);
        $this->assertSame(2,$result['unread_count']);
        $this->assertSame('Urgent review',$result['data'][0]['title']);
        $this->assertSame(0,$inbox->listing($this->actor,1,1,10,'all',['modules'=>['finance']])['total']);
        $this->assertSame(0,$inbox->listing($this->actor,1,1,10,'all',['from'=>now()->addDays(2)->format('Y-m-d')])['total']);
    }

    public function test_n06_decision_visible_only_to_original_submitter_without_approver_permission(): void
    {
        $this->approvalPermission=false;
        DB::table('daily_voucher_approvals')->where('id',20)->update(['submitted_by'=>7]);
        $type='App\\Notifications\\DailyVoucherApprovalDecided';
        $this->item(1,['approval_id'=>20,'event'=>'voucher.rejected'],7,$type);
        $this->item(2,['approval_id'=>20,'event'=>'voucher.approved'],8,$type);
        $this->item(3,['approval_id'=>20,'event'=>'unknown'],7,$type);
        $inbox=app(NotificationInbox::class);
        $rows=$inbox->listing($this->actor,1,1,10,'all')['data'];
        $this->assertCount(1,$rows);
        $this->assertSame('voucher.rejected',$rows[0]['event']);
        $this->assertSame('high',$rows[0]['priority']);
        $this->assertSame(route('notifications.center',[],false),$rows[0]['url']);
        $this->assertSame(0,$inbox->unreadCount(User::findOrFail(8),1));
    }
}
