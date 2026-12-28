<?php

namespace Tests\Feature\Finance;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

final class RetestDefinitionAccountsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('projects',fn(Blueprint $t)=>$t->id());
        DB::table('projects')->insert([['id'=>9],['id'=>10]]);
        Schema::create('account_types',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('project_id')->nullable();$t->boolean('status');
        });
        DB::table('account_types')->insert([
            ['id'=>1,'project_id'=>null,'status'=>1],
            ['id'=>2,'project_id'=>null,'status'=>1],
            ['id'=>3,'project_id'=>9,'status'=>1],
        ]);
        Schema::create('head_accountings',function(Blueprint $t){
            $t->id();$t->string('name');$t->boolean('is_active');$t->unsignedBigInteger('acct_type')->nullable();
            $t->unsignedBigInteger('create_by')->nullable();$t->timestamps();
        });
        Schema::create('project_head_account_types',function(Blueprint $t){
            $t->unsignedBigInteger('project_id');$t->unsignedBigInteger('head_accounting_id');
            $t->unsignedBigInteger('account_type_id')->nullable();$t->timestamps();
            $t->unique(['project_id','head_accounting_id']);
        });
        Schema::create('subhead_accountings',function(Blueprint $t){
            $t->id();$t->string('name');$t->string('urdu_name')->nullable();$t->boolean('is_active');
            $t->string('cnic',15)->nullable();$t->string('phone',30)->nullable();$t->unsignedBigInteger('create_by')->nullable();$t->timestamps();
        });
        Schema::create('project_head_subheads',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('project_id');$t->unsignedBigInteger('head_accounting_id');
            $t->unsignedBigInteger('subhead_accounting_id');$t->unsignedBigInteger('plot_id')->nullable();$t->unsignedBigInteger('customer_id')->nullable();
            $t->timestamps();$t->softDeletes();
        });
        $actor=new User();$actor->id=7;$actor->project_id=9;
        $actor->setRelation('roles',collect([new Role(['name'=>'superadmin','guard_name'=>'web'])]));
        $this->actingAs($actor)->withoutMiddleware()->withCredentials()->withUnencryptedCookie('selected_action','9');
    }

    private function createHead(string $name, ?int $type=1): int
    {
        return $this->postJson(route('accounting.head_store'),['name'=>$name,'acct_type'=>$type,'is_active'=>1])
            ->assertCreated()->assertJsonPath('message','Account created successfully.')->json('id');
    }

    private function party(string $name, ?int $head=null, ?string $cnic=null, ?string $phone=null): int
    {
        return $this->postJson(route('accounting.subhead_store'),[
            'name'=>$name,'is_active'=>1,'head_accounting_id'=>$head,'cnic'=>$cnic,'phone'=>$phone,
        ])->assertCreated()->json('id');
    }

    public function test_manual_head_names_are_case_insensitively_unique_across_types_and_projects():void
    {
        $first=$this->createHead(' QA Def Head ',1);
        $other=$this->createHead('Distinct Head',2);
        $this->createHead('QA Local Type Head',3);
        foreach ([null, 1, 2, 3] as $type) {
            $this->postJson(route('accounting.head_store'),['name'=>' qa DEF HEAD ','acct_type'=>$type,'is_active'=>1])
                ->assertUnprocessable()->assertJsonValidationErrors('name');
        }
        $this->putJson(route('accounting.head_update'),['id'=>$other,'name'=>'qa def head','acct_type'=>2,'is_active'=>1])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson(route('accounting.head_store'),['name'=>'qa LOCAL TYPE head','acct_type'=>null,'is_active'=>1])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->assertDatabaseHas('head_accountings',['id'=>$first,'name'=>'QA Def Head','acct_type'=>1]);
        $this->assertDatabaseHas('head_accountings',['id'=>$other,'name'=>'Distinct Head','acct_type'=>2]);
        $this->assertDatabaseCount('head_accountings',3);
        $this->withUnencryptedCookie('selected_action','10');
        $this->postJson(route('accounting.head_store'),['name'=>'QA def Head','acct_type'=>2,'is_active'=>1])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        // Project-specific type 3 is unavailable in project 10.
        $this->postJson(route('accounting.head_store'),['name'=>'QA Local Type Head','acct_type'=>3,'is_active'=>1])
            ->assertUnprocessable()->assertJsonValidationErrors('acct_type');
    }

    public function test_existing_same_name_head_ids_and_types_remain_unchanged_until_explicit_review():void
    {
        $first=$this->createHead('Sales',1);
        $legacy=DB::table('head_accountings')->insertGetId(['name'=>'sales','acct_type'=>2,'is_active'=>1]);
        DB::table('project_head_account_types')->insert(['project_id'=>9,'head_accounting_id'=>$legacy,'account_type_id'=>2]);
        // Unchanged legacy name and type are not a new duplicate.
        $this->putJson(route('accounting.head_update'),['id'=>$legacy,'name'=>'sales','acct_type'=>2,'is_active'=>1])
            ->assertOk();
        $this->assertDatabaseCount('head_accountings',2);
        $this->assertDatabaseHas('head_accountings',['id'=>$first,'name'=>'Sales','acct_type'=>1]);
        $this->assertDatabaseHas('head_accountings',['id'=>$legacy,'name'=>'sales','acct_type'=>2]);
        $this->assertDatabaseHas('project_head_account_types',['project_id'=>9,'head_accounting_id'=>$legacy,'account_type_id'=>2]);
        // Explicit correction retains its ID and native assignment.
        $this->putJson(route('accounting.head_update'),['id'=>$legacy,'name'=>'Retail Sales','acct_type'=>2,'is_active'=>1])
            ->assertOk();
        $this->assertDatabaseHas('head_accountings',['id'=>$legacy,'name'=>'Retail Sales','acct_type'=>2]);
    }

    public function test_phone_optional_for_every_account_type_and_dashed_cnic_is_normalized():void
    {
        $payables=$this->createHead('Other Payables',1);
        $expense=$this->createHead('Expenses',2);
        $party=$this->party('Payable party',$payables,'31303-9900001-1','');
        $this->assertDatabaseHas('subhead_accountings',['id'=>$party,'cnic'=>'3130399000011','phone'=>null]);
        $this->assertDatabaseHas('project_head_subheads',['project_id'=>9,'head_accounting_id'=>$payables,'subhead_accounting_id'=>$party]);
        $this->party('Expense party',$expense);
        $this->party('Unassigned party');
        $this->putJson(route('accounting.subhead_update'),['id'=>$party,'name'=>'Payable party','is_active'=>1,'cnic'=>'31303-9900002-1','phone'=>' '])
            ->assertOk();
        $this->assertDatabaseHas('subhead_accountings',['id'=>$party,'cnic'=>'3130399000021','phone'=>null]);
        $this->postJson(route('accounting.subhead_store'),['name'=>'Invalid CNIC','is_active'=>1,'cnic'=>'31303--9900001-1','head_accounting_id'=>$payables])
            ->assertUnprocessable()->assertJsonValidationErrors('cnic');
        $this->assertDatabaseCount('subhead_accountings',3);
    }

    public function test_duplicate_party_name_and_combined_identity_are_scoped_and_history_preserved():void
    {
        $head=$this->createHead('Other Payables',1);
        $expense=$this->createHead('Expenses',2);
        $first=$this->party('QA Def Party',$head,'31303-9900001-1','03001234567');
        $other=$this->party('Distinct Party',$head,'3130399000011','03009999999');
        $this->postJson(route('accounting.subhead_store'),['name'=>' qa def PARTY ','is_active'=>1,'head_accounting_id'=>$head])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->postJson(route('accounting.subhead_store'),['name'=>'Other Name','is_active'=>1,'head_accounting_id'=>$head,'cnic'=>'3130399000011','phone'=>'+923001234567'])
            ->assertUnprocessable()->assertJsonValidationErrors('cnic');
        $this->putJson(route('accounting.subhead_update'),['id'=>$other,'name'=>'QA Def Party','is_active'=>1,'cnic'=>'3130399000011','phone'=>'03009999999'])
            ->assertUnprocessable()->assertJsonValidationErrors('name');
        $this->putJson(route('accounting.subhead_update'),['id'=>$other,'name'=>'Distinct Party','is_active'=>1,'cnic'=>'31303-9900001-1','phone'=>'03001234567'])
            ->assertUnprocessable()->assertJsonValidationErrors('cnic');

        // Legitimate repeated parties in a different head/project remain separate.
        $this->party('QA Def Party',$expense,'3130399000011','03001234567');
        $this->withUnencryptedCookie('selected_action','10');
        $this->party('QA Def Party',$head,'3130399000011','03001234567');
        $this->withUnencryptedCookie('selected_action','9');
        $plot=DB::table('subhead_accountings')->insertGetId(['name'=>'Plot Customer','cnic'=>'3130399000011','phone'=>'03001234567','is_active'=>1]);
        DB::table('project_head_subheads')->insert(['project_id'=>9,'head_accounting_id'=>$head,'subhead_accounting_id'=>$plot,'customer_id'=>50,'plot_id'=>100]);
        $this->party('Plot Customer',$head,null,null);
        // Existing historical duplicate still editable without renaming/reidentifying it.
        $historical=DB::table('subhead_accountings')->insertGetId(['name'=>'QA Def Party','cnic'=>'3130399000011','phone'=>'03001234567','is_active'=>1]);
        DB::table('project_head_subheads')->insert(['project_id'=>9,'head_accounting_id'=>$head,'subhead_accounting_id'=>$historical]);
        $this->putJson(route('accounting.subhead_update'),['id'=>$historical,'name'=>'QA Def Party','urdu_name'=>'Updated','is_active'=>1,'cnic'=>'3130399000011','phone'=>'03001234567'])
            ->assertOk();
        $this->assertDatabaseHas('subhead_accountings',['id'=>$first,'name'=>'QA Def Party']);
        $this->assertDatabaseHas('subhead_accountings',['id'=>$historical,'urdu_name'=>'Updated']);
        $this->assertDatabaseHas('project_head_subheads',['subhead_accounting_id'=>$plot,'plot_id'=>100,'customer_id'=>50]);
    }
}
