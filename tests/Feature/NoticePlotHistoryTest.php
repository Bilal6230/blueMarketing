<?php
namespace Tests\Feature;

use App\Services\Correspondence\{NoticeDispatch,PrintSnapshot};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema,Storage};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class NoticePlotHistoryTest extends TestCase
{
 protected function setUp():void
 {
  parent::setUp();
  $this->assertSame('sqlite',DB::connection()->getDriverName());
  $this->assertSame(':memory:',DB::connection()->getDatabaseName());
  Schema::create('plots',function(Blueprint $t){$t->id();$t->integer('project_id');$t->string('name');$t->softDeletes();});
  Schema::create('correspondence_letters',function(Blueprint $t){
   $t->id();$t->integer('project_id');$t->integer('notice_booking_id')->nullable();$t->text('notice_data')->nullable();$t->string('status');$t->string('serial');$t->text('body_html');$t->text('events')->nullable();$t->string('snapshot')->nullable();$t->text('layout')->nullable();$t->integer('updated_by')->nullable();$t->timestamps();
  });
  foreach([[1,3,'B-34'],[2,3,'B-34'],[3,4,'B-34']] as [$id,$p,$name])DB::table('plots')->insert(['id'=>$id,'project_id'=>$p,'name'=>$name]);
  foreach([[1,3,240,1],[2,3,241,1],[3,3,242,2],[4,4,243,1],[5,3,null,1]] as [$id,$p,$booking,$plot])
   DB::table('correspondence_letters')->insert(['id'=>$id,'project_id'=>$p,'notice_booking_id'=>$booking,'notice_data'=>json_encode(['financial'=>['plot_id'=>$plot],'variables'=>['Plot_No'=>'B-34','Short_Amount'=>'73,600.00']]),'status'=>'Generated','serial'=>'NTC-2026-000'.$id,'body_html'=>'<p>Original notice '.$id.'</p>','events'=>'[]']);
  Storage::fake('local');
 }
 public function test_history_uses_saved_plot_identity_across_bookings_and_not_plot_name():void
 {
  $this->assertSame([1,2],NoticeDispatch::plotQuery(3,1)->orderBy('id')->pluck('id')->all());
  DB::table('plots')->where('id',1)->update(['name'=>'Renamed']);
  $this->assertSame([1,2],NoticeDispatch::plotQuery(3,1)->orderBy('id')->pluck('id')->all());
  $this->assertSame([3],NoticeDispatch::plotQuery(3,2)->pluck('id')->all());
 }
 public function test_foreign_missing_and_archived_plot_access_rejected():void
 {
  DB::table('plots')->where('id',2)->update(['deleted_at'=>now()]);
  foreach([2,3,999] as $id){
   try{NoticeDispatch::plotQuery(3,$id);$this->fail('Plot access accepted');}
   catch(HttpExceptionInterface $e){$this->assertSame(404,$e->getStatusCode());}
  }
 }
 public function test_original_individual_pdf_and_notice_content_preserved_after_new_pdf_and_status():void
 {
  $pdf="%PDF-1.4\noriginal fixture\n%%EOF";
  $a4=['size'=>'a4','top'=>25,'right'=>20,'bottom'=>25,'left'=>20,'font'=>12,'line'=>1.6];
  $legal=array_replace($a4,['size'=>'legal']);
  $first=PrintSnapshot::save(3,$pdf,$a4,'<p>Original notice 1</p>');
  NoticeDispatch::attachPdf(3,[1],$first,$a4,42);
  $second=PrintSnapshot::save(3,"%PDF-1.4\nsecond fixture\n%%EOF",$legal,'<p>Original notice 1</p>');
  NoticeDispatch::attachPdf(3,[1],$second,$legal,42);
  NoticeDispatch::change(3,1,['status'=>'Printed'],42);
  $row=NoticeDispatch::plotQuery(3,1)->where('id',1)->first();
  $this->assertSame($first,$row->snapshot);
  $this->assertSame($pdf,PrintSnapshot::read(3,$row->snapshot));
  $this->assertSame('<p>Original notice 1</p>',$row->body_html);
  $this->assertSame('73,600.00',json_decode($row->notice_data,true)['variables']['Short_Amount']);
  $this->assertSame('Printed',$row->status);
 }
 public function test_history_route_loads():void
 {
  $route=app('router')->getRoutes()->getByName('correspondence.notices.plotHistory');
  $this->assertNotNull($route);
  $this->assertSame('plotHistory',$route->getActionMethod());
 }
}
