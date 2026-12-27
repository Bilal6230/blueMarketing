<?php

namespace Tests\Feature;

use App\Models\{EmployeeTask,ServiceIntegration,User};
use App\Services\Assistant\{AssistantSettings,AssistantAccess,AssistantQuota,AssistantAudioDuration};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Gate,Http,Schema};
use Tests\TestCase;

final class AssistantQuotaTest extends TestCase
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


    private function fakeReply(array $usage=['prompt_tokens'=>23,'completion_tokens'=>4]): void
    {
        Http::fake(['https://api.groq.com/openai/v1/chat/completions'=>Http::response([
            'choices'=>[['message'=>['content'=>'{"intent":"unsupported","fields":{}}']]],'usage'=>$usage,
        ],200)]);
    }

    public function test_atomic_per_user_and_shared_request_caps_and_known_usage(): void
    {
        $this->enable('live',['api_key'=>'gsk_test_only','daily_limit'=>2,'default_user_daily_limit'=>1]);
        $this->fakeReply();
        $this->command('Please analyze a hypothetical task workflow')->assertOk()->assertJsonPath('remaining',0);
        $this->command('Please analyze a different hypothetical task workflow')->assertTooManyRequests();
        Http::assertSentCount(1);
        $this->actingAs($this->employee,'web');
        $this->command('Please analyze a hypothetical task workflow')->assertOk()->assertJsonPath('remaining',0);
        $this->command('Please analyze a different hypothetical task workflow')->assertTooManyRequests();
        Http::assertSentCount(2);
        $rows=DB::table('ai_chat_messages')->where('type','provider_call')->orderBy('id')->get();
        self::assertCount(2,$rows);self::assertSame([1,2],$rows->pluck('user_id')->map(fn($i)=>(int)$i)->all());
        foreach($rows as $row){
            self::assertSame('success',$row->status);self::assertSame(27,(int)$row->reserved_tokens);
            self::assertSame(23,(int)$row->input_tokens);self::assertSame(4,(int)$row->output_tokens);
            self::assertSame(0,(int)$row->usage_unknown_count);self::assertSame(1,(int)$row->project_id);
        }
        self::assertStringNotContainsString('gsk_test_only',json_encode($rows));
        $v=app(AssistantSettings::class)->values(app(AssistantSettings::class)->row());
        $summary=app(AssistantQuota::class)->summary($v,2);
        self::assertSame(2,$summary['global']['used']['requests']);self::assertSame(54,$summary['global']['used']['tokens']);
        self::assertSame(1,$summary['user']['used']['requests']);
    }

    public function test_provider_rejection_counts_once_cooldown_and_unknown_reservation(): void
    {
        $this->enable('live',['api_key'=>'gsk_test_only','daily_limit'=>5]);
        Http::fake(['https://api.groq.com/openai/v1/chat/completions'=>Http::response(['error'=>'Private key gsk_test_only'],429,['Retry-After'=>'30'])]);
        $this->command('Please analyze a hypothetical task workflow')->assertTooManyRequests()->assertDontSee('gsk_test_only');
        $this->command('Please analyze a separate hypothetical task workflow')->assertTooManyRequests();
        Http::assertSentCount(1);
        $row=DB::table('ai_chat_messages')->where('type','provider_call')->first();
        self::assertNotNull($row);self::assertSame('failed',$row->status);self::assertSame('HTTP_429',$row->error_code);self::assertSame(1,(int)$row->usage_unknown_count);self::assertGreaterThan(0,(int)$row->reserved_tokens);
        self::assertNull($row->input_tokens);self::assertNull($row->estimated_cost);
    }

    public function test_finite_token_cap_blocks_before_outbound_and_mock_spends_nothing(): void
    {
        $this->enable('live',['api_key'=>'gsk_test_only','daily_limit'=>5,'daily_token_limit'=>50]);
        Http::fake();
        $this->command('Please analyze a hypothetical task workflow')->assertTooManyRequests();
        Http::assertNothingSent();self::assertSame(0,DB::table('ai_chat_messages')->where('type','provider_call')->count());
        $this->command('open dashboard')->assertOk();
        self::assertSame(0,DB::table('ai_chat_messages')->where('type','provider_call')->count());
    }

    public function test_missing_migrations_prevents_outbound_provider(): void
    {
        $this->enable('live',['api_key'=>'gsk_test_only']);
        Schema::drop('ai_chat_messages');Schema::drop('ai_chat_sessions');
        Http::fake();
        $this->command('Please analyze a hypothetical task workflow')->assertStatus(503);
        Http::assertNothingSent();
    }

    public function test_accurate_provider_usage_and_wav_duration(): void
    {
        $q=app(AssistantQuota::class);
        $r=new \Illuminate\Http\Client\Response(new \GuzzleHttp\Psr7\Response(200,[],json_encode(['usageMetadata'=>['promptTokenCount'=>100,'candidatesTokenCount'=>20,'totalTokenCount'=>150,'cachedContentTokenCount'=>30]])));
        self::assertSame(['input_tokens'=>100,'output_tokens'=>50,'cached_tokens'=>30,'audio_seconds'=>null],$q->usage('gemini',$r));
        $r=new \Illuminate\Http\Client\Response(new \GuzzleHttp\Psr7\Response(200,[],json_encode(['usage'=>['input_tokens'=>20,'output_tokens'=>10,'cache_read_input_tokens'=>30,'cache_creation_input_tokens'=>40]])));
        self::assertSame(['input_tokens'=>90,'output_tokens'=>10,'cached_tokens'=>30,'audio_seconds'=>null],$q->usage('anthropic',$r));
        $samples=str_repeat("\0",32000);
        $wav='RIFF'.pack('V',36+strlen($samples)).'WAVEfmt '.pack('VvvVVvv',16,1,1,16000,32000,2,16).'data'.pack('V',strlen($samples)).$samples;
        $file=\Illuminate\Http\UploadedFile::fake()->createWithContent('sample.wav',$wav);
        self::assertSame(1.0,app(AssistantAudioDuration::class)->measure($file));
    }

    public function test_zero_override_and_project_scope_preserves_settings(): void
    {
        $this->enable('live',['api_key'=>'gsk_test_only','default_user_daily_limit'=>3]);
        $this->extraPermissions[1]=['read user','update user'];
        DB::table('users')->insert(['id'=>3,'name'=>'Foreign','email'=>'secret@example.test','project_id'=>2,'status_id'=>1]);
        $settings=app(AssistantSettings::class);
        $settings->saveUserLimits($this->admin,2,['daily_limit'=>0,'daily_token_limit'=>null,'daily_audio_seconds_limit'=>null],1);
        $v=$settings->values($settings->row());
        self::assertSame('gsk_test_only',$v['api_key']);self::assertSame(0,$v['user_limits'][2]['daily_limit']);
        $page=app(AssistantQuota::class)->byUser($v,now('Asia/Karachi')->toDateString(),1,25,1);
        self::assertSame(2,$page['total']);self::assertSame([1,2],array_column($page['data'],'user_id'));
        $this->actingAs($this->employee,'web');Http::fake();
        $this->command('Please analyze a hypothetical task workflow')->assertTooManyRequests();
        Http::assertNothingSent();
    }

    public function test_reservation_blocks_overlapping_attempt_before_actual_usage_settlement(): void
    {
        $this->enable('live',['api_key'=>'gsk_test_only','daily_limit'=>1]);
        $checked=false;
        Http::fake(['https://api.groq.com/openai/v1/chat/completions'=>function()use(&$checked){
            $v=app(AssistantSettings::class)->activeFor($this->admin);
            $row=DB::table('ai_chat_messages')->where('type','provider_call')->firstOrFail();
            self::assertSame('pending',$row->status);
            self::assertGreaterThan(0,(int)$row->reserved_tokens);
            try{
                app(AssistantQuota::class)->reserve($v,'text',4);
                self::fail('Second request unexpectedly reserved global quota.');
            }catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){
                self::assertSame(429,$e->getStatusCode());$checked=true;
            }
            return Http::response(['choices'=>[['message'=>['content'=>'{"intent":"unsupported","fields":{}}']]],'usage'=>['prompt_tokens'=>8,'completion_tokens'=>2]],200);
        }]);
        $this->command('Analyze a hypothetical task workflow')->assertOk();
        self::assertTrue($checked);Http::assertSentCount(1);
        self::assertSame(1,DB::table('ai_chat_messages')->where('type','provider_call')->count());
        self::assertSame(10,(int)DB::table('ai_chat_messages')->where('type','provider_call')->value('reserved_tokens'));
    }

    public function test_finite_audio_cap_blocks_duration_and_unknown_audio_before_provider(): void
    {
        $this->enable('live',['api_key'=>'gsk_test_only','daily_audio_seconds_limit'=>1]);
        Http::fake();
        $samples=str_repeat("\0",64000);
        $wav='RIFF'.pack('V',36+strlen($samples)).'WAVEfmt '.pack('VvvVVvv',16,1,1,16000,32000,2,16).'data'.pack('V',strlen($samples)).$samples;
        $file=\Illuminate\Http\UploadedFile::fake()->createWithContent('sample.wav',$wav);
        $this->postJson(self::BASE.'audio',['project'=>1,'audio'=>$file])->assertTooManyRequests();
        $bad=\Illuminate\Http\UploadedFile::fake()->create('audio.webm',1,'audio/webm');
        $this->postJson(self::BASE.'audio',['project'=>1,'audio'=>$bad])->assertUnprocessable();
        Http::assertNothingSent();
        self::assertSame(0,DB::table('ai_chat_messages')->where('type','provider_call')->count());
    }
}
