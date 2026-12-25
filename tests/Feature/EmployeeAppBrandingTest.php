<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\EmployeeAppBranding;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

final class EmployeeAppBrandingTest extends TestCase
{
    private const PUBLIC = '/api/v1/mobile/app-branding';
    private const SAVE = '/admin/setting/employee-app-icon';

    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame('sqlite', config('database.default'));
        self::assertSame(':memory:', DB::connection()->getDatabaseName());
        config(['cache.default'=>'array']);

        Schema::create('settings', function (Blueprint $t) {
            $t->id(); $t->string('key')->unique(); $t->text('value')->nullable();
            $t->string('name'); $t->string('type'); $t->string('category')->nullable();
            $t->string('ext')->nullable(); $t->timestamps(); $t->softDeletes();
        });
        Schema::create('users', fn(Blueprint $t)=>[
            $t->id(),$t->string('name'),$t->string('email'),$t->integer('status_id'),
            $t->unsignedBigInteger('project_id'),$t->timestamps(),$t->softDeletes(),
        ]);
        Schema::create('roles', fn(Blueprint $t)=>[$t->id(),$t->string('name'),$t->string('guard_name')]);
        Schema::create('model_has_roles', fn(Blueprint $t)=>[$t->unsignedBigInteger('role_id'),$t->string('model_type'),$t->unsignedBigInteger('model_id')]);
        Schema::create('permissions', fn(Blueprint $t)=>[$t->id(),$t->string('name'),$t->string('guard_name')]);
        Schema::create('role_has_permissions', fn(Blueprint $t)=>[$t->unsignedBigInteger('permission_id'),$t->unsignedBigInteger('role_id')]);
        Schema::create('model_has_permissions', fn(Blueprint $t)=>[$t->unsignedBigInteger('permission_id'),$t->string('model_type'),$t->unsignedBigInteger('model_id')]);

        DB::table('roles')->insert([
            ['id'=>1,'name'=>'superadmin','guard_name'=>'web'],
            ['id'=>2,'name'=>'admin','guard_name'=>'web'],
        ]);
        DB::table('users')->insert([
            ['id'=>1,'name'=>'Owner','email'=>'owner@example.test','status_id'=>1,'project_id'=>1],
            ['id'=>2,'name'=>'Administrator','email'=>'admin@example.test','status_id'=>1,'project_id'=>1],
            ['id'=>3,'name'=>'Other super admin','email'=>'other@example.test','status_id'=>1,'project_id'=>2],
        ]);
        DB::table('model_has_roles')->insert([
            ['role_id'=>1,'model_type'=>User::class,'model_id'=>1],
            ['role_id'=>2,'model_type'=>User::class,'model_id'=>2],
            ['role_id'=>1,'model_type'=>User::class,'model_id'=>3],
        ]);
        // All actors have normal settings permissions: the dedicated role check
        // must independently reject an ordinary administrator.
        foreach (['read setting','update setting','delete setting'] as $index=>$permission) {
            DB::table('permissions')->insert(['id'=>$index+1,'name'=>$permission,'guard_name'=>'web']);
            foreach ([1,2] as $role) {
                DB::table('role_has_permissions')->insert(['permission_id'=>$index+1,'role_id'=>$role]);
            }
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        DB::table('settings')->insert(['key'=>'private_fixture','value'=>'fixture-secret',
            'name'=>'Private fixture','type'=>'text','category'=>'information']);
    }

    public function test_public_bootstrap_only_returns_allowed_icon_and_defaults_for_invalid_or_archived_values(): void
    {
        $this->getJson(self::PUBLIC)->assertOk()
            ->assertHeader('Cache-Control','no-store, private')
            ->assertJsonPath('data',['launcher_icon'=>'default','logo'=>null,'sounds'=>['high'=>null,'medium'=>null,'normal'=>null,'error'=>null]])
            ->assertDontSee('fixture-secret');
        $this->assertDatabaseCount('settings',1);
        DB::table('settings')->insert(['key'=>EmployeeAppBranding::KEY,'value'=>'arbitrary_bad_value',
            'name'=>'Icon','type'=>EmployeeAppBranding::TYPE,'category'=>'information']);
        $this->getJson(self::PUBLIC)->assertOk()->assertJsonPath('data.launcher_icon','default');
        DB::table('settings')->where('key',EmployeeAppBranding::KEY)->update(['value'=>'erp_network','deleted_at'=>now()]);
        $this->getJson(self::PUBLIC)->assertOk()->assertJsonPath('data.launcher_icon','default');
    }

