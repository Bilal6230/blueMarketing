<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Assistant\ErpDirectoryQueryCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Gate, Schema};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class ErpDirectoryQueryCatalogTest extends TestCase
{
    private User $actor;
    private array $permissions=['read lead','read plot','read employee'];
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('projects',fn(Blueprint $t)=>[$t->id(),$t->string('project'),$t->boolean('is_active'),$t->softDeletes()]);
        Schema::create('users',function(Blueprint $t){$t->id();$t->string('name');$t->string('email');$t->unsignedBigInteger('project_id');$t->integer('status_id');$t->timestamps();$t->softDeletes();});
        Schema::create('roles',fn(Blueprint $t)=>[$t->id(),$t->string('name'),$t->string('guard_name')]);
        Schema::create('model_has_roles',fn(Blueprint $t)=>[$t->unsignedBigInteger('role_id'),$t->string('model_type'),$t->unsignedBigInteger('model_id')]);
        DB::table('projects')->insert([['id'=>1,'project'=>'A','is_active'=>1],['id'=>2,'project'=>'B','is_active'=>1]]);
        DB::table('users')->insert(['id'=>1,'name'=>'Employee','email'=>'test@example.invalid','project_id'=>1,'status_id'=>1]);
        $this->actor=User::findOrFail(1);
        $gate=new \Illuminate\Auth\Access\Gate($this->app,fn()=>$this->actor);
        $gate->before(fn($actor,$ability)=>in_array($ability,$this->permissions,true));
        $this->app->instance(\Illuminate\Contracts\Auth\Access\Gate::class,$gate);
        Gate::clearResolvedInstance(\Illuminate\Contracts\Auth\Access\Gate::class);
        $this->actingAs($this->actor,'web');
        request()->cookies->set('selected_action','1');
    }
    public function test_directory_catalog_uses_native_get_filters_and_exact_project_permissions(): void
    {
        $catalog=app(ErpDirectoryQueryCatalog::class);
        $this->assertCount(11,$catalog->modelLabels());
        $lead=$catalog->resolve($this->actor,1,'query-leads',['scope'=>'overdue','name'=>'QA & Sales','status'=>'interested','from'=>'2026-12-01','to'=>'2026-12-26']);
        $this->assertTrue($lead['ready']);$this->assertSame('module_query',$lead['intent']);
        parse_str(parse_url($lead['url'],PHP_URL_QUERY),$q);
        $this->assertSame('schedule',$q['filter']);
        $this->assertSame(['exclude'=>false,'values'=>['QA & Sales']],json_decode($q['lead_filters'],true)[1]);
        $this->assertSame(['Interested'],json_decode($q['lead_filters'],true)[3]);
        $this->assertSame(['from'=>'2026-12-01','to'=>'2026-12-26'],json_decode($q['lead_dates'],true)[7]);
        $plot=$catalog->resolve($this->actor,1,'query-plots',['availability'=>'available','type'=>'residential']);
        $this->assertStringContainsString('availability=available&type=residential',$plot['url']);
        $missing=$catalog->resolve($this->actor,1,'query-leads',[]);
        $this->assertFalse($missing['ready']);$this->assertFalse($missing['navigate']);
        $staff=$catalog->resolve($this->actor,1,'query-staff',['department'=>'QA']);
        $this->assertSame(['adapter'=>'staff','filters'=>['department'=>'QA']],$staff['browser']);
        $this->permissions=[];
        try{$catalog->resolve($this->actor,1,'query-leads',['scope'=>'today']);$this->fail('Unauthorized lead query');}
        catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        $this->permissions=['read lead'];
        try{$catalog->resolve($this->actor,2,'query-leads',['scope'=>'today']);$this->fail('Cross-project query');}
        catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
    }
    public function test_partial_customer_name_resolves_only_authorized_matching_native_labels(): void
    {
        Schema::create('leads',fn(Blueprint $t)=>[$t->id(),$t->unsignedBigInteger('project_id'),$t->string('first_name'),$t->string('last_name'),$t->boolean('is_active'),$t->integer('follow_status'),$t->timestamp('follow_up')->nullable(),$t->timestamps()]);
        Schema::create('lead_user',fn(Blueprint $t)=>[$t->unsignedBigInteger('lead_id'),$t->unsignedBigInteger('user_id'),$t->softDeletes()]);
        DB::table('leads')->insert([
            ['id'=>1,'project_id'=>1,'first_name'=>'Ali','last_name'=>'Khan','is_active'=>1,'follow_status'=>2],
            ['id'=>2,'project_id'=>1,'first_name'=>'Ali','last_name'=>'Raza','is_active'=>1,'follow_status'=>2],
            ['id'=>3,'project_id'=>2,'first_name'=>'Ali','last_name'=>'Foreign','is_active'=>1,'follow_status'=>2],
            ['id'=>4,'project_id'=>1,'first_name'=>'Ali','last_name'=>'Unassigned','is_active'=>1,'follow_status'=>2],
            ['id'=>5,'project_id'=>1,'first_name'=>'Ali','last_name'=>'Archived','is_active'=>0,'follow_status'=>2],
        ]);
        DB::table('lead_user')->insert([
            ['lead_id'=>1,'user_id'=>1,'deleted_at'=>null],['lead_id'=>2,'user_id'=>1,'deleted_at'=>null],
            ['lead_id'=>3,'user_id'=>1,'deleted_at'=>null],['lead_id'=>5,'user_id'=>1,'deleted_at'=>null],
        ]);
        $catalog=app(ErpDirectoryQueryCatalog::class);
        $plan=$catalog->resolve($this->actor,1,'query-leads',['name_search'=>'aLi']);
        parse_str(parse_url($plan['url'],PHP_URL_QUERY),$q);
        $this->assertSame(['exclude'=>false,'values'=>['Ali Khan','Ali Raza']],json_decode($q['lead_filters'],true)[1]);
        $this->assertTrue($plan['ready']);
        foreach (['Foreign','%','Unassigned'] as $name) {
            $p=$catalog->resolve($this->actor,1,'query-leads',['name_search'=>$name]);
            parse_str(parse_url($p['url'],PHP_URL_QUERY),$q);
            $this->assertSame(['exclude'=>false,'values'=>[]],json_decode($q['lead_filters'],true)[1]);
        }
    }

    public function test_reject_unknown_fields_invalid_enum_and_reversed_dates(): void
    {
        $catalog=app(ErpDirectoryQueryCatalog::class);
        foreach([['query-leads',['name'=>'Ali','name_search'=>'Ali']],['query-leads',['project_id'=>'2']],['query-plots',['availability'=>'maybe']],['query-vouchers',['from'=>'2026-12-26','to'=>'2026-12-01']],['query-stock-entries',['item_id'=>'123']]] as [$key,$fields]){
            try{$catalog->validateFields($key,$fields);$this->fail('Invalid query accepted');}
            catch(ValidationException $e){$this->assertNotEmpty($e->errors());}
        }
    }
}
