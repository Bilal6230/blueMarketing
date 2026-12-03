<?php

namespace Tests\Feature\Finance;

use App\Services\Finance\CommissionDraftWorkflow;
use App\Services\Finance\CommissionLedgerSynchronizer;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Every test runs against an isolated SQLite database, never local MySQL. */
final class CommissionLedgerSynchronizerTest extends TestCase
{
    private string $previousConnection;

    protected function setUp(): void
    {
        parent::setUp();
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('PDO SQLite required.');
        }
        $this->previousConnection=(string)config('database.default');
        config(['database.connections.cv_ledgers_test'=>[
            'driver'=>'sqlite','database'=>':memory:','prefix'=>'',
            'foreign_key_constraints'=>true,
        ],'database.default'=>'cv_ledgers_test']);
        DB::purge('cv_ledgers_test');

        Schema::create('projects',function(Blueprint $t) {
            $t->id();$t->boolean('is_active')->default(1);
        });
        Schema::create('head_accountings',function(Blueprint $t) {
            $t->id();$t->boolean('is_active')->default(1);
        });
        Schema::create('subhead_accountings',function(Blueprint $t) {
            $t->id();$t->boolean('is_active')->default(1);
        });
        Schema::create('project_head_subheads',function(Blueprint $t) {
            $t->id();$t->unsignedBigInteger('project_id');
            $t->unsignedBigInteger('head_accounting_id');
            $t->unsignedBigInteger('subhead_accounting_id');
        });
        Schema::create('commision_vouchers',function(Blueprint $t) {
            $t->id();$t->unsignedBigInteger('project_id');
            $t->string('voucher_number');$t->date('date');
            $t->string('status');$t->string('reference')->nullable();
            $t->string('description')->nullable();
            $t->decimal('total_debit',16,2);$t->decimal('total_credit',16,2);
            $t->unsignedBigInteger('created_by')->nullable();
            $t->timestamps();$t->softDeletes();
        });
        Schema::create('commision_voucher_details',function(Blueprint $t) {
            $t->id();$t->unsignedBigInteger('commision_voucher_id');
            $t->unsignedBigInteger('account_id');
            $t->decimal('debit',16,2);$t->decimal('credit',16,2);
            $t->string('description')->nullable();
            $t->timestamps();$t->softDeletes();
        });
        Schema::create('ledgers',function(Blueprint $t) {
            $t->id();$t->string('type');$t->unsignedBigInteger('type_id');
            $t->unsignedBigInteger('commision_voucher_detail_id')->nullable();
            $t->foreign('commision_voucher_detail_id')
                ->references('id')->on('commision_voucher_details')->restrictOnDelete();
            $t->unsignedBigInteger('project_head_subheads_id');
            $t->string('voucher_number')->nullable();$t->string('reference')->nullable();
            $t->decimal('amount_in',16,2);$t->decimal('amount_out',16,2);
            $t->string('detail')->nullable();$t->date('date');
            $t->string('status');$t->boolean('is_active');$t->unsignedBigInteger('create_by')->nullable();
            $t->timestamps();
        });
        Schema::create('ledger_source_attributions',function(Blueprint $t) {
            $t->id();$t->unsignedBigInteger('ledger_id')->unique();
            $t->unsignedBigInteger('project_id');$t->string('source_kind');
            $t->unsignedBigInteger('source_id');$t->string('evidence_kind');
            $t->string('evidence_reference')->nullable();
            $t->unsignedBigInteger('attributed_by')->nullable();$t->timestamps();
        });
        Schema::create('finance_posting_batches',function(Blueprint $t) {
            $t->id();$t->unsignedBigInteger('project_id');
            $t->string('voucher_series')->nullable();
            $t->unsignedBigInteger('voucher_number')->nullable();
            $t->string('request_key')->nullable();
            $t->string('payload_sha256')->nullable();
            $t->date('effective_date')->nullable();
            $t->unsignedBigInteger('posted_by')->nullable();
            $t->timestamp('posted_at')->nullable();
            $t->unsignedBigInteger('reversal_of_batch_id')->nullable();
            $t->timestamps();
        });
        Schema::create('finance_posting_lines',function(Blueprint $t) {
            $t->id();$t->unsignedBigInteger('posting_batch_id');
            $t->unsignedBigInteger('project_head_subhead_id');
            $t->unsignedBigInteger('legacy_ledger_id')->nullable();
            $t->decimal('debit',16,2);$t->decimal('credit',16,2);
            $t->string('description')->nullable();
            $t->boolean('is_active')->default(1);
            $t->timestamps();
        });
        Schema::create('finance_posting_source_claims',function(Blueprint $t) {
            $t->unsignedBigInteger('posting_batch_id');
            $t->string('source_kind');
        });
        Schema::create('finance_posting_commission_sources',function(Blueprint $t) {
            $t->unsignedBigInteger('posting_batch_id');
            $t->unsignedBigInteger('commision_voucher_id');
        });
        Schema::create('finance_commission_line_sources',function(Blueprint $t) {
            $t->unsignedBigInteger('posting_line_id');
            $t->unsignedBigInteger('commision_voucher_detail_id');
        });
        DB::table('projects')->insert([['id'=>1],['id'=>2]]);
        DB::table('head_accountings')->insert(['id'=>1,'is_active'=>1]);
        DB::table('subhead_accountings')->insert(['id'=>1,'is_active'=>1]);
        DB::table('project_head_subheads')->insert([
            ['id'=>101,'project_id'=>1,'head_accounting_id'=>1,'subhead_accounting_id'=>1],
            ['id'=>102,'project_id'=>1,'head_accounting_id'=>1,'subhead_accounting_id'=>1],
            ['id'=>201,'project_id'=>2,'head_accounting_id'=>1,'subhead_accounting_id'=>1],
        ]);
    }

    protected function tearDown(): void
    {
        if (isset($this->previousConnection)) {
            config(['database.default'=>$this->previousConnection]);
            DB::purge('cv_ledgers_test');
        }
        parent::tearDown();
    }

    private function lines(string $amount='1000.00'): array
    {
        return [
            ['account_id'=>101,'debit'=>$amount,'credit'=>'0.00','description'=>'Debit'],
            ['account_id'=>102,'debit'=>'0.00','credit'=>$amount,'description'=>'Credit'],
        ];
    }

    public function test_draft_create_and_noop_edit_keep_exact_foreign_keys_and_inactive_ledger_rows(): void
    {
        $draft=new CommissionDraftWorkflow();
        $id=$draft->createDraft(1,'CV-TEST-1','2026-11-18',$this->lines(),1,
            ['reference'=>'REF','description'=>'Draft']);
        $details=DB::table('commision_voucher_details')->where('commision_voucher_id',$id)
            ->whereNull('deleted_at')->orderBy('id')->pluck('id')->all();
        $ledger=DB::table('ledgers')->where('type','CV')->where('type_id',$id)
            ->orderBy('id')->get();
        self::assertCount(2,$details);
        self::assertSame($details,$ledger->pluck('commision_voucher_detail_id')->all());
        self::assertSame([0,0],$ledger->pluck('is_active')->map(fn($v)=>(int)$v)->all());
        $ids=$ledger->pluck('id')->all();

        // Differential Edit requires the persisted detail identities.
        // Blank/missing IDs intentionally represent NEW rows, not a no-op.
        $sameLines=$this->lines();
        foreach ($sameLines as $index=>&$line) {
            $line['detail_id']=(int)$details[$index];
        }
        unset($line);
        $draft->updateDraft(1,$id,'2026-11-18',$sameLines,
            ['reference'=>'REF','description'=>'Draft']);
        self::assertSame($ids,DB::table('ledgers')->where('type','CV')
            ->where('type_id',$id)->orderBy('id')->pluck('id')->all());
        self::assertSame($details,DB::table('commision_voucher_details')
            ->where('commision_voucher_id',$id)->whereNull('deleted_at')
            ->orderBy('id')->pluck('id')->all());
    }

    public function test_draft_edit_retains_old_inactive_evidence_then_approve_activates_once(): void
    {
        $draft=new CommissionDraftWorkflow();
        $id=$draft->createDraft(1,'CV-TEST-2','2026-11-18',$this->lines(),1);
        $oldDetails=DB::table('commision_voucher_details')->where('commision_voucher_id',$id)
            ->pluck('id')->all();
        $draft->updateDraft(1,$id,'2026-11-18',$this->lines('1500.00'));
        self::assertSame(4,DB::table('ledgers')->where('type','CV')->where('type_id',$id)->count());
        self::assertSame(0,DB::table('ledgers')->where('type','CV')
            ->where('type_id',$id)->where('is_active',1)->count());
        self::assertSame(2,DB::table('commision_voucher_details')->where('commision_voucher_id',$id)
            ->whereNull('deleted_at')->count());

        DB::table('commision_vouchers')->where('id',$id)->update(['status'=>'approved']);
        DB::table('finance_posting_batches')->insert(['id'=>22,'project_id'=>1,'posted_at'=>now()]);
        DB::table('finance_posting_commission_sources')->insert([
            'posting_batch_id'=>22,'commision_voucher_id'=>$id,
        ]);
        $sync=new CommissionLedgerSynchronizer();
        $sync->activateApproved(1,$id);
        $sync->activateApproved(1,$id);
        $active=DB::table('ledgers')->where('type','CV')->where('type_id',$id)
            ->where('is_active',1)->get();
        self::assertCount(2,$active);
        self::assertEqualsCanonicalizing(['1500.00'],array_unique(
            $active->pluck('amount_in')->filter(fn($v)=>(float)$v>0)->map(fn($v)=>
                number_format((float)$v,2,'.',''))->all()));
        self::assertSame(0,DB::table('ledgers')->whereIn('commision_voucher_detail_id',$oldDetails)
            ->where('is_active',1)->count());
        $sync->deactivate(1,$id);
        self::assertSame(0,DB::table('ledgers')->where('type','CV')
            ->where('type_id',$id)->where('is_active',1)->count());
    }

    public function test_differential_draft_edit_add_remove_and_update_keeps_existing_detail_and_ledger_ids(): void
    {
        $workflow=new CommissionDraftWorkflow();
        $id=$workflow->createDraft(1,'CV-DIFF-1','2026-11-18',$this->lines(),1);
        $details=DB::table('commision_voucher_details')->where('commision_voucher_id',$id)
            ->whereNull('deleted_at')->orderBy('id')->get();
        $debit=$details[0];$credit=$details[1];
        $originalLedgers=DB::table('ledgers')->where('type','CV')->where('type_id',$id)
            ->orderBy('commision_voucher_detail_id')->pluck('id','commision_voucher_detail_id');

        $workflow->updateDraft(1,$id,'2026-11-18',[
            ['detail_id'=>$debit->id,'account_id'=>101,'debit'=>'1200.00',
                'credit'=>'0.00','description'=>'Updated debit'],
            ['detail_id'=>$credit->id,'account_id'=>102,'debit'=>'0.00',
                'credit'=>'1000.00','description'=>'Credit'],
            ['detail_id'=>null,'account_id'=>102,'debit'=>'0.00',
                'credit'=>'200.00','description'=>'Added credit'],
        ]);
        self::assertSame(3,DB::table('ledgers')->where('type','CV')->where('type_id',$id)->count());
        self::assertSame((int)$originalLedgers[$debit->id],
            (int)DB::table('ledgers')->where('commision_voucher_detail_id',$debit->id)->value('id'));
        self::assertSame('1200.00',number_format((float)DB::table('ledgers')
            ->where('commision_voucher_detail_id',$debit->id)->value('amount_in'),2,'.',''));

        $workflow->updateDraft(1,$id,'2026-11-18',[
            ['detail_id'=>$debit->id,'account_id'=>101,'debit'=>'1200.00',
                'credit'=>'0.00','description'=>'Updated debit'],
            ['detail_id'=>null,'account_id'=>102,'debit'=>'0.00',
                'credit'=>'1200.00','description'=>'Replacement credit'],
        ]);
        self::assertSame(4,DB::table('ledgers')->where('type','CV')->where('type_id',$id)->count());
        self::assertSame(2,DB::table('commision_voucher_details')
            ->where('commision_voucher_id',$id)->whereNull('deleted_at')->count());
        self::assertNotNull(DB::table('commision_voucher_details')
            ->where('id',$credit->id)->value('deleted_at'));
        self::assertSame(0,DB::table('ledgers')->where('type','CV')
            ->where('type_id',$id)->where('is_active',1)->count());
    }

    public function test_differential_draft_edit_rejects_foreign_detail_id_without_writes(): void
    {
        $workflow=new CommissionDraftWorkflow();
        $first=$workflow->createDraft(1,'CV-DIFF-1','2026-11-18',$this->lines(),1);
        $other=$workflow->createDraft(1,'CV-DIFF-2','2026-11-18',$this->lines(),1);
        $foreignId=DB::table('commision_voucher_details')
            ->where('commision_voucher_id',$other)->value('id');
        $before=DB::table('ledgers')->count();
        try {
            $workflow->updateDraft(1,$first,'2026-11-18',[
                ['detail_id'=>$foreignId,'account_id'=>101,'debit'=>'1000.00',
                    'credit'=>'0.00','description'=>'Debit'],
                ['detail_id'=>null,'account_id'=>102,'debit'=>'0.00',
                    'credit'=>'1000.00','description'=>'Credit'],
            ]);
            self::fail('Foreign CV detail ID must not be allowed.');
        } catch (\DomainException $e) {
            self::assertStringContainsString('belongs to another voucher',$e->getMessage());
        }
        self::assertSame($before,DB::table('ledgers')->count());
    }

    public function test_approve_succeeds_despite_unrelated_jv_numeric_identity_collision(): void
    {
        $workflow=new CommissionDraftWorkflow();
        $id=$workflow->createDraft(1,'CV-JV-COLLISION','2026-11-18',$this->lines(),1);
        // A separate JV is allowed to use the same numeric header ID or
        // a matching numeric detail ID. Neither proves CV ownership.
        DB::table('ledgers')->insert([
            'type'=>'JV','type_id'=>$id,'commision_voucher_detail_id'=>null,
            'project_head_subheads_id'=>101,'voucher_number'=>'JV-1',
            'amount_in'=>'50.00','amount_out'=>'0.00','date'=>'2026-11-18',
            'status'=>'0','is_active'=>1,
        ]);
        $key='commission-jv-overlap-0001';
        $batch=$workflow->approveAndPost(1,$id,$key,1);
        self::assertGreaterThan(0,$batch);
        self::assertSame('approved',DB::table('commision_vouchers')
            ->where('id',$id)->value('status'));
        self::assertSame(2,DB::table('ledgers')->where('type','CV')
            ->where('type_id',$id)->where('is_active',1)->count());
        self::assertSame(2,DB::table('finance_posting_lines')
            ->where('posting_batch_id',$batch)->count());
        self::assertSame($batch,$workflow->approveAndPost(1,$id,$key,1));
        self::assertSame(1,DB::table('finance_posting_batches')->count());
        self::assertSame(3,DB::table('ledgers')->count());
    }

    public function test_approved_commission_same_id_correction_replaces_only_changed_legs_without_new_batch(): void
    {
        $workflow=new CommissionDraftWorkflow();
        $id=$workflow->createDraft(1,'CV-CORRECT-1','2026-11-18',$this->lines(),1);
        $key='commission-correct-once-0001';
        $batch=$workflow->approveAndPost(1,$id,$key,1);
        $details=DB::table('commision_voucher_details')->where('commision_voucher_id',$id)
            ->whereNull('deleted_at')->orderBy('id')->get();
        $first=(int)$details[0]->id;$second=(int)$details[1]->id;
        $firstLedger=DB::table('ledgers')->where('commision_voucher_detail_id',$first)->value('id');
        $beforeLineId=DB::table('finance_commission_line_sources as src')
            ->join('finance_posting_lines as line','line.id','=','src.posting_line_id')
            ->where('src.commision_voucher_detail_id',$first)->value('line.id');
        $editor=new \App\Services\Finance\CommissionApprovedVoucherEditor();
        $editor->update(1,$id,'2026-11-18',[
            ['detail_id'=>$first,'account_id'=>101,'debit'=>'1000.00',
                'credit'=>'0.00','description'=>'Debit'],
            ['detail_id'=>$second,'account_id'=>102,'debit'=>'0.00',
                'credit'=>'1200.00','description'=>'Credit'],
            ['detail_id'=>null,'account_id'=>101,'debit'=>'200.00',
                'credit'=>'0.00','description'=>'Additional debit'],
        ],[],1);
        self::assertSame(1,DB::table('finance_posting_batches')->count());
        self::assertSame(3,DB::table('finance_posting_lines')
            ->where('posting_batch_id',$batch)->where('is_active',1)->count());
        self::assertSame(3,DB::table('ledgers')->where('type','CV')
            ->where('type_id',$id)->where('is_active',1)->count());
        self::assertSame((int)$firstLedger,(int)DB::table('ledgers')
            ->where('commision_voucher_detail_id',$first)->value('id'));
        self::assertSame((int)$beforeLineId,(int)DB::table('finance_commission_line_sources as src')
            ->join('finance_posting_lines as line','line.id','=','src.posting_line_id')
            ->where('src.commision_voucher_detail_id',$first)->where('line.is_active',1)
            ->value('line.id'));
        self::assertSame(1200.0,(float)DB::table('finance_posting_lines')
            ->where('posting_batch_id',$batch)->where('is_active',1)->sum('credit'));
        self::assertSame(1200.0,(float)DB::table('finance_posting_lines')
            ->where('posting_batch_id',$batch)->where('is_active',1)->sum('debit'));
        self::assertSame(0,DB::table('finance_posting_lines')
            ->where('posting_batch_id',$batch)->whereNull('legacy_ledger_id')->count());
        self::assertSame(4,DB::table('ledger_source_attributions')
            ->where('source_kind','commission_voucher')->where('source_id',$id)->count());
        $current=DB::table('commision_voucher_details')->where('commision_voucher_id',$id)
            ->whereNull('deleted_at')->orderBy('id')->get();
        $submitted=$current->map(fn($item)=>[
            'detail_id'=>(int)$item->id,'account_id'=>(int)$item->account_id,
            'debit'=>(string)$item->debit,'credit'=>(string)$item->credit,
            'description'=>(string)$item->description,
        ])->all();
        $beforeCount=DB::table('finance_posting_lines')->count();
        $editor->update(1,$id,'2026-11-18',$submitted,[],1);
        self::assertSame($beforeCount,DB::table('finance_posting_lines')->count());
        self::assertSame($batch,$workflow->approveAndPost(1,$id,$key,1));
        self::assertSame(1,DB::table('finance_posting_batches')->count());
    }

    public function test_approved_commission_correction_rejects_foreign_detail_without_mutation(): void
    {
        $workflow=new CommissionDraftWorkflow();
        $id=$workflow->createDraft(1,'CV-CORRECT-2','2026-11-18',$this->lines(),1);
        $workflow->approveAndPost(1,$id,'commission-correct-other-0002',1);
        $other=$workflow->createDraft(1,'CV-CORRECT-3','2026-11-18',$this->lines(),1);
        $foreign=DB::table('commision_voucher_details')
            ->where('commision_voucher_id',$other)->value('id');
        $before=DB::table('finance_posting_lines')->count();
        try {
            (new \App\Services\Finance\CommissionApprovedVoucherEditor())->update(
                1,$id,'2026-11-18',[
                    ['detail_id'=>$foreign,'account_id'=>101,'debit'=>'1000.00',
                        'credit'=>'0.00','description'=>'Debit'],
                    ['detail_id'=>null,'account_id'=>102,'debit'=>'0.00',
                        'credit'=>'1000.00','description'=>'Credit'],
                ],[],1);
            self::fail('Foreign CV detail must not be edited.');
        } catch (\DomainException $e) {
            self::assertStringContainsString('belongs to another voucher',$e->getMessage());
        }
        self::assertSame($before,DB::table('finance_posting_lines')->count());
        self::assertSame(2,DB::table('ledgers')->where('type','CV')
            ->where('type_id',$id)->where('is_active',1)->count());
    }

    public function test_approved_commission_ordinary_delete_archives_only_active_evidence(): void
    {
        $workflow=new CommissionDraftWorkflow();
        $id=$workflow->createDraft(1,'CV-ARCHIVE-ONE','2026-11-18',$this->lines(),1);
        $batch=$workflow->approveAndPost(1,$id,'commission-archive-0001',1);
        (new \App\Services\Finance\PostedVoucherArchiver())->archive(1,'commission',$id);
        self::assertSame(1,DB::table('finance_posting_batches')->count());
        self::assertSame(2,DB::table('finance_posting_lines')
            ->where('posting_batch_id',$batch)->count());
        self::assertSame(0,DB::table('finance_posting_lines')
            ->where('posting_batch_id',$batch)->where('is_active',1)->count());
        self::assertSame(0,DB::table('ledgers')->where('type','CV')
            ->where('type_id',$id)->where('is_active',1)->count());
        self::assertNotNull(DB::table('commision_vouchers')
            ->where('id',$id)->value('deleted_at'));
        self::assertSame(0,DB::table('commision_voucher_details')
            ->where('commision_voucher_id',$id)->whereNull('deleted_at')->count());
        self::assertSame([],(new \App\Services\Finance\PostingReportReader())->lines(1));
        self::assertSame([],(new \App\Services\Finance\PostingBatchIntegrityAudit())->audit(1));
        try {
            $workflow->approveAndPost(1,$id,'commission-archive-0001',1);
            self::fail('Archived Commission voucher must not be re-approved.');
        }catch(\DomainException $error){
            self::assertNotEmpty($error->getMessage());
        }
    }

    public function test_existing_draft_backfills_only_missing_fk_linked_ledger_rows(): void
    {
        DB::table('commision_vouchers')->insert([
            'id'=>1,'project_id'=>1,'voucher_number'=>'CV-EXISTING',
            'date'=>'2026-11-18','status'=>'draft',
            'total_debit'=>1000,'total_credit'=>1000,
        ]);
        DB::table('commision_voucher_details')->insert([
            ['id'=>11,'commision_voucher_id'=>1,'account_id'=>101,'debit'=>1000,'credit'=>0],
            ['id'=>12,'commision_voucher_id'=>1,'account_id'=>102,'debit'=>0,'credit'=>1000],
        ]);
        $sync=new CommissionLedgerSynchronizer();
        $sync->ensureDraft(1,1);
        $sync->ensureDraft(1,1);
        self::assertSame([11,12],DB::table('ledgers')->where('type','CV')
            ->where('type_id',1)->orderBy('commision_voucher_detail_id')
            ->pluck('commision_voucher_detail_id')->all());
        self::assertSame(2,DB::table('ledgers')->where('type','CV')->where('type_id',1)->count());
        $this->expectException(\Illuminate\Database\QueryException::class);
        DB::table('ledgers')->insert([
            'type'=>'CV','type_id'=>1,'commision_voucher_detail_id'=>99999,
            'project_head_subheads_id'=>101,'amount_in'=>1,'amount_out'=>0,
            'date'=>'2026-11-18','status'=>'0','is_active'=>0,
        ]);
    }
    public function test_draft_backfill_command_is_read_only_until_apply_and_idempotent(): void
    {
        DB::table('commision_vouchers')->insert([
            'id'=>3,'project_id'=>1,'voucher_number'=>'CV-OLD-3',
            'date'=>'2026-11-18','status'=>'draft',
            'total_debit'=>500,'total_credit'=>500,
        ]);
        DB::table('commision_voucher_details')->insert([
            ['id'=>31,'commision_voucher_id'=>3,'account_id'=>101,'debit'=>500,'credit'=>0],
            ['id'=>32,'commision_voucher_id'=>3,'account_id'=>102,'debit'=>0,'credit'=>500],
        ]);
        $artisan=\Illuminate\Support\Facades\Artisan::class;
        self::assertSame(0,$artisan::call('finance:sync-commission-draft-ledgers'));
        self::assertSame(0,DB::table('ledgers')->count());
        self::assertSame(0,$artisan::call('finance:sync-commission-draft-ledgers',['--apply'=>true]));
        self::assertSame(2,DB::table('ledgers')->count());
        self::assertSame(0,$artisan::call('finance:sync-commission-draft-ledgers',['--apply'=>true]));
        self::assertSame(2,DB::table('ledgers')->count());
        self::assertSame(0,DB::table('ledgers')->where('is_active',1)->count());
    }

}
