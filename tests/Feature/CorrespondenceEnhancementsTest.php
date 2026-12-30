<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Communication\CrmEmailTransport;
use App\Services\Correspondence\{PdfRenderer,PrintLayout,PrintSnapshot,NoticeSmsTransport,RegisterMetadata,TemplateContent,NoticeRequest};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema,Storage};
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

final class CorrespondenceEnhancementsTest extends TestCase
{
 private const ROOT='/admin/correspondence/';
 private array $layout;
 private string $pdf='%PDF-1.4 fixture';
 protected function setUp():void
 {
  parent::setUp();
  $this->assertSame('sqlite',DB::connection()->getDriverName());
  $this->assertSame(':memory:',DB::connection()->getDatabaseName());
  Schema::create('projects',function(Blueprint $t){$t->id();$t->boolean('is_active');});
  (require database_path('migrations/2026_12_02_120000_create_correspondence_letters.php'))->up();
  (require database_path('migrations/2026_12_02_160000_add_notice_identity_to_correspondence_letters.php'))->up();
  (require database_path('migrations/2026_12_01_230000_create_correspondence_templates.php'))->up();
  Schema::create('users',function(Blueprint $t){$t->id();$t->string('name');$t->unsignedInteger('status_id');$t->unsignedInteger('project_id');$t->timestamps();$t->softDeletes();});
  Schema::create('roles',function(Blueprint $t){$t->id();$t->string('name');$t->string('guard_name');$t->timestamps();});
  Schema::create('permissions',function(Blueprint $t){$t->id();$t->string('name');$t->string('guard_name');$t->timestamps();});
  Schema::create('model_has_roles',function(Blueprint $t){$t->unsignedBigInteger('role_id');$t->string('model_type');$t->unsignedBigInteger('model_id');});
  Schema::create('model_has_permissions',function(Blueprint $t){$t->unsignedBigInteger('permission_id');$t->string('model_type');$t->unsignedBigInteger('model_id');});
  Schema::create('role_has_permissions',function(Blueprint $t){$t->unsignedBigInteger('permission_id');$t->unsignedBigInteger('role_id');});
  DB::table('projects')->insert([['id'=>1,'is_active'=>1],['id'=>2,'is_active'=>1]]);
  DB::table('users')->insert([['id'=>42,'name'=>'Issue actor','status_id'=>1,'project_id'=>1],['id'=>43,'name'=>'Receiver','status_id'=>1,'project_id'=>1],['id'=>44,'name'=>'Foreign','status_id'=>1,'project_id'=>2]]);
  Schema::create('leads',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('first_name');$t->string('last_name');$t->string('email');$t->string('mobile_number');$t->string('phone_number')->nullable();$t->boolean('is_active');$t->softDeletes();});
  Schema::create('plots',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('name');$t->boolean('sold');$t->softDeletes();});
  Schema::create('bookings',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('customer_id');$t->integer('plot_id');$t->string('status');$t->string('cancel_status');$t->string('cancel_type')->nullable();$t->timestamp('cancel_posted_at')->nullable();$t->text('reason')->nullable();$t->text('buyer_snapshot')->nullable();$t->softDeletes();});
  DB::table('leads')->insert([['id'=>1,'project_id'=>1,'first_name'=>'Original','last_name'=>'Customer','email'=>'old@example.test','mobile_number'=>'03001234567','is_active'=>1],['id'=>2,'project_id'=>2,'first_name'=>'Foreign','last_name'=>'Customer','email'=>'foreign@example.test','mobile_number'=>'03005555555','is_active'=>1]]);
  DB::table('plots')->insert([['id'=>1,'project_id'=>1,'name'=>'R-101','sold'=>0],['id'=>2,'project_id'=>2,'name'=>'R-202','sold'=>0]]);
  DB::table('bookings')->insert([['id'=>1,'project_id'=>1,'customer_id'=>1,'plot_id'=>1,'status'=>'active','cancel_status'=>'1','cancel_type'=>'payment_not_received','cancel_posted_at'=>'2026-12-25 12:00:00','reason'=>'Fixture','buyer_snapshot'=>json_encode(['buyer_name'=>'Historic Customer','email'=>'old@example.test','mobile'=>'03001234567'])],['id'=>2,'project_id'=>2,'customer_id'=>2,'plot_id'=>2,'status'=>'active','cancel_status'=>'1','cancel_type'=>'payment_not_received','cancel_posted_at'=>'2026-12-25 12:00:00','reason'=>'Fixture','buyer_snapshot'=>null]]);
  app(PermissionRegistrar::class)->forgetCachedPermissions();Storage::fake('local');
  $user=User::whereKey(42)->firstOrFail();
  $this->actingAs($user)->withCredentials()->withCookie('selected_action','1');
  $this->layout=PrintLayout::normalize(['top'=>25,'right'=>20,'bottom'=>25,'left'=>20]);
  $this->app->bind(PdfRenderer::class,fn()=>new class extends PdfRenderer {public function render(string $html):string{return "%PDF-1.4\nfixture\n%%EOF";}});
 }
 private function grant(string ...$names):void
 {
  foreach($names as $name)Permission::findOrCreate($name,'web');
  auth()->user()->givePermissionTo(...$names);app(PermissionRegistrar::class)->forgetCachedPermissions();
 }
 private function attachment():array{return ['name'=>'document.pdf','content'=>base64_encode($this->pdf)];}
 private function inward():array{return ['manual_no'=>'DIARY-101','recipient'=>'Authority','subject'=>'Received issue','issue_date'=>now()->toDateString(),'category'=>'Reminder','assignee_id'=>43,'attachments'=>[$this->attachment()]];}
 public function test_inward_register_reply_link_signatory_and_private_evidence():void
 {
  $this->grant('correspondence letter view','correspondence letter create','correspondence letter edit','correspondence letter issue','correspondence letter dispatch');
  $this->getJson(self::ROOT.'letters/people')->assertOk()->assertJsonCount(2,'assignees')->assertJsonPath('signatories.0.id',42)->assertJsonCount(1,'signatories');
  $invalid=$this->inward();$invalid['assignee_id']=44;
  $this->postJson(self::ROOT.'letters/inward',$invalid)->assertUnprocessable();
  $input=$this->inward();$id=$this->postJson(self::ROOT.'letters/inward',$input)->assertCreated()->json('id');
  $this->postJson(self::ROOT.'letters/inward',$input)->assertUnprocessable();
  $this->getJson(self::ROOT.'letters/records')->assertOk()->assertJsonPath('total',0);
  $this->getJson(self::ROOT.'letters/inward')->assertOk()->assertJsonPath('data.0.assignee','Receiver');
  $row=$this->getJson(self::ROOT.'letters/inward/'.$id)->assertOk()->assertJsonPath('metadata.assignee.id',43)->assertJsonMissingPath('metadata.attachments.0.encrypted');
  $file=$row->json('metadata.attachments.0.id');
  $this->get(self::ROOT."letters/records/$id/attachments/$file")->assertOk()->assertContent($this->pdf)->assertHeader('X-Content-Type-Options','nosniff');
  $this->postJson(self::ROOT."letters/records/$id/issue")->assertNotFound();
  $draft=['recipient'=>'Authority','subject'=>'Reply','issue_date'=>now()->toDateString(),'category'=>'Reminder','layout'=>$this->layout,'body_html'=>'<p>Letter body.</p>','cc'=>'Office copy','your_reference'=>'REF-101','enclosures'=>'Supporting document','signatory_id'=>42,'reply_to'=>$id,'attachments'=>[$this->attachment()]];
  $draft['signatory_id']=43;$this->postJson(self::ROOT.'letters/records',$draft)->assertUnprocessable();
  $draft['signatory_id']=42;$reply=$this->postJson(self::ROOT.'letters/records',$draft)->assertCreated()->json('id');
  $this->getJson(self::ROOT.'letters/inward/'.$id)->assertJsonPath('replies.0.id',$reply);
  $this->get(self::ROOT."letters/records/$reply/attachments/$file")->assertNotFound();
  $this->getJson(self::ROOT."letters/records/$reply/preview")->assertOk()->assertJsonPath('html',fn($html)=>str_contains($html,'REF-101')&&str_contains($html,'DIARY-101')&&str_contains($html,'Issue actor'));
  $this->postJson(self::ROOT."letters/records/$reply/issue")->assertOk();
  $this->postJson(self::ROOT."letters/records/$reply/status",['status'=>'Printed'])->assertOk();
  $this->postJson(self::ROOT."letters/records/$reply/status",['status'=>'Couriered','courier'=>'Courier','tracking'=>'Track'])->assertOk();
  $this->postJson(self::ROOT."letters/records/$reply/status",['status'=>'Delivered','delivery_date'=>now()->toDateString(),'proof'=>[$this->attachment()]])->assertOk();
  $detail=$this->getJson(self::ROOT."letters/records/$reply")->assertOk()->assertJsonPath('status','Delivered');
  $events=$detail->json('events');$last=end($events);$this->assertSame(now()->toDateString(),$last['details']['delivery_date']);$this->assertArrayNotHasKey('encrypted',$last['details']['proof'][0]);
  $this->get(self::ROOT."letters/records/$reply/attachments/".$last['details']['proof'][0]['id'])->assertOk()->assertContent($this->pdf);
 }
 public function test_general_letter_email_sms_are_reviewed_issued_and_deduplicated():void
 {
  $this->grant('correspondence letter view','correspondence letter create','correspondence letter issue','correspondence letter print','correspondence letter dispatch');
  $id=$this->postJson(self::ROOT.'letters/records',['recipient'=>'Test Recipient','subject'=>'General letter','issue_date'=>now()->toDateString(),'category'=>'Reminder','layout'=>$this->layout,'body_html'=>'<p>Letter body.</p>','recipient_email'=>'recipient@example.test','recipient_phone'=>'03001234567'])->assertCreated()->json('id');
  $url=self::ROOT."letters/records/$id/electronic";
  $this->getJson($url)->assertOk()->assertJsonPath('email.available',false)->assertJsonPath('sms.available',false);
  $this->postJson(self::ROOT."letters/records/$id/issue")->assertOk();
  config(['mail.default'=>'array','mail.from.address'=>'office@example.test','services.notice_sms.enabled'=>'1','services.notice_sms.account_sid'=>'AC'.str_repeat('a',32),'services.notice_sms.auth_token'=>str_repeat('b',32),'services.notice_sms.from'=>'+12025550123']);
  $mail=new class extends CrmEmailTransport {public array $sent=[];public function deliver(string $mode,array $payload):void{$this->sent[]=$payload;}};
  $sms=new class extends NoticeSmsTransport {public array $sent=[];public function deliver(string $to,string $body):string{$this->sent[]=[$to,$body];return 'SM'.str_repeat('c',32);}};
  $this->app->instance(CrmEmailTransport::class,$mail);$this->app->instance(NoticeSmsTransport::class,$sms);
  $this->getJson($url)->assertOk()->assertJsonPath('email.recipient','recipient@example.test')->assertJsonPath('sms.recipient','+923001234567');
  $this->postJson($url,['channel'=>'email','expected_recipient'=>'wrong@example.test','confirmed'=>true])->assertConflict();
  $this->postJson($url,['channel'=>'email','expected_recipient'=>'recipient@example.test'])->assertUnprocessable();
  $this->assertCount(0,$mail->sent);
  $this->postJson($url,['channel'=>'email','expected_recipient'=>'recipient@example.test','confirmed'=>true])->assertOk()->assertJsonPath('status','sandbox');
  $this->postJson($url,['channel'=>'email','expected_recipient'=>'recipient@example.test','confirmed'=>true])->assertConflict();
  $this->postJson($url,['channel'=>'sms','expected_recipient'=>'+923001234567','confirmed'=>true])->assertOk()->assertJsonPath('status','accepted');
  $this->assertCount(1,$mail->sent);$this->assertCount(1,$sms->sent);
  $this->assertStringContainsString('Official letter',$sms->sent[0][1]);
  $this->assertDatabaseHas('correspondence_letters',['id'=>$id,'status'=>'Issued']);
  $this->getJson(self::ROOT."letters/records/$id")->assertOk()->assertJsonFragment(['action'=>'Electronic accepted']);
  $this->getJson($url)->assertOk()->assertJsonPath('email.available',false)->assertJsonPath('sms.available',false);
  $this->actingAs(User::find(43));
  $this->getJson($url)->assertForbidden();
 }
 public function test_notice_templates_cancelled_booking_and_explicit_verified_electronic_dispatch():void
 {
  $this->grant('read plot','view booking report','correspondence notice view','correspondence notice generate','correspondence notice print','correspondence notice dispatch');
  $this->postJson(self::ROOT.'notices/cancellation/2',['language'=>'en','confirmed'=>true])->assertNotFound();
  $this->postJson(self::ROOT.'notices/cancellation/1',['language'=>'en'])->assertUnprocessable();
  $id=$this->postJson(self::ROOT.'notices/cancellation/1',['language'=>'en','confirmed'=>true])->assertCreated()->json('id');
  $this->postJson(self::ROOT.'notices/cancellation/1',['language'=>'en','confirmed'=>true])->assertCreated()->assertJsonPath('id',$id);
  $this->assertSame(1,DB::table('correspondence_letters')->count());
  $this->assertSame('Historic Customer',DB::table('correspondence_letters')->find($id)->recipient);
  $snapshot=PrintSnapshot::save(1,$this->pdf,$this->layout,'Notice');
  DB::table('correspondence_letters')->where('id',$id)->update(['snapshot'=>$snapshot]);
  config(['mail.default'=>'array','mail.from.address'=>'office@example.test','services.notice_sms.enabled'=>'1','services.notice_sms.account_sid'=>'AC'.str_repeat('a',32),'services.notice_sms.auth_token'=>str_repeat('b',32),'services.notice_sms.from'=>'+12025550123']);
  $mail=new class extends CrmEmailTransport {public array $sent=[];public function deliver(string $mode,array $payload):void{$this->sent[]=$payload;}};
  $sms=new class extends NoticeSmsTransport {public array $sent=[];public function deliver(string $to,string $body):string{$this->sent[]=[$to,$body];return 'SM'.str_repeat('c',32);}};
  $this->app->instance(CrmEmailTransport::class,$mail);$this->app->instance(NoticeSmsTransport::class,$sms);
  $this->getJson(self::ROOT."notices/records/$id/electronic")->assertOk()->assertJsonPath('email.recipient','old@example.test')->assertJsonPath('sms.recipient','+923001234567');
  $this->postJson(self::ROOT."notices/records/$id/electronic",['channel'=>'email','expected_recipient'=>'foreign@example.test','confirmed'=>true])->assertConflict();
  $this->assertCount(0,$mail->sent);
  $this->postJson(self::ROOT."notices/records/$id/electronic",['channel'=>'email','expected_recipient'=>'old@example.test','confirmed'=>true])->assertOk()->assertJsonPath('status','sandbox');
  $this->assertCount(1,$mail->sent);
  $this->postJson(self::ROOT."notices/records/$id/electronic",['channel'=>'email','expected_recipient'=>'old@example.test','confirmed'=>true])->assertConflict();
  $this->postJson(self::ROOT."notices/records/$id/electronic",['channel'=>'sms','expected_recipient'=>'+923001234567','confirmed'=>true])->assertOk()->assertJsonPath('status','accepted');
  $this->assertCount(1,$sms->sent);$this->assertStringContainsString('Official notice',$sms->sent[0][1]);
  $this->getJson(self::ROOT."notices/records/$id/electronic")->assertOk()->assertJsonPath('email.available',false)->assertJsonPath('sms.available',false);
  $this->postJson(self::ROOT."notices/records/$id/dispatch",['status'=>'Printed'])->assertOk();
  $this->postJson(self::ROOT."notices/records/$id/dispatch",['status'=>'Dispatched','method'=>'Hand'])->assertOk();
  $this->postJson(self::ROOT."notices/records/$id/dispatch",['status'=>'Delivered','delivery_date'=>now()->toDateString(),'proof'=>[$this->attachment()]])->assertOk();
  $events=$this->getJson(self::ROOT."notices/records/$id")->assertOk()->json('events');$latest=end($events);$this->assertArrayNotHasKey('encrypted',$latest['details']['proof'][0]);
  $this->get(self::ROOT."notices/records/$id/attachments/".$latest['details']['proof'][0]['id'])->assertOk()->assertContent($this->pdf);
  $this->assertSame('1',(string)DB::table('bookings')->find(1)->cancel_status);
 }
 public function test_new_defaults_sanitize_and_bind_allowed_audience():void
 {
  $this->grant('correspondence template view','correspondence template create');
  foreach(TemplateContent::defaults() as $row)TemplateContent::validateTags(TemplateContent::sanitize($row['body_html']));
  $this->assertArrayHasKey('second_ur',TemplateContent::defaults());
  $this->assertArrayHasKey('possession_en',TemplateContent::defaults());
  $this->assertSame('Possession Notice',NoticeRequest::category('general','Possession Notice'));
  $this->assertSame('Second Reminder',NoticeRequest::category('all','Second Reminder'));
  $this->assertGreaterThan(10,count(TemplateContent::defaults()));
  $catalog=TemplateContent::defaults();
  // Emulate the old two-starter project, including an edited and archived starter.
  foreach(['overdue','final'] as $key) {
   DB::table('correspondence_templates')->insert($catalog[$key]+[
    'project_id'=>1,'default_key'=>$key,'language'=>'ur','deleted_at'=>$key==='final'?now():null,
   ]);
  }
  DB::table('correspondence_templates')->where('project_id',1)->where('default_key','overdue')->update(['name'=>'Customized overdue notice']);
  DB::table('correspondence_templates')->insert($catalog['overdue']+['project_id'=>2,'default_key'=>'overdue','language'=>'ur']);
  $count=count($catalog);
  $this->getJson(self::ROOT.'templates')->assertOk()->assertJsonPath('total',1)
   ->assertJsonPath('default_templates.available',$count)->assertJsonPath('default_templates.installed',1)
   ->assertJsonPath('default_templates.archived',1)->assertJsonPath('default_templates.missing',$count-2);
  // A directory GET must not install anything.
  $this->assertSame(2,DB::table('correspondence_templates')->where('project_id',1)->count());
  $this->postJson(self::ROOT.'templates/defaults')->assertOk()->assertJsonPath('added',$count-2)
   ->assertJsonPath('default_templates.installed',$count-1)->assertJsonPath('default_templates.missing',0);
  $this->assertSame($count,DB::table('correspondence_templates')->where('project_id',1)->count());
  $this->assertSame(1,DB::table('correspondence_templates')->where('project_id',2)->count());
  $this->assertTrue(DB::table('correspondence_templates')->where('project_id',1)->where('language','en')->exists());
  $this->postJson(self::ROOT.'templates/defaults')->assertOk()->assertJsonPath('added',0);
  $this->assertDatabaseHas('correspondence_templates',['project_id'=>1,'default_key'=>'overdue','name'=>'Customized overdue notice']);
  $this->assertNotNull(DB::table('correspondence_templates')->where('project_id',1)->where('default_key','final')->value('deleted_at'));
  $this->assertSame(0,DB::table('correspondence_letters')->count());
 }
 public function test_changed_contacts_and_uncertain_provider_outcome_never_resend():void
 {
  $this->grant('read plot','view booking report','correspondence notice view','correspondence notice generate','correspondence notice print','correspondence notice dispatch');
  $id=$this->postJson(self::ROOT.'notices/cancellation/1',['language'=>'en','confirmed'=>true])->assertCreated()->json('id');
  config(['services.notice_sms.enabled'=>'1','services.notice_sms.account_sid'=>'AC'.str_repeat('a',32),'services.notice_sms.auth_token'=>str_repeat('b',32),'services.notice_sms.from'=>'+12025550123']);
  $sms=new class extends NoticeSmsTransport {public int $calls=0;public function deliver(string $to,string $body):string{$this->calls++;throw new \RuntimeException('Timeout');}};
  $this->app->instance(NoticeSmsTransport::class,$sms);
  DB::table('leads')->where('id',1)->update(['mobile_number'=>'03001111111']);
  $request=['channel'=>'sms','expected_recipient'=>'+923001234567','confirmed'=>true];
  $this->postJson(self::ROOT."notices/records/$id/electronic",$request)->assertConflict();
  $this->assertSame(0,$sms->calls);
  DB::table('leads')->where('id',1)->update(['mobile_number'=>'03001234567']);
  $this->postJson(self::ROOT."notices/records/$id/electronic",$request)->assertStatus(502);
  $this->postJson(self::ROOT."notices/records/$id/electronic",$request)->assertConflict();
  $this->assertSame(1,$sms->calls);
  $events=RegisterMetadata::decode(DB::table('correspondence_letters')->find($id)->events);
  $this->assertSame('Electronic outcome unknown',end($events)['action']);
 }
 public function test_inward_and_electronic_routes_reject_ungranted_actor_and_invalid_file():void
 {
  $this->getJson(self::ROOT.'letters/inward')->assertForbidden();
  $this->postJson(self::ROOT.'letters/inward',$this->inward())->assertForbidden();
  $this->postJson(self::ROOT.'notices/records/1/electronic',[])->assertForbidden();
  $this->grant('correspondence letter view','correspondence letter create');
  $input=$this->inward();$input['attachments'][0]['content']=base64_encode('<script>fixture</script>');
  $this->postJson(self::ROOT.'letters/inward',$input)->assertUnprocessable();
  $this->assertSame(0,DB::table('correspondence_letters')->count());
 }
 protected function tearDown():void{app(PermissionRegistrar::class)->forgetCachedPermissions();parent::tearDown();}
}
