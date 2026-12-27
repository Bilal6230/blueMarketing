<?php

namespace Tests\Feature;

use App\Http\Controllers\BookingController;
use App\Models\Booking;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class BookingCrossFlowStaleWriteTest extends TestCase
{
    private Booking $booking;

    protected function setUp(): void
    {
        parent::setUp();
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::setDefaultConnection('sqlite');
        $this->createSchema();
        DB::table('projects')->insert(['id' => 10]);
        DB::table('projects')->insert(['id' => 11]);
        DB::table('leads')->insert(['id' => 20, 'project_id' => 10, 'first_name' => 'Old', 'last_name' => 'Customer']);
        DB::table('leads')->insert(['id' => 21, 'project_id' => 10, 'first_name' => 'New', 'last_name' => 'Customer']);
        DB::table('plots')->insert(['id' => 30, 'project_id' => 10, 'name' => 'A-1', 'sold' => 1]);
        $this->booking = Booking::create($this->bookingValues());
        DB::table('head_accountings')->insert(['id' => 16, 'name' => 'Project Sales', 'is_active' => 1, 'acct_type' => 0]);
        DB::table('subhead_accountings')->insert([
            ['id'=>101,'name'=>'Old customer','is_active'=>1],
            ['id'=>102,'name'=>'New customer','is_active'=>1],
            ['id'=>123,'name'=>'Total Sale','is_active'=>1],
            ['id'=>124,'name'=>'Party Profit','is_active'=>1],
        ]);
        DB::table('head_accountings')->insert(['id' => 50, 'name' => 'Old Project Sales', 'is_active' => 1, 'acct_type' => 0]);
        DB::table('project_head_subheads')->insert([
            ['id' => 1, 'project_id' => 10, 'head_accounting_id' => 16, 'subhead_accounting_id' => 101, 'plot_id' => 30, 'customer_id' => 20],
            ['id' => 2, 'project_id' => 10, 'head_accounting_id' => 16, 'subhead_accounting_id' => 102, 'plot_id' => 30, 'customer_id' => 21],
            ['id' => 3, 'project_id' => 10, 'head_accounting_id' => 16, 'subhead_accounting_id' => 123, 'plot_id' => null, 'customer_id' => null],
        ]);
        DB::table('project_head_subheads')->insert([
            ['id'=>4,'project_id'=>10,'head_accounting_id'=>16,'subhead_accounting_id'=>124,'plot_id'=>null,'customer_id'=>null],
            ['id'=>5,'project_id'=>10,'head_accounting_id'=>50,'subhead_accounting_id'=>123,'plot_id'=>null,'customer_id'=>null],
        ]);
        DB::table('projects')->where('id',10)->update(['financial_account_mappings'=>json_encode([
            'booking.receivable'=>3, 'booking.sales'=>3, 'booking.old_sale'=>5, 'booking.party_profit'=>4, 'booking.resale_profit'=>4,
        ], JSON_THROW_ON_ERROR)]);
        $actor = new \App\Models\User();
        $actor->forceFill(['id' => 1]);
        Auth::shouldReceive('id')->andReturn(1);
        Auth::shouldReceive('user')->andReturn($actor);
    }

    public function test_same_timestamp_pricing_change_blocks_stale_file_transfer_before_mutation(): void
    {
        $payload = $this->transferPayload();
        $unchangedTimestamp = $this->booking->updated_at;
        DB::table('bookings')->where('id', $this->booking->id)->update([
            'plot_rate' => '480000.00',
            'total_price' => '4800000.00',
            'updated_at' => $unchangedTimestamp,
        ]);

        try {
            $this->callTransfer($payload);
            $this->fail('Expected stale File Transfer rejection.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('changed after you opened', $exception->getMessage());
        }

        $current = $this->booking->fresh();
        $this->assertSame(0, bccomp((string) $current->plot_rate, '480000.00', 2));
        $this->assertSame(0, bccomp((string) $current->total_price, '4800000.00', 2));
        $this->assertSame(20, (int) $current->customer_id);
        $this->assertSame(5, DB::table('project_head_subheads')->count());
    }

    public function test_stale_schedule_total_blocks_before_existing_rows_are_deleted(): void
    {
        DB::table('booking_details')->insert(['booking_id' => $this->booking->id, 'installment_details' => 'Existing', 'amount' => 100, 'due_date' => '2026-10-01']);
        DB::table('bookings')->where('id', $this->booking->id)->update(['total_price' => '4800000.00']);

        try {
            $this->callSchedule('5000000.00');
            $this->fail('Expected stale schedule rejection.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('booking amount changed', $exception->getMessage());
        }

        $this->assertSame(['Existing'], DB::table('booking_details')->pluck('installment_details')->all());
        $this->assertSame(0, bccomp((string) $this->booking->fresh()->total_price, '4800000.00', 2));
    }

    public function test_fresh_schedule_uses_locked_booking_total_and_replaces_schedule(): void
    {
        DB::table('booking_details')->insert(['booking_id' => $this->booking->id, 'installment_details' => 'Existing', 'amount' => 100, 'due_date' => '2026-10-01']);

        $this->callSchedule('5000000.00');

        $rows = \App\Models\BookingDetail::where('booking_id', $this->booking->id)->orderBy('id')->get();
        $this->assertCount(3, $rows);
        $this->assertNotContains('Existing', $rows->pluck('installment_details')->all());
        $this->assertSame(0, bccomp((string) $rows->sum('amount'), '5000000.00', 2));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('schedulePaymentActivityProvider')]
    public function test_schedule_payment_activity_blocks_replacement(string $source): void
    {
        $id=DB::table('booking_details')->insertGetId(['booking_id'=>$this->booking->id,'installment_details'=>'Existing','amount'=>100,'due_date'=>'2026-10-01']);
        if($source==='voucher'){
            DB::table('booking_vouchers')->insert(['booking_id'=>$this->booking->id,'voucher_series'=>'PPR']);
        }else{
            DB::table('customer_ledger')->insert(['customer_id'=>20,'project_id'=>10,'plot_id'=>30,'date'=>'2026-10-01','transaction_type'=>'PPR','amount_in'=>100,'amount_out'=>0,'description'=>'Receipt','is_active'=>1,'is_approve'=>1]);
        }
        try{
            $this->callSchedule('5000000.00');
            $this->fail('Expected payment activity rejection.');
        }catch(ValidationException $exception){
            $this->assertStringContainsString('Existing payment activity protects this schedule',$exception->getMessage());
        }
        $this->assertSame([$id],DB::table('booking_details')->pluck('id')->all());
        $this->assertSame(['Existing'],DB::table('booking_details')->pluck('installment_details')->all());
    }

    public static function schedulePaymentActivityProvider(): array
    {
        return ['linked receipt voucher'=>['voucher'],'legacy customer ledger receipt'=>['ledger']];
    }

    public function test_valid_file_transfer_executes_voucher_path_and_preserves_booking_identity(): void
    {
        $payload = $this->trueTransferPayload();
        $this->assertNotSame((int) $payload['expected_customer_id'], (int) $payload['customer_id']);

        $response = $this->callTransfer($payload);
        $this->assertSame(200, $response->getStatusCode(), $response->getContent());

        $current = $this->booking->fresh();
        $this->assertSame(21, (int) $current->customer_id);
        $this->assertSame(10, (int) $current->project_id);
        $this->assertSame(30, (int) $current->plot_id);
        $this->assertSame(1, (int) $current->plot_type);
        $this->assertSame('10', $current->plot_size);
        $this->assertSame(7, (int) $current->broker_id);
        $this->assertSame('active', $current->status);
        $this->assertSame('2026-09-08', (string) $current->booking_date);
        $this->assertSame('TRANSFER-' . $current->id, DB::table('journal_vouchers')->value('reference'));
        $this->assertGreaterThan(0, DB::table('journal_voucher_details')->count());
        $this->assertGreaterThan(0, DB::table('ledgers')->count());
        $this->assertGreaterThan(0, DB::table('customer_ledger')->count());
        $this->assertSame('2026-09-09', DB::table('journal_vouchers')->value('date'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('transferFeeModes')]
    public function test_file_transfer_old_and_new_party_fee_on_canonical_columns(string $party,int $payer):void
    {
        foreach(['ledgers','customer_ledger'] as $table){
            Schema::table($table,function(Blueprint $t){$t->renameColumn('amount_in','credit');$t->renameColumn('amount_out','debit');});
        }
        Schema::table('customer_ledger',function(Blueprint $t){
            $t->string('reference')->nullable();$t->integer('payment_type')->nullable();$t->string('t_number')->nullable();
            $t->integer('bank_id')->nullable();$t->date('passing_date')->nullable();
        });
        DB::table('subhead_accountings')->insert(['id'=>125,'name'=>'Transfer Fee Income','is_active'=>1]);
        DB::table('project_head_subheads')->insert(['id'=>6,'project_id'=>10,'head_accounting_id'=>16,'subhead_accounting_id'=>125,'customer_id'=>null,'plot_id'=>null]);
        $mappings=app(\App\Services\Finance\FinancialAccountMapping::class)->values(10);
        $mappings['booking.transfer_fee']=6;
        DB::table('projects')->where('id',10)->update(['financial_account_mappings'=>json_encode($mappings)]);
        $response=$this->callTransfer($this->trueTransferPayload()+['party'=>$party,'party_fee'=>'1000.00','reference'=>'TRANSFER-FEE-1']);
        self::assertSame(200,$response->getStatusCode(),$response->getContent());
        self::assertSame(21,(int)$this->booking->fresh()->customer_id);
        $source=DB::table('customer_ledger')->where('transaction_type','CP')->first();
        self::assertSame($payer,(int)$source->customer_id);
        self::assertEquals(1000,$source->debit);
        $ledger=DB::table('ledgers')->where('customer_ledger_id',$source->id)->first();
        self::assertEquals(1000,$ledger->debit);
        self::assertEquals(1000,DB::table('ledgers')->where('project_head_subheads_id',6)->sum('credit'));
        self::assertEquals(DB::table('ledgers')->sum('debit'),DB::table('ledgers')->sum('credit'));
    }

    public static function transferFeeModes():array
    {
        return [['old',20],['new',21]];
    }

    public function test_transfer_charge_preview_uses_only_current_owner_project_plot_and_active_rows():void
    {
        foreach(['ledgers','customer_ledger'] as $table){
            Schema::table($table,function(Blueprint $t){$t->renameColumn('amount_in','credit');$t->renameColumn('amount_out','debit');});
        }
        Schema::table('customer_ledger',function(Blueprint $t){
            $t->string('reference')->nullable();$t->integer('payment_type')->nullable();$t->integer('passing_status')->nullable();
        });
        $base=['customer_id'=>20,'project_id'=>10,'plot_id'=>30,'transaction_type'=>'EC','date'=>'2026-09-08','debit'=>'15000.00','credit'=>'0.00','description'=>'Extra charge','is_active'=>1,'is_approve'=>1];
        foreach([
            ['id'=>101]+$base,['id'=>102,'project_id'=>11]+$base,
            ['id'=>103,'customer_id'=>21]+$base,['id'=>104,'plot_id'=>31]+$base,
            ['id'=>105,'is_active'=>0]+$base,
        ] as $charge)DB::table('customer_ledger')->insert($charge);
        $preview=app(\App\Services\Booking\BookingTransferSettlement::class);
        $this->assertSame(['outstanding_cents'=>1500000,'pending_cents'=>0],$preview->chargePreview($this->booking));
        // A forged or stale client preview cannot bypass the server's locked
        // charge settlement rule, even if it posts the Clear policy directly.
        $old=$this->booking->customer_id;
        $this->booking->customer_id=21;
        $settle=new \ReflectionMethod($preview,'settleCharges');
        try{
            DB::transaction(fn()=>$settle->invoke($preview,$this->booking,$old,1,'clear','2026-09-09',1));
            $this->fail('Clear accepted despite outstanding charges.');
        }catch(ValidationException $e){
            $this->assertStringContainsString('Clear all old owner extra charges',$e->errors()['extra_charge_policy'][0]);
        }
        $this->booking->customer_id=$old;
        DB::table('customer_ledger')->insert(['id'=>106,'transaction_type'=>'ECP','debit'=>'0','credit'=>'2500.00','payment_type'=>2,'passing_status'=>0,'reference'=>'EC_PAYMENT#101#pending']+$base);
        $this->assertSame(['outstanding_cents'=>1500000,'pending_cents'=>250000],$preview->chargePreview($this->booking));
        $this->assertDatabaseCount('customer_ledger',6);
        $this->assertDatabaseCount('ledgers',0);
    }

    public function test_transfer_settlement_posts_balanced_non_cash_shift_and_preserves_original_payment(): void
    {
        (require database_path('migrations/2026_12_24_110000_add_transfer_settlement_to_journal_vouchers.php'))->up();
        foreach(['ledgers','customer_ledger'] as $table){
            Schema::table($table,function(Blueprint $t){$t->renameColumn('amount_in','credit');$t->renameColumn('amount_out','debit');});
        }
        // Arrange actual prior-owner payable and new-owner receivable after SV.
        DB::table('project_head_subheads')->where('id',1)->update(['head_accounting_id'=>50]);
        DB::table('bookings')->where('id',$this->booking->id)->update(['customer_id'=>21]);
        $booking=$this->booking->fresh();
        $transfer=\App\Models\JournalVoucher::create(['project_id'=>10,'type'=>'SV','voucher_number'=>1,
            'reference'=>'TRANSFER-'.$booking->id,'description'=>'Old to new','date'=>'2026-09-09','total_debit'=>5000000,'total_credit'=>5000000,'created_by'=>1,'status'=>'pending']);
        DB::table('journal_voucher_details')->insert([
            ['journal_voucher_id'=>$transfer->id,'account_id'=>1,'debit'=>0,'credit'=>5000000,'description'=>'Old Party Credit  - A-1'],
            ['journal_voucher_id'=>$transfer->id,'account_id'=>2,'debit'=>5000000,'credit'=>0,'description'=>'New Party Payment OUT - A-1'],
        ]);
        DB::table('ledgers')->insert([
            ['type'=>'PPR','type_id'=>1,'voucher_number'=>1,'project_head_subheads_id'=>1,'reference'=>$booking->id,'debit'=>0,'credit'=>800000,'detail'=>'Original PPR','date'=>'2026-09-08','is_active'=>1],
            ['type'=>'PPR','type_id'=>1,'voucher_number'=>1,'project_head_subheads_id'=>3,'reference'=>$booking->id,'debit'=>800000,'credit'=>0,'detail'=>'Original PPR bank','date'=>'2026-09-08','is_active'=>1],
            ['type'=>'SV','type_id'=>1,'voucher_number'=>1,'project_head_subheads_id'=>2,'reference'=>$booking->id,'debit'=>5000000,'credit'=>0,'detail'=>'New owner principal','date'=>'2026-09-09','is_active'=>1],
            ['type'=>'SV','type_id'=>1,'voucher_number'=>1,'project_head_subheads_id'=>3,'reference'=>$booking->id,'debit'=>0,'credit'=>5000000,'detail'=>'New owner sale','date'=>'2026-09-09','is_active'=>1],
        ]);
        $before=DB::table('ledgers')->where('type','PPR')->get()->all();
        $request=Request::create('/','POST',['transfer_mode'=>'mixed','shift_amount'=>'600000.00','refund_amount'=>'200000.00',
            'refund_method'=>'cash','refund_due_date'=>'2026-09-10','affidavit_number'=>'AFF-1','affidavit_date'=>'2026-09-09','extra_charge_policy'=>'clear']);
        $id=DB::transaction(fn()=>app(\App\Services\Booking\BookingTransferSettlement::class)->settle($booking,20,$transfer,$request,
            [['source_id'=>12,'number'=>'PPR-1','date'=>'2026-09-08','method'=>'Cash','amount'=>'800000.00']],1,'private/test.pdf'));
        $row=\App\Services\Booking\TransferSettlementStore::find(10,$id);
        $this->assertSame((int)$transfer->id,$id);
        $this->assertArrayNotHasKey('transfer_settlement',\App\Models\JournalVoucher::findOrFail($id)->toArray());
        foreach(['booking_transfer_settlements','booking_transfer_receipt_links','booking_transfer_charge_links'] as $table) $this->assertFalse(Schema::hasTable($table));
        $this->assertEquals(600000,$row->shift_amount);
        $this->assertEquals(200000,$row->refund_amount);
        $this->assertEquals(600000,DB::table('ledgers')->where('type','TAV')->where('project_head_subheads_id',1)->sum('debit'));
        $this->assertEquals(600000,DB::table('ledgers')->where('type','TAV')->where('project_head_subheads_id',2)->sum('credit'));
        $this->assertEquals($before,DB::table('ledgers')->where('type','PPR')->get()->all());
        $this->assertEquals(DB::table('ledgers')->sum('debit'),DB::table('ledgers')->sum('credit'));
        $this->assertEquals('600000.00',json_decode($row->source_receipts,true)[0]['shifted_amount']);
        $this->assertSame([$id],\App\Services\Booking\TransferSettlementStore::forReceipt(10,12)->pluck('id')->all());
        $this->assertTrue(\App\Services\Booking\TransferSettlementStore::forReceipt(11,12)->isEmpty());
        $this->assertSame($id,\App\Services\Booking\TransferSettlementStore::forAdjustment(10,(int)$row->adjustment_voucher_id)->id);
        try {
            \App\Services\Booking\DraftAdvanceProtection::source(10,12);
            $this->fail('Original payment must remain protected after transfer.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('file transfer settlement',$e->getMessage());
        }

    }

    public function test_repeat_file_transfer_uses_independent_sales_voucher(): void
    {
        $first = $this->callTransfer($this->trueTransferPayload());
        $this->assertSame(200, $first->getStatusCode(), $first->getContent());
        $original = DB::table('journal_vouchers')->first();
        $originalDetails = DB::table('journal_voucher_details')->where('journal_voucher_id', $original->id)->orderBy('id')->get()->toArray();

        $this->booking = $this->booking->fresh();
        $payload = $this->transferPayload();
        $payload['expected_customer_id'] = 21;
        $payload['customer_id'] = 20;
        $second = $this->callTransfer($payload);
        $this->assertSame(200, $second->getStatusCode(), $second->getContent());
        $this->assertSame(20, (int) $this->booking->fresh()->customer_id);
        $this->assertSame(2, DB::table('journal_vouchers')->count());
        $new = DB::table('journal_vouchers')->where('id', '!=', $original->id)->first();
        $this->assertStringStartsWith('TRANSFER-' . $this->booking->id . '-', $new->reference);
        $this->assertEquals($originalDetails, DB::table('journal_voucher_details')->where('journal_voucher_id', $original->id)->orderBy('id')->get()->toArray());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('immutableTamperingProvider')]
    public function test_file_transfer_rejects_requested_immutable_field_tampering(string $field, mixed $value): void
    {
        $payload = $this->trueTransferPayload();
        $payload[$field] = $value;

        try {
            $this->callTransfer($payload);
            $this->fail('Expected immutable File Transfer field rejection.');
        } catch (ValidationException $exception) {
            $this->assertStringContainsString('cannot be changed during File Transfer', $exception->getMessage());
        }

        $this->assertSame(20, (int) $this->booking->fresh()->customer_id);
        $this->assertSame(0, DB::table('journal_vouchers')->count());
        $this->assertSame(0, DB::table('ledgers')->count());
        $this->assertSame(0, DB::table('customer_ledger')->count());
        $this->assertSame(0, DB::table('booking_edit_audits')->count());
    }

    public static function immutableTamperingProvider(): array
    {
        return [
            'project' => ['project_id', 11],
            'plot' => ['plot_id', '31'],
            'plot type' => ['plot_type', 2],
            'plot size' => ['plot_size', '11'],
            'broker' => ['broker_id', 8],
            'status' => ['status', 'inactive'],
        ];
    }

    public function test_true_transfer_late_attachment_failure_rolls_back_all_transfer_effects(): void
    {
        DB::statement("CREATE TRIGGER fail_old_sale_attachment BEFORE UPDATE ON project_head_subheads BEGIN SELECT RAISE(FAIL, 'forced attachment failure'); END");
        $payload = $this->trueTransferPayload();
        $payload['plot_rate'] = '510000.00';
        $payload['total_price'] = '5100000.00';
        $this->assertNotSame((int) $payload['expected_customer_id'], (int) $payload['customer_id']);

        $this->callTransfer($payload);

        $current = $this->booking->fresh();
        $this->assertSame(0, bccomp((string) $current->total_price, '5000000.00', 2));
        $this->assertSame(20, (int) $current->customer_id);
        $this->assertSame(16, (int) DB::table('project_head_subheads')->value('head_accounting_id'));
        $this->assertSame(0, DB::table('journal_vouchers')->count());
        $this->assertSame(0, DB::table('journal_voucher_details')->count());
        $this->assertSame(0, DB::table('ledgers')->count());
        $this->assertSame(0, DB::table('customer_ledger')->count());
        $this->assertSame(5, DB::table('project_head_subheads')->count());
    }


    #[\PHPUnit\Framework\Attributes\DataProvider('combinedTransferModes')]
    public function test_transfer_posts_explicit_customer_profit_margin_and_fee_once(string $new,string $profit,string $payer,string $margin):void
    {
        foreach(['ledgers','customer_ledger'] as $table)
            Schema::table($table,function(Blueprint $t){$t->renameColumn('amount_in','credit');$t->renameColumn('amount_out','debit');});
        Schema::table('customer_ledger',function(Blueprint $t){
            $t->string('reference')->nullable();$t->integer('payment_type')->nullable();$t->string('t_number')->nullable();
            $t->integer('bank_id')->nullable();$t->date('passing_date')->nullable();
        });
        DB::table('subhead_accountings')->insert(['id'=>125,'name'=>'Transfer Fee Income','is_active'=>1]);
        DB::table('project_head_subheads')->insert(['id'=>6,'project_id'=>10,'head_accounting_id'=>16,'subhead_accounting_id'=>125,'customer_id'=>null,'plot_id'=>null]);
        $mappings=app(\App\Services\Finance\FinancialAccountMapping::class)->values(10);
        $mappings['booking.transfer_fee']=6;
        DB::table('projects')->where('id',10)->update(['financial_account_mappings'=>json_encode($mappings)]);
        $this->booking->update(['plot_rate'=>'300000.00','total_price'=>'3000000.00']);
        $this->booking=$this->booking->fresh();
        $payload=array_replace($this->trueTransferPayload(),[
            'expected_plot_rate'=>'300000.00','expected_total_price'=>'3000000.00','plot_rate'=>bcdiv($new,'10',2),'total_price'=>$new,
            'customer_profit_method'=>bccomp($profit,'0',2)>0?'fixed':'none','customer_profit_value'=>$profit,
            'expected_customer_profit'=>$profit,'party'=>$payer,'party_fee'=>'25000.01'
        ]);
        $response=$this->callTransfer($payload);
        self::assertSame(200,$response->getStatusCode(),$response->getContent());
        self::assertSame(1,DB::table('journal_vouchers')->where('type','SV')->count());
        $journal=DB::table('journal_vouchers')->first();
        $lines=DB::table('ledgers')->where('type','SV')->where('type_id',$journal->id)->get();
        $sum=static function($rows,string $field):string{return $rows->reduce(fn($v,$line)=>bcadd($v,(string)$line->{$field},2),'0.00');};
        self::assertSame($sum($lines,'debit'),$sum($lines,'credit'));
        self::assertSame($sum($lines,'debit'),bcadd((string)$journal->total_debit,'0',2));
        self::assertSame('3000000.00',$sum($lines->where('project_head_subheads_id',3),'debit'));
        self::assertSame('3000000.00',$sum($lines->where('project_head_subheads_id',3),'credit'));
        $customerProfit=DB::table('project_head_subheads as ps')->join('subhead_accountings as sa','sa.id','=','ps.subhead_accounting_id')
            ->where('ps.project_id',10)->where('ps.head_accounting_id',16)->where('sa.name','Customer Profit')->value('ps.id');
        if(bccomp($profit,'0',2)>0){
            self::assertNotNull($customerProfit);
            self::assertSame($profit,$sum($lines->where('project_head_subheads_id',$customerProfit),'debit'));
            self::assertSame($profit,$sum($lines->where('project_head_subheads_id',$customerProfit),'credit'));
        }else self::assertNull($customerProfit);
        self::assertSame(bccomp($margin,'0',2)>0?$margin:'0.00',$sum($lines->where('project_head_subheads_id',4),'credit'));
        self::assertSame(bccomp($margin,'0',2)<0?bcsub('0',$margin,2):'0.00',$sum($lines->where('project_head_subheads_id',4),'debit'));
        // Customer credit/debit sums match the client example; principal,
        // profit and fee retain independently traceable source records.
        self::assertSame(bcadd('3000000.00',$profit,2),$sum($lines->where('project_head_subheads_id',1),'credit'));
        self::assertSame($payer==='old'?'25000.01':'0.00',$sum($lines->where('project_head_subheads_id',1),'debit'));
        self::assertSame(bcadd($new,$payer==='new'?'25000.01':'0',2),$sum($lines->where('project_head_subheads_id',2),'debit'));
        self::assertSame('25000.01',$sum($lines->where('project_head_subheads_id',6),'credit'));
        self::assertSame(50,(int)DB::table('project_head_subheads')->where('id',1)->value('head_accounting_id'));
        self::assertSame(16,(int)DB::table('project_head_subheads')->where('id',2)->value('head_accounting_id'));
        foreach($lines as $line){
            foreach(['Plot R-A-1','File Transfer','Old Customer','New Customer','sale value Rs. '.rtrim(rtrim($new,'0'),'.')] as $part)
                self::assertStringContainsString($part,$line->detail);
        }
    }
    public static function combinedTransferModes():array
    {
        return [
            'client fixed customer profit and new fee'=>['4000000.00','500000.00','new','500000.00'],
            'prior owner fee and customer profit'=>['4000000.00','500000.00','old','500000.00'],
            'resale loss despite prior profit'=>['2800000.00','50000.00','new','-250000.00'],
            'no customer profit'=>['3500000.00','0.00','old','500000.00'],
        ];
    }

    public function test_transfer_profit_percentage_is_exact_and_requires_verified_receipts():void
    {
        $terms=\App\Services\Booking\BookingTransferFinancialTerms::class;
        self::assertSame('80000.00',$terms::profit('percentage','10','800000.00'));
        self::assertSame('0.01',$terms::profit('percentage','50','0.01'));
        self::assertSame('0.00',$terms::profit('none','0',null));
        try{$terms::profit('percentage','10',null);self::fail('Missing receipt evidence accepted');}
        catch(ValidationException $error){self::assertArrayHasKey('customer_profit_value',$error->errors());}
        try{
            $this->callTransfer($this->trueTransferPayload()+['customer_profit_method'=>'percentage','customer_profit_value'=>'10']);
            self::fail('Expected missing receipt evidence before posting');
        }catch(ValidationException $error){self::assertArrayHasKey('customer_profit_value',$error->errors());}
        self::assertSame(0,DB::table('journal_vouchers')->count());
    }

    public function test_transfer_rejects_stale_profit_quote_before_posting():void
    {
        try{
            $this->callTransfer($this->trueTransferPayload()+['customer_profit_method'=>'fixed','customer_profit_value'=>'200','expected_customer_profit'=>'199.99']);
            self::fail('Expected stale quote rejection');
        }catch(ValidationException $error){self::assertArrayHasKey('customer_profit_value',$error->errors());}
        self::assertSame(20,(int)$this->booking->fresh()->customer_id);
        self::assertSame(0,DB::table('journal_vouchers')->count());
    }


    public function test_transfer_percentage_uses_real_receipts_and_keeps_evidence():void
    {
        (require database_path('migrations/2026_12_24_110000_add_transfer_settlement_to_journal_vouchers.php'))->up();
        foreach(['ledgers','customer_ledger'] as $table)
            Schema::table($table,function(Blueprint $t){$t->renameColumn('amount_in','credit');$t->renameColumn('amount_out','debit');});
        Schema::table('customer_ledger',function(Blueprint $t){
            $t->string('reference')->nullable();$t->integer('payment_type')->nullable();$t->integer('passing_status')->nullable();
            $t->string('t_number')->nullable();$t->integer('bank_id')->nullable();$t->date('passing_date')->nullable();
        });
        Schema::table('booking_vouchers',function(Blueprint $t){$t->integer('customer_ledger_id')->nullable();$t->string('voucher_number')->nullable();});
        DB::table('subhead_accountings')->insert(['id'=>125,'name'=>'Transfer Fee Income','is_active'=>1]);
        DB::table('project_head_subheads')->insert(['id'=>6,'project_id'=>10,'head_accounting_id'=>16,'subhead_accounting_id'=>125]);
        $mappings=app(\App\Services\Finance\FinancialAccountMapping::class)->values(10);
        $mappings['booking.transfer_fee']=6;
        DB::table('projects')->where('id',10)->update(['financial_account_mappings'=>json_encode($mappings)]);
        $sale=DB::table('journal_vouchers')->insertGetId(['project_id'=>10,'type'=>'SV','voucher_number'=>91,
            'reference'=>'BOOKING-'.$this->booking->id,'description'=>'Original sale','date'=>'2026-09-08',
            'total_debit'=>5000000,'total_credit'=>5000000,'created_by'=>1,'status'=>'pending']);
        foreach([[1,5000000,0],[3,0,5000000]] as [$account,$debit,$credit]){
            $line=DB::table('journal_voucher_details')->insertGetId(['journal_voucher_id'=>$sale,'account_id'=>$account,
                'description'=>'Original sale','debit'=>$debit,'credit'=>$credit]);
            DB::table('ledgers')->insert(['type'=>'SV','type_id'=>$sale,'voucher_number'=>91,'reference'=>$this->booking->id,
                'journal_voucher_detail_id'=>$line,'project_head_subheads_id'=>$account,'detail'=>'Original sale','date'=>'2026-09-08','debit'=>$debit,'credit'=>$credit,'is_active'=>1]);
        }
        $receipt=DB::table('customer_ledger')->insertGetId(['customer_id'=>20,'project_id'=>10,'plot_id'=>30,'transaction_type'=>'PPR','type_id'=>19,
            'date'=>'2026-09-08','description'=>'Original PPR','debit'=>0,'credit'=>'800000.01','payment_type'=>1,
            'is_active'=>1,'is_approve'=>1,'created_at'=>'2026-09-08 10:00:00']);
        DB::table('booking_vouchers')->insert(['booking_id'=>$this->booking->id,'voucher_series'=>'PPR','voucher_number'=>19,'customer_ledger_id'=>$receipt]);
        foreach([[1,'0','800000.01'],[5,'800000.01','0']] as [$account,$debit,$credit])
            DB::table('ledgers')->insert(['type'=>'PPR','type_id'=>19,'voucher_number'=>19,'reference'=>$this->booking->id,'customer_ledger_id'=>$receipt,
                'project_head_subheads_id'=>$account,'detail'=>'Original PPR','date'=>'2026-09-08','debit'=>$debit,'credit'=>$credit,'is_active'=>1]);
        $before=DB::table('ledgers')->where('type','PPR')->get()->all();
        $payload=array_replace($this->trueTransferPayload(),['plot_rate'=>'600000.00','total_price'=>'6000000.00','customer_profit_method'=>'percentage',
            'customer_profit_value'=>'10','expected_customer_profit'=>'80000.00','expected_received_amount'=>'800000.01',
            'party'=>'old','party_fee'=>'25000.01','fee_method'=>'on_account','transfer_mode'=>'refund',
            'refund_amount'=>'855000.00','refund_method'=>'cash','refund_due_date'=>'2026-09-10','extra_charge_policy'=>'clear']);
        try{
            $this->callTransfer(array_replace($payload,['expected_received_amount'=>'800000.00']));
            self::fail('Expected stale receipt quote rejection');
        }catch(ValidationException $error){self::assertArrayHasKey('customer_profit_value',$error->errors());}
        self::assertSame(1,DB::table('journal_vouchers')->count());
        $response=$this->callTransfer($payload);
        self::assertSame(200,$response->getStatusCode(),$response->getContent());
        self::assertSame(2,DB::table('journal_vouchers')->where('type','SV')->count());
        self::assertSame(0,DB::table('journal_vouchers')->where('type','TAV')->count());
        self::assertEquals($before,DB::table('ledgers')->where('type','PPR')->get()->all());
        $transfer=DB::table('journal_vouchers')->where('reference','TRANSFER-'.$this->booking->id)->first();
        $evidence=\App\Services\Booking\TransferSettlementStore::find(10,(int)$transfer->id);
        self::assertEquals(855000,$evidence->refund_amount);
        self::assertSame('percentage',$evidence->financial_terms['customer_profit_method']);
        self::assertSame('80000.00',$evidence->financial_terms['customer_profit_amount']);
        self::assertSame([$receipt],$evidence->receipt_ids);
        $history=\App\Services\Booking\BookingTransferRecoveryHistory::resolve($this->booking->fresh());
        self::assertSame('6000000.00',$history['periods'][0]['new_principal']);
        self::assertSame('0.00',$history['periods'][0]['new_fee']);
        self::assertSame(3,$history['periods'][0]['sales_account_id']);
        self::assertEquals(855000,-app(\App\Services\Finance\CanonicalAccountBalances::class)->available(10,1,'2026-09-09')/100);
        self::assertEquals(6000000,app(\App\Services\Finance\CanonicalAccountBalances::class)->available(10,2,'2026-09-09')/100);
    }

    public function test_transfer_history_reads_buyer_principal_even_when_original_resale_posted_loss():void
    {
        // New resale vouchers have a loss debit in addition to customer debit.
        foreach(['ledgers','customer_ledger'] as $table)
            Schema::table($table,function(Blueprint $t){$t->renameColumn('amount_in','credit');$t->renameColumn('amount_out','debit');});
        $response=$this->callTransfer(array_replace($this->trueTransferPayload(),['plot_rate'=>'450000.00','total_price'=>'4500000.00']));
        self::assertSame(200,$response->getStatusCode(),$response->getContent());
        // Arrange the prior split sale evidence to exercise historical
        // ownership parsing independently of sale-posting implementation.
        $sale=DB::table('journal_vouchers')->insertGetId(['project_id'=>10,'type'=>'SV','voucher_number'=>90,
            'reference'=>'BOOKING-'.$this->booking->id,'description'=>'Resale Booking','date'=>'2026-09-08',
            'total_debit'=>6000000,'total_credit'=>6000000,'created_by'=>1,'status'=>'pending']);
        foreach([[1,5000000,0],[4,1000000,0],[3,0,6000000]] as [$account,$d,$c])
            DB::table('journal_voucher_details')->insert(['journal_voucher_id'=>$sale,'account_id'=>$account,'debit'=>$d,'credit'=>$c,'description'=>'Resale Booking']);
        $history=\App\Services\Booking\BookingTransferRecoveryHistory::resolve($this->booking->fresh());
        self::assertSame(20,(int)$history['original']->customer_id);
        self::assertEquals(5000000,$history['original']->total_price);
        self::assertSame('4500000.00',$history['periods'][0]['new_principal']);
        self::assertSame(3,$history['periods'][0]['sales_account_id']);
    }

    private function callTransfer(array $payload)
    {
        $request = Request::create('/admin/booking/plot/transfer', 'POST', $payload);
        $request->cookies->set('selected_action', '10');
        app()->instance('request', $request);
        $request->headers->set('Accept', 'application/json');
        return app(BookingController::class)->update($request);
    }

    private function callSchedule(string $total): void
    {
        $request = Request::create('/admin/booking/plot/schedule/store', 'POST', [
            'booking_id' => $this->booking->id,
            'total_price' => $total,
            'instalment' => 2,
            'payment_plan' => 1,
            'start_date' => '2026-11-01',
            'installment_number' => ['Token'],
            'amount' => [1000000],
            'due_date' => ['2026-10-01'],
        ]);
        $request->cookies->set('selected_action', '10');
        app()->instance('request', $request);
        app(BookingController::class)->storePaymentSchedule($request);
    }

    private function transferPayload(): array
    {
        $booking = $this->booking;
        return [
            'id' => $booking->id, 'project_id' => 10, 'customer_id' => 20,
            'plot_id' => '30', 'plot_type' => 1, 'plot_size' => '10',
            'plot_rate' => '500000.00', 'total_price' => '5000000.00',
            'booking_date' => '2026-09-09', 'status' => 'active',
            'is_park' => 0, 'park_facing' => '0.00', 'is_corner' => 0,
            'carner_price' => '0.00', 'discount_value' => '0.00', 'broker_id' => 7,
            'expected_updated_at' => $booking->updated_at?->format('Y-m-d H:i:s.u'),
            'expected_project_id' => 10, 'expected_customer_id' => 20,
            'expected_plot_id' => 30, 'expected_plot_type' => 1,
            'expected_plot_size' => '10', 'expected_plot_rate' => '500000.00',
            'expected_is_park' => 0, 'expected_park_facing' => '0.00',
            'expected_is_corner' => 0, 'expected_carner_price' => '0.00',
            'expected_dicount_value' => '0.00', 'expected_total_price' => '5000000.00',
            'expected_booking_date' => '2026-09-08', 'expected_status' => 'active',
            'expected_broker_id' => 7,
        ];
    }

    private function trueTransferPayload(): array
    {
        return array_merge($this->transferPayload(), ['customer_id' => 21]);
    }

    private function bookingValues(): array
    {
        return [
            'project_id' => 10, 'customer_id' => 20, 'plot_id' => 30,
            'plot_type' => 1, 'plot_size' => '10', 'plot_rate' => 500000,
            'is_corner' => 0, 'is_park' => 0, 'park_facing' => 0,
            'carner_price' => 0, 'dicount_value' => 0, 'total_price' => 5000000,
            'broker_id' => 7, 'booking_date' => '2026-09-08', 'status' => 'active',
            'user_id' => 1, 'cancel_status' => '0',
        ];
    }

    private function createSchema(): void
    {
        Schema::create('roles', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('guard_name'); $t->timestamps(); $t->softDeletes();
        });
        Schema::create('model_has_roles', function (Blueprint $t) {
            $t->unsignedBigInteger('role_id'); $t->unsignedBigInteger('model_id'); $t->string('model_type');
        });
        Schema::create('permissions', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('guard_name'); $t->timestamps(); $t->softDeletes();
        });
        Schema::create('model_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id'); $t->unsignedBigInteger('model_id'); $t->string('model_type');
        });
        Schema::create('role_has_permissions', function (Blueprint $t) {
            $t->unsignedBigInteger('permission_id'); $t->unsignedBigInteger('role_id');
        });
        Schema::create('projects', function (Blueprint $t) { $t->id(); $t->json('financial_account_mappings')->nullable(); });
        Schema::create('leads', function (Blueprint $t) {$t->id();$t->integer('project_id');$t->string('first_name');$t->string('last_name')->nullable();$t->string('nic_number')->nullable();$t->string('phone_number')->nullable();});
        Schema::create('plots', function (Blueprint $t) {$t->id();$t->integer('project_id');$t->string('name');$t->integer('sold');$t->timestamps();});
        Schema::create('bookings', function (Blueprint $t) {$t->id();$t->integer('project_id');$t->integer('customer_id');$t->integer('plot_id');$t->integer('plot_type');$t->string('plot_size');$t->decimal('plot_rate',10,2);$t->integer('is_corner');$t->integer('is_park');$t->decimal('park_facing',10,2);$t->decimal('carner_price',10,2);$t->decimal('dicount_value',10,2);$t->decimal('total_price',10,2);$t->integer('broker_id')->nullable();$t->dateTime('booking_date');$t->string('status');$t->integer('user_id');$t->string('cancel_status');$t->timestamps();$t->softDeletes();});
        Schema::create('booking_vouchers', function (Blueprint $t) {
            $t->id();$t->integer('booking_id');$t->string('voucher_series');$t->timestamps();
        });
        Schema::create('booking_details', function (Blueprint $t) {$t->id();$t->integer('booking_id');$t->string('installment_details');$t->decimal('amount',10,2);$t->date('due_date');$t->timestamps();$t->softDeletes();});
        Schema::create('head_accountings', function (Blueprint $t) {$t->id();$t->string('name');$t->integer('is_active');$t->integer('acct_type');$t->integer('create_by')->nullable();$t->timestamps();});
        Schema::create('subhead_accountings', function (Blueprint $t) {$t->id();$t->string('name');$t->boolean('is_active');$t->string('cnic')->nullable();$t->string('phone')->nullable();$t->integer('create_by')->nullable();$t->timestamps();});
        Schema::create('project_head_subheads', function (Blueprint $t) {$t->id();$t->integer('project_id');$t->integer('head_accounting_id');$t->integer('subhead_accounting_id');$t->integer('plot_id')->nullable();$t->integer('customer_id')->nullable();$t->timestamps();});
        Schema::create('journal_vouchers', function (Blueprint $t) {$t->id();$t->integer('voucher_number');$t->string('type');$t->string('reference');$t->date('date');$t->text('description');$t->decimal('total_debit',10,2);$t->decimal('total_credit',10,2);$t->integer('project_id');$t->integer('created_by')->nullable();$t->string('status');$t->timestamps();$t->softDeletes();});
        Schema::create('journal_voucher_details', function (Blueprint $t) {$t->id();$t->integer('journal_voucher_id');$t->integer('account_id');$t->decimal('debit',10,2);$t->decimal('credit',10,2);$t->text('description');$t->timestamps();$t->softDeletes();});
        Schema::create('customer_ledger', function (Blueprint $t) {$t->id();$t->integer('customer_id');$t->integer('project_id');$t->integer('plot_id');$t->integer('type_id')->nullable();$t->date('date');$t->string('transaction_type');$t->decimal('amount_in',10,2);$t->decimal('amount_out',10,2);$t->text('description');$t->integer('is_active');$t->integer('is_approve');$t->timestamps();});
        Schema::create('ledgers', function (Blueprint $t) {$t->id();$t->string('type');$t->integer('type_id');$t->integer('voucher_number');$t->integer('project_head_subheads_id');$t->integer('customer_ledger_id')->nullable();$t->unsignedBigInteger('journal_voucher_detail_id')->nullable()->unique();$t->integer('reference');$t->decimal('amount_in',10,2);$t->decimal('amount_out',10,2);$t->text('detail');$t->date('date');$t->integer('is_active')->default(1);$t->integer('create_by')->nullable();$t->integer('update_by')->nullable();$t->integer('status')->default(0);$t->timestamps();});
        Schema::create('booking_edit_audits', function (Blueprint $t) {$t->id();$t->integer('project_id');$t->integer('booking_id');$t->integer('user_id')->nullable();$t->string('operation');$t->json('old_values')->nullable();$t->json('new_values')->nullable();$t->decimal('old_total',15,2)->nullable();$t->decimal('new_total',15,2)->nullable();$t->decimal('delta',15,2)->nullable();$t->timestamps();});
    }
}
