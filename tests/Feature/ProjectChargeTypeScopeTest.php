<?php

namespace Tests\Feature;

use App\Models\ChargeType;
use App\Models\Lead;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class ProjectChargeTypeScopeTest extends TestCase
{
    public function test_existing_charge_type_membership_follows_explicit_project_ledger_and_typed_evidence(): void
    {
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        Schema::create('projects',fn(Blueprint $t)=>$t->id());
        Schema::create('charge_types',function(Blueprint $t){$t->id();$t->string('name');});
        Schema::create('customer_ledger',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('transaction_type');});
        Schema::create('project_head_subheads',function(Blueprint $t){$t->id();$t->integer('project_id');});
        Schema::create('ledgers',function(Blueprint $t){
            $t->id();$t->integer('customer_ledger_id');$t->integer('project_head_subheads_id');
            $t->string('type');$t->string('detail');$t->integer('charge_type_id')->nullable();
        });
        Schema::create('finance_extra_charge_sources',function(Blueprint $t){$t->id();$t->integer('customer_ledger_id');$t->integer('charge_type_id');});
        DB::table('projects')->insert([['id'=>1],['id'=>2],['id'=>11]]);
        DB::table('charge_types')->insert([['id'=>10,'name'=>'Project One Charge'],['id'=>11,'name'=>'Project Two Charge'],['id'=>12,'name'=>'Unattributed type'],['id'=>13,'name'=>'Shared historical type'],['id'=>14,'name'=>'Project 11 only']]);
        DB::table('customer_ledger')->insert([['id'=>20,'project_id'=>1,'transaction_type'=>'EC'],['id'=>21,'project_id'=>2,'transaction_type'=>'EC'],['id'=>22,'project_id'=>11,'transaction_type'=>'EC']]);
        DB::table('project_head_subheads')->insert([['id'=>30,'project_id'=>1],['id'=>31,'project_id'=>2]]);
        DB::table('ledgers')->insert([
            ['id'=>1,'customer_ledger_id'=>20,'project_head_subheads_id'=>30,'type'=>'EC','detail'=>'EC | ChargeType:10 | Booking:41 | Charge','charge_type_id'=>null],
            // Foreign project account evidence must not seed membership.
            ['id'=>2,'customer_ledger_id'=>20,'project_head_subheads_id'=>31,'type'=>'EC','detail'=>'EC | ChargeType:12 | Booking:41 | Charge','charge_type_id'=>null],
        ]);
        DB::table('finance_extra_charge_sources')->insert([
            ['customer_ledger_id'=>21,'charge_type_id'=>11],
            ['customer_ledger_id'=>20,'charge_type_id'=>13],
            ['customer_ledger_id'=>21,'charge_type_id'=>13],
            ['customer_ledger_id'=>22,'charge_type_id'=>14],
        ]);
        $beforeTables=Schema::getTableListing();
        $migration=require database_path('migrations/2026_12_24_120000_scope_existing_charge_types_to_projects.php');
        $migration->up();
        $this->assertSame($beforeTables,Schema::getTableListing());
        $this->assertSame([10,13],ChargeType::forProject(1)->orderBy('id')->pluck('id')->all());
        $this->assertSame([11,13],ChargeType::forProject(2)->orderBy('id')->pluck('id')->all());
        $this->assertSame([14],ChargeType::forProject(11)->pluck('id')->all());
        $this->assertNull(ChargeType::findOrFail(12)->project_ids);
        $this->assertSame([1,2],ChargeType::findOrFail(13)->project_ids);
        $this->assertArrayNotHasKey('project_ids',ChargeType::findOrFail(13)->toArray());
        $this->assertSame(5,DB::table('charge_types')->count());
        $this->assertSame(2,DB::table('ledgers')->count());
    }

    public function test_booking_buyer_selector_excludes_dealer_and_sub_dealer_without_removing_customer_history(): void
    {
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        Schema::create('leads',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('type')->nullable();});
        DB::table('leads')->insert([
            ['id'=>1,'project_id'=>1,'type'=>1],
            ['id'=>2,'project_id'=>1,'type'=>2],
            ['id'=>3,'project_id'=>1,'type'=>3],
            ['id'=>4,'project_id'=>1,'type'=>null],
            ['id'=>5,'project_id'=>2,'type'=>3],
        ]);
        $this->assertSame([3,4],Lead::query()->where('project_id',1)->bookingBuyers()->orderBy('id')->pluck('id')->all());
        $this->assertSame(5,Lead::count());
    }
}
