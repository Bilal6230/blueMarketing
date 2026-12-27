<?php
namespace Tests\Feature;

use App\Models\{User,ServiceIntegration};
use App\Services\Assistant\AssistantSettings;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Gate,Http,Schema};
use Illuminate\Support\Str;
use Tests\TestCase;

final class ErpAssistantAdminTest extends TestCase
{
    private const BASE='/admin/erp-assistant/admin/';
    private User $admin;
    private User $employee;
    private bool $canReadUsers=true;
    private bool $canWriteUsers=true;
    private string $date;
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('sqlite',config('database.default'));
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        config(['cache.default'=>'array','broadcasting.default'=>'null']);
        Schema::create('projects',fn(Blueprint $t)=>[$t->id(),$t->string('project'),$t->boolean('is_active'),$t->softDeletes()]);
        Schema::create('users',fn(Blueprint $t)=>[$t->id(),$t->string('name'),$t->string('email'),$t->string('password')->nullable(),$t->rememberToken(),$t->unsignedBigInteger('project_id'),$t->integer('status_id'),$t->timestamps(),$t->softDeletes()]);
        Schema::create('roles',fn(Blueprint $t)=>[$t->id(),$t->string('name'),$t->string('guard_name')]);
        Schema::create('permissions',fn(Blueprint $t)=>[$t->id(),$t->string('name'),$t->string('guard_name'),$t->timestamps()]);
        Schema::create('model_has_roles',fn(Blueprint $t)=>[$t->unsignedBigInteger('role_id'),$t->string('model_type'),$t->unsignedBigInteger('model_id')]);
        Schema::create('model_has_permissions',fn(Blueprint $t)=>[$t->unsignedBigInteger('permission_id'),$t->string('model_type'),$t->unsignedBigInteger('model_id')]);
        Schema::create('role_has_permissions',fn(Blueprint $t)=>[$t->unsignedBigInteger('permission_id'),$t->unsignedBigInteger('role_id')]);
        (require database_path('migrations/2026_12_15_120000_create_service_integrations_table.php'))->up();
        (require database_path('migrations/2026_12_27_080000_create_ai_chat_tables.php'))->up();
        DB::table('projects')->insert([['id'=>1,'project'=>'A','is_active'=>1],['id'=>2,'project'=>'B','is_active'=>1],['id'=>3,'project'=>'Inactive','is_active'=>0]]);
        DB::table('users')->insert([
            ['id'=>1,'name'=>'Admin','email'=>'admin@example.test','project_id'=>1,'status_id'=>1],
            ['id'=>2,'name'=>'Local employee','email'=>'local@example.test','project_id'=>1,'status_id'=>1],
            ['id'=>3,'name'=>'Foreign confidential user','email'=>'foreign@example.test','project_id'=>2,'status_id'=>1],
        ]);
        DB::table('roles')->insert([['id'=>1,'name'=>'superadmin','guard_name'=>'web'],['id'=>2,'name'=>'manager','guard_name'=>'web']]);
        DB::table('model_has_roles')->insert([['role_id'=>1,'model_type'=>User::class,'model_id'=>1],['role_id'=>2,'model_type'=>User::class,'model_id'=>2]]);
        $this->admin=User::findOrFail(1);$this->employee=User::findOrFail(2);
        $gate=new \Illuminate\Auth\Access\Gate($this->app,fn()=>$this->admin);
        $gate->before(fn($user,$ability)=>match($ability){'read setting','update setting'=>true,'read user'=>$this->canReadUsers,'update user'=>$this->canWriteUsers,default=>false});
        $this->app->instance(\Illuminate\Contracts\Auth\Access\Gate::class,$gate);Gate::clearResolvedInstance(\Illuminate\Contracts\Auth\Access\Gate::class);
        $this->actingAs($this->admin,'web')->withCredentials()->withCookie('selected_action','1');
        ServiceIntegration::create(['service'=>AssistantSettings::SERVICE,'revision'=>1,'created_by'=>1,'updated_by'=>1,'audit'=>[],
            'configuration'=>array_replace(AssistantSettings::DEFAULTS,['mode'=>'live','enabled'=>true,'api_key'=>'gsk_fixture_private','daily_limit'=>10,'default_user_daily_limit'=>8])]);
        $this->date=now('Asia/Karachi')->toDateString();
        Http::preventStrayRequests();
    }

    private function event(int $user,int $project,array $extra=[]): void
    {
        DB::table('ai_chat_messages')->insert(array_replace(['user_id'=>$user,'project_id'=>$project,'type'=>'provider_call','provider'=>'groq','model_id'=>'test',
            'action'=>'text','status'=>'success','request_count'=>1,'reserved_tokens'=>30,'input_tokens'=>20,'output_tokens'=>10,'quota_date'=>$this->date,'created_at'=>now(),'updated_at'=>now()],$extra));
    }

    public function test_usage_is_project_scoped_and_shared_limits_are_effective(): void
    {
        $this->event(2,1);$this->event(2,2);$this->event(3,2,['request_count'=>5]);
        $this->getJson(self::BASE.'usage?date='.$this->date)->assertOk()
            ->assertHeader('Cache-Control','max-age=0, no-store, private')
            ->assertJsonPath('global.usage.used.requests',7)->assertJsonPath('global.remaining.requests',3)
            ->assertJsonCount(2,'users.data')->assertJsonPath('users.data.1.name','Local employee')
            ->assertJsonPath('users.data.1.usage.used.requests',1)->assertJsonPath('users.data.1.usage.actual.input_tokens',20)
            ->assertJsonPath('users.data.1.remaining.requests',3)->assertJsonPath('users.data.1.usage.actual.estimated_cost',null)
            ->assertDontSee('Foreign confidential user')->assertDontSee('gsk_fixture_private');
        $this->actingAs($this->employee,'web')->getJson(self::BASE.'usage')->assertForbidden();
    }

    public function test_override_requires_project_write_permissions_and_fresh_revision(): void
    {
        $payload=['user_id'=>2,'project_id'=>1,'revision'=>1,'daily_limit'=>0,'daily_token_limit'=>null,'daily_audio_seconds_limit'=>null];
        $this->canWriteUsers=false;
        $this->postJson(self::BASE.'user-limits',$payload)->assertForbidden();
        $this->canWriteUsers=true;
        $this->postJson(self::BASE.'user-limits',array_replace($payload,['user_id'=>3]))->assertNotFound();
        $this->postJson(self::BASE.'user-limits',$payload)->assertOk()->assertJsonPath('revision',2)->assertDontSee('gsk_fixture_private');
        $row=ServiceIntegration::where('service',AssistantSettings::SERVICE)->firstOrFail();
        self::assertSame('gsk_fixture_private',$row->configuration['api_key']);
        self::assertSame(0,$row->configuration['user_limits']['2']['daily_limit']);
        $this->postJson(self::BASE.'user-limits',$payload)->assertConflict();
        $this->getJson(self::BASE.'usage')->assertOk()->assertJsonPath('users.data.1.remaining.requests',0);
    }

    public function test_audit_is_metadata_only_with_scoped_action_and_feedback(): void
    {
        $local=(string)Str::uuid();$foreign=(string)Str::uuid();
        foreach([[$local,2,1],[$foreign,3,2]] as [$id,$user,$project]){
            DB::table('ai_chat_sessions')->insert(['id'=>$id,'user_id'=>$user,'project_id'=>$project,'title'=>'private secret title','context_summary'=>'private context','workflow_state'=>'private workflow','last_message_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
            foreach([['assistant','success','like',null],['action','prepared',null,'crm.lead.index'],['action','native_http_success',null,'crm.lead.store']] as [$type,$status,$feedback,$action]){
                DB::table('ai_chat_messages')->insert(['session_id'=>$id,'user_id'=>$user,'project_id'=>$project,'type'=>$type,'status'=>$status,'feedback'=>$feedback,'action'=>$action,'content'=>'private raw text','metadata'=>json_encode(['path'=>'private/file.pdf','key'=>'gsk_fixture_private']),'created_at'=>now(),'updated_at'=>now()]);
            }
        }
        $this->getJson(self::BASE.'audit')->assertOk()->assertJsonCount(1,'data')->assertJsonPath('data.0.user_name','Local employee')
            ->assertJsonPath('data.0.feedback.likes',1)->assertJsonPath('data.0.action_outcomes.prepared',1)
            ->assertJsonPath('data.0.action_outcomes.native_http_success',1)->assertJsonPath('data.0.last_action','crm.lead.store')
            ->assertDontSee('private raw text')->assertDontSee('private secret title')->assertDontSee('private/file.pdf')->assertDontSee('private context')
            ->assertDontSee('gsk_fixture_private')->assertDontSee('Foreign confidential user')->assertDontSee($local);
        $this->canReadUsers=false;$this->getJson(self::BASE.'audit')->assertForbidden();
    }
}
