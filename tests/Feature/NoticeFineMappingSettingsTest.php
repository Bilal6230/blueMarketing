<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\Correspondence\NoticeFineTypes;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class NoticeFineMappingSettingsTest extends TestCase
{
    private User $owner;
    private User $other;

    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('settings', function (Blueprint $t) {
            $t->id(); $t->string('key')->unique(); $t->string('name'); $t->text('value')->nullable();
            $t->string('type'); $t->string('ext')->nullable(); $t->string('category'); $t->timestamps(); $t->softDeletes();
        });
        Schema::create('projects', function (Blueprint $t) {
            $t->id(); $t->string('project'); $t->boolean('is_active')->default(true); $t->softDeletes();
        });
        Schema::create('charge_types', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->json('project_ids')->nullable();
        });
        Schema::create('users', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('email')->unique(); $t->string('password');
            $t->unsignedBigInteger('project_id'); $t->unsignedInteger('status_id'); $t->timestamps(); $t->softDeletes();
        });
        foreach (['roles', 'permissions'] as $name) {
            Schema::create($name, function (Blueprint $t) {
                $t->id(); $t->string('name'); $t->string('guard_name'); $t->timestamps(); $t->softDeletes();
            });
            Schema::create('model_has_'.$name, function (Blueprint $t) use ($name) {
                $t->unsignedBigInteger($name === 'roles' ? 'role_id' : 'permission_id');
                $t->unsignedBigInteger('model_id'); $t->string('model_type'); $t->softDeletes();
            });
        }
        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id'); $t->unsignedBigInteger('permission_id'); $t->softDeletes();
        });
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        DB::table('projects')->insert([['id'=>1,'project'=>'First'],['id'=>2,'project'=>'Second']]);
        DB::table('charge_types')->insert([
            ['id'=>1,'name'=>'Penalty','project_ids'=>'[1]'],
            ['id'=>2,'name'=>'Development','project_ids'=>'[1,2]'],
            ['id'=>3,'name'=>'Foreign penalty','project_ids'=>'[2]'],
        ]);
        $this->owner = User::create(['name'=>'Owner','email'=>'owner@example.test','password'=>'fixture','project_id'=>1,'status_id'=>1]);
        $this->other = User::create(['name'=>'Other','email'=>'other@example.test','password'=>'fixture','project_id'=>2,'status_id'=>1]);
        foreach (['superadmin', 'admin'] as $name) {
            $role = Role::findOrCreate($name,'web');
            foreach (['read setting','update setting','delete setting'] as $permission) {
                $role->givePermissionTo(Permission::findOrCreate($permission,'web'));
            }
        }
        $this->owner->assignRole('superadmin');
        $this->other->assignRole('admin');
        config(['correspondence.project_fine_types'=>[],'correspondence.fine_type_ids'=>'']);
    }

    public function test_selected_project_fine_mapping_explicit_none_and_stale_version(): void
    {
        $this->actingAs($this->owner)->withCredentials()->withCookie('selected_action','1');
        $state=$this->getJson(route('setting.notice-fine-types.show'))->assertOk()->assertJsonPath('configured',false)->json();
        self::assertSame([2,1],array_column($state['options'],'id'));
        $data=['project_id'=>1,'version'=>$state['version'],'mode'=>'selected','fine_type_ids'=>[3]];
        $this->postJson(route('setting.notice-fine-types.save'),$data)->assertUnprocessable()->assertJsonValidationErrors('fine_type_ids');
        $data['fine_type_ids']=[1];
        $this->postJson(route('setting.notice-fine-types.save'),$data)->assertOk()->assertJsonPath('mapping.fine_type_ids',[1]);
        self::assertSame('fine',NoticeFineTypes::classify(1,1));
        self::assertSame('other',NoticeFineTypes::classify(1,2));
        self::assertDatabaseCount('settings',1);
        $this->postJson(route('setting.notice-fine-types.save'),$data)->assertStatus(409);
        $state=$this->getJson(route('setting.notice-fine-types.show'))->assertOk()->json();
        $this->postJson(route('setting.notice-fine-types.save'),['project_id'=>1,'version'=>$state['version'],'mode'=>'selected'])->assertUnprocessable();
        $this->postJson(route('setting.notice-fine-types.save'),['project_id'=>1,'version'=>$state['version'],'mode'=>'none'])->assertOk()->assertJsonPath('mapping.fine_type_ids',[]);
        self::assertSame('other',NoticeFineTypes::classify(1,1));
        self::assertDatabaseCount('settings',1);
        try { NoticeFineTypes::classify(1,3); self::fail('Foreign charge type classified'); }
        catch (\DomainException $e) { self::assertSame('FINE_TYPE_MAPPING_INVALID',$e->getMessage()); }
        try { NoticeFineTypes::classify(2,2); self::fail('Other project inherited setting'); }
        catch (\DomainException $e) { self::assertSame('FINE_TYPE_MAPPING_REQUIRED',$e->getMessage()); }
    }

    public function test_other_project_denied_and_typed_settings_hidden_from_generic_setting_crud(): void
    {
        $this->actingAs($this->other)->withCredentials()->withCookie('selected_action','1');
        $this->getJson(route('setting.notice-fine-types.show'))->assertForbidden();
        $mapping = Setting::create(['key'=>NoticeFineTypes::key(1),'name'=>'Fine Mapping','value'=>'[1]','type'=>NoticeFineTypes::TYPE,'category'=>'information']);
        $target = Setting::create(['key'=>'crm.operational.target.1.1.calls.2026-12-01.2026-12-31','name'=>'CRM target','value'=>'1','type'=>'crm_operational_target','category'=>'information']);
        $this->actingAs($this->owner)->withCookie('selected_action','1');
        foreach ([$mapping,$target] as $setting) {
            $this->postJson(route('setting.show'),['id'=>$setting->id])->assertForbidden();
            $this->putJson(route('setting.update'),['key'=>[$setting->key],'value'=>['0']])->assertForbidden();
            $this->deleteJson(route('setting.destroy'),['id'=>$setting->id])->assertForbidden();
        }
        self::assertSame('[1]',$mapping->refresh()->value);
        self::assertSame('1',$target->refresh()->value);
        self::assertSame(0,\App\Support\ManagedSettingRecords::exclude(Setting::query())->count());
    }

    public function test_environment_mapping_is_compatible_but_scoped_and_db_takes_precedence(): void
    {
        config(['correspondence.project_fine_types'=>[1=>[1],2=>[3]]]);
        self::assertSame('fine',NoticeFineTypes::classify(1,1));
        self::assertSame('fine',NoticeFineTypes::classify(2,3));
        Setting::create(['key'=>NoticeFineTypes::key(1),'name'=>'Fine mapping','value'=>'[]','type'=>NoticeFineTypes::TYPE,'category'=>'information']);
        self::assertSame('other',NoticeFineTypes::classify(1,1));
        config(['correspondence.project_fine_types'=>[2=>[1]]]);
        $this->expectExceptionMessage('FINE_TYPE_MAPPING_INVALID');
        NoticeFineTypes::classify(2,2);
    }
}
