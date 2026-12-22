<?php

namespace Tests\Feature\Finance;

use App\Http\Controllers\AccountingController;
use App\Models\User;
use App\Services\Finance\PartyAccountVisibility;
use App\Services\Finance\PlotPurchaseDirectoryRates;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class RemainingReportAndPartyScopeTest extends TestCase
{
    private function actor(int $project): void
    {
        $actor=new User();
        $actor->id=7;$actor->project_id=$project;
        $actor->setRelation('roles',collect([new Role(['name'=>'admin','guard_name'=>'web'])]));
        $this->actingAs($actor);
        $request=Request::create('/admin/accounting/show','POST',[],['selected_action'=>(string)$project]);
        $this->app->instance('request',$request);
    }

    public function test_foreign_customer_plot_definitions_not_visible_or_assignable_but_generic_accounts_remain_shared():void
    {
        Schema::create('subhead_accountings',function(Blueprint $t){$t->id();$t->string('name');$t->boolean('is_active')->default(true);});
        Schema::create('project_head_subheads',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('subhead_accounting_id');$t->integer('customer_id')->nullable();$t->integer('plot_id')->nullable();});
        foreach(['generic','own customer','foreign customer','foreign plot','shared customer','unmapped'] as $i=>$name){
            DB::table('subhead_accountings')->insert(['id'=>$i+1,'name'=>$name]);
        }
        foreach([[1,2,null,null],[2,1,101,null],[3,2,102,null],[4,2,null,44],[5,1,103,null],[5,2,104,null]] as [$id,$project,$customer,$plot]){
            DB::table('project_head_subheads')->insert(['subhead_accounting_id'=>$id,'project_id'=>$project,'customer_id'=>$customer,'plot_id'=>$plot]);
        }
        $this->actor(1);
        $service=app(PartyAccountVisibility::class);
        self::assertSame([1,2,5,6],$service->query(1)->orderBy('id')->pluck('id')->all());
        self::assertSame(2,(new AccountingController())->subhead_show(Request::create('/','POST',['id'=>2]))->getData()->data->id);
        try{
            (new AccountingController())->subhead_show(Request::create('/','POST',['id'=>3]));
            self::fail('Foreign customer party was disclosed.');
        }catch(\Illuminate\Database\Eloquent\ModelNotFoundException $e){self::assertSame(\App\Models\SubheadAccounting::class,$e->getModel());}
        try{$service->assertVisible(1,4);self::fail('Foreign plot party could be assigned.');}
        catch(HttpException $e){self::assertSame(404,$e->getStatusCode());}
    }

    public function test_actual_purchase_rate_visible_from_exact_active_same_project_source_without_overwriting_sale_rate():void
    {
        Schema::create('plots',function(Blueprint $t){$t->id();$t->integer('project_id');$t->decimal('amount',14,2)->default(0);});
        Schema::create('finance_plot_purchases',function(Blueprint $t){$t->id();$t->integer('project_id');$t->boolean('is_active')->default(true);$t->softDeletes();});
        Schema::create('finance_plot_purchase_items',function(Blueprint $t){$t->id();$t->integer('purchase_id');$t->integer('legacy_plot_id');$t->decimal('unit_rate',14,2);$t->string('unit');$t->decimal('amount',14,2);$t->boolean('is_active')->default(true);});
        DB::table('plots')->insert([['id'=>1,'project_id'=>1,'amount'=>0],['id'=>2,'project_id'=>2,'amount'=>0],['id'=>3,'project_id'=>1,'amount'=>0]]);
        DB::table('finance_plot_purchases')->insert([['id'=>1,'project_id'=>1,'is_active'=>1],['id'=>2,'project_id'=>2,'is_active'=>1],['id'=>3,'project_id'=>1,'is_active'=>0]]);
        foreach([[1,1,1],[2,1,2],[3,2,1],[4,3,3]] as [$id,$purchase,$plot]){
            DB::table('finance_plot_purchase_items')->insert(['id'=>$id,'purchase_id'=>$purchase,'legacy_plot_id'=>$plot,'unit_rate'=>1000000,'unit'=>'Marla','amount'=>5000000]);
        }
        $rates=app(PlotPurchaseDirectoryRates::class)->forProject(1);
        self::assertSame([1],$rates->keys()->all());
        self::assertEquals(1000000,$rates[1]->unit_rate);
        self::assertEquals(5000000,$rates[1]->amount);
        $this->assertDatabaseHas('plots',['id'=>1,'amount'=>0]);
        // Duplicate active source identities must never be guessed.
        DB::table('finance_plot_purchase_items')->insert(['purchase_id'=>1,'legacy_plot_id'=>1,'unit_rate'=>2000000,'unit'=>'Marla','amount'=>10000000]);
        self::assertTrue(app(PlotPurchaseDirectoryRates::class)->forProject(1)->isEmpty());
    }

    public function test_invalid_party_report_date_range_returns_validation_not_server_error():void
    {
        $this->actor(1);
        $request=Request::create('/','POST',['fdate'=>'31-02-2026','tdate'=>'01-02-2026','accounts_id'=>1]);
        try{(new AccountingController())->details_party_ledger($request);self::fail('Invalid dates accepted.');}
        catch(ValidationException $e){self::assertArrayHasKey('fdate',$e->errors());}
    }
}
