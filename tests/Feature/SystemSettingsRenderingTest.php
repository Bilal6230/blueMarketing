<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\SettingSeeder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class SystemSettingsRenderingTest extends TestCase
{
    public function test_setting_and_its_included_views_compile_to_valid_php(): void
    {
        // view:cache only compiles; it does not parse PHP or detect an orphan
        // endif when Blade accidentally consumes an inline @php as a block.
        $compiler = app('blade.compiler');
        $views = [
            'admin.setting',
            'admin.finance.settings-voucher-display',
            'admin.finance.settings-financial-mapping',
            'admin.finance.settings-accounts',
            'admin.settings.employee-app-icon',
            'admin.attendance.settings-tab',
            'admin.service_integrations',
            'admin.service_integrations_script',
            'admin.settings.erp-assistant',
            'admin.partials.table-skeleton-rows',
            'admin.layouts.master',
            'admin.layouts.navbar',
            'admin.layouts.sidebar-menu',
            'admin.layouts.modal',
            'admin.layouts.script',
            'admin.layouts.footer',
            'admin.partials.erp-assistant',
            'admin.partials.erp-assistant-mascot',
        ];

        foreach ($views as $view) {
            $path = app('view.finder')->find($view);
            try {
                token_get_all($compiler->compileString(file_get_contents($path)), TOKEN_PARSE);
                self::assertTrue(true, $view);
            } catch (\ParseError $e) {
                self::fail($view.' compiled to invalid PHP: '.$e->getMessage());
            }
        }
    }

    public function test_authenticated_system_settings_route_renders_text_and_image_preview_fields(): void
    {
        self::assertSame('sqlite', config('database.default'));
        self::assertSame(':memory:', DB::connection()->getDatabaseName());

        Schema::create('settings', function (Blueprint $table): void {
            $table->id(); $table->string('key')->unique(); $table->string('name');
            $table->string('type'); $table->string('ext')->nullable(); $table->string('category')->nullable();
            $table->text('value')->nullable(); $table->timestamps(); $table->softDeletes();
        });
        Schema::create('ledgers', function (Blueprint $table): void {
            $table->id(); $table->string('type'); $table->softDeletes();
        });
        Schema::create('projects', function (Blueprint $table): void {
            $table->id(); $table->string('project'); $table->boolean('is_active'); $table->softDeletes();
        });
        DB::table('projects')->insert(['id'=>1, 'project'=>'Fixture Project', 'is_active'=>1]);
        Schema::create('employee_profiles', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('project_id'); $table->unsignedBigInteger('user_id')->nullable();
            $table->string('employee_code'); $table->boolean('is_active');
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id(); $table->string('name'); $table->string('email')->unique(); $table->string('password');
            $table->unsignedBigInteger('project_id'); $table->unsignedInteger('status_id');
            $table->string('avatar')->nullable(); $table->timestamps(); $table->softDeletes();
        });
        foreach (['roles', 'permissions'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->id(); $table->string('name'); $table->string('guard_name'); $table->timestamps(); $table->softDeletes();
            });
            Schema::create('model_has_'.$name, function (Blueprint $table) use ($name): void {
                $table->unsignedBigInteger($name === 'roles' ? 'role_id' : 'permission_id');
                $table->unsignedBigInteger('model_id'); $table->string('model_type'); $table->softDeletes();
            });
        }
        Schema::create('role_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id'); $table->unsignedBigInteger('permission_id'); $table->softDeletes();
        });
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        (new SettingSeeder())->run();
        $actor = User::create(['name'=>'Fixture Owner', 'email'=>'owner@example.test',
            'password'=>'fixture-only', 'project_id'=>1, 'status_id'=>1]);
        $role = Role::findOrCreate('superadmin', 'web');
        $role->givePermissionTo(Permission::findOrCreate('read setting', 'web'));
        $role->givePermissionTo(Permission::findOrCreate('update setting', 'web'));
        $actor->assignRole($role);

        $this->withoutExceptionHandling();
        $this->actingAs($actor)->withCredentials()->withCookie('selected_action', '1');
        $this->get(route('setting.index'))
            ->assertOk()
            ->assertSee('id="settings-information-form"', false)
            ->assertSee('id="setting-app_name"', false)
            ->assertSee('id="setting-app_map_loaction"', false)
            ->assertSee('id="settings-upload-app_loading_gif"', false)
            ->assertSee('Default loading image')
            ->assertSee(asset('images/loading-indicator.svg'), false)
            ->assertDontSee(asset('storage/loading.gif'), false);
        $custom = 'images/logo/blue-marketing-logo.png';
        DB::table('settings')->where('key', 'app_loading_gif')->update(['value'=>$custom]);
        $this->get(route('setting.index', ['tab'=>'service-integrations']))
            ->assertOk()
            ->assertSee('id="si-table"', false)
            ->assertSee('id="erp-assistant-config"', false)
            ->assertSee('Built-in ERP knowledge')
            ->assertSee('No manual setup or upload is required.')
            ->assertSee('Optional company-specific guidance')
            ->assertSee('class="ai-knowledge-grid"', false)
            ->assertSee('class="ai-settings-tabs"', false)
            ->assertSee('class="ai-usage-metrics"', false)
            ->assertSee('Est. cost (USD)')
            ->assertSee('ai-report-table ai-audit-table')
            ->assertSee('erp-assistant-settings.css')
            ->assertSee(asset($custom), false)
            ->assertDontSee('Default loading image');

        // Verify the actual authenticated shell, not just the assistant's API.
        // A configured provider must not expose the floating icon to a role
        // without the explicit grant (even an otherwise omnipotent owner).
        (require database_path('migrations/2026_12_15_120000_create_service_integrations_table.php'))->up();
        // Actual SMS integration GET/save/test endpoints, with fake
        // credentials and a format-only test that cannot send a paid message.
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        $smsToken=str_repeat('b',32);
        $sms=['enabled'=>'0','account_sid'=>'AC'.str_repeat('a',32),'auth_token'=>$smsToken,'from'=>'+12025550123'];
        $this->postJson(route('setting.service-integrations.save',['key'=>'sms']),['revision'=>0,'values'=>$sms])->assertOk();
        $record=\App\Models\ServiceIntegration::where('service','sms')->firstOrFail();
        self::assertSame(1,$record->revision);
        self::assertStringNotContainsString($smsToken,DB::table('service_integrations')->where('service','sms')->value('configuration'));
        $this->getJson(route('setting.service-integrations.index'))->assertOk()->assertJsonMissingPath('services.sms.values.auth_token')
            ->assertJsonPath('services.sms.present.auth_token',true);
        $this->postJson(route('setting.service-integrations.test',['key'=>'sms']),['revision'=>1])->assertOk()
            ->assertJsonPath('message','SMS settings format validated. No SMS was sent; provider delivery is not verified.');
        \Illuminate\Support\Facades\Http::assertNothingSent();
        $this->postJson(route('setting.service-integrations.save',['key'=>'sms']),['revision'=>1,'values'=>array_replace($sms,['account_sid'=>'AC'.str_repeat('c',32),'auth_token'=>''])])
            ->assertUnprocessable()->assertJsonValidationErrors('auth_token');
        $service = \App\Models\ServiceIntegration::create([
            'service'=>'erp_assistant','configuration'=>['mode'=>'mock','enabled'=>true,'speech'=>'browser'],
            'revision'=>1,'created_by'=>$actor->id,'updated_by'=>$actor->id,'audit'=>[],
        ]);
        $this->get(route('setting.index'))->assertOk()->assertDontSee('id="erp-assistant"', false);
        $role->givePermissionTo(Permission::findOrCreate(\App\Services\Assistant\AssistantAccess::PERMISSION, 'web'));
        $this->get(route('setting.index'))->assertOk()->assertSee('id="erp-assistant"', false);

        $userAccess = \App\Models\ServiceIntegration::create([
            'service'=>'robin_user_'.$actor->id,'configuration'=>['enabled'=>false],
            'revision'=>1,'created_by'=>$actor->id,'updated_by'=>$actor->id,'audit'=>[],
        ]);
        $this->get(route('setting.index'))->assertOk()->assertDontSee('id="erp-assistant"', false);
        $userAccess->update(['configuration'=>['enabled'=>true],'revision'=>2]);
        $service->update(['configuration'=>['mode'=>'mock','enabled'=>false,'speech'=>'browser'],'revision'=>2]);
        $this->get(route('setting.index'))->assertOk()->assertDontSee('id="erp-assistant"', false);

        // The owner still manages per-user access while the assistant is globally off.
        $role->givePermissionTo(Permission::findOrCreate('read user', 'web'));
        $role->givePermissionTo(Permission::findOrCreate('update user', 'web'));
        DB::table('projects')->insert(['id'=>2,'project'=>'Foreign Project','is_active'=>1]);
        $employee = User::create(['name'=>'Local Employee','email'=>'local@example.test','password'=>'fixture','project_id'=>1,'status_id'=>1]);
        $foreign = User::create(['name'=>'Foreign Employee','email'=>'foreign@example.test','password'=>'fixture','project_id'=>2,'status_id'=>1]);
        $service->update(['configuration'=>['name'=>'Atlas','mode'=>'mock','enabled'=>false,'speech'=>'browser'],'revision'=>3]);
        $response=$this->get(route('user.index'))->assertOk()->assertSee('Atlas Status')->assertSee('Atlas access for Local Employee')
            ->assertDontSee('Atlas access for Foreign Employee')->assertSee('Not available');
        $document=new \DOMDocument();
        $previous=libxml_use_internal_errors(true);
        try {$document->loadHTML($response->getContent());}
        finally {libxml_clear_errors();libxml_use_internal_errors($previous);}
        $xpath=new \DOMXPath($document);
        $headers=$xpath->query('//table[@id="bmAccountDirectory"]/thead/tr/th');
        self::assertSame(11,$headers->length);
        self::assertSame('Status',trim($headers->item(7)->textContent));
        self::assertSame('Atlas Status',trim($headers->item(8)->textContent));
        foreach ($xpath->query('//table[@id="bmAccountDirectory"]/tbody/tr') as $row) {
            self::assertSame($headers->length,$xpath->query('./td',$row)->length,'Skeleton and actual row align.');
        }
        self::assertSame(2,$xpath->query('//td[contains(@class,"bm-assistant-status-cell")]//input[@class="robin-access-toggle"]')->length);
        self::assertSame(0,$xpath->query('//td[contains(@class,"bm-assistant-status-cell")]//input[@class="status-toggle"]')->length);
        self::assertSame('Atlas AI Assistant',\App\Support\Finance\RolePermissionCatalog::generalModuleLabel('robin-assistant'));
        $this->postJson(route('user.robin.toggle'),['id'=>$employee->id,'enabled'=>false,'revision'=>0])->assertOk()
            ->assertJsonPath('message','Atlas account access deactivated.');
        self::assertSame(1,(int)$employee->fresh()->status_id);
        $this->withExceptionHandling()->postJson(route('user.robin.toggle'),['id'=>$foreign->id,'enabled'=>false,'revision'=>0])->assertNotFound();
        $this->withoutExceptionHandling();

        // Settings and the actual floating shell use the configured name too.
        $service->update(['configuration'=>['name'=>'Atlas','mode'=>'mock','enabled'=>true,'speech'=>'browser'],'revision'=>4]);
        $this->get(route('setting.index',['tab'=>'service-integrations']))->assertOk()
            ->assertSee('value="Atlas"',false)->assertSee('Drag to move Atlas')->assertSee('Open Atlas');
        $this->getJson(route('erp-assistant.status'))->assertOk()->assertJsonPath('name','Atlas');
        $this->assertSame('booking.financial-dashboard',app(\App\Services\Assistant\ErpModuleCatalog::class)->matchDirect('Hi Atlas open booking financial dashboard'));
        $service->update(['configuration'=>['name'=>'<img onerror=alert(1)>','mode'=>'mock','enabled'=>false]]);
        self::assertSame('Robin',app(\App\Services\Assistant\AssistantSettings::class)->displayName());
    }
}
