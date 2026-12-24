<?php
namespace Tests\Feature;

use App\Services\Correspondence\LegacyNoticeCharge;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
use Tests\TestCase;

final class LegacyNoticeChargeEvidenceTest extends TestCase
{
    protected function setUp():void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:','correspondence.project_fine_types'=>[1=>[]]]);
        DB::purge('sqlite');
        Schema::create('charge_types',function(Blueprint $t){$t->id();$t->string('name');});
        Schema::create('customer_ledger',function(Blueprint $t){
            $t->id();foreach(['project_id','customer_id','plot_id','type_id','is_active','is_approve'] as $f)$t->integer($f);
            $t->integer('payment_type')->nullable();$t->integer('passing_status')->nullable();$t->date('bank_post_at')->nullable();$t->string('transaction_type');
            $t->string('reference');$t->date('date');$t->decimal('debit',15,2);$t->decimal('credit',15,2);
        });
        Schema::create('project_head_subheads',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('customer_id')->nullable();$t->integer('plot_id')->nullable();});
        Schema::create('ledgers',function(Blueprint $t){
            $t->id();foreach(['customer_ledger_id','type_id','voucher_number','project_head_subheads_id','is_active'] as $f)$t->integer($f);
            $t->string('type');$t->string('reference');$t->string('detail');$t->decimal('debit',15,2);$t->decimal('credit',15,2);
        });
        Schema::create('finance_posting_cash_sources',function(Blueprint $t){$t->id();$t->integer('customer_ledger_id');});
        Schema::create('daily_voucher_approvals',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('source_table');$t->integer('source_id');$t->string('status');});
        DB::table('charge_types')->insert(['id'=>1,'name'=>'Development Charge']);
        DB::table('project_head_subheads')->insert([
            ['id'=>1,'project_id'=>1,'customer_id'=>9,'plot_id'=>8],
            ['id'=>2,'project_id'=>1,'customer_id'=>null,'plot_id'=>null],
            ['id'=>3,'project_id'=>1,'customer_id'=>null,'plot_id'=>null],
        ]);
        DB::table('customer_ledger')->insert([
            ['id'=>1,'project_id'=>1,'customer_id'=>9,'plot_id'=>8,'type_id'=>1,'transaction_type'=>'EC','payment_type'=>null,'reference'=>'EC-1','date'=>'2026-12-01','debit'=>100,'credit'=>0,'is_active'=>1,'is_approve'=>0],
            ['id'=>2,'project_id'=>1,'customer_id'=>9,'plot_id'=>8,'type_id'=>1,'transaction_type'=>'ECP','payment_type'=>1,'reference'=>'EC_PAYMENT#1#receipt','date'=>'2026-12-02','debit'=>0,'credit'=>25,'is_active'=>1,'is_approve'=>0],
        ]);
        foreach([[1,'EC','EC-1','EC | ChargeType:1 | Booking:10 | Development',1,100,0],[1,'EC','EC-1','EC | ChargeType:1 | Booking:10 | Development',2,0,100],
                 [2,'ECP','EC_PAYMENT#1#receipt','EC payment #1',3,25,0],[2,'ECP','EC_PAYMENT#1#receipt','EC payment #1',1,0,25]] as [$id,$type,$reference,$detail,$account,$d,$c]){
            DB::table('ledgers')->insert(['customer_ledger_id'=>$id,'type_id'=>1,'voucher_number'=>1,'project_head_subheads_id'=>$account,
                'is_active'=>1,'type'=>$type,'reference'=>$reference,'detail'=>$detail,'debit'=>$d,'credit'=>$c]);
        }
    }

    private function read(): array
    {
        return (new LegacyNoticeCharge)->read(1,(object)['id'=>10,'customer_id'=>9,'plot_id'=>8],DB::table('customer_ledger')->find(1),'2026-12-03');
    }

    public function test_balanced_normal_posted_charge_and_receipt_are_verified_read_only():void
    {
        $snapshot=DB::table('ledgers')->get()->toJson();
        $result=$this->read();
        self::assertSame(['id'=>1,'kind'=>'other','charged'=>'100.00','paid'=>'25.00'],$result['charge']);
        self::assertSame([2],$result['payment_ids']);
        self::assertSame($snapshot,DB::table('ledgers')->get()->toJson());
    }

    public function test_explicit_pending_approval_still_blocks_notice():void
    {
        DB::table('daily_voucher_approvals')->insert(['project_id'=>1,'source_table'=>'customer_ledger','source_id'=>2,'status'=>'pending']);
        $this->expectExceptionMessage('EC_APPROVAL_REVIEW_REQUIRED');
        $this->read();
    }

    public function test_wrong_booking_evidence_cannot_be_guessed():void
    {
        DB::table('ledgers')->where('customer_ledger_id',1)->update(['detail'=>'EC | ChargeType:1 | Booking:11 | Development']);
        $this->expectExceptionMessage('UNATTRIBUTED_EC');
        $this->read();
    }
}
