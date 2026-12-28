<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class BookingProposalConversionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        Schema::create('ledger_voucher_counters', function (Blueprint $t) {
            $t->unsignedBigInteger('project_id'); $t->string('voucher_type',16); $t->unsignedBigInteger('last_number')->default(0);
            $t->timestamps(); $t->primary(['project_id','voucher_type']);
        });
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
        Schema::create('projects',function(Blueprint $t){$t->id();$t->string('project');$t->boolean('is_active');$t->text('booking_sale_rates')->nullable();});
        DB::table('projects')->insert([['id'=>10,'project'=>'A','is_active'=>1],['id'=>20,'project'=>'B','is_active'=>1]]);
        Schema::create('permissions',function(Blueprint $t){$t->id();$t->string('name');$t->string('guard_name');$t->timestamps();});
        Schema::create('roles',function(Blueprint $t){$t->id();$t->string('name');$t->string('guard_name');$t->timestamps();});
        Schema::create('model_has_permissions',function(Blueprint $t){$t->unsignedBigInteger('permission_id');$t->string('model_type');$t->unsignedBigInteger('model_id');});
        Schema::create('model_has_roles',function(Blueprint $t){$t->unsignedBigInteger('role_id');$t->string('model_type');$t->unsignedBigInteger('model_id');});
        Schema::create('role_has_permissions',function(Blueprint $t){$t->unsignedBigInteger('role_id');$t->unsignedBigInteger('permission_id');});
        Schema::create('bookings',function(Blueprint $t){
            $t->id(); $t->integer('project_id'); $t->integer('plot_id');
            $t->string('lifecycle_status')->nullable(); $t->softDeletes();
            $t->integer('customer_id')->nullable();$t->integer('plot_type')->nullable();$t->string('plot_size')->nullable();
            foreach(['plot_rate','park_facing','carner_price','dicount_value','total_price'] as $c)$t->decimal($c,10,2)->nullable();
            $t->boolean('is_corner')->default(false);$t->boolean('is_park')->default(false);
            $t->date('booking_date')->nullable();$t->string('status')->default('active');$t->string('cancel_status')->default('0');
            $t->integer('user_id')->nullable();$t->text('buyer_snapshot')->nullable();$t->text('agreement_details')->nullable();
            $t->string('draft_number')->nullable();$t->string('final_booking_number')->nullable();$t->timestamps();
        });
        DB::table('bookings')->insert(['id'=>99,'project_id'=>20,'plot_id'=>1,'lifecycle_status'=>'approved']);
        Schema::create('booking_proposals',function(Blueprint $t){
            $t->id(); $t->integer('project_id'); $t->integer('customer_id'); $t->integer('plot_id');
            $t->integer('root_id')->nullable(); $t->integer('revision')->default(1);
            $t->string('status')->default('draft'); $t->date('valid_until'); $t->decimal('total_price',10,2);
            $t->text('snapshot'); $t->integer('created_by'); $t->unsignedBigInteger('converted_booking_id')->nullable(); $t->timestamps();
            $t->unique(['root_id','revision']);
        });
        (require database_path('migrations/2026_12_05_210000_create_booking_proposal_events_table.php'))->up();
        foreach([10,20] as $project) DB::table('booking_proposals')->insert([
            'id'=>$project,'project_id'=>$project,'customer_id'=>1,'plot_id'=>1,'status'=>'draft',
            'valid_until'=>'2027-01-01','total_price'=>'200.00','created_by'=>1,
            'snapshot'=>json_encode(['buyer'=>['name'=>'Buyer '.$project],'plot'=>['name'=>'Plot '.$project],'availability_at_creation'=>true]),
            'created_at'=>now(),'updated_at'=>now()
        ]);
        Schema::create('plots',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->string('name');$t->integer('type');$t->decimal('size',10,4);
            $t->integer('unit');$t->decimal('amount',14,2)->default(0);$t->integer('facing_id')->nullable();$t->integer('road_id')->nullable();$t->boolean('is_corner');$t->boolean('sold');$t->boolean('is_active');$t->timestamps();$t->softDeletes();
        });
        Schema::create('facings',function(Blueprint $t){$t->id();$t->string('name');});
        DB::table('facings')->insert(['id'=>91,'name'=>'Park Facing']);
        Schema::create('leads',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->boolean('is_active');$t->timestamps();$t->softDeletes();
            foreach(['first_name','last_name','father_name','nic_number','mobile_number','phone_number','home_address','office_address','email','whatsapp'] as $c)$t->string($c)->nullable();
        });
        Schema::create('lead_user',function(Blueprint $t){
            $t->unsignedBigInteger('lead_id');$t->unsignedBigInteger('user_id');
            $t->string('crm_access_level')->nullable();$t->softDeletes();
        });
        Schema::create('hold_plots',function(Blueprint $t){
            $t->id();$t->integer('plot_id');$t->integer('user_id');$t->integer('booking_id')->nullable()->unique();$t->text('reason')->nullable();$t->timestamps();$t->softDeletes();
        });
        Schema::create('booking_details',function(Blueprint $t){
            $t->id();$t->integer('booking_id');$t->string('installment_details');$t->date('due_date');$t->decimal('amount',10,2);$t->timestamps();$t->softDeletes();
        });
        Schema::create('booking_edit_audits',function(Blueprint $t){
            $t->id();$t->integer('booking_id');$t->integer('project_id');$t->integer('user_id');$t->string('operation');
            $t->text('reason')->nullable();$t->text('old_values');$t->text('new_values');
            foreach(['old_total','new_total','delta'] as $c)$t->decimal($c,14,2);$t->timestamps();
        });
        DB::table('plots')->insert(['id'=>1,'project_id'=>10,'name'=>'P1','type'=>1,'size'=>2,'unit'=>1,'is_corner'=>0,'sold'=>0,'is_active'=>1]);
        DB::table('leads')->insert(['id'=>1,'project_id'=>10,'is_active'=>1,'first_name'=>'Test','last_name'=>'Buyer','father_name'=>'Test Father','nic_number'=>'12345','mobile_number'=>'123','home_address'=>'Test Address']);
        $snapshot=['buyer'=>['name'=>'Accepted Buyer','phone'=>'123'],'plot'=>['name'=>'P1','type'=>1,'size'=>'2.0000','unit'=>1,'is_corner'=>0],
            'pricing'=>['plot_rate'=>'100.00','discount'=>'0.00','total_price'=>'200.00','park_charge'=>'0.00','corner_charge'=>'0.00'],
            'payment_schedule'=>['advance'=>'20.00','start_date'=>now()->toDateString(),'frequency'=>1,
                'regular'=>[['date'=>now()->addMonth()->toDateString(),'amount'=>'180.00']]]];
        DB::table('booking_proposals')->where('id',10)->update(['status'=>'accepted','snapshot'=>json_encode($snapshot),'valid_until'=>now()->addDays(7)->toDateString()]);
        config(['session.driver'=>'array','booking.lifecycle_enabled'=>true]);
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
    private function convert(int $id=10,array $extra=[])
    {
        return $this->postJson(route('booking.proposals.convert',$id),$extra+[
            'expected_version'=>\App\Services\Booking\ProposalWriter::version(\App\Models\BookingProposal::findOrFail($id)),
            'reason'=>'Accepted quote conversion',
        ]);
    }
    private function authorizeConversion():void
    {
        $this->actor(true,['convert booking proposal','read booking','create booking']);
        $this->withCookie('selected_action','10')->withCredentials();
    }
    public function test_conversion_creates_one_reserved_draft_and_preserves_terms():void
    {
        $this->authorizeConversion();
        $snapshot=\App\Models\BookingProposal::findOrFail(10)->snapshot;
        $salesId=DB::table('users')->insertGetId(['name'=>'Sales Agent','email'=>'sale@example.test','password'=>'unused','status_id'=>1,'project_id'=>10]);
        $snapshot['sales_employee']=['user_id'=>$salesId,'name'=>'Sales Agent','recorded_by'=>auth()->id()];
        DB::table('booking_proposals')->where('id',10)->update(['snapshot'=>json_encode($snapshot)]);
        $this->convert()->assertCreated();
        $proposal=\App\Models\BookingProposal::findOrFail(10);
        $booking=\App\Models\Booking::lifecycleQuery()->findOrFail($proposal->converted_booking_id);
        self::assertSame('converted',$proposal->status);
        self::assertSame($snapshot,$proposal->snapshot);
        self::assertSame('draft',$booking->lifecycle_status);
        self::assertSame('Accepted Buyer',$booking->buyer_snapshot['buyer_name']);
        self::assertSame($snapshot['sales_employee'],$booking->agreement_details['sales_employee']);
        self::assertSame((int)auth()->id(),(int)$booking->user_id);
        self::assertNotSame($salesId,(int)$booking->user_id);
        self::assertSame(10,$booking->agreement_details['source_proposal']['id']);
        $this->assertDatabaseHas('hold_plots',['booking_id'=>$booking->id,'plot_id'=>1]);
        $this->assertDatabaseHas('plots',['id'=>1,'sold'=>0]);
        $this->assertDatabaseCount('booking_details',2);
        $this->assertDatabaseCount('booking_proposal_events',1);
        $this->convert()->assertConflict();
        $this->assertDatabaseCount('bookings',2);
    }
    public function test_unavailable_plot_and_expiry_leave_proposal_unchanged():void
    {
        $this->authorizeConversion();
        DB::table('plots')->where('id',1)->update(['sold'=>1]);
        $this->convert()->assertConflict();
        DB::table('plots')->where('id',1)->update(['sold'=>0]);
        DB::table('booking_proposals')->where('id',10)->update(['valid_until'=>now()->subDay()->toDateString()]);
        $this->convert()->assertConflict();
        $this->assertDatabaseCount('bookings',1);
        $this->assertDatabaseCount('hold_plots',0);
    }
    public function test_foreign_stale_and_disabled_requests_fail():void
    {
        $this->authorizeConversion();
        $this->convert(20)->assertNotFound();
        $this->convert(10,['expected_version'=>str_repeat('a',64)])->assertConflict();
        config(['booking.lifecycle_enabled'=>false]);
        $this->convert()->assertNotFound();
        $this->assertDatabaseCount('bookings',1);
    }
    public function test_conversion_requires_booking_create_permission():void
    {
        $this->actor(true,['convert booking proposal','read booking']);
        $this->withCookie('selected_action','10')->withCredentials();
        $this->convert()->assertForbidden();
        $this->assertDatabaseCount('bookings',1);
    }
    public function test_actual_create_edit_issue_accept_convert_preserves_charges_and_buyer():void
    {
        $this->actor(true,['create booking proposal','update booking proposal','accept booking proposal','convert booking proposal','read booking','create booking','assign lead']);
        $this->withCookie('selected_action','10')->withCredentials();
        Schema::create('project_charge_revisions',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->date('effective_from');
            $t->decimal('corner_charge_percent',8,2);$t->decimal('facing_charge_percent',8,2);
        });
        DB::table('project_charge_revisions')->insert(['project_id'=>10,'effective_from'=>now()->subDay()->toDateString(),'corner_charge_percent'=>10,'facing_charge_percent'=>5]);
        DB::table('plots')->where('id',1)->update(['amount'=>100,'is_corner'=>1,'facing_id'=>91]);
        $data=['customer_id'=>1,'plot_id'=>1,'valid_until'=>now()->addDays(7)->toDateString(),'plot_rate'=>'100.00',
            'is_park'=>0,'is_corner'=>0,'park_facing'=>'10.00','carner_price'=>'20.00',
            'payment_schedule'=>['advance'=>'30.00','start_date'=>now()->toDateString(),'frequency'=>1,
                'regular'=>[['date'=>now()->addMonth()->toDateString(),'amount'=>'200.00']]]];
        $salesId=DB::table('users')->insertGetId(['name'=>'Agent A','email'=>'agent-a@example.test','password'=>'unused','status_id'=>1,'project_id'=>10]);
        $foreignId=DB::table('users')->insertGetId(['name'=>'Agent B','email'=>'agent-b@example.test','password'=>'unused','status_id'=>1,'project_id'=>20]);
        $this->postJson(route('booking.proposals.store'),$data+['sales_employee_id'=>$foreignId])->assertUnprocessable();
        $data['sales_employee_id']=$salesId;
        $this->postJson(route('booking.proposals.store'),$data)->assertCreated();
        $proposal=\App\Models\BookingProposal::where('project_id',10)->latest('id')->firstOrFail();
        $id=$proposal->id;
        self::assertSame('230.00',$proposal->total_price);
        self::assertSame($salesId,$proposal->snapshot['sales_employee']['user_id']);
        self::assertNotSame($salesId,(int)$proposal->created_by);
        self::assertSame('10.00',$proposal->snapshot['pricing']['park_charge']);
        self::assertSame('20.00',$proposal->snapshot['pricing']['corner_charge']);
        self::assertSame('Test Father',$proposal->snapshot['buyer']['father_name']);
        $data['proposal_terms']='Version one commercial terms';
        $data['payment_schedule']['advance']='40.00';
        $data['payment_schedule']['regular'][0]['amount']='190.00';
        $data['expected_version']=\App\Services\Booking\ProposalWriter::version($proposal);
        $this->putJson(route('booking.proposals.update',$id),$data)->assertOk();
        $this->putJson(route('booking.proposals.update',$id),$data)->assertConflict();
        $this->assertDatabaseCount('bookings',1);
        $this->assertDatabaseCount('hold_plots',0);
        foreach(['issue','accept'] as $action){
            $this->postJson(route('booking.proposals.transition',$id),['action'=>$action,'reason'=>'Test decision',
                'expected_version'=>\App\Services\Booking\ProposalWriter::version($proposal->fresh())])->assertOk();
        }
        self::assertSame('Version one commercial terms',$proposal->fresh()->snapshot['proposal_terms']);
        $data['proposal_terms']='Attempted historical change';
        $data['expected_version']=\App\Services\Booking\ProposalWriter::version($proposal->fresh());
        $this->putJson(route('booking.proposals.update',$id),$data)->assertConflict();
        self::assertSame('Version one commercial terms',$proposal->fresh()->snapshot['proposal_terms']);
        DB::table('leads')->where('id',1)->update(['father_name'=>'Changed after acceptance']);
        DB::table('project_charge_revisions')->update(['corner_charge_percent'=>20]);
        $this->assertDatabaseHas('booking_proposals',['id'=>$id,'status'=>'converted']);
        $this->convert($id)->assertConflict();
        $booking=\App\Models\Booking::lifecycleQuery()->findOrFail($proposal->fresh()->converted_booking_id);
        self::assertSame('Test Father',$booking->buyer_snapshot['father_name']);
        self::assertSame('Test Address',$booking->buyer_snapshot['address']);
        self::assertSame($salesId,$booking->agreement_details['sales_employee']['user_id']);
        $this->assertDatabaseHas('bookings',['id'=>$booking->id,'park_facing'=>10,'carner_price'=>20,'total_price'=>230,'lifecycle_status'=>'draft']);
        $this->assertDatabaseHas('booking_details',['booking_id'=>$booking->id,'amount'=>40,'installment_details'=>'Advance']);
        $this->assertDatabaseCount('hold_plots',1);
        $this->convert()->assertConflict();
        $this->assertDatabaseCount('bookings',2);
    }

    public function test_failed_event_write_rolls_back_entire_conversion():void
    {
        $this->authorizeConversion();
        DB::unprepared("CREATE TRIGGER fail_conversion BEFORE INSERT ON booking_proposal_events BEGIN SELECT RAISE(ABORT, 'test failure'); END");
        $this->convert()->assertStatus(500);
        $this->assertDatabaseHas('booking_proposals',['id'=>10,'status'=>'accepted','converted_booking_id'=>null]);
        $this->assertDatabaseCount('bookings',1);
        $this->assertDatabaseCount('booking_details',0);
        $this->assertDatabaseCount('hold_plots',0);
        $this->assertDatabaseCount('booking_edit_audits',0);
        $this->assertDatabaseCount('booking_proposal_events',0);
    }
    public function test_picker_options_are_project_scoped_and_exclude_unavailable_plots():void
    {
        $this->actor(true,['create booking proposal']);
        $this->withCookie('selected_action','10')->withCredentials();
        DB::table('plots')->where('id',1)->update(['sold'=>1]);
        $this->getJson(route('booking.proposals.options',['kind'=>'plot','q'=>'P1']))
            ->assertOk()->assertJsonCount(0);
        DB::table('plots')->where('id',1)->update(['sold'=>0,'is_active'=>0]);
        $this->getJson(route('booking.proposals.options',['kind'=>'plot','q'=>'P1']))->assertOk()->assertJsonCount(0);
        DB::table('plots')->where('id',1)->update(['is_active'=>1]);
        DB::table('hold_plots')->insert(['plot_id'=>1,'user_id'=>1]);
        $this->getJson(route('booking.proposals.options',['kind'=>'plot','q'=>'P1']))->assertOk()->assertJsonCount(0);
        DB::table('hold_plots')->where('plot_id',1)->delete();
        $this->getJson(route('booking.proposals.options',['kind'=>'plot','q'=>'P1']))->assertOk()->assertJsonCount(1)->assertJsonPath('0.unavailable','0');
        $this->getJson(route('booking.proposals.options',['kind'=>'customer','q'=>'Buyer']))
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.value','1');
        $this->withCookie('selected_action','20')->getJson(route('booking.proposals.options',['kind'=>'plot']))->assertForbidden();
    }
    public function test_unavailable_plot_cannot_be_saved_and_historical_detail_remains_visible():void
    {
        $this->actor(true,['create booking proposal','update booking proposal','convert booking proposal','read booking','create booking']);
        $this->withCookie('selected_action','10')->withCredentials();
        $data=['customer_id'=>1,'plot_id'=>1,'valid_until'=>now()->addDays(7)->toDateString(),'plot_rate'=>'100.00',
            'payment_schedule'=>['advance'=>'200.00','start_date'=>now()->toDateString(),'frequency'=>1]];
        DB::table('plots')->where('id',1)->update(['sold'=>1]);
        $this->postJson(route('booking.proposals.store'),$data)->assertUnprocessable()->assertJsonValidationErrors('plot_id');
        $this->getJson(route('booking.proposals.show',10))->assertOk()->assertSee('Current plot status')->assertSee('Sold')->assertSee('Conversion unavailable');
        DB::table('booking_proposals')->where('id',10)->update(['status'=>'draft']);
        $version=\App\Services\Booking\ProposalWriter::version(\App\Models\BookingProposal::findOrFail(10));
        $this->putJson(route('booking.proposals.update',10),$data+['expected_version'=>$version])->assertUnprocessable()->assertJsonValidationErrors('plot_id');
        DB::table('plots')->where('id',1)->update(['sold'=>0]);
        DB::table('hold_plots')->insert(['plot_id'=>1,'user_id'=>1]);
        $this->postJson(route('booking.proposals.store'),$data)->assertUnprocessable()->assertJsonValidationErrors('plot_id');
        $this->assertDatabaseCount('booking_proposals',2);
        $this->assertDatabaseCount('bookings',1);
    }
}
