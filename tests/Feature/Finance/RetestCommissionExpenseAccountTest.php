<?php

namespace Tests\Feature\Finance;

use App\Services\Finance\CommissionExpenseAccount;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RetestCommissionExpenseAccountTest extends TestCase
{
    public function test_retest_data_only_migration_is_idempotent_scoped_and_does_not_reclassify(): void
    {
        $this->assertSame(':memory:',DB::connection()->getDatabaseName());
        Schema::dropAllTables();
        Schema::create('users',fn(Blueprint $t)=>$t->id());
        Schema::create('projects',function(Blueprint $t){$t->id();$t->boolean('is_active');});
        Schema::create('head_accountings',function(Blueprint $t){$t->id();$t->string('name');$t->boolean('is_active');$t->softDeletes();});
        Schema::create('account_types',function(Blueprint $t){$t->id();$t->string('name');$t->boolean('status');});
        Schema::create('project_head_account_types',function(Blueprint $t){$t->id();$t->unsignedBigInteger('project_id');$t->unsignedBigInteger('head_accounting_id');$t->unsignedBigInteger('account_type_id');});
        Schema::create('subhead_accountings',function(Blueprint $t){$t->id();$t->string('name');$t->boolean('is_active');$t->softDeletes();});
        Schema::create('project_head_subheads',function(Blueprint $t){$t->id();$t->unsignedBigInteger('project_id');$t->unsignedBigInteger('head_accounting_id');$t->unsignedBigInteger('subhead_accounting_id');$t->unsignedBigInteger('plot_id')->nullable();$t->unsignedBigInteger('customer_id')->nullable();$t->softDeletes();});
        Schema::create('ledgers',function(Blueprint $t){$t->id();$t->unsignedBigInteger('project_head_subheads_id');$t->decimal('debit',18,2);$t->decimal('credit',18,2);});
        DB::table('users')->insert(['id'=>1]);
        DB::table('projects')->insert(array_map(fn($id)=>['id'=>$id,'is_active'=>1],range(1,4)));
        DB::table('account_types')->insert([['id'=>1,'name'=>'PURCHASES & DIRECT PROJECT COSTS','status'=>1],['id'=>2,'name'=>'ASSETS & RECEIVABLE','status'=>1]]);
        DB::table('head_accountings')->insert([['id'=>1,'name'=>'Direct Sales & Dealer Commission','is_active'=>1],['id'=>2,'name'=>'Direct Sales & Dealer Commission','is_active'=>1]]);
        DB::table('project_head_account_types')->insert([
            ['project_id'=>1,'head_accounting_id'=>1,'account_type_id'=>1],
            ['project_id'=>2,'head_accounting_id'=>1,'account_type_id'=>2],
            ['project_id'=>3,'head_accounting_id'=>1,'account_type_id'=>1],
            ['project_id'=>3,'head_accounting_id'=>2,'account_type_id'=>1],
        ]);
        DB::table('subhead_accountings')->insert(['id'=>1,'name'=>'Office General','is_active'=>1]);
        DB::table('project_head_subheads')->insert(['id'=>1,'project_id'=>1,'head_accounting_id'=>1,'subhead_accounting_id'=>1]);
        DB::table('ledgers')->insert(['id'=>1,'project_head_subheads_id'=>1,'debit'=>80000,'credit'=>0]);
        $beforeTables=Schema::getTableListing();$beforeLedger=DB::table('ledgers')->get()->toArray();
        $migration=require database_path('migrations/2026_12_27_060000_provision_commission_expense_accounts.php');
        $migration->up();$migration->up();
        self::assertSame($beforeTables,Schema::getTableListing());
        self::assertEquals($beforeLedger,DB::table('ledgers')->get()->toArray());
        $service=app(CommissionExpenseAccount::class);
        $account=$service->lookup(1);self::assertNotNull($account);
        $this->assertDatabaseCount('project_head_subheads',2);
        $this->assertDatabaseHas('subhead_accountings',['name'=>'Dealers Commissions']);
        self::assertNull($service->lookup(2));self::assertNull($service->lookup(3));self::assertNull($service->lookup(4));
        DB::table('project_head_subheads')->where('id',$account)->update(['deleted_at'=>now()]);
        self::assertNull($service->provision(1));
        $migration->down();
        $this->assertDatabaseCount('project_head_subheads',2);
    }
}
