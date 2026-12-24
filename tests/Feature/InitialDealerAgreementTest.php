<?php
namespace Tests\Feature;

use App\Services\Booking\DealerAgreementRevision as Revision;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
use Tests\TestCase;

final class InitialDealerAgreementTest extends TestCase
{
    protected function setUp():void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite'); DB::reconnect('sqlite');
        Schema::create('projects',function(Blueprint $t){$t->id();$t->boolean('is_active');});
        Schema::create('bookings',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->integer('customer_id');$t->integer('broker_id')->nullable();
            $t->string('lifecycle_status');$t->string('status');$t->string('cancel_status');$t->timestamp('cancel_posted_at')->nullable();
            $t->decimal('total_price',14,2);$t->decimal('dicount_value',14,2);$t->json('agreement_details')->nullable();$t->timestamps();$t->softDeletes();
        });
        Schema::create('booking_dealer_agreements',function(Blueprint $t){
            $t->id();$t->integer('booking_id');$t->integer('dealer_id');$t->string('dealer_name');$t->string('commission_type');
            $t->string('basis');$t->decimal('percentage',7,4)->nullable();$t->decimal('agreed_amount',14,2);
            $t->text('remarks')->nullable();$t->integer('decided_by');$t->timestamps();$t->unique(['booking_id','dealer_id']);
        });
        Schema::create('booking_edit_audits',function(Blueprint $t){
            $t->id();$t->integer('booking_id');$t->integer('project_id');$t->integer('user_id');$t->string('operation');$t->text('reason');
            $t->json('old_values');$t->json('new_values');$t->decimal('old_total');$t->decimal('new_total');$t->decimal('delta');$t->timestamps();
        });
        Schema::create('dealers',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('name');$t->integer('project_head_subhead_id');$t->boolean('is_active');});
        Schema::create('users',function(Blueprint $t){$t->id();$t->integer('project_id');$t->softDeletes();});
        Schema::create('head_accountings',function(Blueprint $t){$t->id();$t->boolean('is_active');});
        Schema::create('subhead_accountings',function(Blueprint $t){$t->id();$t->boolean('is_active');});
        Schema::create('project_head_subheads',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('head_accounting_id');$t->integer('subhead_accounting_id');});
        DB::table('projects')->insert([['id'=>10,'is_active'=>1],['id'=>20,'is_active'=>1]]);
        DB::table('bookings')->insert(['id'=>1,'project_id'=>10,'customer_id'=>3,'broker_id'=>5,
            'lifecycle_status'=>'approved','status'=>'active','cancel_status'=>'0','total_price'=>900000,'dicount_value'=>100000,
            'agreement_details'=>json_encode(['dealer_commission_policy'=>['threshold'=>'25.0000','revision'=>1]])]);
        DB::table('head_accountings')->insert(['id'=>1,'is_active'=>1]);
        DB::table('subhead_accountings')->insert([['id'=>5,'is_active'=>1],['id'=>6,'is_active'=>1]]);
        DB::table('project_head_subheads')->insert([['id'=>101,'project_id'=>10,'head_accounting_id'=>1,'subhead_accounting_id'=>5],
            ['id'=>102,'project_id'=>10,'head_accounting_id'=>1,'subhead_accounting_id'=>6],['id'=>201,'project_id'=>20,'head_accounting_id'=>1,'subhead_accounting_id'=>5]]);
        DB::table('dealers')->insert([
            ['id'=>1,'project_id'=>10,'name'=>'Booked dealer','project_head_subhead_id'=>101,'is_active'=>1],
            ['id'=>2,'project_id'=>10,'name'=>'Other dealer','project_head_subhead_id'=>102,'is_active'=>1],
            ['id'=>3,'project_id'=>20,'name'=>'Foreign dealer','project_head_subhead_id'=>201,'is_active'=>1]]);
        DB::table('users')->insert([['id'=>11,'project_id'=>10],['id'=>21,'project_id'=>20]]);
    }
    private function input(Revision $s):array
    {
        return ['dealer_id'=>1,'decided_by'=>11,'commission_type'=>'percentage','basis'=>'before_discount','percentage'=>'2',
            'reason'=>'Signed agreement reference','expected_version'=>$s->initialVersion($s->initialBooking(10,1))];
    }

    public function test_authorized_initial_agreement_has_actual_terms_and_frozen_policy_and_cannot_be_repeated():void
    {
        $s=app(Revision::class);$input=$this->input($s);
        self::assertSame([1],$s->initialDealers($s->initialBooking(10,1))->pluck('id')->all());
        $id=$s->createInitial(10,1,$input,11);
        $agreement=DB::table('booking_dealer_agreements')->where('id',$id)->first();
        self::assertEquals(20000,$agreement->agreed_amount);
        self::assertSame('Booked dealer',$agreement->dealer_name);
        self::assertSame('dealer_agreement_initial_create',DB::table('booking_edit_audits')->value('operation'));
        self::assertSame('25.0000',app(\App\Services\Booking\DealerCommissionPolicy::class)->frozenThreshold(\App\Models\Booking::findOrFail(1)));
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $s->createInitial(10,1,$input,11);
    }

    public function test_foreign_dealer_and_other_booked_dealer_cannot_be_used():void
    {
        $s=app(Revision::class);$input=$this->input($s);
        foreach([2,3] as $dealer){
            try{$s->createInitial(10,1,array_replace($input,['dealer_id'=>$dealer]),11);self::fail('Invalid dealer accepted.');}
            catch(\Illuminate\Validation\ValidationException $e){self::assertArrayHasKey('dealer_id',$e->errors());}
        }
        self::assertSame(0,DB::table('booking_dealer_agreements')->count());
    }

    public function test_missing_frozen_policy_is_not_invented():void
    {
        DB::table('bookings')->where('id',1)->update(['agreement_details'=>null]);
        $s=app(Revision::class);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $s->createInitial(10,1,$this->input($s),11);
    }

    public function test_template_compiles():void
    {
        self::assertNotEmpty(token_get_all(\Illuminate\Support\Facades\Blade::compileString(file_get_contents(resource_path('views/admin/booking/partials/dealer-agreement-initial.blade.php'))),TOKEN_PARSE));
    }
}
