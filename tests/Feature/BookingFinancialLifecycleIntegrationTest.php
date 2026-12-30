<?php
namespace Tests\Feature;

use App\Models\Booking;
use App\Services\Booking\{DraftAdvance,FinalBookingReceipt,FinalBookingRefund,BookingPaidAmountResolver};
use App\Services\Finance\PostingGateway;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
use Tests\TestCase;

final class BookingFinancialLifecycleIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config()->set('app.env', 'testing');
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        config()->set('database.connections.sqlite.foreign_key_constraints', true);
        DB::purge('sqlite'); DB::setDefaultConnection('sqlite'); DB::statement('PRAGMA foreign_keys = ON');
        foreach ([
            'projects', 'users', 'journal_vouchers', 'journal_voucher_details', 'commision_vouchers',
            'stock_entries', 'stock_bills', 'booking_vouchers', 'labour_ledgers',
        ] as $name) {
            Schema::create($name, function (Blueprint $t): void { $t->id(); });
        }
        Schema::table('projects', function (Blueprint $t): void { $t->json('financial_account_mappings')->nullable(); });
        Schema::create('customer_ledger', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('project_id'); $t->string('transaction_type'); $t->unsignedTinyInteger('payment_type');
            $t->unsignedBigInteger('type_id'); $t->date('date'); $t->unsignedBigInteger('customer_id')->nullable(); $t->unsignedBigInteger('plot_id')->nullable();
            $t->string('reference')->nullable(); $t->text('description')->nullable(); $t->unsignedBigInteger('custom_payment_method_id')->nullable();
            $t->string('t_number')->nullable(); $t->unsignedBigInteger('bank_id')->nullable(); $t->dateTime('passing_date')->nullable(); $t->string('cheque_purpose')->nullable();
            $t->decimal('amount_in', 18, 2)->default(0); $t->decimal('amount_out', 18, 2)->default(0);
            $t->boolean('is_active')->default(true); $t->unsignedTinyInteger('passing_status')->nullable(); $t->boolean('is_approve')->default(true); $t->dateTime('bank_post_at')->nullable(); $t->text('note')->nullable(); $t->timestamps();
        });
        // The cheque integrity guard queries legacy ledger custody before posting.
        // Model only the columns needed by this isolated in-memory integration test.
        Schema::create('ledgers', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('customer_ledger_id')->nullable()->index();
            // Authentic legacy ledger identity fields needed by the shared
            // project/series voucher allocator.
            $t->unsignedBigInteger('project_head_subheads_id')->nullable();
            $t->string('type',12)->nullable();
            $t->unsignedBigInteger('voucher_number')->nullable();
            $t->unsignedBigInteger('type_id')->nullable();
            $t->string('reference')->nullable();
            $t->decimal('amount_in',18,2)->default(0);
            $t->decimal('amount_out',18,2)->default(0);
            $t->text('detail')->nullable();
            $t->unsignedBigInteger('create_by')->nullable();
            $t->date('date')->nullable();
            $t->boolean('is_active')->default(true);
            $t->string('status')->default('0');
            $t->timestamps();
        });
        // Typed backfill requires a real legacy ledger row for every typed
        // posting leg. Keep its 1:1 attribution fixture, not a bypass of the
        // production PostedVoucherLedgerGate.
        Schema::create('ledger_source_attributions', function (Blueprint $t): void {
            $t->id();
            $t->unsignedBigInteger('ledger_id')->unique();
            $t->unsignedBigInteger('project_id');
            $t->string('source_kind');
            $t->unsignedBigInteger('source_id');
            $t->string('evidence_kind');
            $t->string('evidence_reference')->nullable();
            $t->unsignedBigInteger('attributed_by')->nullable();
            $t->timestamps();
        });
        Schema::create('finance_original_customer_requests', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('customer_ledger_id'); $t->string('source_sha256'); $t->string('request_key'); $t->string('payload_sha256'); $t->timestamps();
        });
        Schema::create('head_accountings', function (Blueprint $t): void { $t->id(); $t->string('name'); $t->boolean('is_active')->default(true); });
        Schema::create('subhead_accountings', function (Blueprint $t): void { $t->id(); $t->string('name')->nullable(); $t->boolean('is_active')->default(true); });
        Schema::create('project_head_subheads', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('head_accounting_id');
            $t->unsignedBigInteger('subhead_accounting_id'); $t->unique(['id', 'project_id']);
        });
        (require base_path('database/finance_legacy_migrations/2026_10_30_000100_create_finance_finance_posting_core.php'))->up();
        if (!Schema::hasColumn('finance_posting_lines','is_active')) {
            Schema::table('finance_posting_lines',function(Blueprint $table){
                $table->boolean('is_active')->default(true);
            });
        }
        Schema::create('project_bank_accounts', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('account_mapping_id');
            $t->boolean('is_active')->default(true); $t->unique(['id', 'project_id']);
            $t->foreign(['account_mapping_id', 'project_id'])->references(['id', 'project_id'])->on('project_head_subheads');
        });
        (require base_path('database/finance_legacy_migrations/2026_11_05_000200_create_finance_bank_transfer_sources.php'))->up();
        Schema::table('finance_bank_transfer_sources',function(Blueprint $table){
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
        });
        $this->extendBookingSchema();
        DB::table('projects')->insert([['id' => 1], ['id' => 2]]);
        DB::table('head_accountings')->insert([['id' => 10, 'name' => 'Bank Account'], ['id' => 20, 'name' => 'Cash in Hand']]);
        DB::table('subhead_accountings')->insert([['id' => 10], ['id' => 20]]);
        DB::table('project_head_subheads')->insert([
            ['id' => 101, 'project_id' => 1, 'head_accounting_id' => 10, 'subhead_accounting_id' => 10],
            ['id' => 102, 'project_id' => 1, 'head_accounting_id' => 20, 'subhead_accounting_id' => 20],
            ['id' => 201, 'project_id' => 2, 'head_accounting_id' => 10, 'subhead_accounting_id' => 10],
        ]);
        Schema::create('project_cash_accounts', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('account_mapping_id');
            $t->string('display_title'); $t->boolean('is_active')->default(true);
            $t->foreign(['account_mapping_id', 'project_id'])->references(['id', 'project_id'])->on('project_head_subheads');
        });
        DB::table('project_cash_accounts')->insert([
            ['project_id' => 1, 'account_mapping_id' => 102, 'display_title' => 'Cash In Hand'],
        ]);
        DB::table('project_bank_accounts')->insert([
            ['id' => 1, 'project_id' => 1, 'account_mapping_id' => 101],
            ['id' => 2, 'project_id' => 2, 'account_mapping_id' => 201],
        ]);
    }


    private function extendBookingSchema(): void
    {
        Schema::table('project_head_subheads',function(Blueprint $t){$t->integer('customer_id')->nullable();$t->integer('plot_id')->nullable();});
        Schema::table('journal_vouchers',function(Blueprint $t){
            $t->integer('project_id');$t->string('type');$t->string('reference');$t->integer('voucher_number');$t->text('description')->nullable();$t->integer('created_by')->nullable();
            $t->date('date');$t->string('status');$t->decimal('total_debit',15,2);$t->decimal('total_credit',15,2);$t->softDeletes();$t->timestamps();
        });
        Schema::table('journal_voucher_details',function(Blueprint $t){
            $t->integer('journal_voucher_id');$t->integer('account_id');$t->decimal('debit',15,2);$t->decimal('credit',15,2);$t->string('description')->nullable();$t->softDeletes();$t->timestamps();
        });
        Schema::table('ledgers',function(Blueprint $t){$t->integer('journal_voucher_detail_id')->nullable();$t->integer('update_by')->nullable();});
        Schema::table('booking_vouchers',function(Blueprint $t){
            foreach(['booking_id','project_id','customer_id','plot_id','customer_ledger_id','ledger_id','voucher_number','payment_type','is_active','is_approve','create_by','bank_id'] as $f)$t->integer($f)->nullable();
            foreach(['voucher_series','description','slip_reference','t_number'] as $f)$t->string($f)->nullable();
            $t->date('receipt_date');$t->date('passing_date')->nullable();$t->decimal('amount',15,2);$t->timestamps();
        });
        Schema::create('booking_edit_audits',function(Blueprint $t){
            $t->id();foreach(['booking_id','project_id','user_id','journal_voucher_id'] as $f)$t->integer($f)->nullable();
            foreach(['operation','reason','request_key','old_values','new_values'] as $f)$t->text($f)->nullable();
            foreach(['old_total','new_total','delta'] as $f)$t->decimal($f,15,2);$t->timestamps();
        });
    }

    private function bankSchema(): void
    {
        Schema::create('finance_cheque_intakes',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->string('status');$t->string('direction');
            $t->integer('account_mapping_id');$t->string('cheque_number');$t->decimal('amount',15,2);
        });
        Schema::create('finance_cheque_intake_actions',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->integer('cheque_intake_id');$t->string('action');
            $t->timestamp('verification_confirmed_at')->nullable();$t->date('action_date');
        });
        Schema::create('finance_cheque_voucher_claims',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('cheque_intake_id');});
        Schema::create('finance_bank_voucher_allocations',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->string('source_method');$t->integer('source_id');
            $t->string('voucher_type');$t->integer('voucher_id');$t->integer('bank_account_id');
            $t->decimal('amount',15,2);$t->integer('allocated_by');$t->timestamp('allocated_at');$t->timestamps();
            $t->unique(['project_id','voucher_type','voucher_id']);
        });
        Schema::create('finance_bank_voucher_allocation_releases',function(Blueprint $t){$t->id();$t->integer('allocation_id')->unique();});
        Schema::create('finance_bank_settlement_events',function(Blueprint $t){
            $t->id();foreach(['project_id','customer_ledger_id','actor_id','posting_batch_id','bank_account_id','from_status','to_status'] as $f)$t->integer($f)->nullable();
            $t->string('request_key');$t->string('payload_sha256');$t->date('effective_date')->nullable();$t->text('note');$t->timestamp('created_at');
        });
    }

    public function test_pending_picker_and_release_are_project_scoped_and_do_not_post(): void
    {
        $booking=$this->prepare();$this->bankSchema();
        $base=['project_id'=>1,'status'=>'received','direction'=>'in','account_mapping_id'=>101,'cheque_number'=>'CHQ','amount'=>100];
        foreach([77=>[],78=>['project_id'=>2],79=>['direction'=>'out'],80=>['status'=>'cleared'],81=>[],82=>[]] as $id=>$changes)
            DB::table('finance_cheque_intakes')->insert(array_replace($base,['id'=>$id,'cheque_number'=>'CHQ-'.$id],$changes));
        DB::table('finance_cheque_voucher_claims')->insert(['project_id'=>1,'cheque_intake_id'=>81]);
        DB::table('finance_bank_voucher_allocations')->insert(['project_id'=>1,'source_method'=>'cheque','source_id'=>82,'voucher_type'=>'CR','voucher_id'=>999,'bank_account_id'=>1,'amount'=>10,'allocated_by'=>7,'allocated_at'=>now()]);
        self::assertSame([77],array_map(fn($row)=>(int)$row['id'],\App\Services\Booking\PendingDraftInstrument::candidates(1,'cheque')));
        $data=['method'=>'cheque','instrument_id'=>77,'action'=>'link','reason'=>'Reserve'];
        try {
            DB::transaction(fn()=>\App\Services\Booking\PendingDraftInstrument::change($booking,$data,7));
            self::fail('New draft reservation accepted.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            self::assertSame(409,$e->getStatusCode());
        }
        self::assertSame([],\App\Services\Booking\PendingDraftInstrument::open(1));
        // Seed a historical reservation to verify its release remains available.
        \App\Models\BookingEditAudit::create(['booking_id'=>1,'project_id'=>1,'user_id'=>7,'operation'=>'draft_bank_link',
            'reason'=>'Historical reservation','old_values'=>null,'new_values'=>['method'=>'cheque','instrument_id'=>77,'status'=>'received'],
            'old_total'=>500,'new_total'=>500,'delta'=>0]);
        self::assertSame([],\App\Services\Booking\PendingDraftInstrument::candidates(1,'cheque'));
        self::assertSame('received',\App\Services\Booking\PendingDraftInstrument::describeOpen(1)['cheque:77']['current_status']);
        DB::table('finance_cheque_intakes')->where('id',77)->update(['status'=>'deposited']);
        self::assertSame('deposited',\App\Services\Booking\PendingDraftInstrument::describeOpen(1)['cheque:77']['current_status']);
        DB::transaction(fn()=>\App\Services\Booking\PendingDraftInstrument::change($booking,array_replace($data,['action'=>'release','reason'=>'Release']),7));
        self::assertSame([],\App\Services\Booking\PendingDraftInstrument::open(1));
        self::assertSame([77],array_map(fn($row)=>(int)$row['id'],\App\Services\Booking\PendingDraftInstrument::candidates(1,'cheque')));
        self::assertSame(0,DB::table('finance_posting_batches')->count());
        self::assertSame('deposited',DB::table('finance_cheque_intakes')->where('id',77)->value('status'));
        self::assertSame('0.00',app(DraftAdvance::class)->balance($booking));
    }

    public function test_cleared_cheque_cannot_create_draft_advance(): void
    {
        $booking=$this->prepare();$this->bankSchema();
        DB::table('finance_cheque_intakes')->insert(['id'=>77,'project_id'=>1,'status'=>'received','direction'=>'in','account_mapping_id'=>101,'cheque_number'=>'CHQ-77','amount'=>100]);
        DB::table('finance_cheque_intakes')->where('id',77)->update(['status'=>'cleared']);
        $input=array_replace($this->movement('bank-advance-1','100.00'),['method'=>'cheque','instrument_id'=>77]);
        $advance=app(DraftAdvance::class);
        try {
            DB::transaction(fn()=>$advance->movement($booking,$input,7));
            self::fail('Draft cheque receipt was posted.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            self::assertSame(409,$e->getStatusCode());
        }
        self::assertSame('0.00',$advance->balance($booking));
        self::assertSame(0,DB::table('finance_bank_voucher_allocations')->count());
        self::assertSame(0,DB::table('finance_bank_settlement_events')->count());
        self::assertSame(0,DB::table('finance_posting_batches')->count());
        self::assertSame(0,DB::table('customer_ledger')->count());
    }

    private function prepare(): Booking
    {
        DB::table('users')->insert(['id'=>7]);
        DB::table('head_accountings')->where('id',20)->update(['name'=>'Cash & Bank']);
        DB::table('subhead_accountings')->where('id',20)->update(['name'=>'Cash In Hand']);
        DB::table('head_accountings')->insert([['id'=>16,'name'=>'Sales'],['id'=>30,'name'=>'Other Payables']]);
        DB::table('subhead_accountings')->insert([['id'=>123,'name'=>'Total Sale'],['id'=>124,'name'=>'Buyer'],['id'=>125,'name'=>'Booking Advances'],['id'=>128,'name'=>'Receivable Anchor']]);
        DB::table('project_head_subheads')->insert([
            ['id'=>103,'project_id'=>1,'head_accounting_id'=>16,'subhead_accounting_id'=>123,'customer_id'=>null,'plot_id'=>null],
            ['id'=>104,'project_id'=>1,'head_accounting_id'=>16,'subhead_accounting_id'=>124,'customer_id'=>8,'plot_id'=>9],
            ['id'=>105,'project_id'=>1,'head_accounting_id'=>30,'subhead_accounting_id'=>125,'customer_id'=>null,'plot_id'=>null],
            ['id'=>108,'project_id'=>1,'head_accounting_id'=>16,'subhead_accounting_id'=>128,'customer_id'=>null,'plot_id'=>null],
        ]);
        DB::table('projects')->where('id',1)->update(['financial_account_mappings'=>json_encode([
            'booking.advance'=>105, 'booking.advance_cash'=>102, 'booking.sales'=>103, 'booking.receivable'=>108,
        ],JSON_THROW_ON_ERROR)]);
        return (new Booking)->forceFill(['id'=>1,'project_id'=>1,'customer_id'=>8,'plot_id'=>9,'total_price'=>'500.00','booking_date'=>'2026-12-01','status'=>'active','cancel_status'=>0,'lifecycle_status'=>'draft','draft_number'=>'DRF-1-00000001']);
    }

    public function test_draft_receipt_is_blocked_without_advance_mapping(): void
    {
        $booking=$this->prepare();
        DB::table('projects')->where('id',1)->update(['financial_account_mappings'=>null]);
        try {
            DB::transaction(fn()=>app(DraftAdvance::class)->movement($booking,$this->movement('missing-map','100.00'),7));
            self::fail('Unconfigured advance was posted.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            self::assertSame(409,$e->getStatusCode());
            self::assertStringContainsString('Draft bookings only schedule payments',$e->getMessage());
        }
        self::assertSame(0,DB::table('finance_posting_batches')->count());
        self::assertSame(0,DB::table('customer_ledger')->count());
    }

    public function test_explicit_mapping_is_project_scoped_and_independent_of_account_names(): void
    {
        $this->prepare();
        $resolver=app(\App\Services\Finance\FinancialAccountMapping::class);
        DB::table('head_accountings')->where('id',30)->update(['name'=>'Renamed Liability']);
        DB::table('subhead_accountings')->where('id',125)->update(['name'=>'Renamed Advance']);
        self::assertSame(105,$resolver->resolve(1,'booking.advance'));
        DB::table('projects')->where('id',2)->update(['financial_account_mappings'=>json_encode(['booking.advance'=>105],JSON_THROW_ON_ERROR)]);
        try {
            $resolver->resolve(2,'booking.advance');
            self::fail('Foreign account mapping accepted.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            self::assertSame(409,$e->getStatusCode());
        }
    }

    private function journal(string $reference,array $legs,?int $customerSource=null): array
    {
        $total=array_sum(array_column($legs,1));
        $id=DB::table('journal_vouchers')->insertGetId(['project_id'=>1,'type'=>'SV','reference'=>$reference,'voucher_number'=>DB::table('journal_vouchers')->count()+1,'date'=>'2026-12-01','status'=>'approved','total_debit'=>$total,'total_credit'=>$total]);
        foreach($legs as [$account,$debit,$credit]){
            $detail=DB::table('journal_voucher_details')->insertGetId(['journal_voucher_id'=>$id,'account_id'=>$account,'debit'=>$debit,'credit'=>$credit]);
            DB::table('ledgers')->insert(['type'=>'SV','type_id'=>$id,'voucher_number'=>$id,'reference'=>'1','journal_voucher_detail_id'=>$detail,'customer_ledger_id'=>$account===104?$customerSource:null,'project_head_subheads_id'=>$account,...\App\Services\Finance\FinancialAmountColumns::amounts('ledgers',true,$debit,$credit),'is_active'=>1]);
        }
        $batch=app(PostingGateway::class)->postSalesVoucher(1,$id,'booking-test-journal-'.$id,7);
        return [$id,$batch];
    }

    private function source(string $series,string $reference,int $in,int $out): int
    {
        return DB::table('customer_ledger')->insertGetId(['project_id'=>1,'customer_id'=>8,'plot_id'=>9,'transaction_type'=>$series,'type_id'=>1,'date'=>'2026-12-01','payment_type'=>1,'reference'=>$reference,...\App\Services\Finance\FinancialAmountColumns::amounts('customer_ledger',true,$in,$out),'is_active'=>1,'is_approve'=>1]);
    }

    private function movement(string $key,string $amount): array
    {
        return ['kind'=>'receipt','amount'=>$amount,'date'=>'2026-12-01','method'=>'cash','request_key'=>$key,'reason'=>'Integration test'];
    }

    public function test_schedule_only_draft_sale_installment_cancellation_and_refund(): void
    { $this->scheduleOnlyLifecycle(false); }

    public function test_canonical_physical_schema_booking_lifecycle_reconciles(): void
    { $this->scheduleOnlyLifecycle(true); }

    private function scheduleOnlyLifecycle(bool $canonical): void
    {
        $booking=$this->prepare();
        if($canonical){
            Schema::create('draft_ledgers',function(Blueprint $t){$t->id();$t->decimal('amount_in',15,2)->default(0);$t->decimal('amount_out',15,2)->default(0);});
            (require database_path('pending-migrations/2026_12_22_230000_rename_financial_direction_columns.php'))->up();
        }
        $advance=app(DraftAdvance::class);
        DB::table('projects')->where('id',1)->update(['financial_account_mappings'=>json_encode(['booking.sales'=>103,'booking.receivable'=>108])]);
        try {
            DB::transaction(fn()=>$advance->movement($booking,$this->movement('advance-1','100.00'),7));
            self::fail('Draft cash receipt was posted.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            self::assertSame(409,$e->getStatusCode());
        }
        self::assertSame(0,DB::table('finance_posting_batches')->count());
        self::assertSame(0,DB::table('customer_ledger')->count());
        $booking->forceFill(['lifecycle_status'=>'approved','final_booking_number'=>'BK-1-00000001']);
        $source=$this->source('Bo','sale',500,0);
        [$saleId]=$this->journal('BOOKING-1',[[104,500,0],[103,0,500]],$source);
        DB::transaction(fn()=>$advance->settle($booking,7));
        self::assertSame('0.00',app(BookingPaidAmountResolver::class)->resolve($booking)['paid_to_date']);
        $installment=$this->movement('installment-1','50.00');
        $final=app(FinalBookingReceipt::class);
        self::assertSame('50.00',DB::transaction(fn()=>$final->post($booking,$installment,7))['paid']);
        self::assertTrue(DB::transaction(fn()=>$final->post($booking,$installment,7))['replayed']);
        $paid=app(BookingPaidAmountResolver::class)->resolve($booking);
        $credit=$this->source('CR','DA-CANCEL-1',0,500);
        [$cancelId,$batch]=$this->journal('CANCEL-1-RE_SALE',[[103,500,0],[104,0,500]],$credit);
        $booking->forceFill(['cancel_status'=>1,'cancel_net_amount'=>'50.00','cancel_posted_at'=>'2026-12-01']);
        \App\Models\BookingEditAudit::create(['booking_id'=>1,'project_id'=>1,'user_id'=>7,'operation'=>'final_cancellation',
            'old_values'=>[],'new_values'=>['sale'=>'500.00','paid'=>'50.00','effect'=>'none','adjustment'=>'0.00','refund_payable'=>'50.00',
            'customer_account_id'=>104,'sale_account_id'=>103,'original_journal_id'=>$saleId,'journal_id'=>$cancelId,'batch_id'=>$batch,
            'customer_credit_source_id'=>$credit,'receipt_ids'=>$paid['counted_receipt_ids']],
            'old_total'=>500,'new_total'=>0,'delta'=>-500]);
        $refund=app(FinalBookingRefund::class);
        $input=$this->movement('refund-1','50.00');
        self::assertSame('0.00',DB::transaction(fn()=>$refund->refund($booking,$input,7))['remaining']);
        self::assertTrue(DB::transaction(fn()=>$refund->refund($booking,$input,7))['replayed']);
        $history=app(\App\Services\Booking\BookingHistoryReport::class)->detail($booking);
        self::assertSame('50.00',$history['summary']['paid']);
        self::assertSame('50.00',$history['summary']['payable']);
        self::assertSame('50.00',$history['summary']['refunded']);
        self::assertSame('0.00',$history['summary']['remaining']);
        self::assertNull($history['summary']['outstanding']);
        self::assertNull($history['summary']['warning']);
        self::assertCount(1,array_filter($history['events'],fn($row)=>$row['type']==='Counted plot receipt'));
        self::assertTrue(collect($history['events'])->contains(fn($row)=>$row['type']==='Final refund'));
        self::assertSame(4,DB::table('finance_posting_batches')->count());
        self::assertSame(8,DB::table('finance_posting_lines')->whereNotNull('legacy_ledger_id')->count());
        foreach([102,103,104,105] as $account){
            $rows=DB::table('ledgers')->where('project_head_subheads_id',$account);
            $columns=\App\Services\Finance\FinancialAmountColumns::columns('ledgers',true);
            self::assertSame('0.00',bcsub((string)$rows->sum($columns['debit']),(string)$rows->sum($columns['credit']),2));
        }
    }

    public function test_canonical_transfer_reports_current_owner_without_counting_old_receipts(): void
    {
        $booking=$this->prepare();
        Schema::create('draft_ledgers',function(Blueprint $t){$t->id();$t->decimal('amount_in',15,2)->default(0);$t->decimal('amount_out',15,2)->default(0);});
        (require database_path('pending-migrations/2026_12_22_230000_rename_financial_direction_columns.php'))->up();
        DB::table('projects')->where('id',1)->update(['financial_account_mappings'=>json_encode(['booking.sales'=>103,'booking.receivable'=>108])]);
        $booking->forceFill(['lifecycle_status'=>'approved','final_booking_number'=>'BK-1-00000001']);
        $source=$this->source('Bo','sale',500,0);
        $this->journal('BOOKING-1',[[104,500,0],[103,0,500]],$source);
        DB::transaction(fn()=>app(DraftAdvance::class)->settle($booking,7));
        $final=app(FinalBookingReceipt::class);
        DB::transaction(fn()=>$final->post($booking,$this->movement('old-receipt','100.00'),7));
        DB::table('project_head_subheads')->insert(['id'=>109,'project_id'=>1,'head_accounting_id'=>16,'subhead_accounting_id'=>124,'customer_id'=>10,'plot_id'=>9]);
        $oldSource=$this->source('Bo','old-principal-credit',0,500);
        $newSource=$this->source('Bo','new-principal-debit',500,0);
        DB::table('customer_ledger')->where('id',$newSource)->update(['customer_id'=>10]);
        $transfer=DB::table('journal_vouchers')->insertGetId(['project_id'=>1,'type'=>'SV','reference'=>'TRANSFER-1','voucher_number'=>2,'date'=>'2026-12-02','status'=>'pending','total_debit'=>1000,'total_credit'=>1000,'created_at'=>'2026-12-02 00:00:00']);
        foreach([[104,0,500,'Old Party Credit  - R-9',$oldSource],[109,500,0,'New Party Payment OUT - R-9',$newSource],[103,500,0,'Sale cancellation',null],[103,0,500,'New sale',null]] as [$account,$d,$c,$description,$sid]){
            $detail=DB::table('journal_voucher_details')->insertGetId(['journal_voucher_id'=>$transfer,'account_id'=>$account,'debit'=>$d,'credit'=>$c,'description'=>$description]);
            DB::table('ledgers')->insert(['type'=>'SV','type_id'=>$transfer,'voucher_number'=>2,'reference'=>'1','journal_voucher_detail_id'=>$detail,'customer_ledger_id'=>$sid,'project_head_subheads_id'=>$account,'debit'=>$d,'credit'=>$c,'is_active'=>1]);
        }
        $booking->customer_id=10;
        $report=app(\App\Services\Booking\BookingRecoveryReport::class);
        self::assertSame('100.00',$report->paid($booking)); // actual cash from former owner
        self::assertCount(0,$report->currentReceipts($booking));
        self::assertSame('0.00',$report->transferredCredit($booking));
        $position=app(BookingPaidAmountResolver::class)->currentPosition($booking);
        self::assertSame('0.00',$position['paid_to_date']);
        // New owner can actually receive a new installment after Mode A.
        $data=array_replace($this->movement('new-receipt','75.00'),['date'=>'2026-12-03']);
        self::assertSame('75.00',DB::transaction(fn()=>$final->post($booking,$data,7))['paid']);
        self::assertCount(1,$report->currentReceipts($booking));
        self::assertSame('175.00',$report->paid($booking));
        self::assertSame(10,(int)$report->currentReceipts($booking)->first()->customer_id);
        self::assertSame('75.00',app(BookingPaidAmountResolver::class)->currentPosition($booking)['paid_to_date']);
        Schema::table('projects',fn(Blueprint $t)=>$t->boolean('is_active')->default(true));
        Schema::create('bookings',function(Blueprint $t){$t->id();foreach(['project_id','customer_id','plot_id'] as $f)$t->integer($f);
            $t->string('status');$t->string('cancel_status');$t->string('lifecycle_status');$t->date('booking_date');$t->decimal('total_price',15,2);
            $t->string('final_booking_number');$t->timestamp('cancel_posted_at')->nullable();$t->softDeletes();});
        Schema::create('plots',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('name');$t->integer('type');$t->decimal('size',12,2);$t->boolean('is_active');$t->boolean('sold');$t->softDeletes();});
        Schema::create('hold_plots',function(Blueprint $t){$t->id();$t->integer('plot_id');$t->softDeletes();});
        Schema::create('leads',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('first_name');$t->string('last_name');});
        DB::table('bookings')->insert(['id'=>1,'project_id'=>1,'customer_id'=>10,'plot_id'=>9,'status'=>'active','cancel_status'=>'0','lifecycle_status'=>'approved','booking_date'=>'2026-12-01','total_price'=>500,'final_booking_number'=>'BK-1-00000001']);
        DB::table('plots')->insert(['id'=>9,'project_id'=>1,'name'=>'R-9','type'=>1,'size'=>5,'is_active'=>1,'sold'=>1]);
        DB::table('leads')->insert(['id'=>10,'project_id'=>1,'first_name'=>'New','last_name'=>'Owner']);
        Schema::create('dealers',fn(Blueprint $t)=>$t->id());
        Schema::table('dealers',fn(Blueprint $t)=>$t->integer('project_id'));
        Schema::create('booking_dealer_agreements',function(Blueprint $t){$t->id();$t->integer('booking_id');$t->integer('dealer_id');$t->decimal('agreed_amount',15,2);});
        // Same booking agreement earns commission on actual receipts from
        // both ownership periods, while the customer ledger remains current-owner only.
        Schema::table('bookings',fn(Blueprint $t)=>$t->json('agreement_details')->nullable());
        DB::table('bookings')->where('id',1)->update(['agreement_details'=>json_encode(['dealer_commission_policy'=>['threshold'=>'25.0000']])]);
        Schema::table('dealers',fn(Blueprint $t)=>$t->integer('project_head_subhead_id'));
        DB::table('dealers')->insert(['id'=>1,'project_id'=>1,'project_head_subhead_id'=>105]);
        DB::table('booking_dealer_agreements')->insert(['id'=>1,'booking_id'=>1,'dealer_id'=>1,'agreed_amount'=>50]);
        Schema::table('commision_vouchers',function(Blueprint $t){$t->integer('project_id');$t->string('status');$t->softDeletes();});
        Schema::create('commision_voucher_details',function(Blueprint $t){$t->id();$t->integer('commision_voucher_id');$t->integer('account_id');$t->decimal('credit',15,2);$t->integer('booking_dealer_agreement_id')->nullable();$t->softDeletes();});
        $commission=app(\App\Services\Booking\DealerCommissionEligibility::class);
        $estimate=$commission->estimate(1,1);
        self::assertSame('175.00',$estimate['paid']);
        self::assertSame('50.00',$estimate['available']);
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-27 12:00:00'));
        $dashboard=app(\App\Services\Dashboard\BookingDealerMetrics::class)->report(1);
        self::assertSame('75.00',$dashboard['totals']['recovery']);
        self::assertSame('75.00',$dashboard['totals']['current_receipts']);
        self::assertSame('425.00',$dashboard['totals']['customer_due']);
        self::assertSame('75.00',end($dashboard['monthly'])['recovery']);

        foreach([\App\Services\Dashboard\CustomerWiseReport::class,\App\Services\Dashboard\PlotSaleReport::class] as $service){
            $row=app($service)->report(1)[0];
            self::assertSame('75.00',$row['recovery']);
            self::assertSame('425.00',$row['outstanding']);
            self::assertNull($row['details'][0]['issue']);
        }

        Schema::create('booking_details',function(Blueprint $t){$t->id();$t->integer('booking_id');$t->date('due_date');$t->decimal('amount',15,2);$t->softDeletes();});
        Schema::create('finance_extra_charge_sources',function(Blueprint $t){$t->id();$t->integer('booking_id');$t->integer('customer_ledger_id');});
        Schema::create('finance_extra_charge_payment_sources',function(Blueprint $t){$t->id();$t->integer('charge_customer_ledger_id');$t->integer('customer_ledger_id');});
        DB::table('booking_details')->insert(['booking_id'=>1,'due_date'=>'2026-12-04','amount'=>500]);
        $notice=app(\App\Services\Correspondence\NoticeEvidenceReader::class);
        $balance=$notice->read(1,DB::table('bookings')->first(),'2026-12-05',7,$notice->groups(1,'2026-12-05'));
        self::assertSame(7500,$balance['paid_cents']);
        self::assertSame(42500,$balance['remaining_cents']);
        // Direct shift credits the current owner but never increases PPR recovery.
        Schema::table('journal_vouchers',fn(Blueprint $t)=>$t->json('transfer_settlement')->nullable());
        $adjustment=DB::table('journal_vouchers')->insertGetId(['project_id'=>1,'type'=>'TAV','reference'=>'TRANSFER-ADJUSTMENT-'.$transfer,
            'voucher_number'=>3,'date'=>'2026-12-02','status'=>'approved','total_debit'=>100,'total_credit'=>100]);
        foreach([[104,100,0],[109,0,100]] as [$account,$d,$c]){
            $detail=DB::table('journal_voucher_details')->insertGetId(['journal_voucher_id'=>$adjustment,'account_id'=>$account,'debit'=>$d,'credit'=>$c]);
            DB::table('ledgers')->insert(['type'=>'TAV','type_id'=>$adjustment,'voucher_number'=>3,'reference'=>'1',
                'journal_voucher_detail_id'=>$detail,'project_head_subheads_id'=>$account,'debit'=>$d,'credit'=>$c,'is_active'=>1]);
        }
        $originalReceipt=DB::table('customer_ledger')->where('transaction_type','PPR')->where('customer_id',8)->first();
        $settlement=['project_id'=>1,'booking_id'=>1,'transfer_voucher_id'=>$transfer,
            'adjustment_voucher_id'=>$adjustment,'old_customer_id'=>8,'new_customer_id'=>10,'old_account_id'=>104,'new_account_id'=>109,
            'transfer_number'=>1,'shift_amount'=>'100.00','refund_amount'=>'0.00','transfer_date'=>'2026-12-02',
            'source_receipts'=>json_encode([['source_id'=>$originalReceipt->id,'number'=>'PPR-1','date'=>'2026-12-01','method'=>'Cash','amount'=>'100.00','shifted_amount'=>'100.00']]),
            'receipt_ids'=>[(int)$originalReceipt->id],'charge_links'=>[],'old_charge_ids'=>[],'new_charge_ids'=>[]];
        DB::table('journal_vouchers')->where('id',$transfer)->update(['transfer_settlement'=>json_encode($settlement,JSON_THROW_ON_ERROR)]);
        self::assertSame('175.00',$commission->estimate(1,1)['paid']);
        // The metadata references existing records, not extra settlement or link tables.
        self::assertFalse(Schema::hasTable('booking_transfer_settlements'));
        self::assertFalse(Schema::hasTable('booking_transfer_receipt_links'));
        self::assertFalse(Schema::hasTable('booking_transfer_charge_links'));
        foreach([[$transfer,'journal'],[$adjustment,'journal'],[$originalReceipt->id,'source']] as [$protectedId,$method]){
            try {
                \App\Services\Booking\DraftAdvanceProtection::{$method}(1,(int)$protectedId);
                self::fail('Transfer evidence became editable.');
            } catch (\DomainException $e){self::assertStringContainsString('transfer',strtolower($e->getMessage()));}
        }
        $store=\App\Services\Booking\TransferSettlementStore::class;
        self::assertNull($store::find(2,$transfer));
        self::assertNull($store::forAdjustment(2,$adjustment));
        self::assertCount(0,$store::forReceipt(2,(int)$originalReceipt->id));
        Schema::table('ledgers',fn(Blueprint $t)=>$t->integer('commision_voucher_detail_id')->nullable());
        $tavLeg=DB::table('ledgers')->where('type','TAV')->where('type_id',$adjustment)->first();
        self::assertSame('TR-1',app(\App\Services\Finance\LedgerVoucherDisplayService::class)->display($tavLeg,1));
        self::assertSame('TAV-3',app(\App\Services\Finance\LedgerVoucherDisplayService::class)->display($tavLeg,2));
        self::assertSame('100.00',$report->transferredCredit($booking));
        self::assertSame('175.00',$report->paid($booking));
        $dashboard=app(\App\Services\Dashboard\BookingDealerMetrics::class)->report(1);
        self::assertSame('175.00',$dashboard['totals']['recovery']);
        self::assertSame('75.00',$dashboard['totals']['current_receipts']);
        self::assertSame('100.00',$dashboard['totals']['transferred_credit']);
        self::assertSame('325.00',$dashboard['totals']['customer_due']);
        self::assertSame('175.00',end($dashboard['monthly'])['recovery']);
        self::assertSame($dashboard['totals']['sale'],bcadd($dashboard['totals']['recovery'],$dashboard['totals']['customer_due'],2));

        foreach([\App\Services\Dashboard\CustomerWiseReport::class,\App\Services\Dashboard\PlotSaleReport::class] as $service){
            $row=app($service)->report(1)[0];
            self::assertSame('75.00',$row['recovery']);
            self::assertSame('100.00',$row['transferred_credit']);
            self::assertSame('325.00',$row['outstanding']);
        }
        $balance=$notice->read(1,DB::table('bookings')->first(),'2026-12-05',7,$notice->groups(1,'2026-12-05'));
        self::assertSame(7500,$balance['paid_cents']);
        self::assertSame(10000,$balance['transferred_credit_cents']);
        self::assertSame(32500,$balance['remaining_cents']);

        // A mixed settlement shifts only 60 of the former owner's 100.
        // Historical collection remains 175, but 40 is refundable to the old
        // owner, so the current-position dashboard must show 135, not 175.
        $mixed=$settlement;
        $mixed['shift_amount']='60.00';$mixed['refund_amount']='40.00';
        $mixed['source_receipts']=json_encode([['source_id'=>$originalReceipt->id,'number'=>'PPR-1','date'=>'2026-12-01','method'=>'Cash','amount'=>'100.00','shifted_amount'=>'60.00']]);
        DB::table('journal_vouchers')->where('id',$transfer)->update(['transfer_settlement'=>json_encode($mixed,JSON_THROW_ON_ERROR)]);
        DB::table('journal_vouchers')->where('id',$adjustment)->update(['total_debit'=>60,'total_credit'=>60]);
        foreach(['journal_voucher_details','ledgers'] as $table){
            $key=$table==='journal_voucher_details'?'journal_voucher_id':'type_id';
            $q=DB::table($table)->where($key,$adjustment);
            if($table==='ledgers')$q->where('type','TAV');
            (clone $q)->where('debit','>',0)->update(['debit'=>60]);
            (clone $q)->where('credit','>',0)->update(['credit'=>60]);
        }
        self::assertSame('175.00',$report->paid($booking));
        $dashboard=app(\App\Services\Dashboard\BookingDealerMetrics::class)->report(1);
        self::assertSame('135.00',$dashboard['totals']['recovery']);
        self::assertSame('365.00',$dashboard['totals']['customer_due']);
        self::assertSame('135.00',end($dashboard['monthly'])['recovery']);
        self::assertSame('500.00',bcadd($dashboard['totals']['recovery'],$dashboard['totals']['customer_due'],2));
        self::assertSame('60.00',$dashboard['totals']['transferred_credit']);

        // Corrupt transfer direction cannot silently turn historical receipts into current credit.
        DB::table('journal_voucher_details')->where('journal_voucher_id',$transfer)->where('account_id',104)->update(['debit'=>500,'credit'=>0]);
        $this->expectExceptionMessage('TRANSFER_HISTORY_RECONCILIATION_REQUIRED');
        $report->currentReceipts($booking);
    }

    private function commissionSchema():void
    {
        Schema::create('plots',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('name');$t->integer('type');$t->decimal('size',12,2);$t->boolean('is_active');$t->boolean('sold');$t->softDeletes();});
        Schema::create('hold_plots',function(Blueprint $t){$t->id();$t->integer('plot_id');$t->softDeletes();});
        DB::table('plots')->insert(['id'=>9,'project_id'=>1,'name'=>'A-9','type'=>1,'size'=>5,'is_active'=>1,'sold'=>1]);
        Schema::create('leads',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('first_name');$t->string('last_name');});
        DB::table('leads')->insert(['id'=>8,'project_id'=>1,'first_name'=>'Test','last_name'=>'Customer']);
        Schema::table('projects',fn(Blueprint $t)=>$t->boolean('is_active')->default(true));
        Schema::create('bookings',function(Blueprint $t){
            $t->id();foreach(['project_id','customer_id','plot_id'] as $field)$t->integer($field);
            $t->decimal('total_price',15,2);$t->integer('broker_id')->nullable();$t->decimal('dicount_value',15,2)->default(0);
            $t->date('booking_date');$t->string('status');$t->string('lifecycle_status');$t->string('cancel_status');
            $t->dateTime('cancel_posted_at')->nullable();$t->string('final_booking_number')->nullable();
            $t->json('agreement_details')->nullable();$t->timestamps();$t->softDeletes();
        });
        Schema::create('dealers',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('project_head_subhead_id');$t->string('name')->default('Test Dealer');$t->boolean('is_active')->default(true);});
        Schema::create('booking_dealer_agreements',function(Blueprint $t){
            $t->id();$t->integer('booking_id');$t->integer('dealer_id');$t->decimal('agreed_amount',15,2);
            $t->string('commission_type')->default('fixed');$t->string('basis')->default('fixed');$t->decimal('percentage',7,4)->nullable();$t->string('dealer_name')->default('Test Dealer');
        });
        Schema::table('commision_vouchers',function(Blueprint $t){
            $t->integer('project_id');$t->string('voucher_number');$t->date('date');$t->string('status');
            $t->string('reference')->nullable();$t->text('description')->nullable();$t->integer('created_by')->nullable();
            $t->decimal('total_debit',15,2);$t->decimal('total_credit',15,2);$t->timestamps();$t->softDeletes();
        });
        Schema::create('commision_voucher_details',function(Blueprint $t){
            $t->id();$t->foreignId('commision_voucher_id')->constrained('commision_vouchers');
            $t->integer('account_id');$t->decimal('debit',15,2);$t->decimal('credit',15,2);
            $t->text('description')->nullable();$t->timestamps();$t->softDeletes();
        });
        (require database_path('migrations/2026_12_06_170000_link_commission_details_to_booking_agreements.php'))->up();
        Schema::table('ledgers',function(Blueprint $t){$t->foreignId('commision_voucher_detail_id')->nullable()->unique()->constrained('commision_voucher_details')->restrictOnDelete();});
        Schema::create('finance_commission_line_sources',function(Blueprint $t){
            $t->foreignId('posting_line_id')->primary()->constrained('finance_posting_lines');
            $t->foreignId('commision_voucher_detail_id')->unique()->constrained('commision_voucher_details');
        });
        Schema::create('daily_voucher_approvals',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->string('source_table');$t->integer('source_id');$t->string('voucher_type');$t->string('status');
        });
    }

    public function test_retest_booking_commission_auto_accounts_and_cancelled_draft_release():void
    {
        $booking=$this->prepare();$this->commissionSchema();
        $booking->forceFill(['lifecycle_status'=>'approved','final_booking_number'=>'BK-1-00000001',
            'dicount_value'=>'0.00','agreement_details'=>['dealer_commission_policy'=>['threshold'=>'25.0000']]]);
        DB::table('bookings')->insert(array_intersect_key($booking->getAttributes(),array_flip([
            'id','project_id','customer_id','plot_id','total_price','booking_date','status','cancel_status','lifecycle_status',
            'final_booking_number','dicount_value','agreement_details'])));
        $this->journal('BOOKING-1',[[104,500,0],[103,0,500]],$this->source('Bo','sale',500,0));
        DB::table('dealers')->insert(['id'=>1,'project_id'=>1,'project_head_subhead_id'=>105]);
        DB::table('booking_dealer_agreements')->insert(['id'=>1,'booking_id'=>1,'dealer_id'=>1,'agreed_amount'=>50]);
        DB::table('head_accountings')->insert(['id'=>31,'name'=>'Commission']);
        DB::table('subhead_accountings')->insert(['id'=>126,'name'=>'Commission Expense']);
        DB::table('project_head_subheads')->insert(['id'=>106,'project_id'=>1,'head_accounting_id'=>31,'subhead_accounting_id'=>126]);
        Schema::create('account_types',function(Blueprint $t){$t->id();$t->string('name');$t->boolean('status');});
        Schema::create('project_head_account_types',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('head_accounting_id');$t->integer('account_type_id');});
        DB::table('account_types')->insert(['id'=>1,'name'=>'PURCHASES & DIRECT PROJECT COSTS','status'=>1]);
        DB::table('project_head_account_types')->insert(['project_id'=>1,'head_accounting_id'=>31,'account_type_id'=>1]);
        $mappings=app(\App\Services\Finance\FinancialAccountMapping::class)->values(1);
        DB::table('projects')->where('id',1)->update(['financial_account_mappings'=>json_encode($mappings+['dealer.commission_expense'=>106])]);
        DB::transaction(fn()=>app(FinalBookingReceipt::class)->post($booking,$this->movement('cv-retest-receipt-1','62.50'),7));
        $reservation=app(\App\Services\Booking\DealerCommissionReservation::class);
        $workflow=app(\App\Services\Finance\CommissionDraftWorkflow::class);
        $eligibility=app(\App\Services\Booking\DealerCommissionEligibility::class);
        self::assertSame('25.00',$eligibility->estimate(1,1)['available']);
        $lines=$reservation->automaticLines(1,1,'10.00','Commission');
        self::assertSame([106,105],array_column($lines,'account_id'));
        self::assertSame(['10.00','0.00'],array_column($lines,'debit'));
        self::assertSame(['0.00','10.00'],array_column($lines,'credit'));
        $first=$workflow->createDraft(1,'1','2026-12-01',$lines,7);
        $workflow->approveAndPost(1,$first,'cv-retest-approved-1',7);
        $actor=\Mockery::mock(\App\Models\User::class)->makePartial();$actor->forceFill(['id'=>7,'project_id'=>1]);
        $actor->shouldReceive('can')->andReturn(true);
        \Illuminate\Support\Facades\Auth::setUser($actor);
        $request=\Illuminate\Http\Request::create('/admin/commision-voucher/create','POST',[
            'voucher_number'=>'2','date'=>'2026-12-01','description'=>'Test automatic booking commission','booking_agreement_id'=>1,
            'commission_amount'=>'15.00','accounts'=>[30,30],'sub_accounts'=>[105,105],
            'debit'=>['15.00','0.00'],'credit'=>['0.00','15.00'],
        ],['selected_action'=>'1'],[],['HTTP_ACCEPT'=>'application/json']);
        $request->setRouteResolver(fn()=>app('router')->getRoutes()->getByName('commision.voucher.store'));
        app()->instance('request',$request);
        $controller=app(\App\Http\Controllers\CommissionVoucherController::class);
        $request->request->remove('commission_amount');
        try{$controller->store($request);self::fail('Old account arrays cannot bypass a booking commission amount');}
        catch(\Illuminate\Validation\ValidationException $e){self::assertArrayHasKey('commission_amount',$e->errors());}
        $request->merge(['commission_amount'=>'15.00']);
        $response=$controller->store($request);
        self::assertSame(201,$response->getStatusCode());
        $second=$response->getData()->voucher_id;
        self::assertEquals([106,105],DB::table('commision_voucher_details')->where('commision_voucher_id',$second)->orderBy('id')->pluck('account_id')->all());

        $summary=app(\App\Services\Booking\CommissionAgreementSummary::class);
        $state=$summary->read(1,1)['evidence'];
        self::assertSame('25.00',$state['created']);self::assertSame('25.00',$state['remaining']);
        self::assertSame('0.00',$state['available']);
        $report=app(\App\Services\Dashboard\PaymentOutstandingReport::class);
        self::assertSame('15.00',$report->report(1)[0]['reserved']);
        self::assertSame('437.50',$report->customers(1)[0]['outstanding']);
        $posted=DB::table('ledgers')->where('type','CV')->where('is_active',1)->get()->toArray();
        Schema::table('daily_voucher_approvals',function(Blueprint $t){$t->integer('decided_by')->nullable();$t->dateTime('decided_at')->nullable();$t->string('rejection_reason')->nullable();$t->timestamps();});
        Schema::create('daily_voucher_approval_events',function(Blueprint $t){$t->id();$t->integer('approval_id');$t->string('event');$t->integer('actor_id');$t->string('remarks')->nullable();$t->timestamps();});
        $approval=DB::table('daily_voucher_approvals')->insertGetId(['project_id'=>1,'voucher_type'=>'CV','source_table'=>'commision_vouchers','source_id'=>$second,'status'=>'pending']);
        $cancel=app(\App\Services\Booking\CancelledBookingCommission::class);
        DB::table('bookings')->where('id',1)->update(['cancel_status'=>'1','cancel_posted_at'=>now()]);
        $deleteRequest=\Illuminate\Http\Request::create('/admin/commision-voucher/'.$second,'DELETE',['operation'=>'delete_draft'],['selected_action'=>'1'],[],['HTTP_ACCEPT'=>'application/json']);
        $deleteRequest->setRouteResolver(fn()=>app('router')->getRoutes()->getByName('commision.voucher.delete'));
        app()->instance('request',$deleteRequest);
        $deleted=$controller->destroy($second);
        self::assertSame(200,$deleted->getStatusCode());

        self::assertNotNull(DB::table('commision_vouchers')->where('id',$second)->value('deleted_at'));
        self::assertNull(DB::table('commision_vouchers')->where('id',$first)->value('deleted_at'));
        self::assertEquals($posted,DB::table('ledgers')->where('type','CV')->where('is_active',1)->get()->toArray());
        self::assertSame('0.00',$report->report(1)[0]['reserved']);
        self::assertSame(['Archived','Posted (verified)'],array_column($summary->read(1,1)['rows'],'state'));
        self::assertSame([],$cancel->candidates(1,1));
        self::assertSame('rejected',DB::table('daily_voucher_approvals')->where('id',$approval)->value('status'));
        self::assertStringContainsString('cancelled',DB::table('daily_voucher_approvals')->where('id',$approval)->value('rejection_reason'));
        DB::transaction(fn()=>$cancel->releaseAll(1,1,7));
        self::assertSame(1,DB::table('daily_voucher_approval_events')->count());
        self::assertSame(1,DB::table('booking_edit_audits')->where('operation','cancelled_booking_cv_withdrawn')->count());
        try{$reservation->automaticLines(1,1,'1.00');self::fail('Cancelled booking accepted');}
        catch(\DomainException $e){self::assertSame('BOOKING_NOT_ELIGIBLE',$e->getMessage());}
        try{$cancel->release(1,1,$first,7);self::fail('Posted commission archived');}
        catch(\DomainException $e){self::assertSame('CV_CANCELLED_DRAFT_RECONCILIATION_REQUIRED',$e->getMessage());}
        self::assertEquals($posted,DB::table('ledgers')->where('type','CV')->where('is_active',1)->get()->toArray());
    }

    public function test_dealer_commission_multiple_payment_allocations_are_atomic():void
    {
        $booking=$this->prepare();$this->commissionSchema();$this->bankSchema();
        $booking->forceFill(['lifecycle_status'=>'approved','final_booking_number'=>'BK-1-00000001',
            'dicount_value'=>'0.00','agreement_details'=>['dealer_commission_policy'=>['threshold'=>'20.0000']]]);
        DB::table('bookings')->insert(array_intersect_key($booking->getAttributes(),array_flip([
            'id','project_id','customer_id','plot_id','total_price','booking_date','status','cancel_status','lifecycle_status',
            'final_booking_number','dicount_value','agreement_details'])));
        $source=$this->source('Bo','sale',500,0);
        $this->journal('BOOKING-1',[[104,500,0],[103,0,500]],$source);
        DB::table('dealers')->insert(['id'=>1,'project_id'=>1,'project_head_subhead_id'=>105]);
        DB::table('booking_dealer_agreements')->insert(['id'=>1,'booking_id'=>1,'dealer_id'=>1,'agreed_amount'=>50]);
        $eligibility=app(\App\Services\Booking\DealerCommissionEligibility::class);
        $workflow=app(\App\Services\Finance\CommissionDraftWorkflow::class);
        $lines=fn(string $amount)=>[
            ['account_id'=>103,'debit'=>$amount,'credit'=>'0.00','description'=>'Commission expense'],
            ['account_id'=>105,'debit'=>'0.00','credit'=>$amount,'description'=>'Dealer credit','booking_dealer_agreement_id'=>1],
        ];
        $reject=function(callable $action,string $message):void{
            try{$action();self::fail('Expected rejection: '.$message);}
            catch(\DomainException $e){self::assertSame($message,$e->getMessage());}
        };
        self::assertSame('0.00',$eligibility->estimate(1,1)['available']);
        $reject(fn()=>$workflow->createDraft(1,'1','2026-12-01',$lines('0.01'),7),'CV_COMMISSION_ELIGIBILITY_EXCEEDED');
        self::assertSame(0,DB::table('commision_vouchers')->count());
        $input=$this->movement('commission-receipt-1','50.00');
        DB::transaction(fn()=>app(FinalBookingReceipt::class)->post($booking,$input,7));
        $state=$eligibility->estimate(1,1);
        self::assertSame('50.00',$state['paid']);self::assertSame('25.00',$state['available']);
        $first=$workflow->createDraft(1,'1','2026-12-01',$lines('15.00'),7);
        $second=$workflow->createDraft(1,'1','2026-12-01',$lines('10.00'),7);

        $cvReport=fn()=>collect(app(\App\Services\Dashboard\CommissionVoucherReport::class)->report(1))->keyBy('id');
        $drafts=$cvReport();
        self::assertSame('Draft',$drafts[$first]['status']);
        self::assertSame('15.00',$drafts[$first]['reserved']);
        self::assertSame('0.00',$drafts[$first]['verified']);
        self::assertSame('10.00',$drafts[$second]['reserved']);
        $workflow->approveAndPost(1,$first,'multi-cv-first-approval',7);
        $workflow->approveAndPost(1,$second,'multi-cv-second-approval',7);
        $posted=$cvReport();
        self::assertSame('Posted',$posted[$first]['status']);
        self::assertSame('15.00',$posted[$first]['verified']);
        self::assertSame('10.00',$posted[$second]['verified']);
        self::assertSame('0.00',$posted[$first]['reserved']);
        self::assertSame([],$posted[$first]['issues']);
        self::assertCount(2,$posted[$first]['details']);
        (require database_path('migrations/2026_12_06_210000_create_dealer_commission_payment_allocations.php'))->up();
        (require database_path('migrations/2026_12_06_220000_create_dealer_commission_payment_releases.php'))->up();
        $service=app(\App\Services\Finance\DealerCommissionPaymentAllocation::class);
        $report=fn()=>app(\App\Services\Finance\DealerCommissionLedger::class)->report(1,1);
        $assertReport=function(string $paid,string $pending,string $held,string $available)use($report){
            $data=$report();
            self::assertSame('25.00',$data['totals']['credit']);
            self::assertSame($paid,$data['totals']['posted']);
            self::assertSame(bcsub('25.00',$paid,2),$data['totals']['outstanding']);
            self::assertSame($pending,$data['totals']['pending']);
            self::assertSame($held,$data['totals']['held']);
            self::assertSame($available,$data['totals']['available']);
            self::assertSame($held==='0.00',$data['complete']);
            if($data['complete'])self::assertSame('0.00',$data['difference']);
            self::assertCount(2,$data['credits']);
            $paymentRows=app(\App\Services\Dashboard\PaymentOutstandingReport::class)->report(1);
            self::assertCount(1,$paymentRows);
            foreach($data['totals'] as $key=>$amount)self::assertSame($amount,$paymentRows[0][$key]);
            self::assertSame($data['complete'],$paymentRows[0]['complete']);
            self::assertCount(count($data['payments']),$paymentRows[0]['payments']);
            self::assertSame(array_column($data['payments'],'status'),array_column($paymentRows[0]['payments'],'status'));

            $dashboard=app(\App\Services\Dashboard\BookingDealerMetrics::class)->report(1);
            foreach(['approved'=>'credit','paid'=>'posted','outstanding'=>'outstanding','available'=>'available','pending'=>'pending','held'=>'held'] as $metric=>$source)
                self::assertSame($data['totals'][$source],$dashboard['totals'][$metric]);
            self::assertSame('500.00',$dashboard['totals']['sale']);
            self::assertSame('50.00',$dashboard['totals']['recovery']);
            self::assertSame('450.00',$dashboard['totals']['customer_due']);
            self::assertSame('50.00',$dashboard['totals']['agreed']);
            self::assertCount(12,$dashboard['monthly']);
            $customers=app(\App\Services\Dashboard\CustomerWiseReport::class)->report(1);
            self::assertCount(1,$customers);
            self::assertSame('Test Customer',$customers[0]['name']);
            self::assertSame(8,$customers[0]['id']);
            self::assertSame($dashboard['totals']['sale'],$customers[0]['sale']);
            self::assertSame($dashboard['totals']['recovery'],$customers[0]['recovery']);
            self::assertSame($dashboard['totals']['customer_due'],$customers[0]['outstanding']);
            self::assertSame('0.00',$customers[0]['excess']);
            self::assertSame(0,$customers[0]['incomplete']);
            self::assertCount(1,$customers[0]['details']);
            $plots=app(\App\Services\Dashboard\PlotSaleReport::class)->report(1);
            self::assertCount(1,$plots);
            self::assertSame('A-9',$plots[0]['name']);
            self::assertSame('Sold',$plots[0]['status']);
            self::assertSame($customers[0]['sale'],$plots[0]['sale']);
            self::assertSame($customers[0]['recovery'],$plots[0]['recovery']);
            self::assertSame($customers[0]['outstanding'],$plots[0]['outstanding']);
            self::assertSame([],$plots[0]['issues']);
            $dealerRows=app(\App\Services\Dashboard\DealerWiseReport::class)->report(1);
            self::assertCount(1,$dealerRows);
            self::assertFalse(Schema::hasColumn('dealers','code'));
            self::assertSame('DLR-0000001',$dealerRows[0]['code']);
            foreach($data['totals'] as $key=>$amount)self::assertSame($amount,$dealerRows[0][$key]);
            self::assertSame('50.00',$dealerRows[0]['agreed']);
            self::assertSame(1,$dealerRows[0]['bookings']);
            self::assertSame(1,$dealerRows[0]['agreements']);
            self::assertSame($data['complete'],$dealerRows[0]['complete']);
            self::assertSame($held==='0.00'?0:1,$dashboard['dealer_incomplete']);
            $cvRows=app(\App\Services\Dashboard\CommissionVoucherReport::class)->report(1);
            $verified=array_reduce($cvRows,fn($sum,$row)=>bcadd($sum,$row['verified'],2),'0.00');
            self::assertSame($dashboard['totals']['approved'],$verified);
            self::assertSame($dashboard['totals']['paid'],$paymentRows[0]['posted']);
            self::assertSame($dashboard['totals']['available'],$paymentRows[0]['available']);


        };
        $assertReport('0.00','0.00','0.00','25.00');
        $detail=fn($voucher)=>(int)DB::table('commision_voucher_details')->where('commision_voucher_id',$voucher)->where('account_id',105)->whereNull('deleted_at')->value('id');
        $a=$detail($first);$b=$detail($second);
        $pay=function(string $amount,array $rows,string $series='DR')use($service):int{
            return DB::transaction(function()use($service,$amount,$rows,$series){
                $id=DB::table('customer_ledger')->insertGetId([
                    'project_id'=>1,'transaction_type'=>$series==='BOP'?'CP':'DR','payment_type'=>$series==='BOP'?2:1,'type_id'=>99,
                    'date'=>'2026-12-01','amount_in'=>0,'amount_out'=>$amount,'is_active'=>1,'is_approve'=>1,
                ]);
                $legs=$series==='BOP'?[[105,$amount,0],[101,0,$amount]]:[[102,0,$amount],[105,$amount,0]];
                foreach($legs as [$account,$dr,$cr])DB::table('ledgers')->insert([
                    'customer_ledger_id'=>$id,'type'=>$series,'type_id'=>99,'voucher_number'=>99,
                    'project_head_subheads_id'=>$account,'amount_in'=>$dr,'amount_out'=>$cr,'is_active'=>1,
                ]);
                if($series==='BOP')DB::table('finance_bank_voucher_allocations')->insert([
                    'project_id'=>1,'source_method'=>'online','source_id'=>82,'voucher_type'=>'BOP',
                    'voucher_id'=>$id,'bank_account_id'=>1,'amount'=>$amount,'allocated_by'=>7,'allocated_at'=>now(),
                ]);
                $service->allocateMany(1,1,$id,$series,$amount,$rows,7);
                return $id;
            });
        };
        $row=fn($id,$amount)=>['detail_id'=>$id,'amount'=>$amount];
        $id=$pay('12.34',[$row($a,'7.23'),$row($b,'5.11')]);
        $stored=DB::table($service::TABLE)->where('customer_ledger_id',$id)->orderBy('id')->get();
        self::assertCount(2,$stored);
        self::assertSame([$a,$b],$stored->pluck('commision_voucher_detail_id')->map(fn($id)=>(int)$id)->all());
        self::assertSame(1,$stored->pluck('dealer_ledger_id')->unique()->count());
        self::assertSame('7.77',DB::transaction(fn()=>$service->available(1,1,$a))['available']);
        self::assertSame('4.89',DB::transaction(fn()=>$service->available(1,1,$b))['available']);
        $assertReport('12.34','0.00','0.00','12.66');
        $count=DB::table('customer_ledger')->count();$legs=DB::table('ledgers')->count();
        $reject(fn()=>$pay('2.00',[$row($a,'1.00'),$row($a,'1.00')]),'Duplicate or invalid commission credit.');
        $reject(fn()=>$pay('2.01',[$row($a,'1.00'),$row($b,'1.00')]),'Allocated total must equal payment amount.');
        $reject(fn()=>$pay('5.90',[$row($a,'1.00'),$row($b,'4.90')]),'Payment exceeds remaining approved commission credit.');
        self::assertSame($count,DB::table('customer_ledger')->count());
        self::assertSame($legs,DB::table('ledgers')->count());
        self::assertSame(2,DB::table($service::TABLE)->count());
        $bankId=$pay('12.66',[$row($a,'7.77'),$row($b,'4.89')],'BOP');
        self::assertSame([], $service->options(1,1));
        self::assertSame('25.00',$eligibility->estimate(1,1)['approved']);
        self::assertSame(4,DB::table($service::TABLE)->count());
        $assertReport('25.00','0.00','0.00','0.00');
        // Production direct posting uses active source/legs with is_approve=0
        // and no approval record. Verify both series without rewriting history.
        DB::table('customer_ledger')->whereIn('id',[$id,$bankId])->update(['is_approve'=>0]);
        $assertReport('25.00','0.00','0.00','0.00');
        self::assertSame(2,DB::table('customer_ledger')->whereIn('id',[$id,$bankId])->where('is_approve',0)->count());
        DB::table('customer_ledger')->whereIn('id',[$id,$bankId])->update(['is_approve'=>1]);
        // Pending allocation reserves capacity but is not a posted payment.
        foreach([$id=>'DR',$bankId=>'BOP'] as $paymentId=>$series){
            DB::transaction(function()use($service,$paymentId,$series,$a,$assertReport){
                DB::table('customer_ledger')->where('id',$paymentId)->update(['is_active'=>0,'is_approve'=>0]);
                DB::table('ledgers')->where('customer_ledger_id',$paymentId)->update(['is_active'=>0]);
                $approval=DB::table('daily_voucher_approvals')->insertGetId([
                    'project_id'=>1,'source_table'=>'customer_ledger','source_id'=>$paymentId,
                    'voucher_type'=>$series,'status'=>'pending',
                ]);
                $state=$service->available(1,1,$a);
                self::assertSame($series==='DR'?'7.23':'7.77',$state['pending']);
                self::assertSame($series==='DR'?'7.77':'7.23',$state['posted']);
                self::assertSame('0.00',$state['available']);
                $assertReport($series==='DR'?'12.66':'12.34',$series==='DR'?'12.34':'12.66','0.00','0.00');
                $service->assertPendingApproval(1,$paymentId,$series);
                $allocation=DB::table($service::TABLE)->where('customer_ledger_id',$paymentId)->first();
                DB::table($service::TABLE)->where('id',$allocation->id)->update(['amount'=>'0.01']);
                try{
                    $service->assertPendingApproval(1,$paymentId,$series);
                    self::fail('Tampered allocation must not post.');
                }catch(\DomainException $e){self::assertSame('Commission payment amount mismatch.',$e->getMessage());}
                DB::table($service::TABLE)->where('id',$allocation->id)->update(['amount'=>$allocation->amount]);
                DB::table('daily_voucher_approvals')->where('id',$approval)->update(['status'=>'rejected']);
                $state=$service->available(1,1,$a);
                self::assertSame('0.00',$state['pending']);
                self::assertSame('0.00',$state['held']);
                self::assertSame($series==='DR'?'7.23':'7.77',$state['available']);
                $assertReport($series==='DR'?'12.66':'12.34','0.00','0.00',$series==='DR'?'12.34':'12.66');
                DB::table('daily_voucher_approvals')->where('id',$approval)->update(['status'=>'approved']);
                DB::table('customer_ledger')->where('id',$paymentId)->update(['is_active'=>1,'is_approve'=>1]);
                DB::table('ledgers')->where('customer_ledger_id',$paymentId)->update(['is_active'=>1]);
                self::assertSame('15.00',$service->available(1,1,$a)['posted']);
            });
        }
        foreach([$id,$bankId] as $paymentId){
            DB::transaction(function()use($service,$paymentId,$reject){
                $before=$service->correctionEvidence(1,$paymentId);
                $next=$before;$next['description']='Corrected payment narration';
                $bad=$next;$bad['debit']='0.01';
                $reject(fn()=>$service->applyMetadataCorrection(1,$paymentId,$before,$bad),
                    'Allocated payment financial fields are protected; use allocation-aware reversal and replacement.');
                $service->applyMetadataCorrection(1,$paymentId,$before,$next);
                $after=$service->correctionEvidence(1,$paymentId);
                self::assertSame($before['commission_allocations'],$after['commission_allocations']);
                self::assertSame($before['debit'],$after['debit']);
                self::assertSame($before['bank_allocation'],$after['bank_allocation']);
                self::assertSame('Corrected payment narration',$after['description']);
                $reject(fn()=>$service->applyMetadataCorrection(1,$paymentId,$before,$next),
                    'Commission payment evidence changed while correction was pending.');
            });
        }

        Schema::table('customer_ledger',fn(Blueprint $t)=>$t->string('delete_reason')->nullable());
        Schema::table('ledgers',fn(Blueprint $t)=>$t->string('delete_reason')->nullable());
        $reject(fn()=>DB::transaction(fn()=>$service->assertPendingRejection(1,$id)),
            'Commission payment rejection requires inactive posting evidence.');
        DB::table('daily_voucher_approvals')->where('source_id',$id)->where('source_table','customer_ledger')->update(['status'=>'pending']);
        $reject(fn()=>$service->voidCash(1,$id,7,'Pending correction'),'Decide pending approval before release.');
        DB::table('daily_voucher_approvals')->where('source_id',$id)->where('source_table','customer_ledger')->update(['status'=>'approved']);
        self::assertSame(0,DB::table($service::RELEASES)->count());
        $release=$service->voidCash(1,$id,7,'Duplicate cash payment');
        self::assertGreaterThan(0,$release);
        self::assertSame('7.23',DB::transaction(fn()=>$service->available(1,1,$a))['available']);
        self::assertSame('5.11',DB::transaction(fn()=>$service->available(1,1,$b))['available']);
        self::assertSame(4,DB::table($service::TABLE)->count());
        self::assertSame(0,DB::table('ledgers')->where('customer_ledger_id',$id)->where('is_active',1)->count());
        $reject(fn()=>$service->voidCash(1,$id,7,'Duplicate cash payment'),'Commission payment already released.');
        $assertReport('12.66','0.00','0.00','12.34');
        // Exercise the production BOP release service with full custody evidence.
        Schema::create('project_voucher_display_numbers',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->string('source_kind');$t->integer('source_id');
            $t->string('series');$t->string('display_number');
        });
        DB::table('project_voucher_display_numbers')->insert(['project_id'=>1,'source_kind'=>'customer_ledger',
            'source_id'=>$bankId,'series'=>'BOP','display_number'=>'BOP-99']);
        Schema::create('finance_online_intakes',function(Blueprint $t){$t->id();$t->integer('project_id');});
        DB::table('finance_online_intakes')->insert(['id'=>82,'project_id'=>1]);
        Schema::table('finance_bank_voucher_allocation_releases',function(Blueprint $t){
            foreach(['project_id','source_id','voucher_id','released_by'] as $f)$t->integer($f);
            foreach(['source_method','voucher_type','action','reason'] as $f)$t->string($f);
            $t->decimal('amount',15,2);$t->timestamp('released_at');$t->timestamps();
        });
        $bankRelease=app(\App\Services\Finance\BankVoucherAllocationRelease::class)
            ->release(1,$bankId,7,'Duplicate bank payment');
        self::assertSame('posted_void_release',$bankRelease['action']);
        self::assertSame('15.00',DB::transaction(fn()=>$service->available(1,1,$a))['available']);
        self::assertSame('10.00',DB::transaction(fn()=>$service->available(1,1,$b))['available']);
        self::assertSame(2,DB::table($service::RELEASES)->count());
        self::assertSame(1,DB::table('finance_bank_voucher_allocation_releases')->count());
        self::assertSame(0,DB::table('ledgers')->where('customer_ledger_id',$bankId)->where('is_active',1)->count());
        $reject(fn()=>app(\App\Services\Finance\BankVoucherAllocationRelease::class)
            ->release(1,$bankId,7,'Repeated bank release'),'Allocation already released. Repeated release is blocked.');
        $assertReport('0.00','0.00','0.00','25.00');
        $replacement=$pay('7.23',[$row($a,'7.23')]);
        self::assertGreaterThan(0,$replacement);
        self::assertSame('7.77',DB::transaction(fn()=>$service->available(1,1,$a))['available']);
        $rejectedBank=$pay('2.00',[$row($a,'2.00')],'BOP');
        DB::table('customer_ledger')->where('id',$rejectedBank)->update(['type_id'=>100,'is_active'=>0,'is_approve'=>0]);
        DB::table('ledgers')->where('customer_ledger_id',$rejectedBank)->update(['type_id'=>100,'voucher_number'=>100,'is_active'=>0]);
        DB::table('project_voucher_display_numbers')->insert(['project_id'=>1,'source_kind'=>'customer_ledger',
            'source_id'=>$rejectedBank,'series'=>'BOP','display_number'=>'BOP-100']);
        DB::table('daily_voucher_approvals')->insert(['project_id'=>1,'source_table'=>'customer_ledger',
            'source_id'=>$rejectedBank,'voucher_type'=>'BOP','status'=>'rejected']);
        self::assertSame('7.77',DB::transaction(fn()=>$service->available(1,1,$a))['available']);
        $rejectedRelease=app(\App\Services\Finance\BankVoucherAllocationRelease::class)
            ->release(1,$rejectedBank,7,'Release rejected bank claim');
        self::assertSame('rejected_release',$rejectedRelease['action']);
        self::assertSame('7.77',DB::transaction(fn()=>$service->available(1,1,$a))['available']);
        self::assertSame(3,DB::table($service::RELEASES)->count());
        $reject(fn()=>DB::transaction(fn()=>$service->assertPendingApproval(1,$rejectedBank,'BOP')),
            'Released commission payment cannot be approved.');
        $assertReport('7.23','0.00','0.00','17.77');
        $data=$report();
        self::assertCount(6,$data['payments']);
        self::assertCount(5,array_filter($data['payments'],fn($p)=>$p['status']==='released'));
        // Generic active account movements must not be inferred as CV allocations.
        DB::table('ledgers')->insert(['project_head_subheads_id'=>105,'type'=>'JV','amount_in'=>3,'amount_out'=>0,'is_active'=>1]);
        $data=$report();
        self::assertSame('17.77',$data['totals']['outstanding']);
        self::assertSame('14.77',$data['ledger_balance']);
        self::assertSame('-3.00',$data['difference']);
        // Tamper a source to demonstrate held funds and incomplete reconciliation.
        DB::table('customer_ledger')->where('id',$replacement)->update(['is_approve'=>0]);
        $data=$report();
        self::assertTrue($data['complete']);
        self::assertSame('7.23',$data['totals']['posted']);
        // A pending approval with active legs and no metadata snapshot is invalid.
        DB::table('daily_voucher_approvals')->insert(['project_id'=>1,'source_table'=>'customer_ledger',
            'source_id'=>$replacement,'voucher_type'=>'DR','status'=>'pending']);
        $data=$report();
        self::assertFalse($data['complete']);
        self::assertNull($data['difference']);
        self::assertSame('7.23',$data['totals']['held']);
        self::assertSame('17.77',$data['totals']['available']);
        self::assertNotEmpty($data['issues']);
        try{
            app(\App\Services\Finance\DealerCommissionLedger::class)->report(2,1);
            self::fail('Foreign dealer report must not be accessible.');
        }catch(\Illuminate\Database\RecordNotFoundException $e){self::assertTrue(true);}
    }

    public function test_dealer_commission_payment_allocation_exact_credit_and_rollback():void
    {
        $booking=$this->prepare();$this->commissionSchema();
        $booking->forceFill(['lifecycle_status'=>'approved','final_booking_number'=>'BK-1-00000001',
            'dicount_value'=>'0.00','agreement_details'=>['dealer_commission_policy'=>['threshold'=>'20.0000']]]);
        DB::table('bookings')->insert(array_intersect_key($booking->getAttributes(),array_flip([
            'id','project_id','customer_id','plot_id','total_price','booking_date','status','cancel_status','lifecycle_status',
            'final_booking_number','dicount_value','agreement_details'])));
        $source=$this->source('Bo','sale',500,0);
        $this->journal('BOOKING-1',[[104,500,0],[103,0,500]],$source);
        DB::table('dealers')->insert(['id'=>1,'project_id'=>1,'project_head_subhead_id'=>105]);
        DB::table('booking_dealer_agreements')->insert(['id'=>1,'booking_id'=>1,'dealer_id'=>1,'agreed_amount'=>50]);
        $eligibility=app(\App\Services\Booking\DealerCommissionEligibility::class);
        $workflow=app(\App\Services\Finance\CommissionDraftWorkflow::class);
        $lines=fn(string $amount)=>[
            ['account_id'=>103,'debit'=>$amount,'credit'=>'0.00','description'=>'Commission expense'],
            ['account_id'=>105,'debit'=>'0.00','credit'=>$amount,'description'=>'Dealer credit','booking_dealer_agreement_id'=>1],
        ];
        $reject=function(callable $action,string $message):void{
            try{$action();self::fail('Expected rejection: '.$message);}
            catch(\DomainException $e){self::assertSame($message,$e->getMessage());}
        };
        self::assertSame('0.00',$eligibility->estimate(1,1)['available']);
        $reject(fn()=>$workflow->createDraft(1,'1','2026-12-01',$lines('0.01'),7),'CV_COMMISSION_ELIGIBILITY_EXCEEDED');
        self::assertSame(0,DB::table('commision_vouchers')->count());
        $input=$this->movement('commission-receipt-1','50.00');
        DB::transaction(fn()=>app(FinalBookingReceipt::class)->post($booking,$input,7));
        $state=$eligibility->estimate(1,1);
        self::assertSame('50.00',$state['paid']);self::assertSame('25.00',$state['available']);
        $first=$workflow->createDraft(1,'1','2026-12-01',$lines('15.00'),7);
        $second=$workflow->createDraft(1,'1','2026-12-01',$lines('10.00'),7);
        $firstNumber=(int)DB::table('commision_vouchers')->where('id',$first)->value('voucher_number');
        $secondNumber=(int)DB::table('commision_vouchers')->where('id',$second)->value('voucher_number');
        self::assertGreaterThan($firstNumber,$secondNumber);
        // A stale preview and even a correctly guessed central key cannot
        // authorize a pending request or reactivate a rejected reservation.
        $approval=DB::table('daily_voucher_approvals')->insertGetId([
            'project_id'=>1,'source_table'=>'commision_vouchers','source_id'=>$second,
            'voucher_type'=>'CV','status'=>'pending',
        ]);
        $reject(fn()=>$workflow->approveAndPost(1,$second,'commission_approval_'.$approval.'_'.$second,7),'CV_CENTRAL_APPROVAL_REQUIRED');
        self::assertSame('draft',DB::table('commision_vouchers')->where('id',$second)->value('status'));
        DB::table('daily_voucher_approvals')->where('id',$approval)->update(['status'=>'rejected']);
        $reject(fn()=>$workflow->approveAndPost(1,$second,'commission_approval_'.$approval.'_'.$second,7),'CV_REJECTED_APPROVAL');
        self::assertSame('draft',DB::table('commision_vouchers')->where('id',$second)->value('status'));
        self::assertSame(0,DB::table('finance_posting_commission_sources')->count());
        // Remove only this synthetic approval fixture before the existing
        // cancellation/history scenario; production approval history is retained.
        DB::table('daily_voucher_approvals')->where('id',$approval)->delete();
        self::assertSame('25.00',$eligibility->estimate(1,1)['pending']);
        $reject(fn()=>$workflow->createDraft(1,'3','2026-12-01',$lines('0.01'),7),'CV_COMMISSION_ELIGIBILITY_EXCEEDED');
        self::assertSame(0,DB::table('ledgers')->where('type','CV')->where('is_active',1)->count());
        $summary=app(\App\Services\Booking\CommissionAgreementSummary::class);
        $before=$summary->read(1,1);
        self::assertSame('25.00',$before['evidence']['pending']);
        self::assertSame(2,$before['total']);
        self::assertSame(['Reserved (verified)','Reserved (verified)'],array_column($before['rows'],'state'));
        $workflow->cancelDraft(1,$second);
        self::assertSame('10.00',$eligibility->estimate(1,1)['available']);
        $after=$summary->read(1,1);
        self::assertSame('10.00',$after['evidence']['available']);
        self::assertSame(['Archived','Reserved (verified)'],array_column($after['rows'],'state'));
        $batch=$workflow->approveAndPost(1,$first,'combined-commission-approval-1',7);
        self::assertSame($batch,$workflow->approveAndPost(1,$first,'combined-commission-approval-1',7));
        $state=$eligibility->estimate(1,1);
        self::assertSame('15.00',$state['approved']);self::assertSame('0.00',$state['pending']);
        self::assertSame('10.00',$state['available']);
        $posted=$summary->read(1,1);
        self::assertSame(['Archived','Posted (verified)'],array_column($posted['rows'],'state'));
        self::assertSame('15.00',$posted['evidence']['approved']);
        try{$summary->read(2,1);self::fail('Foreign project agreement exposed');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){self::assertSame(404,$e->getStatusCode());}

        (require database_path('migrations/2026_12_06_210000_create_dealer_commission_payment_allocations.php'))->up();
        $service=app(\App\Services\Finance\DealerCommissionPaymentAllocation::class);
        $detail=(int)DB::table('commision_voucher_details')->where('commision_voucher_id',$first)
            ->where('account_id',105)->whereNull('deleted_at')->value('id');
        $pay=function(string $amount,bool $wrong=false)use($service,$detail):int{
            return DB::transaction(function()use($service,$detail,$amount,$wrong){
                $id=DB::table('customer_ledger')->insertGetId([
                    'project_id'=>1,'transaction_type'=>'DR','payment_type'=>1,'type_id'=>99,
                    'date'=>'2026-12-01','amount_in'=>0,'amount_out'=>$amount,'is_active'=>1,'is_approve'=>1,
                ]);
                foreach([[103,$wrong?$amount:0,$wrong?0:$amount],[105,$wrong?0:$amount,$wrong?$amount:0]] as [$account,$dr,$cr]){
                    DB::table('ledgers')->insert(['customer_ledger_id'=>$id,'type'=>'DR','type_id'=>99,
                        'voucher_number'=>99,'project_head_subheads_id'=>$account,'amount_in'=>$dr,'amount_out'=>$cr,'is_active'=>1]);
                }
                $service->allocate(1,1,$detail,$id,'DR',$amount,7);
                return $id;
            });
        };
        self::assertSame('15.00',DB::transaction(fn()=>$service->available(1,1,$detail))['available']);
        $id=$pay('7.25');
        $record=DB::table($service::TABLE)->where('customer_ledger_id',$id)->first();
        self::assertSame($detail,(int)$record->commision_voucher_detail_id);
        self::assertSame(105,(int)DB::table('ledgers')->where('id',$record->dealer_ledger_id)->value('project_head_subheads_id'));
        self::assertSame('7.75',DB::transaction(fn()=>$service->available(1,1,$detail))['available']);
        $count=DB::table('customer_ledger')->count();
        $reject(fn()=>$pay('7.76'),'Payment exceeds remaining approved commission credit.');
        $reject(fn()=>$pay('1.00',true),'Commission payment ledger evidence does not match allocation.');
        self::assertSame($count,DB::table('customer_ledger')->count());
        self::assertSame(1,DB::table($service::TABLE)->count());
        $reject(fn()=>DB::transaction(fn()=>$service->available(2,1,$detail)),'Select an approved, attributed dealer commission credit.');
        $reject(fn()=>DB::transaction(fn()=>$service->available(1,999,$detail)),'Select an approved, attributed dealer commission credit.');
        $reject(fn()=>$service::assertPaymentMutable(1,$id),'Allocated commission payment requires an allocation-aware correction or reversal.');
        $reject(fn()=>$service::assertCommissionMutable(1,$first),'Commission has payment allocations; reconcile payments before correction or reversal.');
        $pay('7.75');
        self::assertSame('0.00',DB::transaction(fn()=>$service->available(1,1,$detail))['available']);
        self::assertSame([], $service->options(1,1));
        self::assertSame('15.00',$eligibility->estimate(1,1)['approved']);
    }

    public function test_dealer_commission_combined_receipt_reservation_posting_correction_and_release():void
    {
        $booking=$this->prepare();$this->commissionSchema();
        $booking->forceFill(['lifecycle_status'=>'approved','final_booking_number'=>'BK-1-00000001',
            'dicount_value'=>'0.00','agreement_details'=>['dealer_commission_policy'=>['threshold'=>'20.0000']]]);
        DB::table('bookings')->insert(array_intersect_key($booking->getAttributes(),array_flip([
            'id','project_id','customer_id','plot_id','total_price','booking_date','status','cancel_status','lifecycle_status',
            'final_booking_number','dicount_value','agreement_details'])));
        $source=$this->source('Bo','sale',500,0);
        $this->journal('BOOKING-1',[[104,500,0],[103,0,500]],$source);
        DB::table('dealers')->insert(['id'=>1,'project_id'=>1,'project_head_subhead_id'=>105]);
        DB::table('booking_dealer_agreements')->insert(['id'=>1,'booking_id'=>1,'dealer_id'=>1,'agreed_amount'=>50]);
        $eligibility=app(\App\Services\Booking\DealerCommissionEligibility::class);
        $workflow=app(\App\Services\Finance\CommissionDraftWorkflow::class);
        $lines=fn(string $amount)=>[
            ['account_id'=>103,'debit'=>$amount,'credit'=>'0.00','description'=>'Commission expense'],
            ['account_id'=>105,'debit'=>'0.00','credit'=>$amount,'description'=>'Dealer credit','booking_dealer_agreement_id'=>1],
        ];
        $reject=function(callable $action,string $message):void{
            try{$action();self::fail('Expected rejection: '.$message);}
            catch(\DomainException $e){self::assertSame($message,$e->getMessage());}
        };
        self::assertSame('0.00',$eligibility->estimate(1,1)['available']);
        $reject(fn()=>$workflow->createDraft(1,'1','2026-12-01',$lines('0.01'),7),'CV_COMMISSION_ELIGIBILITY_EXCEEDED');
        self::assertSame(0,DB::table('commision_vouchers')->count());
        $input=$this->movement('commission-receipt-1','50.00');
        DB::transaction(fn()=>app(FinalBookingReceipt::class)->post($booking,$input,7));
        $state=$eligibility->estimate(1,1);
        self::assertSame('50.00',$state['paid']);self::assertSame('25.00',$state['available']);
        $first=$workflow->createDraft(1,'1','2026-12-01',$lines('15.00'),7);
        $second=$workflow->createDraft(1,'1','2026-12-01',$lines('10.00'),7);
        $firstNumber=(int)DB::table('commision_vouchers')->where('id',$first)->value('voucher_number');
        $secondNumber=(int)DB::table('commision_vouchers')->where('id',$second)->value('voucher_number');
        self::assertGreaterThan($firstNumber,$secondNumber);
        // A stale preview and even a correctly guessed central key cannot
        // authorize a pending request or reactivate a rejected reservation.
        $approval=DB::table('daily_voucher_approvals')->insertGetId([
            'project_id'=>1,'source_table'=>'commision_vouchers','source_id'=>$second,
            'voucher_type'=>'CV','status'=>'pending',
        ]);
        $reject(fn()=>$workflow->approveAndPost(1,$second,'commission_approval_'.$approval.'_'.$second,7),'CV_CENTRAL_APPROVAL_REQUIRED');
        self::assertSame('draft',DB::table('commision_vouchers')->where('id',$second)->value('status'));
        DB::table('daily_voucher_approvals')->where('id',$approval)->update(['status'=>'rejected']);
        $reject(fn()=>$workflow->approveAndPost(1,$second,'commission_approval_'.$approval.'_'.$second,7),'CV_REJECTED_APPROVAL');
        self::assertSame('draft',DB::table('commision_vouchers')->where('id',$second)->value('status'));
        self::assertSame(0,DB::table('finance_posting_commission_sources')->count());
        // Remove only this synthetic approval fixture before the existing
        // cancellation/history scenario; production approval history is retained.
        DB::table('daily_voucher_approvals')->where('id',$approval)->delete();
        self::assertSame('25.00',$eligibility->estimate(1,1)['pending']);
        $reject(fn()=>$workflow->createDraft(1,'3','2026-12-01',$lines('0.01'),7),'CV_COMMISSION_ELIGIBILITY_EXCEEDED');
        self::assertSame(0,DB::table('ledgers')->where('type','CV')->where('is_active',1)->count());
        $summary=app(\App\Services\Booking\CommissionAgreementSummary::class);
        $before=$summary->read(1,1);
        self::assertSame('25.00',$before['evidence']['pending']);
        self::assertSame(2,$before['total']);
        self::assertSame(['Reserved (verified)','Reserved (verified)'],array_column($before['rows'],'state'));
        $workflow->cancelDraft(1,$second);
        self::assertSame('10.00',$eligibility->estimate(1,1)['available']);
        $after=$summary->read(1,1);
        self::assertSame('10.00',$after['evidence']['available']);
        self::assertSame(['Archived','Reserved (verified)'],array_column($after['rows'],'state'));
        $batch=$workflow->approveAndPost(1,$first,'combined-commission-approval-1',7);
        self::assertSame($batch,$workflow->approveAndPost(1,$first,'combined-commission-approval-1',7));
        $state=$eligibility->estimate(1,1);
        self::assertSame('15.00',$state['approved']);self::assertSame('0.00',$state['pending']);
        self::assertSame('10.00',$state['available']);
        $posted=$summary->read(1,1);
        self::assertSame(['Archived','Posted (verified)'],array_column($posted['rows'],'state'));
        self::assertSame('15.00',$posted['evidence']['approved']);
        try{$summary->read(2,1);self::fail('Foreign project agreement exposed');}
        catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){self::assertSame(404,$e->getStatusCode());}
        $editor=app(\App\Services\Finance\CommissionApprovedVoucherEditor::class);
        $replacement=$lines('20.00');
        foreach(DB::table('commision_voucher_details')->where('commision_voucher_id',$first)->whereNull('deleted_at')->orderBy('id')->get() as $index=>$detail)
            $replacement[$index]['detail_id']=$detail->id;
        $editor->update(1,$first,'2026-12-01',$replacement,[],7);
        self::assertSame('20.00',$eligibility->estimate(1,1)['approved']);
        self::assertSame('5.00',$eligibility->estimate(1,1)['available']);
        $reject(fn()=>$editor->update(1,$first,'2026-12-01',$lines('25.01'),[],7),'CV_COMMISSION_ELIGIBILITY_EXCEEDED');
        self::assertSame('20.00',$eligibility->estimate(1,1)['approved']);
        self::assertSame(1,DB::table('finance_posting_commission_sources')->count());
        self::assertSame(2,DB::table('ledgers')->where('type','CV')->where('is_active',1)->count());
        $reject(fn()=>$eligibility->estimate(2,1),'AGREEMENT_UNAVAILABLE');
        $report=fn()=>collect(app(\App\Services\Dashboard\CommissionVoucherReport::class)->report(1))->keyBy('id');
        $beforeReverse=$report();
        self::assertSame('Posted',$beforeReverse[$first]['status']);
        self::assertSame('20.00',$beforeReverse[$first]['verified']);
        self::assertSame('Withdrawn',$beforeReverse[$second]['status']);
        $reverse=app(\App\Services\Finance\VoucherLifecycleService::class)->reverse(
            1,'commission',$first,'commission-reversal-regression-1','2026-12-02','Test reversal',7);
        $afterReverse=$report();
        self::assertSame('Reversed',$afterReverse[$first]['status']);
        self::assertSame('0.00',$afterReverse[$first]['verified']);
        self::assertSame('0.00',$afterReverse[$first]['reserved']);
        self::assertSame([],$afterReverse[$first]['issues']);
        self::assertCount(2,array_filter($afterReverse[$first]['details'],fn($line)=>$line['evidence']!=='Archived'));
        self::assertContains('Excluded from current credits',array_column($afterReverse[$first]['details'],'evidence'));

        self::assertSame('0.00',$eligibility->estimate(1,1)['approved']);
        self::assertSame('25.00',$eligibility->estimate(1,1)['available']);
        $net=DB::table('ledgers')->where('is_active',1)->where('project_head_subheads_id',105)
            ->where(fn($q)=>$q->where(fn($q)=>$q->where('type','CV')->where('type_id',$first))
                ->orWhere(fn($q)=>$q->where('type','REV')->where('type_id',$reverse)));
        self::assertSame(0,bccomp((string)$net->sum('amount_in'),(string)$net->sum('amount_out'),2));
        self::assertSame(4,$net->count()+DB::table('ledgers')->where('project_head_subheads_id',103)
            ->where('is_active',1)->where(fn($q)=>$q->where(fn($q)=>$q->where('type','CV')->where('type_id',$first))
                ->orWhere(fn($q)=>$q->where('type','REV')->where('type_id',$reverse)))->count());
        $reject(fn()=>$workflow->approveAndPost(1,$first,'combined-commission-approval-1',7),'CV_POSTING_ALREADY_REVERSED');
        DB::table('ledgers')->where('type','REV')->where('type_id',$reverse)->update(['is_active'=>0]);
        $damaged=$report();
        self::assertSame('Review required',$damaged[$first]['status']);
        self::assertSame('0.00',$damaged[$first]['verified']);
        self::assertSame('0.00',$damaged[$first]['reserved']);
        self::assertNotEmpty($damaged[$first]['issues']);

        $reject(fn()=>DB::transaction(fn()=>app(\App\Services\Finance\CommissionReversalEvidence::class)->assertVerified(1,$first,$batch)),'CV_REVERSAL_RECONCILIATION_REQUIRED');

    }

    public function test_commission_posting_exact_ledger_reconciliation_and_atomic_rollback():void
    {
        $this->prepare();$this->commissionSchema();
        $workflow=app(\App\Services\Finance\CommissionDraftWorkflow::class);
        $lines=[
            ['account_id'=>103,'debit'=>'12.34','credit'=>'0.00','description'=>'Expense'],
            ['account_id'=>105,'debit'=>'0.00','credit'=>'12.34','description'=>'Payable'],
        ];
        $id=$workflow->createDraft(1,'1','2026-12-01',$lines,7);
        $key='commission-posting-regression-1';
        $reject=function(callable $action,string $code):void{
            try{$action();self::fail('Expected rejection '.$code);}
            catch(\DomainException $e){self::assertSame($code,$e->getMessage());}
        };
        $reject(fn()=>app(\App\Services\Finance\CommissionPostingWriter::class)->post(1,$id,$key,7),'V2_CV_SOURCE_NOT_APPROVED');
        // Corrupt only the test header, leaving the balanced source details
        // and inactive ledger intact. Writer must roll back status activation.
        DB::table('commision_vouchers')->where('id',$id)->update(['total_debit'=>'12.35']);
        $reject(fn()=>$workflow->approveAndPost(1,$id,$key,7),'V2_CV_NOT_BALANCED');
        self::assertSame('draft',DB::table('commision_vouchers')->where('id',$id)->value('status'));
        self::assertSame(0,DB::table('finance_posting_commission_sources')->count());
        self::assertSame(0,DB::table('ledgers')->where('type','CV')->where('is_active',1)->count());
        DB::table('commision_vouchers')->where('id',$id)->update(['total_debit'=>'12.34']);
        $batch=$workflow->approveAndPost(1,$id,$key,7);
        self::assertSame($batch,$workflow->approveAndPost(1,$id,$key,7));
        $reject(fn()=>$workflow->approveAndPost(1,$id,'commission-posting-regression-2',7),'CV_POSTING_ALREADY_EXISTS');
        self::assertSame(1,DB::table('finance_posting_commission_sources')->where('commision_voucher_id',$id)->count());
        $actual=DB::table('finance_commission_line_sources as source')
            ->join('finance_posting_lines as line','line.id','=','source.posting_line_id')
            ->join('commision_voucher_details as detail','detail.id','=','source.commision_voucher_detail_id')
            ->join('ledgers as ledger','ledger.commision_voucher_detail_id','=','detail.id')
            ->where('line.posting_batch_id',$batch)->where('detail.commision_voucher_id',$id)
            ->where('ledger.type','CV')->where('ledger.type_id',$id)->where('ledger.is_active',1)
            ->get(['detail.account_id','line.project_head_subhead_id as posting_account','ledger.project_head_subheads_id as ledger_account',
                'detail.debit','detail.credit','line.debit as posting_debit','line.credit as posting_credit',
                'ledger.amount_in','ledger.amount_out','line.legacy_ledger_id','ledger.id as ledger_id']);
        self::assertCount(2,$actual);
        foreach($actual as $row){
            self::assertSame((int)$row->account_id,(int)$row->posting_account);
            self::assertSame((int)$row->account_id,(int)$row->ledger_account);
            self::assertSame((int)$row->ledger_id,(int)$row->legacy_ledger_id);
            self::assertSame(0,bccomp((string)$row->debit,(string)$row->posting_debit,2));
            self::assertSame(0,bccomp((string)$row->credit,(string)$row->posting_credit,2));
            self::assertSame(0,bccomp((string)$row->debit,(string)$row->amount_in,2));
            self::assertSame(0,bccomp((string)$row->credit,(string)$row->amount_out,2));
        }
        self::assertSame(0,bccomp('12.34',(string)$actual->where('account_id',105)->sum('amount_out'),2));
        self::assertSame(0,bccomp('12.34',(string)$actual->sum('amount_in'),2));
        self::assertSame(0,bccomp('12.34',(string)$actual->sum('amount_out'),2));
    }

    public function test_normal_booking_sale_narration_includes_exact_total_without_duplicate_voucher():void
    {
        $this->prepare();
        $this->commissionSchema();
        Schema::table('bookings',function(Blueprint $t){$t->integer('plot_type')->default(1);});
        Schema::table('plots',fn(Blueprint $t)=>$t->timestamps());
        Schema::table('subhead_accountings',function(Blueprint $t){
            $t->string('cnic')->nullable();$t->string('phone')->nullable();$t->integer('create_by')->nullable();$t->timestamps();
        });
        Schema::table('project_head_subheads',fn(Blueprint $t)=>$t->timestamps());
        // The actual new-sale posting path creates the buyer account.
        DB::table('project_head_subheads')->where('id',104)->delete();
        DB::table('bookings')->insert(['id'=>1,'customer_id'=>8,'project_id'=>1,'plot_id'=>9,'plot_type'=>1,'status'=>'active','cancel_status'=>'0',
            'lifecycle_status'=>'approved','booking_date'=>'2026-12-01','total_price'=>'500.25','final_booking_number'=>'BK-1-00000001']);
        $actor=new \App\Models\User();$actor->forceFill(['id'=>7,'project_id'=>1]);
        \Illuminate\Support\Facades\Auth::setUser($actor);
        $controller=app(\App\Http\Controllers\BookingController::class);
        $post=new \ReflectionMethod($controller,'postBookingSale');
        DB::transaction(fn()=>$post->invoke($controller,Booking::findOrFail(1),\App\Models\Plot::findOrFail(9),\App\Models\Lead::findOrFail(8)));
        $journal=DB::table('journal_vouchers')->where('reference','BOOKING-1')->sole();
        self::assertStringContainsString('New Booking:',(string)$journal->description);
        self::assertStringContainsString('sale value 500.25',(string)$journal->description);
        self::assertSame('500.25',bcadd((string)$journal->total_debit,'0',2));
        self::assertSame('500.25',bcadd((string)$journal->total_credit,'0',2));
        self::assertCount(2,DB::table('journal_voucher_details')->where('journal_voucher_id',$journal->id)->get());
        self::assertSame(2,DB::table('ledgers')->where('type','SV')->where('type_id',$journal->id)->where('detail','like','%sale value 500.25%')->count());
    }

    public function test_actual_resale_allocation_and_reversal_preserve_principal(): void
    {
        $booking=$this->prepare();
        $booking->forceFill(['lifecycle_status'=>'approved','total_price'=>'500.00']);
        $prior=(new Booking)->forceFill(['id'=>2,'project_id'=>1,'plot_id'=>9,'cancel_sale_amount'=>'400.00','cancel_effect'=>'give_profit','cancel_adjustment_amount'=>'30.00']);
        DB::table('subhead_accountings')->insert([['id'=>126,'name'=>'Party Profit'],['id'=>127,'name'=>'Resale Profit']]);
        DB::table('project_head_subheads')->insert([
            ['id'=>106,'project_id'=>1,'head_accounting_id'=>16,'subhead_accounting_id'=>126],
            ['id'=>107,'project_id'=>1,'head_accounting_id'=>16,'subhead_accounting_id'=>127],
        ]);
        $mappings=app(\App\Services\Finance\FinancialAccountMapping::class)->values(1);
        $mappings['booking.party_profit']=106;
        $mappings['booking.resale_profit']=107;
        DB::table('projects')->where('id',1)->update(['financial_account_mappings'=>json_encode($mappings,JSON_THROW_ON_ERROR)]);
        \Illuminate\Support\Facades\Auth::setUser((new \App\Models\User)->forceFill(['id'=>7]));
        $controller=app(\App\Http\Controllers\BookingController::class);
        $reverse=new \ReflectionMethod($controller,'reverseLifecycleResaleAllocation');
        // Simulate immutable old-era reclassification, rather than keeping
        // any production method capable of generating a second resale SV.
        [$journal,$batch]=$this->journal('RESALE-ALLOCATION-1',[[103,100,0],[106,0,30],[107,0,70]]);
        \App\Models\BookingEditAudit::create(['booking_id'=>1,'project_id'=>1,'user_id'=>7,'operation'=>'resale_allocation',
            'new_values'=>['prior_booking_id'=>2,'journal_id'=>$journal,'batch_id'=>$batch,'legs'=>[103=>['100.00','0.00'],106=>['0.00','30.00'],107=>['0.00','70.00']],'difference'=>'100.00'],
            'old_total'=>500,'new_total'=>500,'delta'=>0,'journal_voucher_id'=>$journal]);
        self::assertSame(1,DB::table('finance_posting_batches')->count());
        self::assertSame(3,DB::table('finance_posting_lines')->whereNotNull('legacy_ledger_id')->count());
        foreach([103=>[100,0],106=>[0,30],107=>[0,70]] as $account=>[$debit,$credit]){
            $line=DB::table('finance_posting_lines')->where('project_head_subhead_id',$account)->first();
            self::assertSame((float)$debit,(float)$line->debit);
            self::assertSame((float)$credit,(float)$line->credit);
        }
        DB::transaction(fn()=>$reverse->invoke($controller,$booking));
        self::assertSame(2,DB::table('finance_posting_batches')->count());
        self::assertSame(6,DB::table('finance_posting_lines')->whereNotNull('legacy_ledger_id')->count());
        foreach([103,106,107] as $account){
            $rows=DB::table('ledgers')->where('project_head_subheads_id',$account);
            self::assertSame('0.00',bcsub((string)$rows->sum('amount_in'),(string)$rows->sum('amount_out'),2));
        }
        try {
            DB::transaction(fn()=>$reverse->invoke($controller,$booking));
            self::fail('Duplicate resale reversal accepted');
        } catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){self::assertSame(409,$e->getStatusCode());}
        self::assertSame(2,DB::table('finance_posting_batches')->count());
        self::assertSame(2,DB::table('booking_edit_audits')->count());
        self::assertSame('500.00',$booking->total_price);
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('canonicalResaleScenarios')]
    public function test_cancel_with_profit_and_single_resale_voucher(string $newPrice,string $expectedMargin,int $plotType,string $effect,string $action,?string $transferFeePayer=null): void
    {
        $this->prepare();
        $this->commissionSchema();
        if($transferFeePayer!==null){
            Schema::create('draft_ledgers',function(Blueprint $t){$t->id();$t->decimal('amount_in',15,2)->default(0);$t->decimal('amount_out',15,2)->default(0);});
            (require database_path('pending-migrations/2026_12_22_230000_rename_financial_direction_columns.php'))->up();
        }
        Schema::table('bookings',function(Blueprint $t){
            $t->integer('plot_type')->default(1);$t->string('cancel_type')->nullable();$t->string('cancel_effect')->nullable();$t->text('reason')->nullable();
            foreach(['cancel_sale_amount','cancel_adjustment_amount','cancel_net_amount'] as $col)$t->decimal($col,15,2)->nullable();
        });
        Schema::table('plots',function(Blueprint $t){$t->text('plot_history')->nullable();$t->timestamps();});
        Schema::table('subhead_accountings',function(Blueprint $t){
            $t->string('cnic')->nullable();$t->string('phone')->nullable();$t->integer('create_by')->nullable();$t->timestamps();
        });
        Schema::table('project_head_subheads',fn(Blueprint $t)=>$t->timestamps());
        Schema::table('customer_ledger',fn(Blueprint $t)=>$t->unsignedTinyInteger('payment_type')->nullable()->change());
        DB::table('head_accountings')->insert([['id'=>17,'name'=>'Commercial Plot Sales'],['id'=>31,'name'=>'Old Plot Buyers Payable']]);
        DB::table('subhead_accountings')->insert([['id'=>126,'name'=>'Resale Profit/Loss'],['id'=>127,'name'=>'Commercial Sales Value'],['id'=>129,'name'=>'Old buyer anchor'],['id'=>130,'name'=>'Deduction']]);
        DB::table('project_head_subheads')->insert([
            ['id'=>106,'project_id'=>1,'head_accounting_id'=>16,'subhead_accounting_id'=>126],
            ['id'=>107,'project_id'=>1,'head_accounting_id'=>17,'subhead_accounting_id'=>127],
            ['id'=>109,'project_id'=>1,'head_accounting_id'=>31,'subhead_accounting_id'=>129],
            ['id'=>110,'project_id'=>1,'head_accounting_id'=>16,'subhead_accounting_id'=>130],
        ]);
        DB::table('projects')->where('id',1)->update(['financial_account_mappings'=>json_encode(['booking.sales'=>103,'booking.sales_commercial'=>107,'booking.receivable'=>108,'booking.old_sale'=>109,'booking.resale_profit'=>106,'booking.deduction'=>110])]);
        DB::table('plots')->where('id',9)->update(['type'=>$plotType,'name'=>($plotType===1?'R':'C').'-9']);
        DB::table('leads')->insert(['id'=>10,'project_id'=>1,'first_name'=>'New','last_name'=>'Buyer']);
        $actor=\Mockery::mock(\App\Models\User::class)->makePartial();$actor->forceFill(['id'=>7,'project_id'=>1]);
        $actor->shouldReceive('can')->andReturn(true);$actor->shouldReceive('hasRole')->andReturn(true);
        \Illuminate\Support\Facades\Auth::setUser($actor);
        $base=['project_id'=>1,'plot_id'=>9,'plot_type'=>$plotType,'status'=>'active','cancel_status'=>'0','lifecycle_status'=>'approved',
            'booking_date'=>'2026-12-01','final_booking_number'=>'BK-1-00000001','total_price'=>'500.00'];
        DB::table('bookings')->insert(['id'=>1,'customer_id'=>8]+$base);
        $booking=Booking::findOrFail(1);
        $sales=$plotType===1?103:107;
        $source=$this->source('Bo','sale',500,0);
        $this->journal('BOOKING-1',[[104,500,0],[$sales,0,500]],$source);
        DB::transaction(fn()=>app(FinalBookingReceipt::class)->post($booking,$this->movement('resale-receipt','100.00'),7));
        $controller=app(\App\Http\Controllers\BookingController::class);
        $cancel=function(Booking $book,array $input)use($controller,$actor){
            $request=\Illuminate\Http\Request::create('/admin/booking/cancel','POST',$input+[
                'booking_id'=>$book->id,'action_type'=>'plot_purchase','cancel_effect'=>'give_profit','adjustment_method'=>'percentage','deduction_amount'=>'30',
                'reason'=>'Client cancellation test','expected_version'=>\App\Services\Booking\DraftLifecycle::editVersion($book),
            ]);
            $request->cookies->set('selected_action','1');$request->setUserResolver(fn()=>$actor);
            $request->setLaravelSession(app('session.store'));app()->instance('request',$request);
            return $controller->cancel($request);
        };
        try{
            $cancel($booking,['expected_received_amount'=>'99.00','expected_net_amount'=>'530.00','expected_refund_payable'=>'130.00']);
            self::fail('Stale payment confirmation accepted.');
        }catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){self::assertSame(409,$e->getStatusCode());}
        self::assertSame('0',(string)$booking->fresh()->cancel_status);
        try{
            $result=$cancel($booking,['action_type'=>'payment_not_received']);
            self::assertSame(422,$result->getStatusCode());
        }catch(\Illuminate\Validation\ValidationException){self::fail('Unexpected cancellation validation transport.');}
        $profit=$effect==='give_profit'?'30.00':'0.00';$deduction=$effect==='charge_customer'?'30.00':'0.00';
        $net=bcsub(bcadd('500.00',$profit,2),$deduction,2);
        $payable=bcsub(bcadd('100.00',$profit,2),$deduction,2);
        $response=$cancel($booking,['action_type'=>$action,'cancel_effect'=>$effect,'deduction_amount'=>$effect==='none'?'0':'30',
            'expected_received_amount'=>'100.00','expected_net_amount'=>$net,'expected_refund_payable'=>$payable]);
        self::assertSame(200,$response->getStatusCode(),$response->getContent());
        self::assertSame(31,(int)DB::table('project_head_subheads')->where('id',104)->value('head_accounting_id'));
        $prior=Booking::findOrFail(1);
        self::assertSame($payable,app(FinalBookingRefund::class)->state($prior)['remaining']);
        $audit=\App\Models\BookingEditAudit::where('booking_id',1)->where('operation','final_cancellation')->sole()->new_values;
        self::assertSame($net,$audit['net_amount']);
        self::assertSame($effect==='none'?'0.00':'30.00',$audit['adjustment']);
        $profitAccount=(int)$audit['adjustment_account_id'];
        if($effect==='give_profit')self::assertSame($plotType===1?16:17,(int)DB::table('project_head_subheads')->where('id',$profitAccount)->value('head_accounting_id'));
        self::assertSame('0.00',DB::transaction(fn()=>app(FinalBookingRefund::class)->refund($prior,array_replace($this->movement('resale-refund',$payable),['date'=>now()->toDateString()]),7))['remaining']);
        DB::table('bookings')->insert(['id'=>2,'customer_id'=>10,'total_price'=>$newPrice,'final_booking_number'=>'BK-1-00000002']+$base);
        $new=Booking::findOrFail(2);
        $post=new \ReflectionMethod($controller,'postBookingSale');
        DB::transaction(fn()=>$post->invoke($controller,$new,\App\Models\Plot::findOrFail(9),\App\Models\Lead::findOrFail(10)));
        $sale=DB::table('journal_vouchers')->where('reference','BOOKING-2')->sole();
        self::assertSame(0,DB::table('journal_vouchers')->where('reference','RESALE-ALLOCATION-2')->count());
        $resolver=app(\App\Services\Booking\BookingSalesAccountingResolver::class)->resolve($new);
        self::assertTrue($resolver->isStructurallyValid(),json_encode($resolver->blockReasons));self::assertTrue($resolver->amountsConsistent);
        $lines=DB::table('journal_voucher_details')->where('journal_voucher_id',$sale->id)->get()->keyBy('account_id');
        self::assertCount($effect==='give_profit'?4:3,$lines);
        self::assertSame('500.00',bcadd((string)$lines[$sales]->credit,'0',2));
        if($effect==='give_profit')self::assertSame('30.00',bcadd((string)$lines[$profitAccount]->credit,'0',2));
        self::assertSame($expectedMargin,bcsub((string)$lines[106]->credit,(string)$lines[106]->debit,2));
        self::assertSame($newPrice,bcadd((string)$lines[$resolver->data['customer_pivot_id']]->debit,'0',2));
        if($effect==='give_profit')self::assertSame(0,DB::table('finance_posting_lines')->where('project_head_subhead_id',$profitAccount)->sum('debit')-DB::table('finance_posting_lines')->where('project_head_subhead_id',$profitAccount)->sum('credit'));
        if($transferFeePayer!==null){
            // Exercise the real File Transfer endpoint from an approved commercial
            // resale voucher with a loss debit, not synthetic transfer evidence.
            Schema::table('bookings',function(Blueprint $t){
                $t->string('plot_size')->default('5');$t->decimal('plot_rate',15,2)->default(96);
                $t->boolean('is_corner')->default(false);$t->boolean('is_park')->default(false);
                $t->decimal('park_facing',15,2)->default(0);$t->decimal('carner_price',15,2)->default(0);
                $t->integer('user_id')->nullable();
            });
            (require database_path('migrations/2026_12_24_110000_add_transfer_settlement_to_journal_vouchers.php'))->up();
            DB::table('bookings')->where('id',2)->update(['agreement_details'=>json_encode(['remarks'=>'Original buyer agreement'])]);
            DB::table('leads')->insert(['id'=>11,'project_id'=>1,'first_name'=>'Transferred','last_name'=>'Buyer']);
            DB::table('subhead_accountings')->insert(['id'=>140,'name'=>'Transfer Fee Income']);
            DB::table('project_head_subheads')->insert(['id'=>140,'project_id'=>1,'head_accounting_id'=>16,'subhead_accounting_id'=>140]);
            $roles=app(\App\Services\Finance\FinancialAccountMapping::class)->values(1);
            $roles['booking.transfer_fee']=140;
            DB::table('projects')->where('id',1)->update(['financial_account_mappings'=>json_encode($roles)]);
            $new=$new->fresh();
            $receipt=app(FinalBookingReceipt::class);
            DB::transaction(fn()=>$receipt->post($new,$this->movement('second-owner-receipt','200.00'),7));
            $snapshot=DB::table('journal_voucher_details')->where('journal_voucher_id',$sale->id)->get()->all();
            $payable=$transferFeePayer==='old'?'215.00':'220.00';
            $payload=['id'=>2,'project_id'=>1,'customer_id'=>11,'plot_id'=>'9','plot_type'=>2,'plot_size'=>'5',
                'plot_rate'=>'120.00','total_price'=>'600.00','booking_date'=>now()->toDateString(),'status'=>'active',
                'is_park'=>0,'park_facing'=>'0.00','is_corner'=>0,'carner_price'=>'0.00','discount_value'=>'0.00',
                'expected_updated_at'=>$new->updated_at?->format('Y-m-d H:i:s.u'),'expected_project_id'=>1,'expected_customer_id'=>10,
                'expected_plot_id'=>9,'expected_plot_type'=>2,'expected_plot_size'=>'5','expected_plot_rate'=>'96.00',
                'expected_is_park'=>0,'expected_park_facing'=>'0.00','expected_is_corner'=>0,'expected_carner_price'=>'0.00',
                'expected_dicount_value'=>'0.00','expected_total_price'=>'480.00','expected_booking_date'=>'2026-12-01',
                'expected_status'=>'active','expected_broker_id'=>null,'customer_profit_method'=>'percentage','customer_profit_value'=>'10',
                'expected_received_amount'=>'200.00','expected_customer_profit'=>'20.00','party'=>$transferFeePayer,
                'party_fee'=>'5.00','fee_method'=>'on_account','transfer_mode'=>'refund','refund_amount'=>$payable,
                'refund_method'=>'cash','refund_due_date'=>now()->toDateString(),'extra_charge_policy'=>'clear',
                'reference'=>'TRANSFER-EXTERNAL-REF','details'=>'Transfer-specific notes'];
            $request=\Illuminate\Http\Request::create('/admin/booking/plot/transfer','POST',$payload);
            $request->cookies->set('selected_action','1');$request->setUserResolver(fn()=>$actor);
            $request->setLaravelSession(app('session.store'));$request->headers->set('Accept','application/json');app()->instance('request',$request);
            $request->merge(['reference'=>str_repeat('X',256)]);
            $invalid=$controller->update($request);
            self::assertSame(422,$invalid->getStatusCode());
            self::assertArrayHasKey('reference',json_decode($invalid->getContent(),true)['errors']);
            self::assertSame(10,(int)$new->fresh()->customer_id);
            $request->merge(['reference'=>$payload['reference']]);
            $result=$controller->update($request);
            self::assertSame(200,$result->getStatusCode(),$result->getContent());
            self::assertEquals($snapshot,DB::table('journal_voucher_details')->where('journal_voucher_id',$sale->id)->get()->all());
            $transfer=DB::table('journal_vouchers')->where('reference','TRANSFER-2')->sole();
            $owner=$new->fresh();self::assertSame(11,(int)$owner->customer_id);
            self::assertSame('Original buyer agreement',$owner->agreement_details['remarks']);
            $history=\App\Services\Booking\BookingTransferRecoveryHistory::resolve($owner);
            self::assertSame(10,(int)$history['original']->customer_id);
            $period=$history['periods'][0];
            self::assertSame('600.00',$period['new_principal']);
            self::assertSame($transferFeePayer==='new'?'5.00':'0.00',$period['new_fee']);
            self::assertSame($sales,$period['sales_account_id']);
            $salePair=DB::table('journal_voucher_details')->where('journal_voucher_id',$transfer->id)->where('account_id',$sales);
            self::assertSame('480.00',bcadd((string)$salePair->sum('debit'),'0',2));
            self::assertSame('480.00',bcadd((string)$salePair->sum('credit'),'0',2));
            $transferLines=DB::table('journal_voucher_details')->where('journal_voucher_id',$transfer->id);
            self::assertSame(bcadd((string)$transferLines->sum('debit'),'0',2),bcadd((string)$transferLines->sum('credit'),'0',2));
            self::assertSame('100.00',bcadd((string)(clone $transferLines)->where('account_id',106)->sum('credit'),'0',2));
            self::assertSame('5.00',bcadd((string)(clone $transferLines)->where('account_id',140)->sum('credit'),'0',2));
            $feeSource=DB::table('customer_ledger')->where('transaction_type','CP')->where('reference','TRANSFER-EXTERNAL-REF')->sole();
            self::assertSame($transferFeePayer==='new'?11:10,(int)$feeSource->customer_id);
            self::assertSame('5.00',bcadd((string)$feeSource->debit,'0',2));
            $evidence=\App\Services\Booking\TransferSettlementStore::find(1,(int)$transfer->id);
            self::assertSame($payable,bcadd((string)$evidence->refund_amount,'0',2));
            self::assertSame('TRANSFER-EXTERNAL-REF',$evidence->financial_terms['reference']);
            self::assertSame('Transfer-specific notes',$evidence->financial_terms['details']);
            self::assertSame('0.00',app(BookingPaidAmountResolver::class)->currentPosition($owner)['paid_to_date']);
            if($transferFeePayer==='old'){
                // Only this buyer's own payments can be refunded; the previous refund remains in settlement evidence.
                DB::transaction(fn()=>$receipt->post($owner,array_replace($this->movement('third-owner-receipt','75.00'),['date'=>now()->toDateString()]),7));
                $result=$cancel($owner->fresh(),['cancel_effect'=>'none','deduction_amount'=>'0','adjustment_method'=>'fixed',
                    'expected_received_amount'=>'75.00','expected_net_amount'=>'600.00','expected_refund_payable'=>'75.00']);
                self::assertSame(200,$result->getStatusCode(),$result->getContent());
                $owner=$owner->fresh();
                self::assertSame('75.00',app(FinalBookingRefund::class)->state($owner)['remaining']);
                self::assertSame('0.00',DB::transaction(fn()=>app(FinalBookingRefund::class)->refund($owner,array_replace($this->movement('third-owner-refund','75.00'),['date'=>now()->toDateString()]),7))['remaining']);
                self::assertSame($payable,bcadd((string)\App\Services\Booking\TransferSettlementStore::find(1,(int)$transfer->id)->refund_amount,'0',2));
            }
            return;
        }
        // The same split voucher remains cancellable; it cannot manufacture a second allocation.
        $result=$cancel($new,['cancel_effect'=>'none','deduction_amount'=>'0','adjustment_method'=>'fixed']);
        self::assertSame(200,$result->getStatusCode(),$result->getContent());
        self::assertSame('0.00',app(FinalBookingRefund::class)->state($new->fresh())['remaining']);
        self::assertSame(0,DB::table('journal_vouchers')->where('reference','RESALE-REVERSAL-2')->count());
    }

    public static function canonicalResaleScenarios(): array
    {
        return [['600.00','70.00',1,'give_profit','plot_purchase'],['480.00','-50.00',2,'give_profit','re_sale'],['600.00','100.00',1,'none','payment_not_received'],['600.00','100.00',2,'charge_customer','payment_not_received'],['480.00','-50.00',2,'give_profit','re_sale','old'],['480.00','-50.00',2,'give_profit','re_sale','new']];
    }

    public function test_customer_profit_default_provisioning_is_project_and_sales_head_scoped():void
    {
        $this->prepare();
        DB::table('head_accountings')->where('id',16)->update(['name'=>'Residential Plot Sales']);
        DB::table('head_accountings')->insert(['id'=>17,'name'=>'Commercial Plot Sales']);
        Schema::create('project_head_account_types',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('head_accounting_id');});
        foreach([1,2] as $project)foreach([16,17] as $head)DB::table('project_head_account_types')->insert(['project_id'=>$project,'head_accounting_id'=>$head]);
        $migration=require database_path('migrations/2026_12_25_190000_provision_customer_profit_accounts.php');
        $migration->up();$migration->up();$migration->down();
        $id=DB::table('subhead_accountings')->where('name','Customer Profit')->sole()->id;
        $pivots=DB::table('project_head_subheads')->where('subhead_accounting_id',$id)->get();
        self::assertCount(4,$pivots);
        self::assertSame(4,$pivots->map(fn($p)=>$p->project_id.':'.$p->head_accounting_id)->unique()->count());
        self::assertSame(0,DB::table('ledgers')->count());
    }

    public function test_old_buyer_head_rejects_wrong_project_role_and_preserves_default_identity():void
    {
        $this->prepare();
        DB::table('head_accountings')->insert(['id'=>31,'name'=>'Old Plot Buyers Payable']);
        Schema::create('project_head_account_types',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('head_accounting_id');});
        DB::table('project_head_account_types')->insert(['project_id'=>1,'head_accounting_id'=>31]);
        self::assertSame(31,\App\Services\Booking\BookingSalesAccounts::oldBuyerHead(1));
        $roles=app(\App\Services\Finance\FinancialAccountMapping::class)->values(1);
        DB::table('projects')->where('id',1)->update(['financial_account_mappings'=>json_encode($roles+['booking.old_sale'=>103])]);
        try{
            \App\Services\Booking\BookingSalesAccounts::oldBuyerHead(1);
            self::fail('Mismapped old buyer account accepted.');
        }catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){self::assertSame(409,$e->getStatusCode());}
    }

}
