<?php

namespace Tests\Feature;

use App\Models\{AiChatMessage,AiChatSession,ServiceIntegration,User};
use App\Services\Assistant\{AssistantDocuments,AssistantHistoryRetention,AssistantPrivateAssets,AssistantSettings};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\{Request,UploadedFile};
use Illuminate\Support\Facades\{DB,File,Http,Schema};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class AssistantPrivateAssetsTest extends TestCase
{
    private string $temporary;
    private Request $request;
    private AiChatSession $session;
    private AssistantPrivateAssets $assets;
    private AssistantDocuments $documents;

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('sqlite',config('database.default'));
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        $this->temporary=sys_get_temp_dir().'/erp-private-tests-'.Str::uuid();
        $this->app->useStoragePath($this->temporary);
        Schema::create('users',function(Blueprint $t){$t->id();$t->string('name');$t->unsignedBigInteger('project_id');$t->integer('status_id');$t->timestamps();$t->softDeletes();});
        Schema::create('roles',fn(Blueprint $t)=>[$t->id(),$t->string('name'),$t->string('guard_name')]);
        Schema::create('permissions',fn(Blueprint $t)=>[$t->id(),$t->string('name'),$t->string('guard_name')]);
        Schema::create('model_has_roles',fn(Blueprint $t)=>[$t->unsignedBigInteger('role_id'),$t->string('model_type'),$t->unsignedBigInteger('model_id')]);
        Schema::create('model_has_permissions',fn(Blueprint $t)=>[$t->unsignedBigInteger('permission_id'),$t->string('model_type'),$t->unsignedBigInteger('model_id')]);
        Schema::create('role_has_permissions',fn(Blueprint $t)=>[$t->unsignedBigInteger('permission_id'),$t->unsignedBigInteger('role_id')]);
        (require database_path('migrations/2026_12_15_120000_create_service_integrations_table.php'))->up();
        (require database_path('migrations/2026_12_27_080000_create_ai_chat_tables.php'))->up();
        DB::table('users')->insert([['id'=>1,'name'=>'A','project_id'=>1,'status_id'=>1],['id'=>2,'name'=>'B','project_id'=>1,'status_id'=>1]]);
        ServiceIntegration::create(['service'=>AssistantSettings::SERVICE,'configuration'=>['mode'=>'mock','api_key'=>'local-test-secret-fixture'],
            'revision'=>1,'created_by'=>1,'updated_by'=>1,'audit'=>[]]);
        $this->session=AiChatSession::create(['user_id'=>1,'project_id'=>1,'title'=>'New chat','status'=>'active','last_message_at'=>now()]);
        $this->request=$this->scope(1,$this->session);
        $this->assets=app(AssistantPrivateAssets::class);
        $this->documents=app(AssistantDocuments::class);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->temporary);
        parent::tearDown();
    }

    private function scope(int $user,AiChatSession $session): Request
    {
        $r=Request::create('/','POST');
        $r->setUserResolver(fn()=>User::findOrFail($user));$r->attributes->set('assistant_chat_session',$session);
        return $r;
    }

    private function upload(string $text='Private demo data'): array
    {
        return $this->documents->upload($this->request,1,UploadedFile::fake()->createWithContent('data.txt',$text));
    }

    private function path(string $id,string $kind): string
    {
        return storage_path('app/private/erp-assistant-assets/'.$id.'.'.$kind.'.enc');
    }

    public function test_encrypted_original_and_selected_extract_survive_request_and_are_scope_checked(): void
    {
        $meta=$this->upload('Original retained test file');$id=$meta['id'];
        self::assertTrue($meta['downloadable']);
        self::assertStringNotContainsString('Original retained test file',file_get_contents($this->path($id,'original')));
        self::assertStringNotContainsString('Original retained test file',file_get_contents($this->path($id,'parts')));
        $fresh=$this->scope(1,$this->session);
        self::assertSame($id,$this->documents->list($fresh,1)[0]['id']);
        self::assertStringContainsString('Original retained test file',$this->documents->preview($fresh,1,$id,1)['text']);
        $response=$this->assets->download($fresh,1,$id);
        self::assertStringContainsString('no-store',$response->headers->get('cache-control'));
        ob_start();$response->sendContent();$download=ob_get_clean();
        self::assertSame('Original retained test file',$download);
        self::assertSame([], $this->documents->list($this->scope(2,$this->session),1));
        $other=AiChatSession::create(['user_id'=>1,'project_id'=>1,'status'=>'active']);
        self::assertSame([],$this->documents->list($this->scope(1,$other),1));
        self::assertSame([], $this->documents->list($fresh,2));
        try{$this->assets->download($this->scope(2,$this->session),1,$id);self::fail('Download not denied.');}
        catch(HttpExceptionInterface $e){self::assertSame(404,$e->getStatusCode());}
        Http::assertNothingSent();
    }

    public function test_permission_changes_and_tampered_encrypted_file_fail_closed(): void
    {
        $id=$this->upload()['id'];
        $changed=$this->scope(1,$this->session);
        DB::table('permissions')->insert(['id'=>1,'name'=>'new grant','guard_name'=>'web']);
        DB::table('model_has_permissions')->insert(['model_id'=>1,'model_type'=>User::class,'permission_id'=>1]);
        self::assertSame([],$this->documents->list($changed,1));
        // Existing owner after restoring its previous exact fingerprint.
        DB::table('model_has_permissions')->delete();
        file_put_contents($this->path($id,'original'),'corrupted');
        try{$this->assets->download($this->scope(1,$this->session),1,$id);self::fail('Tamper accepted.');}
        catch(HttpExceptionInterface $e){self::assertSame(409,$e->getStatusCode());}
    }

    public function test_credentials_blocked_and_daily_cap_counts_deleted_attempts(): void
    {
        try{$this->upload('local-test-secret-fixture');self::fail('Credential accepted.');}
        catch(ValidationException $e){self::assertStringNotContainsString('local-test-secret-fixture',$e->getMessage());}
        self::assertSame(0,AiChatMessage::count());
        $id=$this->upload()['id'];self::assertSame([],$this->documents->remove($this->request,1,$id));
        self::assertFileDoesNotExist($this->path($id,'original'));
        self::assertSame('cancelled',AiChatMessage::firstOrFail()->status);
        for($i=0;$i<59;$i++)AiChatMessage::create(['session_id'=>$this->session->id,'type'=>'file','status'=>'cancelled','user_id'=>1,
            'project_id'=>1,'quota_date'=>now('Asia/Karachi')->toDateString(),'metadata'=>['bytes'=>1]]);
        $this->expectException(ValidationException::class);
        $this->upload();
    }

    public function test_expired_file_cleanup_preview_and_audio_opt_in(): void
    {
        $audio=UploadedFile::fake()->createWithContent('command.wav','audio fixture');
        self::assertNull($this->documents->retainAudio($this->request,1,$audio));
        $row=ServiceIntegration::firstOrFail();$row->configuration=array_merge($row->configuration,['retain_raw_audio'=>true,'file_retention_days'=>1]);$row->save();
        $record=$this->documents->retainAudio($this->request,1,$audio);
        self::assertNotNull($record);self::assertFileExists($this->path($record['id'],'original'));
        $doc=$this->upload();$this->travel(2)->days();
        $retention=app(AssistantHistoryRetention::class);
        self::assertSame(2,$retention->run(true)['files']);
        self::assertFileExists($this->path($doc['id'],'original'));
        self::assertSame([],$this->documents->list($this->scope(1,$this->session),1));
        self::assertSame(2,$retention->run()['files']);
        self::assertFileDoesNotExist($this->path($doc['id'],'original'));
        self::assertSame(2,AiChatMessage::where('type','file')->where('status','cancelled')->count());
    }

    public function test_old_finalized_usage_compacted_without_current_or_pending_and_unknown_stays_unknown(): void
    {
        $old=now()->subDays(100);$today=now('Asia/Karachi')->toDateString();
        $base=['session_id'=>$this->session->id,'user_id'=>1,'project_id'=>1,'type'=>'provider_call','action'=>'text','provider'=>'groq','model_id'=>'fixture',
            'status'=>'success','request_count'=>1,'reserved_tokens'=>15,'input_tokens'=>10,'output_tokens'=>5,
            'estimated_cost'=>'0.00001230','quota_date'=>$old->toDateString(),'created_at'=>$old,'updated_at'=>$old];
        AiChatMessage::create($base);AiChatMessage::create($base);
        AiChatMessage::create(array_replace($base,['input_tokens'=>null,'estimated_cost'=>null,'usage_unknown_count'=>1]));
        AiChatMessage::create(array_replace($base,['status'=>'pending']));
        AiChatMessage::create(array_replace($base,['quota_date'=>$today]));
        $prune=app(AssistantHistoryRetention::class);
        self::assertSame(3,$prune->run(true)['usage_rows_compacted']);
        self::assertSame(5,AiChatMessage::count());
        self::assertSame(3,$prune->run()['usage_rows_compacted']);
        self::assertSame(4,AiChatMessage::count());
        self::assertSame(5,(int)AiChatMessage::sum('request_count'));
        self::assertSame(1,AiChatMessage::where('status','pending')->count());
        $summary=AiChatMessage::where('metadata->aggregated',true)->where('request_count',2)->firstOrFail();
        self::assertSame(20,(int)$summary->input_tokens);
        self::assertSame('0.00002460',$summary->estimated_cost);
        $unknown=AiChatMessage::where('metadata->aggregated',true)->where('usage_unknown_count',1)->firstOrFail();
        self::assertNull($unknown->input_tokens);self::assertNull($unknown->estimated_cost);
    }
}
