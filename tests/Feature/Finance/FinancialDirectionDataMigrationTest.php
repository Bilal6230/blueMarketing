<?php

namespace Tests\Feature\Finance;

use App\Services\Finance\FinancialDirectionDataMigration;
use App\Services\Finance\FinancialDirectionSchemaPreflight;
use App\Services\Finance\CanonicalLedgerProjection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class FinancialDirectionDataMigrationTest extends TestCase
{
    private function fixture(): void
    {
        Schema::create('ledgers',function(Blueprint $t):void{
            $t->id();$t->string('type');$t->unsignedBigInteger('customer_ledger_id')->nullable();
            $t->unsignedBigInteger('project_head_subheads_id')->default(1);
            $t->boolean('is_active')->default(true);$t->decimal('amount_in',12,2);$t->decimal('amount_out',12,2);
            $t->timestamps();
        });
        foreach(['customer_ledger','draft_ledgers'] as $table){
            Schema::create($table,function(Blueprint $t):void{
                $t->id();$t->string('transaction_type')->nullable();$t->string('reference')->nullable();
                $t->string('description')->nullable();$t->decimal('amount_in',12,2)->nullable();$t->decimal('amount_out',12,2)->nullable();
            });
        }
        Schema::create('finance_posting_lines',function(Blueprint $t):void{
            $t->id();$t->unsignedBigInteger('legacy_ledger_id');$t->decimal('debit',12,2);$t->decimal('credit',12,2);
        });
        foreach([
            [1,'CCR',1,100,0],[2,'CCR',1,0,100],
            [3,'JV',null,70,0],[4,'JV',null,0,70],
            [5,'PPR',null,30,0],[6,'PPR',null,40,0],
            [7,'CR',2,10,0],[8,'CR',2,0,10],
            [9,'CDR',null,0,21.37],
        ] as [$id,$type,$source,$first,$second]){
            DB::table('ledgers')->insert(['id'=>$id,'type'=>$type,'customer_ledger_id'=>$source,'amount_in'=>$first,'amount_out'=>$second,
                'created_at'=>'2026-12-01 10:00:00','updated_at'=>'2026-12-02 10:00:00']);
        }
        DB::table('finance_posting_lines')->insert(['legacy_ledger_id'=>6,'debit'=>40,'credit'=>0]);
        foreach([
            [1,'CR',null,null,100,0],[2,'DR',null,null,0,30],[3,'Bo',null,'Booking for plot A',200,0],
            [4,'Bo',null,'Plot Transfer Principal Credit (A)',40,0],[5,'PPR',null,null,0,25],
            [6,'EC',null,null,22,0],[7,'ECP',null,null,12,0],
            [8,'JV','STOCK-ENTRY:1',null,0,60],[9,'CR','DA-CANCEL-1','Plot Cancellation Credit (non-cash) A',0,15],
        ] as [$id,$type,$reference,$description,$first,$second]){
            DB::table('customer_ledger')->insert(['id'=>$id,'transaction_type'=>$type,'reference'=>$reference,'description'=>$description,
                'amount_in'=>$first,'amount_out'=>$second]);
        }
        DB::table('draft_ledgers')->insert(['id'=>1,'transaction_type'=>'CR','amount_in'=>5.25,'amount_out'=>null]);
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_12_22_230000_rename_financial_direction_columns.php');
    }

    public function test_populated_migration_preserves_ids_exact_directions_links_and_dates(): void
    {
        $this->fixture();
        $conversion=app(FinancialDirectionDataMigration::class);
        $projection=CanonicalLedgerProjection::expressions();
        $totals=DB::table('ledgers')->selectRaw("SUM({$projection['debit']}) AS debit, SUM({$projection['credit']}) AS credit")->first();
        $before=$conversion->inspect();
        self::assertTrue($before['migration_ready']);
        self::assertSame(9,$before['rows']['ledgers']['rows']);
        self::assertFalse(Schema::hasTable(FinancialDirectionDataMigration::PLAN));
        $this->migration()->up();
        self::assertTrue($conversion->inspect()['canonical']);
        self::assertFalse(Schema::hasTable(FinancialDirectionDataMigration::PLAN));
        foreach(FinancialDirectionSchemaPreflight::TABLES as $table){
            self::assertTrue(Schema::hasColumns($table,['debit','credit']));
            self::assertFalse(Schema::hasColumn($table,'amount_in'));
            self::assertFalse(Schema::hasColumn($table,'amount_out'));
        }
        foreach([1=>[0,100],2=>[100,0],3=>[70,0],4=>[0,70],5=>[0,30],6=>[40,0],7=>[0,10],8=>[10,0],9=>[21.37,0]] as $id=>[$debit,$credit]){
            $this->assertDatabaseHas('ledgers',['id'=>$id,'debit'=>$debit,'credit'=>$credit,'updated_at'=>'2026-12-02 10:00:00','created_at'=>'2026-12-01 10:00:00']);
        }
        foreach([1=>[0,100],2=>[30,0],3=>[200,0],4=>[0,40],5=>[0,25],6=>[22,0],7=>[0,12],8=>[0,60],9=>[0,15]] as $id=>[$debit,$credit]){
            $this->assertDatabaseHas('customer_ledger',['id'=>$id,'debit'=>$debit,'credit'=>$credit]);
        }
        $this->assertDatabaseHas('draft_ledgers',['id'=>1,'debit'=>null,'credit'=>5.25]);
        $this->assertDatabaseHas('finance_posting_lines',['legacy_ledger_id'=>6,'debit'=>40,'credit'=>0]);
        $this->assertDatabaseHas('ledgers',['id'=>7,'customer_ledger_id'=>2]);
        self::assertEquals($totals->debit,DB::table('ledgers')->sum('debit'));
        self::assertEquals($totals->credit,DB::table('ledgers')->sum('credit'));
        self::assertSame(9,DB::table('ledgers')->count());
        self::assertSame(9,DB::table('customer_ledger')->count());
        self::assertSame(1,DB::table('draft_ledgers')->count());
    }

    public function test_interrupted_rename_and_replay_resume_from_original_sealed_plan(): void
    {
        $this->fixture();
        $conversion=app(FinancialDirectionDataMigration::class);
        self::assertTrue($conversion->prepare());
        Schema::table('ledgers',fn(Blueprint $t)=>$t->renameColumn('amount_in','credit'));
        self::assertTrue($conversion->inspect()['resuming']);
        $this->migration()->up();
        self::assertTrue($conversion->inspect()['canonical']);
        $this->assertDatabaseHas('ledgers',['id'=>3,'debit'=>70,'credit'=>0]);
        $this->assertDatabaseHas('customer_ledger',['id'=>5,'debit'=>0,'credit'=>25]);
        $this->migration()->up();
        $this->assertDatabaseHas('ledgers',['id'=>3,'debit'=>70,'credit'=>0]);
    }

    public function test_unclassified_nonzero_source_stops_before_business_ddl(): void
    {
        $this->fixture();
        DB::table('customer_ledger')->insert(['id'=>10,'transaction_type'=>'UNKNOWN','amount_in'=>5,'amount_out'=>0]);
        try{
            $this->migration()->up();
            self::fail('Unclassified source was silently converted.');
        }catch(\RuntimeException $e){self::assertStringContainsString('Unclassified customer ledger source 10',$e->getMessage());}
        self::assertFalse(Schema::hasTable(FinancialDirectionDataMigration::PLAN));
        self::assertTrue(Schema::hasColumn('ledgers','amount_in'));
        $this->assertDatabaseHas('customer_ledger',['id'=>10,'amount_in'=>5,'amount_out'=>0]);
    }

    public function test_typed_mirror_mismatch_and_checkpoint_drift_refused(): void
    {
        $this->fixture();
        DB::table('finance_posting_lines')->update(['debit'=>39]);
        try{
            $this->migration()->up();self::fail('Mismatched typed custody was converted.');
        }catch(\RuntimeException $e){self::assertStringContainsString('Typed ledger direction mismatch',$e->getMessage());}
        self::assertTrue(Schema::hasColumn('ledgers','amount_in'));
        DB::table('finance_posting_lines')->update(['debit'=>40]);
        app(FinancialDirectionDataMigration::class)->prepare();
        DB::table('ledgers')->where('id',3)->update(['amount_in'=>71]);
        try{
            $this->migration()->up();self::fail('Drifted checkpoint was silently replayed.');
        }catch(\RuntimeException $e){self::assertStringContainsString('Financial checkpoint amount changed',$e->getMessage());}
        self::assertTrue(Schema::hasColumn('ledgers','amount_in'));
        $this->assertDatabaseHas('ledgers',['id'=>3,'amount_in'=>71]);
    }

    public function test_pending_bank_correction_is_reported_before_rename(): void
    {
        $this->fixture();
        Schema::create('finance_bank_correction_requests',function(Blueprint $t){$t->id();$t->string('status');});
        DB::table('finance_bank_correction_requests')->insert(['status'=>'pending']);
        $this->artisan('finance:direction-preflight',['--json'=>true])->assertExitCode(1);
        try{$this->migration()->up();self::fail('Pending layout-specific approval converted.');}
        catch(\RuntimeException $e){self::assertStringContainsString('Resolve pending bank correction requests',$e->getMessage());}
        self::assertTrue(Schema::hasColumn('ledgers','amount_in'));
    }
}