    public function test_superadmin_can_save_global_icon_but_regular_admin_and_invalid_keys_cannot_write(): void
    {
        $this->postJson(self::SAVE,['launcher_icon'=>'erp_dashboard'])->assertUnauthorized();
        $this->actingAs(User::findOrFail(2))->postJson(self::SAVE,['launcher_icon'=>'erp_dashboard'])->assertForbidden();
        $this->assertDatabaseCount('settings',1);
        $this->actingAs(User::findOrFail(1))->postJson(self::SAVE,['launcher_icon'=>'https://untrusted.test/icon.png'])
            ->assertUnprocessable()->assertJsonValidationErrors('launcher_icon');
        $this->assertDatabaseCount('settings',1);
        $before=Schema::getTables();

        foreach (array_keys(EmployeeAppBranding::ICONS) as $key) {
            $this->postJson(self::SAVE,['launcher_icon'=>$key,'project_id'=>99])->assertOk()
                ->assertJsonPath('launcher_icon',$key);
            $this->getJson(self::PUBLIC)->assertOk()->assertJsonPath('data.launcher_icon',$key);
            $this->assertDatabaseHas('settings',['key'=>EmployeeAppBranding::KEY,'value'=>$key]);
            $this->assertDatabaseCount('settings',2);
        }

        // Another authorized super admin in a different project sees the same global key.
        $this->actingAs(User::findOrFail(3))->postJson(self::SAVE,['launcher_icon'=>'smart_buildings'])->assertOk();
        $this->getJson(self::PUBLIC)->assertOk()->assertJsonPath('data.launcher_icon','smart_buildings');
        self::assertSame($before,Schema::getTables());
        $this->assertDatabaseHas('settings',['key'=>'private_fixture','value'=>'fixture-secret']);
    }

    public function test_generic_setting_endpoints_cannot_bypass_the_reserved_key(): void
    {
        EmployeeAppBranding::select('erp_dashboard');
        $id=DB::table('settings')->where('key',EmployeeAppBranding::KEY)->value('id');
        $this->actingAs(User::findOrFail(2));
        $this->putJson('/admin/setting',['key'=>[EmployeeAppBranding::KEY],'value'=>['erp_network']])->assertForbidden();
        $this->postJson('/admin/setting/show',['id'=>$id])->assertForbidden();
        $this->deleteJson('/admin/setting',['id'=>$id])->assertForbidden();
        self::assertSame('erp_dashboard',EmployeeAppBranding::current());
        $this->assertDatabaseCount('settings',2);
        $this->assertDatabaseHas('settings',['key'=>EmployeeAppBranding::KEY,'deleted_at'=>null]);
    }

