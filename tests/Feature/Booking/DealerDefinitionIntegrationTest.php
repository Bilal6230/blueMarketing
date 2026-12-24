<?php
namespace Tests\Feature\Booking;

use App\Http\Controllers\DealerController;
use App\Services\Booking\DealerAccountService;
use App\Services\Finance\DefaultChartOfAccountsService;
use App\Models\Dealer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class DealerDefinitionIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        Schema::dropAllTables();
        Schema::create('projects',function(Blueprint $t){$t->id();$t->boolean('is_active');$t->json('financial_account_mappings')->nullable();$t->softDeletes();});
        Schema::create('leads',function(Blueprint $t){$t->id();$t->unsignedBigInteger('project_id');$t->boolean('is_active');$t->softDeletes();foreach(['first_name','last_name','mobile_number','phone_number','nic_number'] as $c)$t->string($c)->nullable();});
        Schema::create('account_types',function(Blueprint $t){$t->id();$t->string('name');$t->string('default_code')->nullable()->unique();$t->unsignedBigInteger('project_id')->nullable();$t->boolean('status');});
        foreach(['head_accountings','subhead_accountings'] as $table)Schema::create($table,function(Blueprint $t)use($table){$t->id();$t->string('name');$t->boolean('is_active');$t->unsignedBigInteger('create_by');if($table==='head_accountings')$t->unsignedBigInteger('acct_type')->nullable();$t->timestamps();$t->softDeletes();});
        Schema::create('project_head_account_types',function(Blueprint $t){$t->id();$t->unsignedBigInteger('project_id');$t->unsignedBigInteger('head_accounting_id');$t->unsignedBigInteger('account_type_id');$t->timestamps();});
        Schema::create('project_head_subheads',function(Blueprint $t){$t->id();foreach(['project_id','head_accounting_id','subhead_accounting_id'] as $c)$t->unsignedBigInteger($c);$t->unsignedBigInteger('plot_id')->nullable();$t->unsignedBigInteger('customer_id')->nullable();$t->timestamps();$t->softDeletes();});
        Schema::create('ledger_voucher_counters', function (Blueprint $t) {
            $t->unsignedBigInteger('project_id'); $t->string('voucher_type',16); $t->unsignedBigInteger('last_number')->default(0);
            $t->timestamps(); $t->primary(['project_id','voucher_type']);
        });
        Schema::create('dealers',function(Blueprint $t){$t->id();foreach(['project_id','project_head_subhead_id','lead_id','changed_by'] as $c)$t->unsignedBigInteger($c);foreach(['name','phone','phone_key'] as $c)$t->string($c);foreach(['agency_name','whatsapp','address','ntn_number','cnic','cnic_key','remarks','visiting_card','photograph','agreement','dealer_code'] as $c)$t->string($c)->nullable();$t->boolean('ntn_available');$t->boolean('is_active');$t->timestamps();$t->unique(['project_id','phone_key']);$t->unique(['project_id','lead_id']);$t->unique('project_head_subhead_id');});
        Schema::create('ledgers',fn(Blueprint $t)=>$t->id());
        Schema::create('bookings',function(Blueprint $t){$t->id();$t->unsignedBigInteger('project_id');$t->unsignedBigInteger('broker_id')->nullable();});
        DB::table('projects')->insert([['id'=>1,'is_active'=>1],['id'=>2,'is_active'=>1]]);
        DB::table('leads')->insert([['id'=>11,'project_id'=>1,'is_active'=>1],['id'=>12,'project_id'=>1,'is_active'=>1],['id'=>21,'project_id'=>2,'is_active'=>1]]);
        DB::table('account_types')->insert(['id'=>9,'name'=>'Renamed Payables','default_code'=>DefaultChartOfAccountsService::defaultCode('category','LIABILITIES & PAYABLES'),'status'=>1]);
    }

    private function configureDealerGroup(int $project=1): void
    {
        $head=DB::table('head_accountings')->insertGetId(['name'=>'Configured Dealer Liabilities','acct_type'=>9,'is_active'=>1,'create_by'=>7]);
        $sub=DB::table('subhead_accountings')->insertGetId(['name'=>'Group Anchor','is_active'=>1,'create_by'=>7]);
        $account=DB::table('project_head_subheads')->insertGetId(['project_id'=>$project,'head_accounting_id'=>$head,'subhead_accounting_id'=>$sub]);
        DB::table('projects')->where('id',$project)->update(['financial_account_mappings'=>json_encode(['dealer.commission_group'=>$account],JSON_THROW_ON_ERROR)]);
    }

    private function requestFor(array $data=[],int $project=1,int $actorProject=1): Request
    {
        $r=Request::create('/admin/dealers','POST',$data,['selected_action'=>$project]);
        $actor=\Mockery::mock(\App\Models\User::class)->makePartial();
        $actor->forceFill(['id'=>7,'project_id'=>$actorProject]);
        $actor->shouldReceive('hasRole')->with('superadmin')->andReturn(false);
        $actor->shouldReceive('can')->with('dealer link')->andReturn(true);
        $actor->shouldReceive('hasAnyRole')->with(['admin','superadmin'])->andReturn(true);
        $actor->shouldReceive('can')->with('read setting')->andReturn(true);
        $actor->shouldReceive('can')->with('update setting')->andReturn(true);
        $r->setUserResolver(fn()=>$actor);$this->app->instance('request',$r);
        auth()->setUser($actor);
        return $r;
    }
    private function input(array $overrides=[]): array
    {
        return array_replace(['name'=>'Dealer A','phone'=>'03001234567','ntn_available'=>'0','lead_id'=>11,'account_mode'=>'new'],$overrides);
    }
    private function store(array $data): void
    {
        (new DealerController())->store($this->requestFor($data),new DealerAccountService());
    }
    public function test_crm_options_match_multi_word_name_within_active_project(): void
    {
        DB::table('leads')->whereIn('id',[11,12,21])->update(['first_name'=>'QA','last_name'=>'Dealer']);
        DB::table('leads')->where('id',12)->update(['is_active'=>false]);
        $request=$this->requestFor(['kind'=>'crm','q'=>'QA Dealer']);
        $response=(new DealerController())->options($request,new DealerAccountService());
        self::assertSame(['11'],array_column($response->getData(true)['items'],'value'));
    }

    public function test_unconfigured_dealer_group_does_not_create_accounts(): void
    {
        try { $this->store($this->input()); self::fail('Missing mapping accepted'); }
        catch (HttpException $e) {
            self::assertSame(409,$e->getStatusCode());
            self::assertStringContainsString('Financial Account Mapping',$e->getMessage());
        }
        self::assertSame(0,Dealer::count());
        self::assertSame(0,DB::table('project_head_subheads')->count());
    }
    public function test_new_dealer_uses_renamed_category_and_does_not_post_or_change_broker(): void
    {
        $this->configureDealerGroup();
        DB::table('bookings')->insert(['id'=>1,'project_id'=>1,'broker_id'=>55]);
        $this->store($this->input());
        $dealer=Dealer::firstOrFail();
        self::assertSame('DLR-1-0000001',$dealer->code);
        self::assertSame(11,(int)$dealer->lead_id);
        self::assertSame(9,(int)DB::table('project_head_account_types')->value('account_type_id'));
        self::assertSame('Configured Dealer Liabilities',DB::table('head_accountings')->value('name'));
        self::assertSame('Dealer A',DB::table('subhead_accountings')->where('id',DB::table('project_head_subheads')->where('id',$dealer->project_head_subhead_id)->value('subhead_accounting_id'))->value('name'));
        self::assertSame(55,(int)DB::table('bookings')->value('broker_id'));
        self::assertSame(0,DB::table('ledgers')->count());
    }
    public function test_new_dealer_project_serial_starts_at_one_for_each_project(): void
    {
        $this->configureDealerGroup();
        $this->configureDealerGroup(2);
        $this->store($this->input());
        (new DealerController())->store($this->requestFor($this->input(['lead_id'=>21]),2,2),new DealerAccountService());
        self::assertSame(['DLR-1-0000001','DLR-2-0000001'], Dealer::orderBy('id')->get()->pluck('code')->all());
    }

    public function test_uncoded_exact_global_category_is_reused_and_tagged(): void
    {
        $this->configureDealerGroup();
        DB::table('account_types')->where('id',9)->update(['name'=>'LIABILITIES & PAYABLES','default_code'=>null]);
        $this->store($this->input());
        self::assertSame(1,DB::table('account_types')->count());
        self::assertSame(9,(int)DB::table('project_head_account_types')->value('account_type_id'));
        self::assertSame(DefaultChartOfAccountsService::defaultCode('category','LIABILITIES & PAYABLES'),DB::table('account_types')->value('default_code'));
    }
    public function test_missing_or_inactive_category_never_creates_or_reactivates_types(): void
    {
        DB::table('account_types')->where('id',9)->update(['status'=>0]);
        foreach([false,true] as $missing){
            if($missing)DB::table('account_types')->delete();
            try{$this->store($this->input());self::fail('Invalid category accepted');}
            catch(ValidationException $e){self::assertArrayHasKey('account_mode',$e->errors());}
            self::assertSame(0,Dealer::count());
            self::assertSame(0,DB::table('head_accountings')->count());
            self::assertSame($missing?0:1,DB::table('account_types')->count());
        }
    }
    public function test_existing_mapping_is_reused_without_duplicate_accounts(): void
    {
        $this->configureDealerGroup();
        $account=DB::transaction(fn()=>(new DealerAccountService())->resolve(1,['account_mode'=>'new','name'=>'Existing'],7));
        $this->store($this->input(['account_mode'=>'existing','account_id'=>$account]));
        self::assertSame($account,(int)Dealer::first()->project_head_subhead_id);
        self::assertSame(2,DB::table('project_head_subheads')->count());
        self::assertSame(2,DB::table('subhead_accountings')->count());
    }
    public function test_existing_non_liability_account_links_without_liability_category(): void
    {
        DB::table('account_types')->delete();
        DB::table('account_types')->insert(['id'=>10,'name'=>'Assets','status'=>1]);
        DB::table('head_accountings')->insert(['id'=>10,'name'=>'Existing head','acct_type'=>10,'is_active'=>1,'create_by'=>7]);
        DB::table('subhead_accountings')->insert(['id'=>10,'name'=>'Existing party','is_active'=>1,'create_by'=>7]);
        DB::table('project_head_account_types')->insert(['project_id'=>1,'head_accounting_id'=>10,'account_type_id'=>10]);
        DB::table('project_head_subheads')->insert(['id'=>10,'project_id'=>1,'head_accounting_id'=>10,'subhead_accounting_id'=>10]);
        self::assertSame(1,(new DealerAccountService())->accounts(1)->count());
        $this->store($this->input(['account_mode'=>'existing','account_id'=>10]));
        self::assertSame(10,(int)Dealer::firstOrFail()->project_head_subhead_id);
        self::assertSame(10,(int)DB::table('project_head_account_types')->value('account_type_id'));
        self::assertSame(1,DB::table('project_head_subheads')->count());
        self::assertSame(0,DB::table('ledgers')->count());
    }
    public function test_existing_account_without_type_assignment_is_eligible(): void
    {
        $this->configureDealerGroup();
        $account=DB::transaction(fn()=>(new DealerAccountService())->resolve(1,['account_mode'=>'new','name'=>'Existing'],7));
        DB::table('project_head_account_types')->delete();
        $this->store($this->input(['account_mode'=>'existing','account_id'=>$account]));
        self::assertSame($account,(int)Dealer::firstOrFail()->project_head_subhead_id);
        self::assertSame(0,DB::table('project_head_account_types')->count());
    }
    public function test_duplicate_phone_is_rejected_before_new_account(): void
    {
        $this->configureDealerGroup();
        $this->store($this->input());
        try{$this->store($this->input(['lead_id'=>12,'phone'=>'+92 300 1234567','name'=>'Other']));self::fail('Duplicate accepted');}
        catch(ValidationException $e){self::assertArrayHasKey('phone',$e->errors());}
        self::assertSame(1,Dealer::count());self::assertSame(2,DB::table('project_head_subheads')->count());
    }
    public function test_foreign_crm_and_foreign_account_are_rejected(): void
    {
        try{$this->store($this->input(['lead_id'=>21]));self::fail('Foreign lead accepted');}
        catch(ValidationException $e){self::assertArrayHasKey('lead_id',$e->errors());}
        $this->configureDealerGroup(2);
        $account=DB::transaction(fn()=>(new DealerAccountService())->resolve(2,['account_mode'=>'new','name'=>'Foreign'],7));
        try{$this->store($this->input(['account_mode'=>'existing','account_id'=>$account]));self::fail('Foreign account accepted');}
        catch(ValidationException $e){self::assertArrayHasKey('account_id',$e->errors());}
        self::assertSame(0,Dealer::count());
    }
    public function test_ntn_required_and_project_cookie_cannot_bypass_actor_scope(): void
    {
        try{$this->store($this->input(['ntn_available'=>'1']));self::fail('Missing NTN accepted');}
        catch(ValidationException $e){self::assertArrayHasKey('ntn_number',$e->errors());}
        try{(new DealerController())->store($this->requestFor($this->input(),2),new DealerAccountService());self::fail('Foreign project accepted');}
        catch(HttpException $e){self::assertSame(403,$e->getStatusCode());}
        self::assertSame(0,Dealer::count());
    }
    public function test_status_and_edit_preserve_permanent_links(): void
    {
        $this->configureDealerGroup();
        $this->store($this->input());$dealer=Dealer::first();
        $controller=new DealerController();
        $controller->update($this->requestFor($this->input(['name'=>'New name','lead_id'=>21,'account_id'=>999])),(int)$dealer->id,new DealerAccountService());
        $controller->status($this->requestFor(['is_active'=>'0']),(int)$dealer->id);
        $fresh=$dealer->fresh();
        self::assertSame('New name',$fresh->name);self::assertFalse($fresh->is_active);
        self::assertSame((int)$dealer->lead_id,(int)$fresh->lead_id);
        self::assertSame((int)$dealer->project_head_subhead_id,(int)$fresh->project_head_subhead_id);
    }
}
