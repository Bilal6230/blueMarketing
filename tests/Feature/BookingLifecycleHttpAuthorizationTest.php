<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class BookingLifecycleHttpAuthorizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        Schema::create('users',function(Blueprint $t){
            $t->id();$t->string('name');$t->string('email')->unique();$t->string('password');
            $t->timestamp('email_verified_at')->nullable();$t->rememberToken();$t->integer('status_id');
            $t->integer('project_id');$t->timestamps();$t->softDeletes();
        });
        Schema::create('personal_access_tokens',function(Blueprint $t){
            $t->id();$t->morphs('tokenable');$t->string('name');$t->string('token',64)->unique();
            $t->text('abilities')->nullable();$t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable();$t->timestamps();$t->softDeletes();
        });
        Schema::create('projects',function(Blueprint $t){$t->id();$t->string('project');$t->boolean('is_active');});
        DB::table('projects')->insert([['id'=>10,'project'=>'A','is_active'=>1],['id'=>20,'project'=>'B','is_active'=>1]]);
        Schema::create('permissions',function(Blueprint $t){$t->id();$t->string('name');$t->string('guard_name');$t->timestamps();});
        Schema::create('roles',function(Blueprint $t){$t->id();$t->string('name');$t->string('guard_name');$t->timestamps();});
        Schema::create('model_has_permissions',function(Blueprint $t){$t->unsignedBigInteger('permission_id');$t->string('model_type');$t->unsignedBigInteger('model_id');});
        Schema::create('model_has_roles',function(Blueprint $t){$t->unsignedBigInteger('role_id');$t->string('model_type');$t->unsignedBigInteger('model_id');});
        Schema::create('role_has_permissions',function(Blueprint $t){$t->unsignedBigInteger('role_id');$t->unsignedBigInteger('permission_id');});
        Schema::create('bookings',function(Blueprint $t){
            $t->id(); $t->integer('project_id'); $t->integer('plot_id');
            $t->string('lifecycle_status')->nullable(); $t->softDeletes();
        });
        DB::table('bookings')->insert(['id'=>99,'project_id'=>20,'plot_id'=>1,'lifecycle_status'=>'approved']);
        config(['booking.lifecycle_enabled'=>true,'session.driver'=>'array']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }


    private function actor(array $permissions): void
    {
        $id=DB::table('users')->insertGetId(['name'=>'Test','email'=>uniqid().'@example.test','password'=>'unused','status_id'=>1,'project_id'=>10]);
        $user=User::findOrFail($id);
        foreach($permissions as $permission) $user->givePermissionTo(Permission::findOrCreate($permission,'web'));
        $this->actingAs($user,'web');
    }

    private function cases(): array
    {
        $payment=['amount'=>'10.00','date'=>now()->toDateString(),'reason'=>'Test','request_key'=>'12345678-1234-4234-8234-123456789012','method'=>'cash'];
        return [
            ['GET','booking.drafts',[],[],false],
            ['GET','booking.history',['view booking report'],[],true],
            ['GET','booking.final.payment-state',[],[],true],
            ['POST','booking.final.refund',['finance dr create','approve booking draft'],$payment,true],
            ['POST','booking.drafts.bank-attribution',['update booking','finance cr create'],['action'=>'link','method'=>'cheque','instrument_id'=>1,'reason'=>'Test'],true],
            ['POST','booking.drafts.transition',['approve booking draft'],['action'=>'approve','expected_version'=>str_repeat('a',64)],true],
            ['POST','booking.drafts.transition',['create booking'],['action'=>'submit','expected_version'=>str_repeat('a',64)],true],
            ['POST','booking.drafts.transition',['delete booking'],['action'=>'cancel','expected_version'=>str_repeat('a',64),'reason'=>'Test'],true],
            ['POST','booking.drafts.advance',['finance cr create'],$payment+['kind'=>'receipt'],true],
            ['POST','booking.drafts.advance',['finance dr create'],$payment+['kind'=>'refund'],true],
            ['PUT','booking.drafts.update',['update booking'],['expected_version'=>str_repeat('a',64),'reason'=>'Test'],true],
        ];
    }

    private function hit(array $case)
    {
        [$method,$name,,$data,$hasId]=$case;
        return $this->withCredentials()->json($method,route($name,$hasId?['id'=>99]:[]),$data);
    }

    private function allPermissions(): array
    {
        return ['read booking','view booking report','finance plot-receipt create','finance dr create','approve booking draft','update booking','finance cr create','create booking','delete booking'];
    }

    public function test_guest_cannot_access_lifecycle_routes(): void
    {
        foreach($this->cases() as $case) $this->hit($case)->assertUnauthorized();
    }

    public function test_read_permission_is_required_even_with_action_permissions(): void
    {
        $this->actor(array_values(array_diff($this->allPermissions(),['read booking'])));
        $this->withCookie('selected_action','10');
        foreach($this->cases() as $case) $this->hit($case)->assertForbidden();
    }

    public function test_foreign_selected_project_is_rejected(): void
    {
        $this->actor($this->allPermissions());
        $this->withCookie('selected_action','20');
        foreach($this->cases() as $case) $this->hit($case)->assertForbidden();
    }

    public function test_missing_selected_project_is_rejected(): void
    {
        $this->actor($this->allPermissions());
        foreach($this->cases() as $case) $this->hit($case)->assertForbidden();
    }

    public function test_inactive_selected_project_is_rejected(): void
    {
        $this->actor($this->allPermissions());
        DB::table('projects')->where('id',10)->update(['is_active'=>0]);
        $this->withCookie('selected_action','10');
        foreach($this->cases() as $case) $this->hit($case)->assertForbidden();
    }

    public function test_action_permissions_are_required_independently(): void
    {
        $this->withCookie('selected_action','10');
        foreach($this->cases() as $case){
            foreach($case[2] as $missing){
                $this->actor(array_values(array_diff($this->allPermissions(),[$missing])));
                $this->hit($case)->assertForbidden();
            }
        }
    }

    public function test_foreign_booking_identity_is_not_accessible_in_own_project(): void
    {
        $this->actor($this->allPermissions());
        $this->withCookie('selected_action','10');
        foreach($this->cases() as $case){
            if($case[4]) $this->hit($case)->assertNotFound();
        }
        $this->assertDatabaseHas('bookings',['id'=>99,'project_id'=>20,'lifecycle_status'=>'approved']);
        $this->assertDatabaseCount('bookings',1);
    }

    public function test_disabled_lifecycle_routes_are_not_accessible(): void
    {
        $this->actor($this->allPermissions());
        $this->withCookie('selected_action','10');
        config(['booking.lifecycle_enabled'=>false]);
        foreach($this->cases() as $case){
            if($case[1]!=='booking.history') $this->hit($case)->assertNotFound();
        }
    }

    public function test_workspace_navigation_permissions_are_independent(): void
    {
        $url=route('booking.workspace');
        $this->getJson($url)->assertUnauthorized();
        $this->actor([]);
        $this->withCookie('selected_action','10')->withCredentials()->getJson($url)->assertForbidden();
        $this->actor(['read booking proposal']);
        $this->get($url)->assertRedirect(route('booking.workspace',['tab'=>'proposal']));
        $this->getJson($url.'?tab=sale')->assertForbidden();
        $this->get($url.'?tab=sale',['X-Booking-Workspace'=>'fragment'])->assertForbidden();
        $this->getJson($url.'?tab=draft')->assertForbidden();
        $this->actor(['read booking']);
        $this->get($url)->assertRedirect(route('booking.workspace',['tab'=>'sale']));
        $this->get(route('booking.plot.index'))->assertRedirect(route('booking.workspace',['tab'=>'sale']));
        $this->get(route('booking.drafts'))->assertRedirect(route('booking.workspace',['tab'=>'draft']));
        $this->getJson($url.'?tab=proposal')->assertForbidden();
        config(['booking.lifecycle_enabled'=>false]);
        $this->getJson($url.'?tab=draft')->assertForbidden();
        $this->getJson($url.'?tab=unknown')->assertUnprocessable();
        $this->withCookie('selected_action','20')->getJson($url)->assertForbidden();
    }

    public function test_workspace_renders_only_authorized_native_tab(): void
    {
        $this->actor(['read booking','read booking proposal']);
        $this->withCookie('selected_action','10')->withCredentials();
        $controller=\Mockery::mock(\App\Http\Controllers\BookingController::class);
        $controller->shouldReceive('index')->once()->andReturn(view('admin.booking.partials.workspace-tabs',['activeBookingTab'=>'sale']));
        $controller->shouldReceive('draftDirectory')->once()->andReturn(view('admin.booking.partials.workspace-tabs',['activeBookingTab'=>'draft']));
        $this->app->instance(\App\Http\Controllers\BookingController::class,$controller);
        $this->get(route('booking.workspace'))->assertRedirect(route('booking.workspace',['tab'=>'proposal']));
        $this->get(route('booking.workspace',['tab'=>'sale']))->assertOk()->assertSee('Proposal')->assertSee('Draft Booking')->assertSee('Plot Sale');
        $this->get(route('booking.workspace',['tab'=>'draft']))->assertOk()->assertSee('aria-current="page" >Draft Booking',false);
    }

    public function test_duplicate_post_routes_are_retired_without_touching_booking_rows(): void
    {
        $this->actor($this->allPermissions());
        $this->withCookie('selected_action','10')->withCredentials();
        $this->postJson('/admin/booking/final/99/receipt',[])->assertNotFound();
        $this->getJson('/admin/booking/plot/schedule/99')->assertNotFound();
        $this->postJson('/admin/booking/plot/schedule/store',[])->assertNotFound();
        $this->postJson('/admin/booking/plot/voucher/update/99',[])->assertNotFound();
        $this->assertDatabaseCount('bookings',1);
        $this->assertDatabaseHas('bookings',['id'=>99,'project_id'=>20,'lifecycle_status'=>'approved']);
    }

    public function test_legacy_receive_bookmark_requires_canonical_ppr_permission(): void
    {
        $url=route('payment_schedule.cash');
        $this->actor(['read slip']);
        $this->withCookie('selected_action','10')->withCredentials()->getJson($url)->assertForbidden();
        $this->actor(['finance plot-receipt view']);
        $this->get($url)->assertRedirect(route('finance.voucher.plot-receipt.workspace'));
    }
}
