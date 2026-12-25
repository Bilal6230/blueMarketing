<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
use Tests\TestCase;

final class Project2ExistingSchemaMigrationTest extends TestCase
{
    public function test_all_project_two_migrations_preserve_exact_table_inventory_and_evidence(): void
    {
        // Disposable fixture represents the pre-release schema, not new app tables.
        Schema::create('projects',fn(Blueprint $t)=>$t->id());
        Schema::create('dealers',fn(Blueprint $t)=>$t->id());
        Schema::create('labours',fn(Blueprint $t)=>$t->id());
        Schema::create('sites',function(Blueprint $t){$t->id();$t->unsignedBigInteger('project_id');});
        Schema::create('labour_attendances',function(Blueprint $t){$t->id();$t->unsignedBigInteger('project_id');$t->unsignedBigInteger('labour_id');$t->unsignedBigInteger('site_id')->nullable();});
        Schema::create('labour_ledgers',function(Blueprint $t){$t->id();$t->unsignedBigInteger('project_id');$t->unsignedBigInteger('labour_id');});
        Schema::create('journal_vouchers',fn(Blueprint $t)=>$t->id());
        Schema::create('charge_types',fn(Blueprint $t)=>$t->id());
        Schema::create('customer_ledger',function(Blueprint $t){$t->id();$t->unsignedBigInteger('project_id');$t->string('transaction_type');});
        Schema::create('project_head_subheads',function(Blueprint $t){$t->id();$t->unsignedBigInteger('project_id');});
        Schema::create('ledgers',function(Blueprint $t){$t->id();$t->unsignedBigInteger('customer_ledger_id');$t->unsignedBigInteger('project_head_subheads_id');$t->string('type');$t->text('detail');});
        Schema::create('ledger_voucher_counters',function(Blueprint $t){$t->unsignedBigInteger('project_id');$t->string('voucher_type');$t->unsignedBigInteger('last_number');$t->timestamps();$t->primary(['project_id','voucher_type']);});
        DB::table('projects')->insert([['id'=>8],['id'=>9]]);
        DB::table('dealers')->insert(['id'=>37]);
        DB::table('journal_vouchers')->insert(['id'=>24]);
        DB::table('labours')->insert(['id'=>5]);
        DB::table('sites')->insert(['id'=>12,'project_id'=>8]);
        DB::table('labour_attendances')->insert(['id'=>1,'project_id'=>8,'labour_id'=>5,'site_id'=>12]);
        DB::table('charge_types')->insert([['id'=>4],['id'=>5]]);
        DB::table('customer_ledger')->insert(['id'=>3,'project_id'=>9,'transaction_type'=>'EC']);
        DB::table('project_head_subheads')->insert(['id'=>2,'project_id'=>9]);
        DB::table('ledgers')->insert(['id'=>8,'customer_ledger_id'=>3,'project_head_subheads_id'=>2,'type'=>'EC','detail'=>'EC | ChargeType:4 | Booking:11 | Charge']);
        DB::table('ledger_voucher_counters')->insert(['project_id'=>8,'voucher_type'=>'PPR','last_number'=>55]);
        $tables=Schema::getTableListing();sort($tables);
        // Pin the four Project 2 migrations, excluding unrelated mobile migrations
        // that were released later on the same calendar date.
        $files=array_map(fn($file)=>database_path('migrations/'.$file), [
            '2026_12_24_110000_add_dealer_document_code.php',
            '2026_12_24_110000_add_labour_project_assignments_column.php',
            '2026_12_24_110000_add_transfer_settlement_to_journal_vouchers.php',
            '2026_12_24_120000_scope_existing_charge_types_to_projects.php',
        ]);
        self::assertCount(4,$files);
        foreach($files as $file) (require $file)->up();
        $after=Schema::getTableListing();sort($after);
        self::assertSame($tables,$after,'Project 2 release must not create or drop a database table.');
        self::assertNull(DB::table('journal_vouchers')->where('id',24)->value('transfer_settlement'));
        self::assertNull(DB::table('dealers')->where('id',37)->value('dealer_code'));
        self::assertSame(['8'=>['site_id'=>12]],json_decode(DB::table('labours')->where('id',5)->value('project_assignments'),true));
        self::assertSame([9],json_decode(DB::table('charge_types')->where('id',4)->value('project_ids'),true));
        self::assertNull(DB::table('charge_types')->where('id',5)->value('project_ids'));
        self::assertEquals(55,DB::table('ledger_voucher_counters')->where('project_id',8)->where('voucher_type','PPR')->value('last_number'));
        self::assertSame(1,DB::table('labour_attendances')->count());
        self::assertSame(1,DB::table('ledgers')->count());
    }
}
