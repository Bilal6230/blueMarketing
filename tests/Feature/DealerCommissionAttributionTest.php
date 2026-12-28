<?php
namespace Tests\Feature;
use App\Services\Booking\DealerCommissionAttribution;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class DealerCommissionAttributionTest extends TestCase
{
    protected function setUp():void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite');DB::reconnect('sqlite');
        Schema::create('dealers',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('project_head_subhead_id');});
        Schema::create('project_head_subheads',function(Blueprint $t){$t->id();$t->integer('project_id');});
        Schema::create('bookings',function(Blueprint $t){$t->id();$t->integer('project_id');$t->softDeletes();});
        Schema::create('booking_dealer_agreements',function(Blueprint $t){$t->id();$t->integer('booking_id');$t->integer('dealer_id');});
        Schema::create('commision_vouchers',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('status');$t->decimal('total_debit',15,2);$t->decimal('total_credit',15,2);$t->timestamps();$t->softDeletes();});
        Schema::create('commision_voucher_details',function(Blueprint $t){$t->id();$t->integer('commision_voucher_id');$t->integer('account_id');$t->decimal('debit',15,2);$t->decimal('credit',15,2);$t->softDeletes();});
        (require database_path('migrations/2026_12_06_170000_link_commission_details_to_booking_agreements.php'))->up();
        Schema::create('ledgers',function(Blueprint $t){$t->id();$t->integer('commision_voucher_detail_id');$t->boolean('is_active');});
        Schema::create('finance_posting_commission_sources',function(Blueprint $t){$t->integer('posting_batch_id');$t->integer('commision_voucher_id');});
        Schema::create('daily_voucher_approvals',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('voucher_type');$t->string('source_table');$t->integer('source_id');$t->string('status');});
        DB::table('dealers')->insert([['id'=>1,'project_id'=>10,'project_head_subhead_id'=>11],['id'=>2,'project_id'=>10,'project_head_subhead_id'=>12]]);
        DB::table('project_head_subheads')->insert([['id'=>11,'project_id'=>10],['id'=>12,'project_id'=>10],['id'=>13,'project_id'=>10]]);
        DB::table('bookings')->insert(['id'=>1,'project_id'=>10]);
        DB::table('booking_dealer_agreements')->insert([['id'=>1,'booking_id'=>1,'dealer_id'=>1],['id'=>2,'booking_id'=>1,'dealer_id'=>2]]);
    }
    private function voucher(int $id,int $account,?int $agreement,string $status='pending'):void
    {
        DB::table('commision_vouchers')->insert(['id'=>$id,'project_id'=>10,'status'=>$status,'total_debit'=>100,'total_credit'=>100]);
        DB::table('commision_voucher_details')->insert([['id'=>$id*10,'commision_voucher_id'=>$id,'account_id'=>$account,'debit'=>0,'credit'=>100,'booking_dealer_agreement_id'=>$agreement],['id'=>$id*10+1,'commision_voucher_id'=>$id,'account_id'=>13,'debit'=>100,'credit'=>0,'booking_dealer_agreement_id'=>null]]);
    }
    private function resolve(int $id):array
    {
        return DB::transaction(fn()=>app(DealerCommissionAttribution::class)->resolve(10,DB::table('booking_dealer_agreements')->where('id',$id)->first()));
    }
    public function test_pending_and_unattributed_credits_are_independent_per_dealer():void
    {
        $this->voucher(1,11,1);$this->voucher(2,12,2);$this->voucher(3,11,null);$this->voucher(4,11,1,'rejected');
        $a=$this->resolve(1);$b=$this->resolve(2);
        self::assertSame('100.00',$a['pending']);self::assertSame([10],$a['pending_detail_ids']);
        self::assertSame([30],$a['unattributed_detail_ids']);self::assertSame([40],$a['excluded_detail_ids']);
        self::assertSame('100.00',$b['pending']);self::assertSame([20],$b['pending_detail_ids']);
        self::assertSame([],$b['unattributed_detail_ids']);
        self::assertSame('0.00',$a['approved']);
    }
    public function test_central_rejection_releases_draft_reservation():void
    {
        $this->voucher(1,11,1,'draft');
        DB::table('daily_voucher_approvals')->insert(['project_id'=>10,'voucher_type'=>'CV','source_table'=>'commision_vouchers','source_id'=>1,'status'=>'pending']);
        self::assertSame('100.00',$this->resolve(1)['pending']);
        DB::table('daily_voucher_approvals')->where('source_id',1)->update(['status'=>'rejected']);
        $result=$this->resolve(1);
        self::assertSame('0.00',$result['pending']);
        self::assertSame([10],$result['excluded_detail_ids']);
    }
    public function test_voucher_agreement_links_only_matching_dealer_credit():void
    {
        $lines=[
            ['account_id'=>13,'debit'=>'200.00','credit'=>'0.00'],
            ['account_id'=>11,'debit'=>'0.00','credit'=>'100.00'],
            ['account_id'=>12,'debit'=>'0.00','credit'=>'100.00'],
        ];
        $service=app(\App\Services\Booking\DealerCommissionReservation::class);
        $mapped=$service->applyVoucherAgreement(10,$lines,1);
        self::assertArrayNotHasKey('booking_dealer_agreement_id',$mapped[0]);
        self::assertSame(1,$mapped[1]['booking_dealer_agreement_id']);
        self::assertArrayNotHasKey('booking_dealer_agreement_id',$mapped[2]);
        self::assertSame($lines,$service->applyVoucherAgreement(10,$lines,null));
    }
    public function test_voucher_agreement_requires_matching_credit_account():void
    {
        $this->expectExceptionMessage('CV_AGREEMENT_MATCHING_CREDIT_REQUIRED');
        app(\App\Services\Booking\DealerCommissionReservation::class)->applyVoucherAgreement(10,[
            ['account_id'=>11,'debit'=>'100.00','credit'=>'0.00'],
            ['account_id'=>13,'debit'=>'0.00','credit'=>'100.00'],
        ],1);
    }
    public function test_deleted_draft_releases_capacity_without_counting_other_dealer():void
    {
        $this->voucher(1,11,1,'draft');$this->voucher(2,12,2,'draft');
        DB::table('commision_vouchers')->where('id',1)->update(['deleted_at'=>now()]);
        self::assertSame('0.00',$this->resolve(1)['pending']);
        self::assertSame([10],$this->resolve(1)['excluded_detail_ids']);
        self::assertSame('100.00',$this->resolve(2)['pending']);
    }
    public function test_rejected_draft_with_active_ledger_fails_closed():void
    {
        $this->voucher(1,11,1,'draft');
        DB::table('daily_voucher_approvals')->insert(['project_id'=>10,'voucher_type'=>'CV','source_table'=>'commision_vouchers','source_id'=>1,'status'=>'rejected']);
        DB::table('ledgers')->insert(['commision_voucher_detail_id'=>10,'is_active'=>1]);
        $this->expectExceptionMessage('CV_INACTIVE_SOURCE_RECONCILIATION_REQUIRED');
        $this->resolve(1);
    }
    public function test_sold_booking_picker_scopes_new_choices_and_retains_exact_history():void
    {
        Schema::table('bookings',function(Blueprint $t){
            $t->integer('customer_id')->nullable();$t->integer('plot_id')->nullable();
            $t->string('final_booking_number')->nullable();$t->string('lifecycle_status')->default('approved');
            $t->string('status')->default('active');$t->integer('cancel_status')->default(0);
            $t->timestamp('cancel_posted_at')->nullable();$t->text('buyer_snapshot')->nullable();
        });
        Schema::table('booking_dealer_agreements',function(Blueprint $t){$t->string('dealer_name')->default('Test Dealer');$t->decimal('agreed_amount',15,2)->default(60000);});
        Schema::create('plots',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('name');});
        Schema::create('leads',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('first_name');$t->string('last_name')->nullable();});
        DB::table('plots')->insert(['id'=>1,'project_id'=>10,'name'=>'A-17']);
        DB::table('leads')->insert(['id'=>1,'project_id'=>10,'first_name'=>'Current','last_name'=>'Buyer']);
        DB::table('bookings')->where('id',1)->update(['customer_id'=>1,'plot_id'=>1,'final_booking_number'=>'BK-10-1','buyer_snapshot'=>json_encode(['buyer_name'=>'Original Buyer'])]);
        foreach([2=>['cancel_status'=>1],3=>['lifecycle_status'=>'draft'],4=>['project_id'=>20],5=>['deleted_at'=>now()]] as $id=>$changes){
            DB::table('bookings')->insert(array_replace(['id'=>$id,'project_id'=>10,'customer_id'=>1,'plot_id'=>1,'final_booking_number'=>'BK-'.$id],$changes));
            DB::table('booking_dealer_agreements')->insert(['id'=>$id+1,'booking_id'=>$id,'dealer_id'=>1]);
        }
        $s=app(\App\Services\Booking\DealerCommissionReservation::class);
        $options=$s->options(10);
        self::assertSame([2,1],$options->pluck('id')->map(fn($id)=>(int)$id)->all());
        self::assertSame('Original Buyer',$options->first()->customer_name);
        self::assertSame('A-17',$options->first()->plot_name);
        self::assertSame(60000,(int)$options->first()->agreed_amount);
        self::assertFalse($options->first()->historical);
        $retained=$s->options(10,[3,5,6]);
        self::assertSame([6,3,2,1],$retained->pluck('id')->map(fn($id)=>(int)$id)->all());
        self::assertTrue($retained->first()->historical);
        self::assertFalse($retained->contains('id',5));
        DB::table('bookings')->where('id',1)->update(['buyer_snapshot'=>null]);
        self::assertSame('Current Buyer',$s->options(10)->first()->customer_name);
    }
    public function test_foreign_dealer_link_is_rejected():void
    {
        $this->voucher(1,11,2);
        $this->expectException(\DomainException::class);
        $this->resolve(1);
    }
    public function test_approved_without_posting_is_rejected():void
    {
        $this->voucher(1,11,1,'approved');
        $this->expectException(\DomainException::class);
        $this->resolve(1);
    }
    public function test_pending_with_active_ledger_is_rejected():void
    {
        $this->voucher(1,11,1);
        DB::table('ledgers')->insert(['commision_voucher_detail_id'=>10,'is_active'=>1]);
        $this->expectException(\DomainException::class);
        $this->resolve(1);
    }
}
