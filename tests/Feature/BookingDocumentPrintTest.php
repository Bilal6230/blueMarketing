<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

final class BookingDocumentPrintTest extends TestCase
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
            $t->integer('unit');$t->integer('facing_id')->nullable();$t->integer('road_id')->nullable();$t->boolean('is_corner');$t->boolean('sold');$t->boolean('is_active');$t->timestamps();$t->softDeletes();
        });
        Schema::create('leads',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->boolean('is_active');$t->timestamps();$t->softDeletes();
            foreach(['first_name','last_name','father_name','nic_number','mobile_number','phone_number','home_address','office_address','email','whatsapp'] as $c)$t->string($c)->nullable();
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
            foreach(['old_total','new_total','delta'] as $c)$t->decimal($c,14,2)->nullable();$t->timestamps();
        });
        DB::table('plots')->insert(['id'=>1,'project_id'=>10,'name'=>'P1','type'=>1,'size'=>2,'unit'=>1,'is_corner'=>0,'sold'=>0,'is_active'=>1]);
        DB::table('leads')->insert(['id'=>1,'project_id'=>10,'is_active'=>1,'first_name'=>'Test','last_name'=>'Buyer','father_name'=>'Test Father','nic_number'=>'12345','mobile_number'=>'123','home_address'=>'Test Address']);
        $snapshot=['buyer'=>['name'=>'Accepted Buyer','phone'=>'123'],'plot'=>['name'=>'P1','type'=>1,'size'=>'2.0000','unit'=>1,'is_corner'=>0],
            'pricing'=>['plot_rate'=>'100.00','discount'=>'0.00','total_price'=>'200.00','park_charge'=>'0.00','corner_charge'=>'0.00'],
            'payment_schedule'=>['advance'=>'20.00','start_date'=>now()->toDateString(),'frequency'=>1,
                'regular'=>[['date'=>now()->addMonth()->toDateString(),'amount'=>'180.00']]]];
        DB::table('booking_proposals')->where('id',10)->update(['status'=>'accepted','snapshot'=>json_encode($snapshot),'valid_until'=>now()->addDays(7)->toDateString()]);
        (require database_path('migrations/2026_12_06_120000_create_booking_document_print_storage.php'))->up();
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
    public function test_proposal_print_is_full_immutable_and_project_scoped():void
    {
        $this->actor(true,['print booking proposal']);
        $this->withCookie('selected_action','10')->withCredentials();
        $this->get(route('booking.documents.preview',['proposal',10]))->assertOk();
        $this->get(route('booking.documents.preview',['proposal',20]))->assertNotFound();
        $controller=app(\App\Http\Controllers\BookingDocumentController::class);
        $method=new \ReflectionMethod($controller,'source');
        $data=$method->invoke($controller,10,'proposal',10,auth()->user());
        $input=['mode'=>'data','copy'=>'customer','expected_version'=>$controller::version($data)];
        $response=$this->postJson(route('booking.documents.issue',['proposal',10]),$input)->assertOk();
        $this->postJson(route('booking.documents.issue',['proposal',10]),$input)->assertOk();
        self::assertSame(1,DB::table('booking_proposal_events')->where('action','print_document')->count());
        $row=DB::table('booking_proposal_events')->where('action','print_document')->first();
        $payload=json_decode($row->print_payload,true)['payload'];
        self::assertSame('full',$payload['mode']);
        DB::table('booking_proposals')->where('id',10)->update(['total_price'=>999]);
        $this->postJson(route('booking.documents.issue',['proposal',10]),$input)->assertConflict();
        $this->get($response->json('url'))->assertOk()->assertDontSee('NONBINDING PROPOSAL')->assertSee('Accepted Buyer')->assertSee('200.00')->assertSee('Proposal For:')->assertSee('Initial Advance:')->assertSee('180.00')->assertSee('202');
        $this->withCookie('selected_action','20')->get($response->json('url'))->assertForbidden();
    }
    public function test_print_permission_and_settings_are_independent():void
    {
        $this->actor(true);
        $this->withCookie('selected_action','10')->withCredentials();
        $this->get(route('booking.documents.preview',['proposal',10]))->assertForbidden();
        $this->get(route('booking.documents.settings'))->assertForbidden();
        $this->assertDatabaseCount('booking_proposal_events',0);
        self::assertFalse(Schema::hasTable('booking_document_snapshots'));
        self::assertFalse(Schema::hasTable('booking_print_settings'));
    }
    public function test_saved_custom_paper_is_project_scoped_and_frozen_on_issue():void
    {
        $this->actor(true,['print booking proposal','manage booking print settings']);
        $this->withCookie('selected_action','10')->withCredentials();
        $this->putJson(route('booking.documents.settings.update'),['mode'=>'full','offset_x'=>0,'offset_y'=>0,'paper_name'=>'Letterhead','paper_width'=>160,'paper_height'=>240])->assertOk();
        $key='custom-'.hash('sha256','letterhead');
        $controller=app(\App\Http\Controllers\BookingDocumentController::class);
        $source=(new \ReflectionMethod($controller,'source'))->invoke($controller,10,'proposal',10,auth()->user());
        $input=['mode'=>'full','copy'=>'customer','expected_version'=>$controller::version($source),'paper'=>$key];
        $url=$this->postJson(route('booking.documents.issue',['proposal',10]),$input)->assertOk()->json('url');
        $this->get($url)->assertOk()->assertSee('160mm 240mm')->assertDontSee('blue-marketing-logo.png');
        $this->putJson(route('booking.documents.settings.update'),['mode'=>'full','offset_x'=>0,'offset_y'=>0,'paper_name'=>'Letterhead','paper_width'=>170,'paper_height'=>250])->assertOk();
        $this->get($url)->assertOk()->assertSee('160mm 240mm');
        $this->postJson(route('booking.documents.issue',['proposal',10]),array_replace($input,['paper'=>'unknown']))->assertUnprocessable();
        self::assertNull(DB::table('projects')->where('id',20)->value('booking_print_settings'));
    }

    public function test_heading_preferences_are_project_scoped_and_frozen_on_issue():void
    {
        $this->actor(true,['print booking proposal','manage booking print settings']);
        $this->withCookie('selected_action','10')->withCredentials();
        $settings=['mode'=>'full','offset_x'=>0,'offset_y'=>0,'proposal_heading'=>1,'agreement_heading'=>0];
        $this->putJson(route('booking.documents.settings.update'),$settings)->assertOk();
        $controller=app(\App\Http\Controllers\BookingDocumentController::class);
        $source=(new \ReflectionMethod($controller,'source'))->invoke($controller,10,'proposal',10,auth()->user());
        $input=['mode'=>'full','copy'=>'customer','expected_version'=>$controller::version($source)];
        $url=$this->postJson(route('booking.documents.issue',['proposal',10]),$input)->assertOk()->json('url');
        $this->get($url)->assertOk()->assertSee('blue-marketing-logo.png');
        $this->putJson(route('booking.documents.settings.update'),array_replace($settings,['proposal_heading'=>0]))->assertOk();
        $next=$this->postJson(route('booking.documents.issue',['proposal',10]),$input)->assertOk()->json('url');
        self::assertNotSame($url,$next);
        $this->get($next)->assertOk()->assertDontSee('blue-marketing-logo.png');
        $this->get($url)->assertOk()->assertSee('blue-marketing-logo.png');
        self::assertNull(DB::table('projects')->where('id',20)->value('booking_print_settings'));
    }

    public function test_crm_observer_cannot_read_proposal_or_print_snapshot():void
    {
        Schema::table('projects',fn(Blueprint $t)=>$t->softDeletes());
        Schema::table('leads',fn(Blueprint $t)=>$t->unsignedBigInteger('primary_owner_id')->nullable());
        Schema::create('lead_user',function(Blueprint $t){
            $t->unsignedBigInteger('lead_id');$t->unsignedBigInteger('user_id');
            $t->string('crm_access_level')->nullable();
        });
        $this->actor(true,['print booking proposal']);
        $this->withCookie('selected_action','10')->withCredentials();
        $controller=app(\App\Http\Controllers\BookingDocumentController::class);
        $source=(new \ReflectionMethod($controller,'source'))->invoke($controller,10,'proposal',10,auth()->user());
        $input=['mode'=>'full','copy'=>'customer','expected_version'=>$controller::version($source)];
        $url=$this->postJson(route('booking.documents.issue',['proposal',10]),$input)->assertOk()->json('url');
        $this->actor(true,['read lead','print booking proposal','update booking proposal']);
        DB::table('lead_user')->insert(['lead_id'=>1,'user_id'=>auth()->id(),'crm_access_level'=>'observer']);
        $this->get(route('booking.proposals.show',10))->assertForbidden();
        $this->get(route('booking.proposals.edit',10))->assertForbidden();
        $this->get(route('booking.documents.preview',['proposal',10]))->assertForbidden();
        $this->postJson(route('booking.documents.issue',['proposal',10]),$input)->assertForbidden();
        $this->get($url)->assertForbidden();
        $this->assertDatabaseCount('booking_proposal_events',1);
    }

    public function test_structured_follow_up_links_only_the_same_customer_and_project_revision():void
    {
        Schema::table('projects',fn(Blueprint $t)=>$t->softDeletes());
        Schema::table('leads',function(Blueprint $t){
            $t->unsignedBigInteger('primary_owner_id')->nullable();
            $t->integer('follow_status')->default(2);$t->dateTime('follow_up')->nullable();
        });
        Schema::create('lead_user',function(Blueprint $t){
            $t->unsignedBigInteger('lead_id');$t->unsignedBigInteger('user_id');$t->string('crm_access_level')->nullable();
        });
        Schema::create('works',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('lead_id');$t->unsignedBigInteger('user_id');
            $t->integer('type');$t->integer('call_status')->nullable();$t->integer('call_duration')->nullable();
            foreach(['activity_type','purpose','response','next_action','activity_attachment','comment'] as $column)$t->text($column)->nullable();
            $t->dateTime('activity_at')->nullable();$t->dateTime('follow_up')->nullable();$t->timestamps();
        });
        $migration=require database_path('migrations/2026_12_15_180000_add_booking_proposal_reference_to_works.php');
        $migration->up();
        config(['crm_sla.enabled'=>false]);
        $this->actor(true,['read lead','create calllog']);
        $actor=auth()->user();
        DB::table('leads')->where('id',1)->update(['primary_owner_id'=>$actor->id]);
        DB::table('lead_user')->insert(['lead_id'=>1,'user_id'=>$actor->id,'crm_access_level'=>'full']);
        $data=['activity_type'=>'call','purpose'=>'Proposal follow-up','response'=>'Interested','activity_at'=>now()->subMinute()->toDateTimeString(),
            'comment'=>'Discussed terms','call_status'=>2,'call_duration'=>45,'next_action'=>'Call back','follow_up'=>now()->addDay()->toDateTimeString()];
        $service=app(\App\Support\Crm\StructuredActivity::class);
        $lead=fn()=>\App\Models\Lead::whereKey(1)->lockForUpdate()->firstOrFail();
        $work=$service->record(\Illuminate\Http\Request::create('/','POST',$data+['booking_proposal_id'=>10]),$actor,$lead);
        self::assertSame(10,(int)$work->booking_proposal_id);
        $this->assertDatabaseHas('works',['id'=>$work->id,'booking_proposal_id'=>10,'call_duration'=>45]);
        try {
            $service->record(\Illuminate\Http\Request::create('/','POST',$data+['booking_proposal_id'=>20]),$actor,$lead);
            self::fail('Foreign project proposal link was accepted.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {}
        $this->assertDatabaseCount('works',1);
        $migration->down();
        self::assertFalse(Schema::hasColumn('works','booking_proposal_id'));
    }

    public function test_document_version_ignores_json_object_key_order():void
    {
        $c=\App\Http\Controllers\BookingDocumentController::class;
        self::assertSame($c::version(['x'=>['b'=>2,'a'=>1],'y'=>3]),$c::version(['y'=>3,'x'=>['a'=>1,'b'=>2]]));
    }
    public function test_document_templates_compile_to_valid_php():void
    {
        foreach(['preview','print','print-v2','print-v3','settings','schedule-table','signatures'] as $name){
            $compiled=\Illuminate\Support\Facades\Blade::compileString(file_get_contents(resource_path('views/admin/booking/documents/'.$name.'.blade.php')));
            self::assertNotEmpty(token_get_all($compiled,TOKEN_PARSE));
        }
    }
    public function test_draft_and_final_documents_preserve_scope_modes_and_schedule():void
    {
        $this->actor(true,['read booking','print booking','manage booking print settings']);
        $this->withCookie('selected_action','10')->withCredentials();
        foreach([31=>'submitted',32=>'approved'] as $id=>$status){
            DB::table('bookings')->insert(['id'=>$id,'project_id'=>10,'plot_id'=>1,'customer_id'=>1,
                'lifecycle_status'=>$status,'booking_date'=>'2026-12-06','total_price'=>2000,'plot_rate'=>1000,'plot_size'=>'2',
                'draft_number'=>'DRF-'.$id,'final_booking_number'=>'BK-'.$id,
                'buyer_snapshot'=>json_encode(['buyer_name'=>'Frozen Buyer']),
                'agreement_details'=>json_encode(['witness1_name'=>'Witness Alpha','declaration'=>true,'representative_name'=>'Representative Alpha'])]);
            for($i=1;$i<=20;$i++)DB::table('booking_details')->insert(['booking_id'=>$id,'installment_details'=>'Unique payment '.$i,'due_date'=>'2027-01-01','amount'=>100]);
        }
        $before=DB::table('bookings')->orderBy('id')->get()->toArray();
        $this->putJson(route('booking.documents.settings.update'),['mode'=>'full','offset_x'=>5,'offset_y'=>-3])->assertOk();
        self::assertNull(DB::table('projects')->where('id',20)->value('booking_print_settings'));
        $controller=app(\App\Http\Controllers\BookingDocumentController::class);
        $method=new \ReflectionMethod($controller,'source');
        foreach(['draft'=>31,'final'=>32] as $kind=>$id){
            $this->get(route('booking.documents.preview',[$kind,$id]))->assertOk()->assertSee('Project print settings');
            $data=$method->invoke($controller,10,$kind,$id,auth()->user());
            $input=['mode'=>'full','copy'=>'office','expected_version'=>$controller::version($data)];
            $response=$this->postJson(route('booking.documents.issue',[$kind,$id]),$input)->assertOk();
            $this->postJson(route('booking.documents.issue',[$kind,$id]),$input)->assertOk()->assertJsonPath('url',$response->json('url'));
            $page=$this->get($response->json('url'))->assertOk()->assertSee('Frozen Buyer')->assertSee('OFFICE COPY')->assertSee('PLOT BOOKING & SALE AGREEMENT')->assertSee('Other Schedule/Remarks')->assertSee('NON')->assertDontSee('— Payment Schedule')->assertSee('Installment Amount:')->assertSee('signature-group');
            if($kind==='draft'){
                $page->assertSee('DRAFT — NOT AN APPROVED BOOKING OR RECEIPT')->assertDontSee('Buyer signature')->assertDontSee('Unique payment 20');
                $this->postJson(route('booking.documents.issue',[$kind,$id]),array_replace($input,['mode'=>'data']))->assertOk()->assertJsonPath('url',$response->json('url'));
            }else{
                $page->assertSee('Buyer signature')->assertSee('Witness Alpha')->assertDontSee('Unique payment 20');
                $dataPrint=$this->postJson(route('booking.documents.issue',[$kind,$id]),array_replace($input,['mode'=>'data']))->assertOk();
                $this->get($dataPrint->json('url'))->assertOk()->assertSee('Show alignment guides');
                $record=json_decode(DB::table('booking_edit_audits')->where('operation','print_final')->orderByDesc('id')->value('new_values'),true);
                self::assertEquals(5,$record['payload']['offset_x']);
                self::assertEquals(-3,$record['payload']['offset_y']);
            }
        }
        $this->get(route('booking.documents.preview',['final',31]))->assertNotFound();
        $this->get(route('booking.documents.preview',['draft',32]))->assertNotFound();
        $this->get(route('booking.documents.preview',['final',99]))->assertNotFound();
        self::assertEquals($before,DB::table('bookings')->orderBy('id')->get()->toArray());
        $this->assertDatabaseCount('booking_details',40);
        $this->assertDatabaseCount('hold_plots',0);
        $this->assertDatabaseCount('booking_edit_audits',3);
    }
}
