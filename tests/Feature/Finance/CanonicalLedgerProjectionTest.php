<?php

namespace Tests\Feature\Finance;

use App\Services\Dashboard\ModuleMetrics;
use App\Services\Finance\CanonicalLedgerProjection;
use App\Services\Finance\CanonicalAccountBalances;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

final class CanonicalLedgerProjectionTest extends TestCase
{
    public function test_native_cash_bank_and_charge_direction_with_typed_and_dealer_exceptions(): void
    {
        Schema::dropAllTables();
        Schema::create('ledgers', function (Blueprint $t): void {
            $t->id(); $t->integer('project_head_subheads_id'); $t->string('type');
            $t->integer('customer_ledger_id')->nullable(); $t->decimal('amount_in', 15, 2); $t->decimal('amount_out', 15, 2);
            $t->date('date'); $t->integer('is_active')->default(1);
        });
        Schema::create('project_head_subheads', function (Blueprint $t): void { $t->id(); $t->integer('project_id'); });
        Schema::create('finance_posting_lines', function (Blueprint $t): void { $t->id(); $t->integer('legacy_ledger_id')->unique(); });
        Schema::create('dealers', function (Blueprint $t): void { $t->id(); $t->integer('project_id'); $t->integer('project_head_subhead_id'); });
        DB::table('project_head_subheads')->insert([['id'=>10,'project_id'=>1],['id'=>20,'project_id'=>1],['id'=>30,'project_id'=>1],['id'=>40,'project_id'=>2]]);
        DB::table('dealers')->insert(['project_id'=>1,'project_head_subhead_id'=>30]);
        $row = fn($id,$account,$type,$source,$in,$out) => ['id'=>$id,'project_head_subheads_id'=>$account,'type'=>$type,'customer_ledger_id'=>$source,'amount_in'=>$in,'amount_out'=>$out,'date'=>'2026-12-22'];
        DB::table('ledgers')->insert([
            $row(1,10,'CCR',1,0,5000), $row(2,20,'CCR',1,5000,0),
            $row(3,10,'CDR',2,3000,0), $row(4,20,'CDR',2,0,3000),
            $row(5,10,'BOR',3,0,120), $row(6,10,'BOP',4,50,0),
            $row(7,10,'BOP',5,0,25), $row(8,30,'BOP',5,25,0),
            $row(9,20,'EC',6,0,100), $row(10,20,'EC',7,20,0),
            $row(11,10,'JV',null,30,0), $row(12,40,'BOP',8,100,0),
            $row(13,10,'CR',9,0,40), $row(14,20,'CR',9,40,0),
            $row(15,10,'DR',10,0,15), $row(16,30,'DR',10,15,0),
            $row(17,10,'CR',11,10,0),
        ]);
        DB::table('finance_posting_lines')->insert(['legacy_ledger_id'=>10]);
        [$debit, $credit] = array_values(CanonicalLedgerProjection::expressions());
        $rows = DB::table('ledgers')->select('ledgers.*')->selectRaw("$debit AS debit, $credit AS credit")->orderBy('id')->get()->map(fn($r)=>(array)$r)->keyBy('id');
        foreach ([1=>500000,2=>-500000,3=>-300000,4=>300000,5=>12000,6=>-5000,7=>-2500,8=>2500,9=>10000,10=>2000,11=>3000,12=>-10000,13=>4000,14=>-4000,15=>-1500,16=>1500,17=>1000] as $id=>$expected) {
            self::assertSame($expected, CanonicalLedgerProjection::net($rows[$id]), "ledger {$id}");
        }
        $metrics = (new ModuleMetrics())->financeFromRows($rows->where('project_head_subheads_id',10)->all(), [10], [], [], '2026-12-22');
        self::assertEquals(2110, $metrics['cash_balance']);
        self::assertEquals(5200, $metrics['cash_receipts']);
        self::assertEquals(3090, $metrics['cash_payments']);
        DB::table('ledgers')->insert($row(18,10,'CDR',15,50000,0)+['is_active'=>0]);
        DB::table('ledgers')->insert(array_replace($row(19,10,'CCR',16,0,999),['date'=>'2026-12-23']));
        $accountBalances=new CanonicalAccountBalances();
        self::assertSame(211000,$accountBalances->available(1,10,'2026-12-22'));
        self::assertSame(0,$accountBalances->available(2,10,'2026-12-22'));
        self::assertSame('2110.00 Dr',CanonicalAccountBalances::display(211000));
        self::assertSame('50.00 Cr',CanonicalAccountBalances::display(-5000));
    }
    public function test_original_ppr_is_credit_first_but_typed_receipt_is_debit_first(): void
    {
        Schema::dropAllTables();
        Schema::create('ledgers', function (Blueprint $t): void {
            $t->id(); $t->integer('project_head_subheads_id'); $t->string('type');
            $t->integer('customer_ledger_id')->nullable(); $t->decimal('amount_in',15,2); $t->decimal('amount_out',15,2);
            $t->date('date'); $t->integer('is_active')->default(1);
        });
        Schema::create('finance_posting_lines',function (Blueprint $t): void { $t->id(); $t->integer('legacy_ledger_id')->unique(); });
        Schema::create('project_head_subheads',function (Blueprint $t): void { $t->id();$t->integer('project_id'); });
        DB::table('project_head_subheads')->insert([['id'=>10,'project_id'=>1],['id'=>20,'project_id'=>1]]);
        $row=fn($id,$account,$source,$in,$out)=>['id'=>$id,'project_head_subheads_id'=>$account,'type'=>'PPR','customer_ledger_id'=>$source,'amount_in'=>$in,'amount_out'=>$out,'date'=>'2026-12-22'];
        DB::table('ledgers')->insert([
            $row(1,10,1,0,100),$row(2,20,1,100,0), // native PPR: funding Dr, party Cr
            $row(3,10,2,50,0),$row(4,20,2,0,50), // exact typed mirror
        ]);
        DB::table('finance_posting_lines')->insert([['legacy_ledger_id'=>3],['legacy_ledger_id'=>4]]);
        $projection=CanonicalLedgerProjection::expressions();
        $rows=DB::table('ledgers')->selectRaw("id, {$projection['debit']} AS debit, {$projection['credit']} AS credit")->orderBy('id')->get();
        self::assertSame([10000,-10000,5000,-5000],$rows->map(fn($r)=>CanonicalLedgerProjection::net((array)$r))->all());
        self::assertSame(15000,(new CanonicalAccountBalances())->available(1,10,'2026-12-22'));
        self::assertSame(-15000,(new CanonicalAccountBalances())->available(1,20,'2026-12-22'));
    }

