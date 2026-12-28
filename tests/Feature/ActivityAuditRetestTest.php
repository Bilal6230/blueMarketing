<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Audit\ActivityAuditContext;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Exercise the normal admin and auth routes against isolated SQLite data. */
final class ActivityAuditRetestTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'recaptcha.api_site_key' => '', 'recaptcha.api_secret_key' => '']);
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');

        Schema::create('users', function (Blueprint $table): void {
            $table->id(); $table->string('name'); $table->string('email')->unique(); $table->string('password');
            $table->unsignedInteger('project_id'); $table->unsignedInteger('status_id')->default(1);
            $table->rememberToken(); $table->timestamps(); $table->softDeletes();
        });
        Schema::create('projects', function (Blueprint $table): void {
            $table->id(); $table->string('project'); $table->boolean('is_active')->default(true);
        });
        DB::table('projects')->insert([
            ['id' => 1, 'project' => 'Project One'],
            ['id' => 2, 'project' => 'Project Two'],
        ]);
        foreach (['roles', 'permissions'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->id(); $table->string('name'); $table->string('guard_name'); $table->timestamps(); $table->softDeletes();
            });
        }
        foreach (['permissions', 'roles'] as $name) {
            Schema::create('model_has_'.$name, function (Blueprint $table) use ($name): void {
                $table->unsignedBigInteger($name === 'permissions' ? 'permission_id' : 'role_id');
                $table->unsignedBigInteger('model_id'); $table->string('model_type'); $table->softDeletes();
            });
        }
        Schema::create('role_has_permissions', function (Blueprint $table): void {
            $table->unsignedBigInteger('role_id'); $table->unsignedBigInteger('permission_id'); $table->softDeletes();
        });
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id(); $table->morphs('tokenable'); $table->string('name'); $table->string('token', 64)->unique();
            $table->text('abilities')->nullable(); $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable(); $table->timestamps(); $table->softDeletes();
        });
        Schema::create('activity_audits', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('actor_id'); $table->string('action',12);
            $table->string('route_name')->nullable(); $table->string('request_path');
            $table->unsignedInteger('response_status'); $table->string('ip_address')->nullable();
            $table->string('request_id')->nullable(); $table->timestamp('created_at')->nullable();
        });
        Schema::create('activity_audit_impacts', function (Blueprint $table): void {
            $table->id(); $table->unsignedBigInteger('activity_audit_id')->nullable(); $table->string('request_token')->nullable();
            $table->string('table_name'); $table->string('operation'); $table->string('record_id')->nullable();
            $table->string('capture_type'); $table->text('before_values')->nullable(); $table->text('after_values')->nullable();
            $table->unsignedInteger('statement_count')->default(1); $table->timestamp('created_at')->nullable();
        });
        Schema::create('settings', function (Blueprint $table): void {
            $table->id(); $table->string('key'); $table->string('name'); $table->string('type');
            $table->string('category'); $table->text('value')->nullable(); $table->timestamps(); $table->softDeletes();
        });
        Schema::create('ledgers', function (Blueprint $table): void {
            $table->id(); $table->string('type'); $table->softDeletes();
        });
        Schema::create('project_voucher_availability', function (Blueprint $table): void {
            $table->id(); $table->unsignedInteger('project_id'); $table->string('series');
            $table->boolean('is_active'); $table->unsignedBigInteger('updated_by'); $table->timestamps();
        });
    }

    private function actor(string $name, int $project, string $role, array $permissions = []): User
    {
        $user = User::create(['name' => $name, 'email' => strtolower(str_replace(' ', '.', $name)).'@example.test',
            'password' => Hash::make('fixture-password-ONLY'), 'project_id' => $project, 'status_id' => 1]);
        $user->assignRole(Role::findOrCreate($role, 'web'));
        foreach ($permissions as $permission) $user->givePermissionTo(Permission::findOrCreate($permission, 'web'));
        return $user->fresh();
    }

    private function context(int $id): ?object
    {
        return DB::table('activity_audit_impacts')->where('activity_audit_id', $id)
            ->where('capture_type', ActivityAuditContext::TYPE)->first();
    }

    public function test_web_login_failed_password_then_successful_login_and_logout_are_attributed_without_credentials(): void
    {
        $user = $this->actor('Audit Employee', 1, 'employee');
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7']);
        $this->postJson('/login', ['email' => $user->email, 'password' => 'wrong-password-DO-NOT-LOG', 'projects_id' => 1])
            ->assertUnprocessable();
        $this->assertGuest();
        $failed = DB::table('activity_audits')->first();
        $this->assertSame('LOGIN_FAILED', $failed->action);
        $this->assertSame(0, (int) $failed->actor_id);
        $this->assertSame(422, (int) $failed->response_status);
        $this->assertSame('203.0.113.7', $failed->ip_address);
        $this->assertNull($this->context($failed->id)->record_id);

        $this->post('/login', ['email' => $user->email, 'password' => 'fixture-password-ONLY', 'projects_id' => 1])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);
        $success = DB::table('activity_audits')->latest('id')->first();
        $this->assertSame('LOGIN', $success->action);
        $this->assertSame($user->id, (int) $success->actor_id);
        $this->assertSame('1', $this->context($success->id)->record_id);
        $this->post('/logout')->assertRedirect();
        $this->assertGuest();
        $logout = DB::table('activity_audits')->latest('id')->first();
        $this->assertSame('LOGOUT', $logout->action);
        $this->assertSame($user->id, (int) $logout->actor_id);
        $this->assertSame(3, DB::table('activity_audits')->count());
        $all = json_encode([DB::table('activity_audits')->get(), DB::table('activity_audit_impacts')->get()]);
        foreach ([$user->email, 'wrong-password-DO-NOT-LOG', 'fixture-password-ONLY', $user->password] as $secret) {
            $this->assertStringNotContainsString($secret, $all);
        }
    }

    public function test_mobile_login_and_token_logout_emit_single_identity_safe_auth_events(): void
    {
        $user = $this->actor('Mobile Auditor', 1, 'superadmin');
        $this->postJson('/api/v1/mobile/auth/login', ['email' => $user->email, 'password' => 'wrong-mobile-password', 'project_id' => 2])
            ->assertUnauthorized();
        $token = $this->postJson('/api/v1/mobile/auth/login', ['email' => $user->email, 'password' => 'fixture-password-ONLY', 'project_id' => 2])
            ->assertOk()->json('data.token');
        $this->assertNotEmpty($token);
        $this->withToken($token)->postJson('/api/v1/mobile/auth/logout', ['project_id' => 2])->assertOk();
        $events = DB::table('activity_audits')->orderBy('id')->get();
        $this->assertSame(['LOGIN_FAILED', 'LOGIN', 'LOGOUT'], $events->pluck('action')->all());
        $this->assertSame([0, $user->id, $user->id], $events->pluck('actor_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame('2', $this->context($events[1]->id)->record_id);
        $this->assertSame('2', $this->context($events[2]->id)->record_id);
        $this->assertNotNull(DB::table('personal_access_tokens')->value('deleted_at'));
        $this->assertSame(0, DB::table('activity_audit_impacts')->where('capture_type', '<>', ActivityAuditContext::TYPE)->count());
        $all = json_encode([DB::table('activity_audits')->get(), DB::table('activity_audit_impacts')->get()]);
        foreach ([$user->email, 'wrong-mobile-password', 'fixture-password-ONLY', $token] as $secret) {
            $this->assertStringNotContainsString($secret, $all);
        }
    }

    public function test_information_contact_unchanged_save_records_event_without_fake_row_write(): void
    {
        $actor = $this->actor('Audit Super', 1, 'superadmin', ['update setting', 'read activity audit']);
        $this->actingAs($actor)->withCookie('selected_action', '1');
        Carbon::setTestNow(Carbon::parse('2026-12-27 10:00:00'));
        try {
            DB::table('settings')->insert(['key' => 'app_map_loaction', 'name' => 'Map location',
                'type' => 'text', 'category' => 'contact', 'value' => 'unchanged contact details',
                'created_at' => now(), 'updated_at' => now()]);
            $this->putJson(route('setting.update'), ['key' => ['app_map_loaction'],
                'value' => ['unchanged contact details']])->assertOk()->assertJsonPath('success', true);
            $event = DB::table('activity_audits')->where('route_name', 'setting.update')->first();
            $this->assertNotNull($event);
            $this->assertSame('SAVE', $event->action);
            $this->assertSame(200, (int) $event->response_status);
            $this->assertSame('GLOBAL', $this->context($event->id)->operation);
            $this->assertSame('1', $this->context($event->id)->record_id);
            $this->assertSame(0, DB::table('activity_audit_impacts')->where('capture_type', '<>', ActivityAuditContext::TYPE)->count());
            $this->assertSame('unchanged contact details', DB::table('settings')->value('value'));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_rejected_sensitive_mutations_are_audited_but_read_only_ajax_failures_are_not(): void
    {
        $actor = $this->actor('Limited Admin', 1, 'admin', ['update setting']);
        $this->actingAs($actor)->withCookie('selected_action', '1');
        $this->putJson(route('setting.update'), ['key' => ['protected-looking-key'], 'value' => ['do-not-store']])
            ->assertUnprocessable();
        $this->postJson(route('role.store'), ['name' => 'Admin'])->assertForbidden();
        $this->postJson(route('finance.voucher-settings.save'), ['voucher_type' => 'CR', 'approval_required' => true])->assertForbidden();
        // This action is rejected by route-level finance authorization before the controller.
        $this->postJson(route('finance.daily-vouchers.approvals.policy'), ['actor_id' => 99])->assertForbidden();
        $events = DB::table('activity_audits')->orderBy('id')->get();
        $this->assertSame(['setting.update', 'role.store', 'finance.voucher-settings.save', 'finance.daily-vouchers.approvals.policy'], $events->pluck('route_name')->all());
        $this->assertSame(['REJECTED', 'REJECTED', 'REJECTED', 'REJECTED'], $events->pluck('action')->all());
        $this->assertSame([422,403,403,403], $events->pluck('response_status')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(0, DB::table('activity_audit_impacts')->where('capture_type', '<>', ActivityAuditContext::TYPE)->count());
        $this->assertStringNotContainsString('do-not-store', json_encode([DB::table('activity_audits')->get(), DB::table('activity_audit_impacts')->get()]));
        $this->postJson(route('user.show'), ['id' => 1])->assertForbidden();
        $this->assertSame(4, DB::table('activity_audits')->count());
    }

    public function test_rejected_account_and_employee_definition_attempts_are_audited_without_payloads_or_fake_impacts(): void
    {
        Schema::create('account_types',function(Blueprint $t): void {
            $t->id(); $t->unsignedInteger('project_id')->nullable(); $t->boolean('status')->default(1);
        });
        Schema::create('head_accountings',function(Blueprint $t): void {
            $t->id(); $t->string('name'); $t->unsignedInteger('acct_type')->nullable(); $t->boolean('is_active'); $t->timestamps();
        });
        DB::table('head_accountings')->insert(['id'=>1,'name'=>'Private Duplicate Account','acct_type'=>null,'is_active'=>true]);
        $super = $this->actor('Definition Auditor', 1, 'superadmin', ['create accounting','read accounting','read activity audit']);
        $local = $this->actor('Restricted Employee', 1, 'admin', ['read activity audit']);
        $this->actingAs($super)->withCredentials()->withCookie('selected_action','1')
            ->postJson(route('accounting.head_store'),['name'=>'private duplicate account','is_active'=>true,'request_secret'=>'NEVER-STORE-THIS'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $event=DB::table('activity_audits')->latest('id')->first();
        $this->assertSame('accounting.head_store',$event->route_name);
        $this->assertSame('REJECTED',$event->action);
        $this->assertSame(422,(int)$event->response_status);
        $this->assertSame('GLOBAL',$this->context($event->id)->operation);
        $this->assertSame('1',$this->context($event->id)->record_id);
        $this->assertDatabaseCount('head_accountings',1);
        $this->getJson(route('activity-audit.index').'?column_values[method][]=REJECTED')->assertOk()
            ->assertJsonPath('recordsFiltered',1)->assertJsonPath('data.0.action','REJECTED');
        $this->actingAs($local)->withCredentials()->withCookie('selected_action','1')
            ->postJson(route('employee-definitions.store'),['kind'=>'department','name'=>'PRIVATE-DEPARTMENT'])->assertForbidden();
        $localEvent=DB::table('activity_audits')->latest('id')->first();
        $this->assertSame('employee-definitions.store',$localEvent->route_name);
        $this->assertSame('REJECTED',$localEvent->action);
        $this->assertSame(403,(int)$localEvent->response_status);
        $this->assertSame('CONTEXT',$this->context($localEvent->id)->operation);
        $this->assertSame('1',$this->context($localEvent->id)->record_id);
        $this->getJson(route('activity-audit.index'))->assertOk()->assertJsonPath('recordsTotal',1)
            ->assertJsonPath('data.0.id',$localEvent->id);
        $this->getJson(route('activity-audit.show',$event->id))->assertNotFound();
        // Failed POST lookup is still not a mutation attempt.
        $this->postJson(route('accounting.head_show'),['id'=>1])->assertForbidden();
        $this->assertSame(2,DB::table('activity_audits')->count());
        $this->assertSame(0,DB::table('activity_audit_impacts')->where('capture_type','<>',ActivityAuditContext::TYPE)->count());
        foreach (['private duplicate account','NEVER-STORE-THIS','PRIVATE-DEPARTMENT'] as $value) {
            $this->assertStringNotContainsString($value,json_encode([DB::table('activity_audits')->get(),DB::table('activity_audit_impacts')->get()]));
        }
    }

    public function test_default_selected_project_filters_counts_exports_and_details_without_cross_project_leak(): void
    {
        $super = $this->actor('Super Auditor', 1, 'superadmin', ['update setting', 'read activity audit']);
        $local = $this->actor('Local Auditor', 1, 'admin', ['update setting', 'read activity audit']);
        $this->actingAs($super)->withCredentials()->withCookie('selected_action', '1')
            ->postJson(route('setting.voucher-availability.save'), ['series' => 'CR', 'is_active' => false])->assertOk();
        $one = DB::table('activity_audits')->latest('id')->first()->id;
        $this->actingAs($super)->withCredentials()->withCookie('selected_action', '2')
            ->postJson(route('setting.voucher-availability.save'), ['series' => 'CR', 'is_active' => false])->assertOk();
        $two = DB::table('activity_audits')->latest('id')->first()->id;
        $this->assertSame('1', $this->context($one)->record_id);
        $this->assertSame('2', $this->context($two)->record_id);

        $this->actingAs($super)->withCredentials()->withCookie('selected_action', '1')
            ->putJson(route('setting.update'), ['key' => ['unavailable'], 'value' => ['ignore']])->assertUnprocessable();
        $global = DB::table('activity_audits')->latest('id')->first()->id;
        $this->assertSame('GLOBAL', $this->context($global)->operation);
        $legacy = DB::table('activity_audits')->insertGetId(['actor_id' => $local->id, 'action' => 'POST',
            'route_name' => 'old.write', 'request_path' => 'admin/old', 'ip_address' => '127.0.0.1', 'response_status' => 200, 'created_at' => now()]);
        $url = route('activity-audit.index');
        $this->withCookie('selected_action', '2');
        $this->getJson($url)->assertOk()->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.id', $two)
            ->assertJsonPath('data.0.project_name', 'Project Two');
        $this->getJson($url.'?project_scope=all')->assertOk()->assertJsonPath('recordsTotal', 4);
        $this->getJson($url.'?project_scope=1')->assertOk()->assertJsonPath('recordsTotal', 2);
        $this->getJson($url.'?project_scope=unassigned')->assertOk()->assertJsonPath('data.0.id', $legacy);
        $this->getJson($url.'?project_scope=1&column_actor_id=Super&column_route=voucher-availability&column_date_from='.now()->format('Y-m-d'))
            ->assertOk()->assertJsonPath('recordsFiltered', 1)->assertJsonPath('data.0.id', $one);

        $this->actingAs($local)->withCredentials()->withCookie('selected_action', '1');
        $this->getJson($url)->assertOk()->assertJsonPath('recordsTotal', 1)->assertJsonPath('data.0.id', $one);
        $this->getJson($url.'?project_scope=all')->assertForbidden();
        $this->getJson($url.'?project_scope=2')->assertForbidden();
        $this->getJson(route('activity-audit.show', $two))->assertNotFound();
        $this->getJson(route('activity-audit.show', $legacy))->assertNotFound();
        $this->getJson(route('activity-audit.show', $global))->assertNotFound();
        $self = $this->getJson(route('activity-audit.show', $one))->assertOk()->assertJsonPath('event.project_name', 'Project One');
        $this->assertNotContains(ActivityAuditContext::TYPE, array_column($self->json('impacts'), 'capture_type'));
        $this->actingAs($local)->withCredentials()->withCookie('selected_action', '2')->getJson($url)->assertForbidden();
    }
}
