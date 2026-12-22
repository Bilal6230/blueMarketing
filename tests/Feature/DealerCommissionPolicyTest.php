<?php
namespace Tests\Feature;
use App\Models\Booking;
use App\Models\User;
use App\Services\Booking\DealerCommissionPolicy as Policy;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class DealerCommissionPolicyTest extends TestCase
{
    protected function setUp():void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:','session.driver'=>'array']);
        DB::purge('sqlite');DB::reconnect('sqlite');
        Schema::create('projects',function(Blueprint $t){$t->id();$t->string('project');$t->boolean('is_active');});
        DB::table('projects')->insert([['id'=>10,'project'=>'A','is_active'=>1],['id'=>20,'project'=>'B','is_active'=>1]]);
        Schema::create('users',function(Blueprint $t){$t->id();$t->string('name');$t->string('email');$t->string('password');$t->integer('status_id');$t->integer('project_id');$t->rememberToken();$t->timestamps();$t->softDeletes();});
        Schema::create('permissions',function(Blueprint $t){$t->id();$t->string('name');$t->string('guard_name');$t->timestamps();});
        Schema::create('roles',function(Blueprint $t){$t->id();$t->string('name');$t->string('guard_name');$t->timestamps();});
        Schema::create('model_has_permissions',function(Blueprint $t){$t->unsignedBigInteger('permission_id');$t->string('model_type');$t->unsignedBigInteger('model_id');});
        Schema::create('model_has_roles',function(Blueprint $t){$t->unsignedBigInteger('role_id');$t->string('model_type');$t->unsignedBigInteger('model_id');});
        Schema::create('role_has_permissions',function(Blueprint $t){$t->unsignedBigInteger('role_id');$t->unsignedBigInteger('permission_id');});
        (require database_path('migrations/2026_12_06_150000_add_dealer_commission_policy.php'))->up();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
    private function actor(array $permissions):void
    {
        $id=DB::table('users')->insertGetId(['name'=>'Test','email'=>uniqid().'@example.test','password'=>'unused','status_id'=>1,'project_id'=>10]);
        $user=User::findOrFail($id);
        foreach($permissions as $name)$user->givePermissionTo(Permission::findOrCreate($name,'web'));
        $this->actingAs($user,'web')->withCookie('selected_action','10')->withCredentials();
    }
    public function test_policy_history_is_project_scoped_and_stale_writes_rejected():void
    {
        $this->actor(['read dealer commission policy','update dealer commission policy']);
        $p=app(Policy::class);$url=route('booking.commission-policy.update');
        $initial=Policy::version($p->read(10));
        $first=$this->putJson($url,['threshold'=>'20','reason'=>'Initial policy','expected_version'=>$initial])->assertOk();
        $this->putJson($url,['threshold'=>'30','reason'=>'Stale','expected_version'=>$initial])->assertConflict();
        $second=$this->putJson($url,['threshold'=>'30','reason'=>'Revised policy','expected_version'=>$first->json('version')])->assertOk();
        self::assertSame('30.0000',$second->json('state.current.threshold'));
        self::assertCount(2,$p->read(10)['history']);
        self::assertNull($p->read(20)['current']);
        $this->putJson($url,['threshold'=>'30','reason'=>'Replay','expected_version'=>$second->json('version')])->assertUnprocessable()->assertJsonValidationErrors('threshold');
        self::assertCount(2,$p->read(10)['history']);
        foreach(['0','101','-1','20.12345'] as $invalid)$this->putJson($url,['threshold'=>$invalid,'reason'=>'Invalid','expected_version'=>$second->json('version')])->assertUnprocessable();
        $this->withCookie('selected_action','20')->putJson($url,['threshold'=>'20','reason'=>'Foreign','expected_version'=>Policy::version($p->read(20))])->assertForbidden();
    }
    public function test_read_only_permission_cannot_change_policy():void
    {
        $this->actor(['read dealer commission policy']);
        $this->putJson(route('booking.commission-policy.update'),['threshold'=>20,'reason'=>'Test','expected_version'=>Policy::version(app(Policy::class)->read(10))])->assertForbidden();
    }
    public function test_approval_snapshot_is_not_rewritten_by_policy_change():void
    {
        $p=app(Policy::class);
        $p->change(10,'20','Initial',1,Policy::version($p->read(10)));
        $booking=new Booking(['project_id'=>10]);$booking->agreement_details=['remarks'=>'Keep'];
        DB::transaction(fn()=>$p->freezeAtApproval($booking));
        $p->change(10,'30','Revised',1,Policy::version($p->read(10)));
        DB::transaction(fn()=>$p->freezeAtApproval($booking));
        self::assertSame('20.0000',$p->frozenThreshold($booking));
        self::assertSame('Keep',$booking->agreement_details['remarks']);
        $next=new Booking(['project_id'=>10]);
        DB::transaction(fn()=>$p->freezeAtApproval($next));
        self::assertSame('30.0000',$p->frozenThreshold($next));
        $this->expectException(\DomainException::class);
        $p->frozenThreshold(new Booking(['project_id'=>10]));
    }
    public function test_policy_template_compiles():void
    {
        $compiled=\Illuminate\Support\Facades\Blade::compileString(file_get_contents(resource_path('views/admin/booking/commission-policy.blade.php')));
        self::assertNotEmpty(token_get_all($compiled,TOKEN_PARSE));
    }
    public function test_version_is_stable_under_mysql_json_key_reordering():void
    {
        $a=['current'=>['revision'=>1,'threshold'=>'20.0000'],'history'=>[['revision'=>1,'threshold'=>'20.0000']]];
        $b=['history'=>[['threshold'=>'20.0000','revision'=>1]],'current'=>['threshold'=>'20.0000','revision'=>1]];
        self::assertSame(Policy::version($a),Policy::version($b));
    }
    public function test_ajax_review_edit_and_deactivation_preserve_history():void
    {
        $this->actor(['read dealer commission policy','update dealer commission policy']);
        $p=app(Policy::class);$url=route('booking.commission-policy.update');
        $initial=$this->getJson(route('booking.commission-policy.index'))->assertOk();
        $first=$this->putJson($url,['threshold'=>'20','reason'=>'Initial','expected_version'=>$initial->json('version')])->assertOk();
        $booking=new Booking(['project_id'=>10]);
        DB::transaction(fn()=>$p->freezeAtApproval($booking));
        $second=$this->putJson($url,['threshold'=>'30','reason'=>'Edit','source_revision'=>1,'expected_version'=>$first->json('version')])->assertOk();
        $this->deleteJson(route('booking.commission-policy.destroy',1),['reason'=>'Old','expected_version'=>$second->json('version')])->assertConflict();
        $this->deleteJson(route('booking.commission-policy.destroy',2),['reason'=>'Stale','expected_version'=>$first->json('version')])->assertConflict();
        $deleted=$this->deleteJson(route('booking.commission-policy.destroy',2),['reason'=>'Deactivate','expected_version'=>$second->json('version')])->assertOk();
        self::assertNull($deleted->json('state.current'));
        self::assertCount(3,$p->read(10)['history']);
        self::assertSame('20.0000',$p->frozenThreshold($booking));
        $this->putJson($url,['threshold'=>'25','reason'=>'Restore','source_revision'=>1,'expected_version'=>$deleted->json('version')])->assertOk()->assertJsonPath('state.current.revision',4);
        self::assertNull($p->read(20)['current']);
    }
    public function test_historical_threshold_can_be_selected_again_but_current_duplicate_is_rejected():void
    {
        $this->actor(['read dealer commission policy','update dealer commission policy']);
        $url=route('booking.commission-policy.update');
        $p=app(Policy::class);
        $first=$this->putJson($url,['threshold'=>'30','reason'=>'Initial','expected_version'=>Policy::version($p->read(10))])->assertOk();
        $this->putJson($url,['threshold'=>'30.0000','reason'=>'Duplicate','expected_version'=>$first->json('version')])->assertUnprocessable()->assertJsonValidationErrors('threshold');
        self::assertCount(1,$p->read(10)['history']);
        $second=$this->putJson($url,['threshold'=>'50','reason'=>'New policy','expected_version'=>$first->json('version')])->assertOk();
        $this->putJson($url,['threshold'=>'30','reason'=>'Return to previous threshold','expected_version'=>$second->json('version')])->assertOk()->assertJsonPath('state.current.revision',3)->assertJsonPath('state.current.reason','Return to previous threshold');
        self::assertSame('Initial',$p->read(10)['history'][0]['reason']);
    }
    public function test_booking_with_dealer_agreement_cannot_approve_without_policy_then_freezes_configured_revision():void
    {
        Schema::create('booking_dealer_agreements',function(Blueprint $t){$t->id();$t->integer('booking_id');});
        DB::table('booking_dealer_agreements')->insert(['booking_id'=>123]);
        $booking=(new Booking(['project_id'=>10]))->forceFill(['id'=>123]);$booking->exists=true;
        $policy=app(Policy::class);
        try{
            DB::transaction(fn()=>$policy->freezeAtApproval($booking));
            self::fail('Missing dealer commission policy accepted.');
        }catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){
            self::assertSame(422,$e->getStatusCode());
            self::assertStringContainsString('Dealer Commission Policy',$e->getMessage());
        }
        self::assertNull($booking->agreement_details);
        $policy->change(10,'25','Policy setup',1,Policy::version($policy->read(10)));
        DB::transaction(fn()=>$policy->freezeAtApproval($booking));
        self::assertSame('25.0000',$policy->frozenThreshold($booking));
    }

}