    public function test_physical_canonical_schema_never_swaps_native_or_typed_directions(): void
    {
        Schema::dropAllTables();
        Schema::create('ledgers',function(Blueprint $t):void{$t->id();$t->integer('project_head_subheads_id');$t->string('type');$t->decimal('debit',15,2);$t->decimal('credit',15,2);$t->date('date');$t->boolean('is_active');});
        Schema::create('project_head_subheads',function(Blueprint $t):void{$t->id();$t->integer('project_id');});
        DB::table('project_head_subheads')->insert([['id'=>1,'project_id'=>1],['id'=>2,'project_id'=>1]]);
        DB::table('ledgers')->insert([
            ['project_head_subheads_id'=>1,'type'=>'CCR','debit'=>200,'credit'=>0,'date'=>'2026-12-22','is_active'=>1],
            ['project_head_subheads_id'=>2,'type'=>'CCR','debit'=>0,'credit'=>200,'date'=>'2026-12-22','is_active'=>1],
            ['project_head_subheads_id'=>1,'type'=>'PPR','debit'=>100,'credit'=>0,'date'=>'2026-12-22','is_active'=>1],
            ['project_head_subheads_id'=>2,'type'=>'PPR','debit'=>0,'credit'=>100,'date'=>'2026-12-22','is_active'=>1],
            ['project_head_subheads_id'=>1,'type'=>'CDR','debit'=>0,'credit'=>50,'date'=>'2026-12-22','is_active'=>1],
            ['project_head_subheads_id'=>2,'type'=>'CDR','debit'=>50,'credit'=>0,'date'=>'2026-12-22','is_active'=>1],
        ]);
        self::assertSame(25000,(new CanonicalAccountBalances())->available(1,1,'2026-12-22'));
        self::assertSame(-25000,(new CanonicalAccountBalances())->available(1,2,'2026-12-22'));
        self::assertSame(0,(new CanonicalAccountBalances())->available(2,1,'2026-12-22'));
    }

}
