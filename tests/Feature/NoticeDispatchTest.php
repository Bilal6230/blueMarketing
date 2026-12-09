<?php
namespace Tests\Feature;
use App\Services\Correspondence\NoticeDispatch;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;
final class NoticeDispatchTest extends TestCase
{
 protected function setUp():void{
  parent::setUp();
  $this->assertSame('sqlite',DB::connection()->getDriverName());
  $this->assertSame(':memory:',DB::connection()->getDatabaseName());
  Schema::create('correspondence_letters',function(Blueprint $t){
   $t->id();$t->integer('project_id');$t->integer('notice_booking_id')->nullable();$t->string('status');$t->text('events')->nullable();$t->string('courier')->nullable();$t->string('tracking')->nullable();$t->string('snapshot')->nullable();$t->text('layout')->nullable();$t->integer('updated_by')->nullable();$t->timestamps();
  });
  foreach([[1,3,240],[2,3,239],[3,4,240],[4,3,null]] as [$id,$p,$b])DB::table('correspondence_letters')->insert(['id'=>$id,'project_id'=>$p,'notice_booking_id'=>$b,'status'=>'Generated','events'=>'[]']);
 }
 public function test_notice_controller_loads_and_dispatch_route_targets_non_inherited_method():void{
  $controller=new \App\Http\Controllers\CorrespondenceNoticeController();
  $this->assertTrue(method_exists($controller,'updateDispatchStatus'));
  $route=app('router')->getRoutes()->getByName('correspondence.notices.dispatch');
  $this->assertNotNull($route);
  $this->assertSame('updateDispatchStatus',$route->getActionMethod());
 }
 public function test_whatsapp_routes_use_expected_verbs_and_permissions():void{
  foreach(['prepare'=>'POST','state'=>'GET','open'=>'POST','pdf'=>'GET','confirm'=>'POST','consent'=>'POST'] as $action=>$verb){
   $route=app('router')->getRoutes()->getByName('correspondence.notices.whatsapp.'.$action);
   $this->assertNotNull($route);$this->assertContains($verb,$route->methods());
   $this->assertContains('permission:correspondence notice dispatch',$route->gatherMiddleware());
   $this->assertContains('permission:correspondence notice print',$route->gatherMiddleware());
   if($action==='consent')$this->assertContains('permission:update lead',$route->gatherMiddleware());
  }
 }
 public function test_notice_register_compiled_blade_has_valid_php_syntax():void{
  $compiled=app('blade.compiler')->compileString(file_get_contents(resource_path('views/admin/correspondence/notice-register.blade.php')));
  // TOKEN_PARSE validates PHP grammar without executing the view or querying live data.
  $tokens=token_get_all($compiled,TOKEN_PARSE);
  $this->assertNotEmpty($tokens);
  $this->assertStringContainsString('nrBulkWhatsApp',$compiled);
  $this->assertStringContainsString('nrWaConsent',$compiled);
 }
 public function test_dispatch_lifecycle_and_audit():void{
  NoticeDispatch::change(3,1,['status'=>'Printed'],42);
  NoticeDispatch::change(3,1,['status'=>'Dispatched','method'=>'Courier','courier'=>'TCS','tracking'=>'TEST-1'],42);
  NoticeDispatch::change(3,1,['status'=>'Delivered','note'=>'Received'],43);
  $r=DB::table('correspondence_letters')->find(1);
  $this->assertSame('Delivered',$r->status);$this->assertSame('TCS',$r->courier);$this->assertSame('TEST-1',$r->tracking);
  $events=json_decode($r->events,true);$this->assertSame(['Printed','Dispatched','Delivered'],array_column($events,'action'));$this->assertSame(43,$events[2]['user_id']);
 }
 public function test_invalid_transitions_and_foreign_records_rejected():void{
  foreach([[1,'Delivered',409],[3,'Printed',404],[4,'Printed',404]] as [$id,$status,$code]){
   try{NoticeDispatch::change(3,$id,['status'=>$status],42);$this->fail('Invalid transition accepted');}
   catch(HttpExceptionInterface $e){$this->assertSame($code,$e->getStatusCode());}
  }
  $this->assertSame('Generated',DB::table('correspondence_letters')->find(1)->status);
 }
 public function test_courier_details_required():void{
  NoticeDispatch::change(3,1,['status'=>'Printed'],42);
  try{NoticeDispatch::change(3,1,['status'=>'Dispatched','method'=>'Courier'],42);$this->fail('Missing tracking accepted');}
  catch(ValidationException $e){$this->assertArrayHasKey('tracking',$e->errors());}
  $this->assertSame('Printed',DB::table('correspondence_letters')->find(1)->status);
 }
 public function test_pdf_history_preserves_first_individual_snapshot_and_status():void{
  $a=str_repeat('a',32);$b=str_repeat('b',32);$c=str_repeat('c',32);
  NoticeDispatch::attachPdf(3,[1,2],$a,[],42);
  $this->assertNull(DB::table('correspondence_letters')->find(1)->snapshot);
  NoticeDispatch::attachPdf(3,[1],$b,['size'=>'a4'],42);
  NoticeDispatch::attachPdf(3,[1],$c,['size'=>'legal'],42);
  $r=DB::table('correspondence_letters')->find(1);
  $this->assertSame($b,$r->snapshot);$this->assertSame('Generated',$r->status);
  $this->assertSame([$a,$b,$c],array_map(fn($e)=>$e['details']['snapshot'],json_decode($r->events,true)));
 }
}