    public function test_media_upload_reset_permissions_validation_content_addressed_read_and_no_new_tables(): void
    {
        Storage::fake('managed-media');
        $this->actingAs(User::findOrFail(2))->post('/admin/setting/employee-app-media/logo',[
            'operation'=>'upload','media'=>UploadedFile::fake()->image('logo.png',64,64),
        ],['Accept'=>'application/json'])->assertForbidden();
        $this->actingAs(User::findOrFail(1));
        $before=Schema::getTables();
        foreach (['logo'=>'png','high'=>'mp3','medium'=>'ogg','normal'=>'mp3','error'=>'ogg'] as $slot=>$ext) {
            $this->travel(61)->seconds();
            $file=$slot==='logo'?UploadedFile::fake()->image('logo.png',64,64)
                : new UploadedFile(base_path('tests/Fixtures/branding-test-tone.'.$ext),'tone.'.$ext,null,null,true);
            $sha=hash_file('sha256',$file->getPathname());
            $url='/api/v1/mobile/app-branding/assets/'.$slot.'/'.$sha;
            $result=$this->post('/admin/setting/employee-app-media/'.$slot,[
                'operation'=>'upload','media'=>$file,
            ],['Accept'=>'application/json'])->assertOk()->assertJsonPath('success',true)
                ->assertJsonPath('asset.sha256',$sha)->assertJsonPath('asset.version',$sha);
            $expected=$slot==='logo'?'data.logo':'data.sounds.'.$slot;
            $this->getJson(self::PUBLIC)->assertOk()->assertJsonPath($expected.'.sha256',$sha)
                ->assertDontSee('fixture-secret');
            $this->assertStringEndsWith($url,$result->json('asset.url'));
            if (in_array($slot,EmployeeAppBranding::PRIORITIES,true)) {
                $channel='smart_developer_erp_priority_'.$slot.'_'.substr($sha,0,12);
                $result->assertJsonPath('asset.channel_id',$channel);
                $this->assertSame([$slot=>$channel],EmployeeAppBranding::readyChannels([$slot=>$channel]));
                $this->assertSame([],EmployeeAppBranding::readyChannels([$slot=>'smart_developer_erp_priority_'.$slot.'_000000000000']));
            }
            $this->get($url)->assertOk()->assertHeader('Content-Type',match($ext) {'png'=>'image/png','mp3'=>'audio/mpeg',default=>'audio/ogg'})
                ->assertHeader('X-Content-Type-Options','nosniff');
            $this->get('/api/v1/mobile/app-branding/assets/'.$slot.'/'.str_repeat('f',64))->assertNotFound();
            $id=DB::table('settings')->where('key',EmployeeAppBranding::key($slot))->value('id');
            $this->putJson('/admin/setting',['key'=>[EmployeeAppBranding::key($slot)],'value'=>['tamper']])->assertForbidden();
            $this->postJson('/admin/setting/show',['id'=>$id])->assertForbidden();
            $this->deleteJson('/admin/setting',['id'=>$id])->assertForbidden();
            $this->postJson('/admin/setting/employee-app-media/'.$slot,['operation'=>'reset'])
                ->assertOk()->assertJsonPath('asset',null);
            $this->getJson(self::PUBLIC)->assertOk()->assertJsonPath($expected,null);
            $this->get($url)->assertNotFound();
            if (isset($channel)&&in_array($slot,EmployeeAppBranding::PRIORITIES,true)) $this->assertSame([],EmployeeAppBranding::readyChannels([$slot=>$channel]));
        }
        $this->post('/admin/setting/employee-app-media/logo',['operation'=>'upload','media'=>UploadedFile::fake()->createWithContent('a.png','<script>bad</script>')],['Accept'=>'application/json'])->assertUnprocessable()->assertJsonValidationErrors('media');
        $this->post('/admin/setting/employee-app-media/high',['operation'=>'upload','media'=>UploadedFile::fake()->createWithContent('a.mp3','<script>bad</script>')],['Accept'=>'application/json'])->assertUnprocessable();
        $this->post('/admin/setting/employee-app-media/high',['operation'=>'upload','media'=>UploadedFile::fake()->create('huge.mp3',1025)],['Accept'=>'application/json'])->assertUnprocessable();
        $this->post('/admin/setting/employee-app-media/logo',['operation'=>'upload','media'=>UploadedFile::fake()->image('huge.png',2049,2)],['Accept'=>'application/json'])->assertUnprocessable();
        $this->assertSame($before,Schema::getTables());
    }

    public function test_all_preview_cards_are_real_assets_and_the_form_uses_shared_feedback(): void
    {
        $html=view('admin.settings.employee-app-icon',[
            'employeeAppIconTabActive'=>true,'employeeAppIcon'=>'smart_buildings','canManageEmployeeAppIcon'=>true,
        ])->render();
        foreach (array_keys(EmployeeAppBranding::ICONS) as $key) {
            self::assertStringContainsString('value="'.$key.'"',$html);
            self::assertStringContainsString('images/employee-app-icons/'.$key.'.png',$html);
            self::assertSame([240,240],array_slice(getimagesize(public_path('images/employee-app-icons/'.$key.'.png')),0,2));
        }
        $source=file_get_contents(resource_path('views/admin/settings/employee-app-icon.blade.php'));
        self::assertStringContainsString('$.blueUiFeedback.confirm',$source);
        self::assertStringContainsString('$.blueUiFeedback.outcome',$source);
        self::assertStringContainsString('data-ajax="off"',$source);
    }
}
