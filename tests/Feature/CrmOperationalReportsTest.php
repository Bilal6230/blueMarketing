<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Crm\OperationalReports;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Gate, Schema};
use Tests\TestCase;

final class CrmOperationalReportsTest extends TestCase
{
    protected function setUp():void
    {
        parent::setUp();
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        $this->travelTo(\Carbon\Carbon::parse('2026-12-27 12:00:00','Asia/Karachi'));
        Schema::create('projects',function(Blueprint $t){$t->id();$t->string('project');$t->boolean('is_active');$t->softDeletes();});
        Schema::create('users',function(Blueprint $t){$t->id();$t->string('name');$t->integer('project_id');$t->integer('status_id');$t->string('department')->nullable();$t->softDeletes();});
        Schema::create('roles',function(Blueprint $t){$t->id();$t->string('name');$t->string('guard_name');});
        Schema::create('model_has_roles',function(Blueprint $t){$t->integer('role_id');$t->string('model_type');$t->integer('model_id');});
        Schema::create('permissions',function(Blueprint $t){$t->id();$t->string('name');$t->string('guard_name');});
        Schema::create('leads',function(Blueprint $t){
            $t->id();$t->string('first_name');$t->string('last_name');$t->integer('project_id');$t->boolean('is_active');
            $t->integer('follow_status');$t->dateTime('follow_up')->nullable();$t->integer('primary_owner_id');$t->integer('follow_id')->nullable();
            $t->integer('create_by');$t->integer('type')->nullable();$t->string('crm_priority')->nullable();$t->string('crm_source')->nullable();$t->string('crm_business_type')->nullable();$t->string('crm_stage')->nullable();$t->timestamps();$t->softDeletes();
        });
        Schema::create('lead_user',function(Blueprint $t){$t->integer('lead_id');$t->integer('user_id');$t->string('crm_access_level')->nullable();$t->softDeletes();});
        Schema::create('works',function(Blueprint $t){$t->id();$t->integer('lead_id');$t->integer('user_id');$t->string('comment')->nullable();$t->integer('type')->default(1);
            $t->integer('call_status')->nullable();$t->string('call_duration')->nullable();$t->string('activity_type')->nullable();
            $t->string('response')->nullable();$t->dateTime('activity_at')->nullable();$t->dateTime('follow_up')->nullable();$t->timestamps();});
        Schema::create('pending_updates',function(Blueprint $t){$t->id();$t->string('table_name');$t->integer('record_id');$t->string('status');$t->text('new_values');$t->text('old_values')->nullable();$t->integer('submitted_by')->nullable();$t->integer('approved_by')->nullable();$t->timestamps();});
        Schema::create('settings',function(Blueprint $t){$t->id();$t->string('key')->unique();$t->string('value')->nullable();$t->string('name');$t->string('type');$t->string('category');$t->timestamps();$t->softDeletes();});
        Schema::create('bookings',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('customer_id');$t->integer('broker_id')->nullable();$t->integer('user_id');$t->text('agreement_details')->nullable();$t->decimal('total_price',14,2);$t->dateTime('booking_date');$t->string('status');$t->string('cancel_status');$t->dateTime('cancel_posted_at')->nullable();$t->string('lifecycle_status')->nullable();$t->softDeletes();});
        Schema::create('dealers',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('project_head_subhead_id');$t->string('name');$t->boolean('is_active')->default(true);});
        Schema::create('project_head_subheads',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('subhead_accounting_id');});
        DB::table('projects')->insert([['id'=>1,'project'=>'QA 1','is_active'=>1],['id'=>2,'project'=>'QA 2','is_active'=>1]]);
        foreach([[1,'Owner',1],[2,'Agent',1],[3,'Monitor',1],[4,'Foreign',2],[5,'Unrelated',1]] as [$id,$name,$project])
            DB::table('users')->insert(['id'=>$id,'name'=>$name,'project_id'=>$project,'status_id'=>1]);
        DB::table('roles')->insert(['id'=>1,'name'=>'superadmin','guard_name'=>'web']);
        DB::table('model_has_roles')->insert(['role_id'=>1,'model_type'=>User::class,'model_id'=>1]);
        $gate=new \Illuminate\Auth\Access\Gate($this->app,fn()=>User::find(1));
        $gate->before(fn($user,$ability)=>in_array($ability,['read lead','lead report'],true) || ((int)$user->id===3 && $ability==='read employee task') || ((int)$user->id===1 && in_array($ability,['update setting','assign lead','update lead','read booking','view booking report','read accounting','read dealer','read employee task'],true)));
        $this->app->instance(\Illuminate\Contracts\Auth\Access\Gate::class,$gate);
        Gate::clearResolvedInstance(\Illuminate\Contracts\Auth\Access\Gate::class);
        foreach([
            [1,'Alpha',1,2,3,3,'urgent','phone','2026-12-26 10:00:00'],
            [2,'Beta',1,5,1,5,'normal','walk_in',null],
            [3,'Foreign Private',2,4,4,3,'urgent','phone','2026-12-26 10:00:00'],
            [4,'Unrelated Private',1,5,5,4,'high','phone',null],
        ] as [$id,$name,$project,$owner,$monitor,$status,$priority,$source,$due]){
            DB::table('leads')->insert(['id'=>$id,'first_name'=>$name,'last_name'=>'Test','project_id'=>$project,'is_active'=>1,
                'primary_owner_id'=>$owner,'follow_id'=>$monitor,'create_by'=>1,'follow_status'=>$status,'crm_priority'=>$priority,'crm_source'=>$source,'follow_up'=>$due,
                'created_at'=>'2026-12-20 09:00:00']);
            DB::table('lead_user')->insert(['lead_id'=>$id,'user_id'=>$owner,'crm_access_level'=>'full']);
        }
        DB::table('works')->insert([
            ['id'=>1,'lead_id'=>1,'user_id'=>2,'type'=>1,'comment'=>'First call','call_status'=>2,'call_duration'=>'90','activity_type'=>'call','activity_at'=>'2026-12-20 09:30:00','follow_up'=>'2026-12-22 10:00:00','created_at'=>'2026-12-20 09:30:00'],
            ['id'=>2,'lead_id'=>1,'user_id'=>2,'type'=>2,'comment'=>'Town visit','call_status'=>7,'call_duration'=>null,'activity_type'=>'meeting','activity_at'=>'2026-12-23 10:00:00','follow_up'=>'2026-12-26 10:00:00','created_at'=>'2026-12-23 10:00:00'],
            ['id'=>3,'lead_id'=>1,'user_id'=>1,'type'=>1,'comment'=>'Primary owner transferred: Owner (#1) -> Agent (#2). Reason: coverage','call_status'=>null,'call_duration'=>null,'activity_type'=>null,'activity_at'=>null,'follow_up'=>null,'created_at'=>'2026-12-22 10:00:00'],
            ['id'=>4,'lead_id'=>3,'user_id'=>4,'type'=>1,'comment'=>'Foreign call','call_status'=>2,'call_duration'=>'999','activity_type'=>'call','activity_at'=>'2026-12-20 09:30:00','follow_up'=>null,'created_at'=>'2026-12-20 09:30:00'],
        ]);
        DB::table('works')->insert(['id'=>5,'lead_id'=>1,'user_id'=>2,'comment'=>'Repeat inquiry | Source: phone | Priority: urgent','created_at'=>'2026-12-25 09:00:00']);
        DB::table('works')->insert(['id'=>6,'lead_id'=>1,'user_id'=>2,'comment'=>'Repeat inquiry | Source: phone | Priority: urgent | Identity review #1 approved by Owner','created_at'=>'2026-12-25 09:00:00']);
        DB::table('pending_updates')->insert(['id'=>1,'record_id'=>1,'table_name'=>'crm_identity_review','status'=>'approved','new_values'=>json_encode(['decision'=>'approve']),'submitted_by'=>2,'approved_by'=>1,'created_at'=>'2026-12-25 08:00:00','updated_at'=>'2026-12-25 09:00:00']);
        DB::table('bookings')->insert(['id'=>1,'project_id'=>1,'customer_id'=>1,'broker_id'=>7,'user_id'=>2,'total_price'=>'12345.67','booking_date'=>'2026-12-24 12:00:00','status'=>'active','cancel_status'=>'0','lifecycle_status'=>'approved']);
        DB::table('project_head_subheads')->insert(['id'=>15,'project_id'=>1,'subhead_accounting_id'=>7]);
        DB::table('dealers')->insert(['id'=>1,'project_id'=>1,'project_head_subhead_id'=>15,'name'=>'Verified Broker']);
    }

    private function report(string $kind,int $actor=1,array $filters=[]):array
    {
        return app(OperationalReports::class)->data(User::findOrFail($actor),1,$filters+['report'=>$kind,'from'=>'2026-12-01','to'=>'2026-12-27']);
    }

    public function test_all_sixteen_reports_return_aligned_rows_and_no_cross_project_data():void
    {
        foreach(OperationalReports::REPORTS as $kind=>$label){
            $result=$this->report($kind);
            self::assertNotEmpty($result['columns'],$label);
            foreach($result['rows'] as $record)self::assertCount(count($result['columns']),$record,$label);
            self::assertStringNotContainsString('Foreign Private',json_encode($result));
            self::assertStringNotContainsString('Foreign call',json_encode($result));
        }
        self::assertCount(16,OperationalReports::REPORTS);
        $staff=$this->report('staff',1,['employee'=>2])['rows'][0];
        self::assertSame(['Agent',1,2,1,90,0,1,'1.00',0,0,0,'0.00'],$staff);
        self::assertSame(30.0,(float)$this->report('response',1,['employee'=>2])['rows'][0][5]);
        self::assertSame(30.0,(float)$this->report('response',1,['employee'=>2])['rows'][0][6]);
        self::assertCount(2,$this->report('identity')['rows']);
        self::assertCount(1,$this->report('identity',2,['source'=>'phone','priority'=>'urgent'])['rows']);
        self::assertStringContainsString('coverage',json_encode($this->report('transfers')['rows']));
        self::assertSame('12',substr((string)$this->report('dealer')['rows'][0][5],0,2));
        self::assertSame('Yes',$this->report('visits')['rows'][0][4]);
        self::assertSame('Alpha Test',substr($this->report('overdue')['rows'][0][0],3));
        self::assertCount(1,$this->report('source',1,['priority'=>'urgent','monitor'=>3])['rows']);
    }

    public function test_monitor_and_employee_scope_and_no_finance_leak():void
    {
        foreach([2,3] as $actor){
            $result=$this->report('response',$actor);
            self::assertCount(1,$result['rows']);
            self::assertStringContainsString('Alpha',json_encode($result));
            self::assertStringNotContainsString('Unrelated Private',json_encode($result));
            self::assertFalse($result['bookingAllowed']);
            self::assertSame([], $this->report('dealer',$actor)['rows']);
        }
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->report('staff',2,['employee'=>5]);
    }

    public function test_target_write_and_exact_date_scope():void
    {
        $params=['project'=>1,'employee'=>2,'metric'=>'calls','from'=>'2026-12-01','to'=>'2026-12-27','target'=>'3'];
        $svc=app(OperationalReports::class);$svc->saveTarget(User::find(1),1,$params);
        $svc->saveTarget(User::find(1),1,array_replace($params,['target'=>'4']));
        self::assertSame(1,DB::table('settings')->count());
        $row=collect($this->report('targets',1,['employee'=>2])['rows'])->first(fn($r)=>$r[1]==='Calls');
        self::assertSame(['Agent','Calls','4',1,'3.00','25.00'],$row);
        $filtered=collect($this->report('targets',1,['employee'=>2,'source'=>'phone'])['rows'])->first(fn($r)=>$r[1]==='Calls');
        self::assertNull($filtered[2]);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $svc->saveTarget(User::find(2),1,$params);
    }

    public function test_reviewed_dealer_referral_does_not_change_booking_or_guess_identity():void
    {
        $svc=app(OperationalReports::class);
        $d=['project'=>1,'lead'=>2,'dealer'=>1,'reason'=>'Verified referral form'];
        $svc->saveReferral(User::find(1),1,$d);
        $svc->saveReferral(User::find(1),1,$d);
        self::assertSame(1,DB::table('pending_updates')->where('table_name',OperationalReports::REFERRAL)->count());
        $rows=$this->report('dealer')['rows'];
        self::assertSame(['Verified Broker','#2 Beta Test','Sale Done','Recorded referral',0,'0.00'],$rows[0]);
        self::assertSame('Booked broker (not referral evidence)',$rows[1][3]);
        $svc->saveReferral(User::find(1),1,array_replace($d,['dealer'=>0]));
        self::assertCount(1,$this->report('dealer')['rows']);
        self::assertSame(1,DB::table('bookings')->count());
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $svc->saveReferral(User::find(2),1,$d);
    }

    public function test_closed_lost_uses_approved_pipeline_reason_and_old_untouched_records_are_not_hidden():void
    {
        DB::table('leads')->where('id',1)->update(['crm_stage'=>\App\Support\Crm\SalesPipeline::LOST]);
        DB::table('pending_updates')->insert(['table_name'=>\App\Support\Crm\SalesPipeline::REQUEST,'record_id'=>1,
            'status'=>'approved','new_values'=>json_encode(['project_id'=>1,'input'=>['stage'=>\App\Support\Crm\SalesPipeline::LOST,'reason'=>'Budget withdrawn']]),
            'created_at'=>'2026-12-24 12:00:00','updated_at'=>'2026-12-24 12:00:00']);
        self::assertStringContainsString('Budget withdrawn',json_encode($this->report('lost')['rows']));
        DB::table('leads')->where('id',1)->update(['crm_stage'=>null]);
        self::assertCount(1,$this->report('untouched',1,['employee'=>2,'from'=>'2026-12-26','days'=>3])['rows']);
    }

    public function test_real_report_route_is_guarded_and_selected_project_bound():void
    {
        $this->actingAs(User::find(1))->withCredentials()->withCookie('selected_action','1');
        $this->getJson(route('report.crm-insights.index',['report'=>'response','from'=>'2026-12-01','to'=>'2026-12-27']))
            ->assertOk()->assertJsonPath('report','response')->assertHeader('Cache-Control','no-store, private');
        $this->getJson(route('report.crm-insights.index',['project'=>2]))->assertUnprocessable();
        $this->getJson(route('report.crm-insights.index',['report'=>'unknown']))->assertUnprocessable();
    }
    public function test_robin_new_crm_reports_resolve_only_authorized_native_options():void
    {
        $actor=User::findOrFail(3);
        $this->actingAs($actor);
        request()->cookies->set('selected_action','1');
        $catalog=app(\App\Services\Assistant\ErpDirectoryQueryCatalog::class);
        $plan=$catalog->resolve($actor,1,'query-crm-insights',[
            'report'=>'overdue','employee'=>'Agent','monitor'=>'Monitor','priority'=>'urgent','from'=>'2026-12-01','to'=>'2026-12-27',
        ]);
        self::assertTrue($plan['ready']);
        parse_str(parse_url($plan['url'],PHP_URL_QUERY),$query);
        self::assertSame('overdue',$query['report']);
        self::assertSame('2',$query['employee']);
        self::assertSame('3',$query['monitor']);
        self::assertSame('urgent',$query['priority']);
        $denied=$catalog->resolve($actor,1,'query-crm-insights',['report'=>'staff','employee'=>'Unrelated']);
        self::assertFalse($denied['navigate']);
        self::assertSame(['employee'],$denied['missing']);
        $unknown=$catalog->resolve($actor,1,'query-crm-insights',['report'=>'staff','employee'=>'Foreign']);
        self::assertFalse($unknown['navigate']);
        self::assertSame(['employee'],$unknown['missing']);
    }

    public function test_overall_uses_explicit_sales_employee_task_evidence_and_exact_target():void
    {
        Schema::create('employee_profiles',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('user_id')->nullable();$t->string('name');$t->string('employee_code');$t->boolean('is_active');});
        Schema::create('employee_tasks',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('employee_profile_id')->nullable();$t->integer('assigned_to')->nullable();$t->string('status');$t->date('start_date')->nullable();$t->date('due_date')->nullable();$t->dateTime('completed_at')->nullable();$t->timestamps();$t->softDeletes();});
        DB::table('employee_profiles')->insert([
            ['id'=>1,'project_id'=>1,'user_id'=>2,'name'=>'Agent','employee_code'=>'EMP2','is_active'=>1],
            ['id'=>2,'project_id'=>1,'user_id'=>null,'name'=>'Staff only','employee_code'=>'EMP3','is_active'=>1],
            ['id'=>3,'project_id'=>2,'user_id'=>4,'name'=>'Forbidden','employee_code'=>'EMP4','is_active'=>1],
        ]);
        DB::table('employee_tasks')->insert([
            ['project_id'=>1,'employee_profile_id'=>1,'assigned_to'=>2,'status'=>'completed','start_date'=>'2026-12-20','due_date'=>'2026-12-21','completed_at'=>'2026-12-22 03:00:00'],
            ['project_id'=>1,'employee_profile_id'=>1,'assigned_to'=>2,'status'=>'new','start_date'=>'2026-12-23','due_date'=>'2026-12-27','completed_at'=>null],
            ['project_id'=>1,'employee_profile_id'=>2,'assigned_to'=>null,'status'=>'new','start_date'=>'2026-12-23','due_date'=>'2026-12-27','completed_at'=>null],
        ]);
        DB::table('bookings')->where('id',1)->update(['user_id'=>1,'agreement_details'=>json_encode(['sales_employee'=>['user_id'=>2,'name'=>'Agent']])]);
        $svc=app(OperationalReports::class);$svc->saveTarget(User::find(1),1,['project'=>1,'employee'=>2,'metric'=>'sale_value','from'=>'2026-12-01','to'=>'2026-12-27','target'=>'20000']);
        $row=$this->report('overall',1,['employee'=>2])['rows'][0];
        self::assertSame(['Agent (EMP2)',2,1,1,'50.00',1,'0.04',1,1,'12345.67','20000','61.72'],$row);
        self::assertSame(['Staff only (EMP3)',1,0,0,'0.00',null,null,null,null,null,null,null],$this->report('overall',1,['employee'=>'profile-2'])['rows'][0]);
        self::assertSame('12345.67',collect($this->report('targets',1,['employee'=>2])['rows'])->first(fn($r)=>$r[1]==='Approved active sale value (PKR)')[3]);
        DB::table('bookings')->where('id',1)->update(['agreement_details'=>null]);
        self::assertStringContainsString('1 booking(s), PKR 12345.67',implode('|',$this->report('overall')['notes']));
        self::assertSame('0.00',$this->report('overall',1,['employee'=>2])['rows'][0][9]);
        DB::table('pending_updates')->insert(['table_name'=>'employee_task_team','record_id'=>1,'status'=>'approved',
            'new_values'=>json_encode(['project_id'=>1,'manager_id'=>3,'employee_profile_ids'=>[1]])]);
        $team=$this->report('overall',1,['monitor'=>3]);
        self::assertSame([3=>'Monitor'],$team['monitorOptions']);
        self::assertCount(1,$team['rows']);
        self::assertSame('Agent (EMP2)',$team['rows'][0][0]);
        $monitorTeam=$this->report('overall',3,['monitor'=>3]);
        self::assertCount(1,$monitorTeam['rows']);
        self::assertSame(2,$monitorTeam['rows'][0][1]);
        self::assertNull($monitorTeam['rows'][0][9]);
        self::assertStringNotContainsString('Forbidden',json_encode($this->report('overall')));
        self::assertNull($this->report('overall',2,['employee'=>2])['rows'][0][1]);
        self::assertNull($this->report('overall',2,['employee'=>2])['rows'][0][9]);
    }

    public function test_invalid_browser_report_falls_back_to_default_not_asset_redirect():void
    {
        $this->actingAs(User::find(1))->withCredentials()->withCookie('selected_action','1');
        $this->from('/images/default-avatar.svg')->get(route('report.crm-insights.index',['report'=>'daily']))->assertOk()->assertViewHas('report','staff');
    }

    public function test_missing_recording_actor_is_not_guessed_from_owner():void
    {
        DB::table('works')->insert(['lead_id'=>1,'user_id'=>0,'type'=>1,'call_status'=>2,'call_duration'=>'95','activity_at'=>'2026-12-25 09:00:00','created_at'=>'2026-12-25 09:00:00']);
        $rows=collect($this->report('staff')['rows']);
        self::assertSame(95,$rows->first(fn($r)=>$r[0]==='Unassigned (no recorded employee)')[4]);
        self::assertSame(90,$rows->first(fn($r)=>$r[0]==='Agent')[4]);
    }

}
