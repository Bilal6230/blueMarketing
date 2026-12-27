<?php

namespace Tests\Feature;

use App\Models\{EmployeeTask,ServiceIntegration,User};
use App\Services\Assistant\{AssistantSettings,AssistantAccess};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Gate,Http,Schema};
use Tests\TestCase;

final class AssistantChatHistoryTest extends TestCase
{
    private User $admin;
    private User $employee;
    private bool $employeeTaskAccess=true;
    private array $extraPermissions=[];
    private const BASE='/admin/erp-assistant/';

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('sqlite',config('database.default'));
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        config(['broadcasting.default'=>'null','mobile_push.enabled'=>false,'cache.default'=>'array']);
        Schema::create('projects',fn(Blueprint $t)=>[$t->id(),$t->string('project'),$t->boolean('is_active'),$t->softDeletes()]);
        Schema::create('users',function(Blueprint $t){$t->id();$t->string('name');$t->string('email');$t->string('password')->nullable();$t->rememberToken();$t->unsignedBigInteger('project_id');$t->integer('status_id');$t->timestamps();$t->softDeletes();});
        Schema::create('roles',fn(Blueprint $t)=>[$t->id(),$t->string('name'),$t->string('guard_name')]);
        Schema::create('model_has_roles',fn(Blueprint $t)=>[$t->unsignedBigInteger('role_id'),$t->string('model_type'),$t->unsignedBigInteger('model_id')]);
        Schema::create('permissions',fn(Blueprint $t)=>[$t->id(),$t->string('name'),$t->string('guard_name'),$t->timestamps()]);
        Schema::create('model_has_permissions',fn(Blueprint $t)=>[$t->unsignedBigInteger('permission_id'),$t->string('model_type'),$t->unsignedBigInteger('model_id')]);
        Schema::create('role_has_permissions',fn(Blueprint $t)=>[$t->unsignedBigInteger('permission_id'),$t->unsignedBigInteger('role_id')]);
        Schema::create('employee_profiles',function(Blueprint $t){$t->id();$t->unsignedBigInteger('project_id');$t->unsignedBigInteger('user_id')->nullable();$t->string('name');$t->string('employee_code');$t->boolean('is_active');});
        Schema::create('employee_tasks',function(Blueprint $t){
            $t->id();foreach(['project_id','assigned_to','employee_profile_id','created_by','recurrence_id','timer_actor_id'] as $key)$t->unsignedBigInteger($key)->nullable();
            $t->string('title');$t->text('description')->nullable();$t->string('priority')->default('medium');$t->string('status')->default('new');
            foreach(['start_date','due_date'] as $key)$t->date($key)->nullable();
            foreach(['completed_at','scheduled_for','timer_started_at'] as $key)$t->dateTime($key)->nullable();
            $t->text('completion_note')->nullable();$t->json('execution_history')->nullable();$t->integer('tracked_seconds')->default(0);
            $t->timestamps();$t->softDeletes();
        });
        Schema::create('employee_task_recurrences',function(Blueprint $t){
            $t->id();foreach(['project_id','assigned_to','employee_profile_id','created_by'] as $key)$t->unsignedBigInteger($key)->nullable();
            $t->string('title');$t->text('description')->nullable();$t->string('priority');$t->integer('repeat_every');$t->string('repeat_unit');
            $t->integer('due_after_days');$t->dateTime('next_run_at');$t->dateTime('ends_at')->nullable();$t->dateTime('last_run_at')->nullable();$t->boolean('is_active');$t->timestamps();
        });
        Schema::create('notifications',fn(Blueprint $t)=>[$t->uuid('id')->primary(),$t->string('type'),$t->morphs('notifiable'),$t->text('data'),$t->timestamp('read_at')->nullable(),$t->timestamps()]);
        (require database_path('migrations/2026_12_15_120000_create_service_integrations_table.php'))->up();
        (require database_path('migrations/2026_12_27_080000_create_ai_chat_tables.php'))->up();
        DB::table('projects')->insert([['id'=>1,'project'=>'A','is_active'=>1],['id'=>2,'project'=>'B','is_active'=>1],['id'=>3,'project'=>'Inactive','is_active'=>0]]);
        DB::table('users')->insert([['id'=>1,'name'=>'Super Admin','email'=>'admin@example.test','project_id'=>1,'status_id'=>1],['id'=>2,'name'=>'QA Sales Officer','email'=>'qa@example.test','project_id'=>1,'status_id'=>1]]);
        DB::table('roles')->insert([['id'=>1,'name'=>'superadmin','guard_name'=>'web'],['id'=>2,'name'=>'sales','guard_name'=>'web']]);
        DB::table('model_has_roles')->insert([['role_id'=>1,'model_type'=>User::class,'model_id'=>1],['role_id'=>2,'model_type'=>User::class,'model_id'=>2]]);
        (require database_path('migrations/2026_12_27_070000_register_robin_assistant_permission.php'))->up();
        // Existing assistant workflows use an explicitly authorized sales role.
        DB::table('role_has_permissions')->insert(['role_id'=>2,'permission_id'=>DB::table('permissions')->where('name',AssistantAccess::PERMISSION)->value('id')]);
        DB::table('employee_profiles')->insert([
            ['id'=>11,'project_id'=>1,'user_id'=>2,'name'=>'QA Sales Officer','employee_code'=>'QA-01','is_active'=>1],
            ['id'=>22,'project_id'=>2,'user_id'=>null,'name'=>'Foreign secret staff','employee_code'=>'FOREIGN','is_active'=>1],
        ]);
        DB::table('employee_tasks')->insert([
            ['id'=>1,'project_id'=>1,'assigned_to'=>2,'employee_profile_id'=>11,'created_by'=>1,'title'=>'Own task','status'=>'new'],
            ['id'=>2,'project_id'=>1,'assigned_to'=>1,'employee_profile_id'=>null,'created_by'=>1,'title'=>'Another task','status'=>'new'],
            ['id'=>3,'project_id'=>2,'assigned_to'=>2,'employee_profile_id'=>null,'created_by'=>1,'title'=>'Foreign secret task','status'=>'new'],
        ]);
        $this->admin=User::findOrFail(1);$this->employee=User::findOrFail(2);
        $gate=new \Illuminate\Auth\Access\Gate($this->app,fn()=>$this->admin);
        $gate->before(fn($user,$ability)=>($ability==='read employee task'&&((int)$user->id===1||$this->employeeTaskAccess))||in_array($ability,$this->extraPermissions[(int)$user->id]??[],true)||((int)$user->id===1&&in_array($ability,['create employee task','update employee task','delete employee task','read setting','update setting'],true)));
        $this->app->instance(\Illuminate\Contracts\Auth\Access\Gate::class,$gate);
        Gate::clearResolvedInstance(\Illuminate\Contracts\Auth\Access\Gate::class);
        $this->actingAs($this->admin,'web')->withCredentials()->withCookie('selected_action','1');
        Http::preventStrayRequests();
    }

    private function config(string $mode='mock',array $extra=[]): array
    {
        return array_replace(AssistantSettings::DEFAULTS,['mode'=>$mode,'revision'=>0],$extra);
    }

    private function enable(string $mode='mock',array $extra=[]): void
    {
        $this->postJson(self::BASE.'settings',$this->config($mode,$extra))->assertOk();
    }

    private function command(string $text,int $project=1)
    {
        return $this->postJson(self::BASE.'command',['message'=>$text,'project'=>$project]);
    }


    public function test_chat_is_owner_project_scoped_and_encrypted(): void
    {
        $this->enable();
        $one=$this->postJson(self::BASE.'chats',['project'=>1])->assertOk()->json('chat.id');
        $this->postJson(self::BASE.'command',['project'=>1,'chat_session_id'=>$one,'message'=>'open dashboard'])->assertOk();
        $this->assertDatabaseHas('ai_chat_sessions',['id'=>$one,'user_id'=>1,'project_id'=>1]);
        $raw=DB::table('ai_chat_messages')->where('type','user')->first();
        self::assertNotNull($raw);
        self::assertNotSame('open dashboard',$raw->content);
        $history=$this->getJson(self::BASE.'chats/messages?project=1&chat_session_id='.$one)->assertOk()->json('messages');
        self::assertSame('open dashboard',$history[0]['content']);
        $reply=collect($history)->firstWhere('type','assistant');
        $this->postJson(self::BASE.'chats/feedback',['project'=>1,'chat_session_id'=>$one,'message_id'=>$reply['id'],'feedback'=>'like'])->assertOk();
        $this->assertDatabaseHas('ai_chat_messages',['id'=>$reply['id'],'feedback'=>'like']);
        $two=$this->postJson(self::BASE.'chats',['project'=>1])->assertOk()->json('chat.id');
        self::assertNotSame($one,$two);
        $this->postJson(self::BASE.'command',['project'=>1,'chat_session_id'=>$one,'message'=>'dashboard'])->assertConflict();
        $this->postJson(self::BASE.'chats/select',['project'=>1,'chat_session_id'=>$one])->assertOk();
        $this->actingAs($this->employee,'web');
        $this->postJson(self::BASE.'chats/select',['project'=>1,'chat_session_id'=>$one])->assertNotFound();
        $this->getJson(self::BASE.'chats?project=1')->assertOk()->assertJsonCount(0,'chats');
        Http::assertNothingSent();
    }

    public function test_historical_text_is_hidden_when_actual_permission_changes(): void
    {
        $this->enable();
        $id=$this->postJson(self::BASE.'chats',['project'=>1])->assertOk()->json('chat.id');
        $this->postJson(self::BASE.'command',['project'=>1,'chat_session_id'=>$id,'message'=>'open dashboard'])->assertOk();
        $perm=DB::table('permissions')->insertGetId(['name'=>'read synthetic permission','guard_name'=>'web']);
        DB::table('model_has_permissions')->insert(['permission_id'=>$perm,'model_type'=>User::class,'model_id'=>1]);
        $this->getJson(self::BASE.'chats/messages?project=1&chat_session_id='.$id)->assertOk()->assertJsonPath('messages.0.content','[Previous message unavailable after permissions changed]');
        $this->postJson(self::BASE.'chats/archive',['project'=>1,'chat_session_id'=>$id])->assertOk();
        $this->getJson(self::BASE.'chats?project=1')->assertOk()->assertJsonCount(0,'chats');
    }
}
