<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class BookingProposalDirectoryTest extends TestCase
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
        Schema::create('leads',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->boolean('is_active')->default(true);$t->timestamps();$t->softDeletes();
        });
        Schema::create('lead_user',function(Blueprint $t){
            $t->unsignedBigInteger('lead_id');$t->unsignedBigInteger('user_id');$t->string('crm_access_level')->nullable();$t->softDeletes();
        });
        DB::table('leads')->insert([['id'=>1,'project_id'=>10],['id'=>2,'project_id'=>20]]);
        Schema::create('plots',function(Blueprint $t){$t->id();$t->integer('project_id');$t->boolean('is_active');$t->boolean('sold');$t->softDeletes();});
        Schema::create('hold_plots',function(Blueprint $t){$t->id();$t->integer('plot_id');$t->softDeletes();});
        Schema::create('bookings',function(Blueprint $t){
            $t->id(); $t->integer('project_id'); $t->integer('plot_id');
            $t->string('lifecycle_status')->nullable(); $t->softDeletes();
        });
        DB::table('bookings')->insert(['id'=>99,'project_id'=>20,'plot_id'=>1,'lifecycle_status'=>'approved']);
        Schema::create('booking_proposals',function(Blueprint $t){
            $t->id(); $t->integer('project_id'); $t->integer('customer_id'); $t->integer('plot_id');
            $t->integer('root_id')->nullable(); $t->integer('revision')->default(1);
            $t->string('status'); $t->date('valid_until'); $t->decimal('total_price',10,2);
            $t->text('snapshot'); $t->integer('created_by'); $t->unsignedBigInteger('converted_booking_id')->nullable(); $t->timestamps();
            $t->unique(['root_id','revision']);
        });
        (require database_path('migrations/2026_12_05_210000_create_booking_proposal_events_table.php'))->up();
        foreach([10,20] as $project) DB::table('booking_proposals')->insert([
            'id'=>$project,'project_id'=>$project,'customer_id'=>$project===10?1:2,'plot_id'=>1,'status'=>'draft',
            'valid_until'=>'2027-01-01','total_price'=>'200.00','created_by'=>1,
            'snapshot'=>json_encode(['buyer'=>['name'=>'Buyer '.$project],'plot'=>['name'=>'Plot '.$project],'availability_at_creation'=>true]),
            'created_at'=>now(),'updated_at'=>now()
        ]);
        config(['session.driver'=>'array']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }


    private function actor(bool $permission=true,array $extra=[]): void
    {
        $id=DB::table('users')->insertGetId(['name'=>'Test','email'=>uniqid().'@example.test','password'=>'unused','status_id'=>1,'project_id'=>10]);
        $user=User::findOrFail($id);
        if($permission)$user->givePermissionTo(Permission::findOrCreate('read booking proposal','web'));
        foreach($extra as $name)$user->givePermissionTo(Permission::findOrCreate($name,'web'));
        $this->actingAs($user,'web');
    }
    public function test_guest_and_unpermitted_users_are_rejected(): void
    {
        $this->getJson(route('booking.proposals.index'))->assertUnauthorized();
        $this->actor(false);
        $this->withCookie('selected_action','10')->withCredentials()->getJson(route('booking.proposals.index'))->assertForbidden();
        $this->getJson(route('booking.proposals.show',10))->assertForbidden();
    }
    public function test_foreign_and_inactive_projects_are_rejected(): void
    {
        $this->actor();
        $this->withCookie('selected_action','20')->withCredentials()->getJson(route('booking.proposals.index'))->assertForbidden();
        $this->withCookie('selected_action','10');
        DB::table('projects')->where('id',10)->update(['is_active'=>0]);
        $this->getJson(route('booking.proposals.show',10))->assertForbidden();
    }
    public function test_proposal_deep_link_preserves_customer_and_permission(): void
    {
        $this->actor();
        $this->withCookie('selected_action','10')->withCredentials()
            ->get(route('booking.proposals.index',['customer'=>1]))
            ->assertRedirect(route('booking.workspace',['tab'=>'proposal','customer'=>1]));
    }
    public function test_workspace_fragment_is_scoped_and_has_only_proposal_add_and_no_shell_scripts(): void
    {
        $this->actor(true,['read booking','create booking proposal','create booking']);
        $this->withCookie('selected_action','10')->withCredentials();
        $response=$this->get(route('booking.workspace',['tab'=>'proposal']),['X-Booking-Workspace'=>'fragment']);
        $response->assertOk()->assertSee('Buyer 10')->assertDontSee('Buyer 20')
            ->assertSee('data-booking-tab="proposal"',false)->assertSee('New Proposal')
            ->assertSee('bm-cell-skeleton-row')->assertDontSee('booking-workspace.js')
            ->assertDontSee('New Booking')->assertDontSee('New Draft')->assertDontSee('main-content page-content');
        $this->assertDatabaseCount('booking_proposals',2);
        $this->assertDatabaseCount('bookings',1);
    }
    public function test_detail_is_scoped_and_read_only(): void
    {
        $this->actor();
        $this->withCookie('selected_action','10')->withCredentials()->getJson(route('booking.proposals.show',20))->assertNotFound();
        $this->getJson(route('booking.proposals.show',10))->assertOk()->assertSee('Buyer 10')->assertDontSee('Buyer 20')->assertSee('Nonbinding proposal');
        $this->assertDatabaseCount('booking_proposals',2);
        $this->assertDatabaseCount('bookings',1);
    }
    public function test_read_only_actor_cannot_open_editor_or_write(): void
    {
        $this->actor();
        $this->withCookie('selected_action','10')->withCredentials();
        $this->getJson(route('booking.proposals.create'))->assertForbidden();
        $this->getJson(route('booking.proposals.edit',10))->assertForbidden();
        $this->postJson(route('booking.proposals.store'),[])->assertForbidden();
        $this->putJson(route('booking.proposals.update',10),[])->assertForbidden();
        $this->assertDatabaseCount('booking_proposals',2);
    }

    public function test_foreign_editor_and_update_are_rejected(): void
    {
        $this->actor(true,['update booking proposal']);
        $this->withCookie('selected_action','10')->withCredentials();
        $this->getJson(route('booking.proposals.edit',20))->assertNotFound();
        $this->putJson(route('booking.proposals.update',20),[
            'customer_id'=>1,'plot_id'=>1,'valid_until'=>now()->addDays(7)->toDateString(),
            'expected_version'=>str_repeat('a',64)
        ])->assertNotFound();
        $this->assertDatabaseCount('booking_proposals',2);
    }
    private function transitionProposal(int $id,string $action,array $extra=[])
    {
        $proposal=\App\Models\BookingProposal::findOrFail($id);
        return $this->postJson(route('booking.proposals.transition',$id),$extra+[
            'action'=>$action,'reason'=>'Customer decision test',
            'expected_version'=>\App\Services\Booking\ProposalWriter::version($proposal),
        ]);
    }

    public function test_issue_reject_and_block_accept_without_conversion_authority(): void
    {
        $this->actor(true,['update booking proposal','accept booking proposal']);
        $this->withCookie('selected_action','10')->withCredentials();
        DB::table('booking_proposals')->where('id',10)->update(['valid_until'=>now()->addDays(7)->toDateString()]);
        $this->transitionProposal(10,'issue')->assertOk();
        $this->transitionProposal(10,'accept')->assertConflict();
        $this->transitionProposal(10,'reject')->assertOk();
        $this->transitionProposal(10,'reject')->assertConflict();
        $this->assertDatabaseHas('booking_proposals',['id'=>10,'status'=>'rejected']);
        $this->assertDatabaseCount('booking_proposal_events',2);
        $this->assertDatabaseCount('bookings',1);
    }

    public function test_revision_preserves_snapshot_and_rejects_repeat(): void
    {
        $this->actor(true,['update booking proposal','create booking proposal']);
        $this->withCookie('selected_action','10')->withCredentials();
        DB::table('booking_proposals')->where('id',10)->update(['valid_until'=>now()->addDays(7)->toDateString()]);
        $this->transitionProposal(10,'issue')->assertOk();
        $old=\App\Models\BookingProposal::findOrFail(10)->snapshot;
        $extra=['valid_until'=>now()->addDays(14)->toDateString()];
        $this->transitionProposal(10,'revise',$extra)->assertOk();
        $this->transitionProposal(10,'revise',$extra)->assertConflict();
        $new=\App\Models\BookingProposal::where('root_id',10)->firstOrFail();
        self::assertSame($old,$new->snapshot);
        self::assertSame($old,\App\Models\BookingProposal::findOrFail(10)->snapshot);
        self::assertSame(2,(int)$new->revision);
        $this->assertDatabaseHas('booking_proposals',['id'=>10,'status'=>'superseded']);
        $this->assertDatabaseCount('bookings',1);
    }

    public function test_expired_and_unauthorized_transitions_are_blocked(): void
    {
        $this->actor(true,['update booking proposal']);
        $this->withCookie('selected_action','10')->withCredentials();
        DB::table('booking_proposals')->where('id',10)->update(['status'=>'issued','valid_until'=>now()->subDay()->toDateString()]);
        $this->transitionProposal(10,'accept')->assertForbidden();
        $this->transitionProposal(10,'issue')->assertConflict();
        $this->transitionProposal(20,'cancel')->assertNotFound();
        $this->assertDatabaseCount('booking_proposal_events',0);
    }
}
