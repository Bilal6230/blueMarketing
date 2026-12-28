<?php
namespace Tests\Feature;
use App\Services\Booking\DealerAgreementRevision as Revision;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
final class DealerAgreementRevisionTest extends TestCase
{
 protected function setUp():void{
  parent::setUp();config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);DB::purge('sqlite');DB::reconnect('sqlite');
  Schema::create('projects',function(Blueprint $t){$t->id();$t->boolean('is_active');});
  Schema::create('bookings',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('lifecycle_status');$t->string('status');$t->string('cancel_status');$t->timestamp('cancel_posted_at')->nullable();$t->decimal('total_price',14,2);$t->decimal('dicount_value',14,2);$t->timestamps();$t->softDeletes();});
  Schema::create('booking_dealer_agreements',function(Blueprint $t){$t->id();$t->integer('booking_id');$t->integer('dealer_id');$t->string('commission_type');$t->string('basis');$t->decimal('percentage',7,4)->nullable();$t->decimal('agreed_amount',14,2);$t->timestamps();});
  Schema::create('booking_edit_audits',function(Blueprint $t){$t->id();$t->integer('booking_id');$t->integer('project_id');$t->integer('user_id');$t->string('operation');$t->text('reason');$t->json('old_values');$t->json('new_values');$t->timestamps();});
  DB::table('projects')->insert([['id'=>10,'is_active'=>1],['id'=>20,'is_active'=>1]]);
  DB::table('bookings')->insert(['id'=>1,'project_id'=>10,'lifecycle_status'=>'approved','status'=>'active','cancel_status'=>'0','total_price'=>900000,'dicount_value'=>100000]);
  DB::table('booking_dealer_agreements')->insert(['id'=>1,'booking_id'=>1,'dealer_id'=>1,'commission_type'=>'fixed','basis'=>'fixed','agreed_amount'=>10000]);
 }
 private function input(Revision $s):array{[$a,$b]=$s->context(10,1);return ['commission_type'=>'percentage','basis'=>'before_discount','percentage'=>'2','reason'=>'Revised agreement','expected_version'=>$s->version($a,$b)];}
 public function test_request_approval_and_history_preserve_original():void{ $this->assertApprovalHistory(12); }
 public function test_requester_cannot_approve_own_revision():void{
  $s=app(Revision::class);$event=$s->request(10,1,$this->input($s),11);
  try{$s->decide(10,1,$event->id,'approve','Approved',11);self::fail('Maker approved own revision');}
  catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){self::assertSame(403,$e->getStatusCode());}
  self::assertEquals(10000,DB::table('booking_dealer_agreements')->value('agreed_amount'));
  self::assertNull($s->history(10,1,1)[0]['decision']);
 }
 private function assertApprovalHistory(int $actor):void{
  Schema::create('dealers',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('project_head_subhead_id');});
  Schema::create('project_head_subheads',function(Blueprint $t){$t->id();$t->integer('project_id');});
  Schema::create('commision_vouchers',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('status');$t->softDeletes();});
  Schema::create('commision_voucher_details',function(Blueprint $t){$t->id();$t->integer('commision_voucher_id');$t->integer('account_id');$t->integer('booking_dealer_agreement_id')->nullable();$t->decimal('credit',14,2);$t->softDeletes();});
  DB::table('dealers')->insert(['id'=>1,'project_id'=>10,'project_head_subhead_id'=>1]);DB::table('project_head_subheads')->insert(['id'=>1,'project_id'=>10]);
  $s=app(Revision::class);$event=$s->request(10,1,$this->input($s),11);
  self::assertEquals(10000,DB::table('booking_dealer_agreements')->value('agreed_amount'));
  self::assertSame('20000.00',$event->new_values['terms']['agreed_amount']);
  $s->decide(10,1,$event->id,'approve','Approved',$actor);
  self::assertEquals(20000,DB::table('booking_dealer_agreements')->value('agreed_amount'));
  $history=$s->history(10,1,1);self::assertCount(1,$history);self::assertEquals(10000,$history[0]['request']->old_values['agreed_amount']);self::assertSame(Revision::APPROVE,$history[0]['decision']->operation);self::assertEquals($actor,$history[0]['decision']->user_id);
 }
 public function test_duplicate_pending_request_is_blocked():void{
  $s=app(Revision::class);$input=$this->input($s);$s->request(10,1,$input,11);
  $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);$s->request(10,1,$input,11);
 }
 public function test_authorized_requester_can_reject_own_request():void{
  $s=app(Revision::class);$event=$s->request(10,1,$this->input($s),11);
  $s->decide(10,1,$event->id,'reject','Rejected',11);
  self::assertEquals(10000,DB::table('booking_dealer_agreements')->value('agreed_amount'));
  self::assertSame(Revision::REJECT,$s->history(10,1,1)[0]['decision']->operation);
 }
 public function test_rejection_does_not_change_terms():void{
  $s=app(Revision::class);$event=$s->request(10,1,$this->input($s),11);$s->decide(10,1,$event->id,'reject','Rejected',12);
  self::assertEquals(10000,DB::table('booking_dealer_agreements')->value('agreed_amount'));self::assertSame(Revision::REJECT,$s->history(10,1,1)[0]['decision']->operation);
 }
 public function test_foreign_project_is_blocked():void{
  $s=app(Revision::class);$this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);$s->context(20,1);
 }
 public function test_templates_compile():void{
  foreach(['dealer-agreement-revisions','partials/dealer-agreement-revision'] as $name)self::assertNotEmpty(token_get_all(\Illuminate\Support\Facades\Blade::compileString(file_get_contents(resource_path('views/admin/booking/'.$name.'.blade.php'))),TOKEN_PARSE));
 }
}
