<?php
namespace Tests\Feature;

use App\Http\Controllers\CorrespondenceLetterController;
use App\Services\Correspondence\{PdfRenderer,PrintLayout,PrintSnapshot,PrintQr};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Schema,Storage};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class CorrespondencePhase04IntegrationTest extends TestCase
{
 private array $layout;
 protected function setUp():void
 {
  parent::setUp();
  // Fail closed: never create/drop tables on an operator database.
  $this->assertSame('sqlite',DB::connection()->getDriverName());
  $this->assertSame(':memory:',DB::connection()->getDatabaseName());
  Schema::create('projects',function(Blueprint $t){$t->id();$t->boolean('is_active');});
  (require database_path('migrations/2026_12_02_120000_create_correspondence_letters.php'))->up();
  (require database_path('migrations/2026_12_02_160000_add_notice_identity_to_correspondence_letters.php'))->up();
  DB::table('projects')->insert([['id'=>1,'is_active'=>1],['id'=>2,'is_active'=>1]]);
  Storage::fake('local');
  $this->layout=PrintLayout::normalize(['top'=>35,'bottom'=>25,'left'=>20,'right'=>20]);
  $this->select(1);
 }
 private function select(int $project):void
 {
  $user=new class extends \Illuminate\Foundation\Auth\User {
   public function hasRole($role):bool{return false;}
  };
  $user->forceFill(['id'=>42,'project_id'=>$project]);
  $this->actingAs($user);
  $this->app->instance('request',Request::create('/','GET',[],['selected_action'=>(string)$project]));
 }
 private function draft(int $project=1):int
 {
  return DB::table('correspondence_letters')->insertGetId([
   'project_id'=>$project,'category'=>'Job / Appointment Letter','recipient'=>'Integration recipient',
   'subject'=>'Integration subject','issue_date'=>'2026-12-02','body_html'=>'<p>Testing only</p>',
   'layout'=>json_encode($this->layout),'created_by'=>42,'updated_by'=>42,
  ]);
 }
 private function controller():CorrespondenceLetterController{return app(CorrespondenceLetterController::class);}
 private function pdf():string{return "%PDF-1.4\nfixture bytes\n%%EOF";}
 public function test_renderer_failure_keeps_draft_and_creates_no_snapshot():void
 {
  config(['correspondence.python'=>null]);
  $id=$this->draft();
  $response=$this->controller()->issue($id,new PdfRenderer);
  $this->assertSame(503,$response->getStatusCode());
  $row=DB::table('correspondence_letters')->find($id);
  $this->assertSame('Draft',$row->status);
  $this->assertNull($row->serial);
  $this->assertNull($row->snapshot);
  $this->assertSame([],Storage::disk('local')->allFiles('correspondence'));
 }
 public function test_post_snapshot_letter_failure_rolls_back_and_removes_only_orphan():void
 {
  $id=$this->draft();
  $existing=PrintSnapshot::save(1,$this->pdf(),$this->layout,'Existing');
  $before=(array)DB::table('correspondence_letters')->find($id);
  DB::unprepared("CREATE TRIGGER reject_letter_issue BEFORE UPDATE ON correspondence_letters WHEN NEW.status = 'Issued' BEGIN SELECT RAISE(ABORT, 'injected issue failure'); END");
  $renderer=new class extends PdfRenderer {
   public function render(string $html):string{return "%PDF-1.4\nfixture\n%%EOF";}
  };
  try{$response=$this->controller()->issue($id,$renderer);}
  finally{DB::unprepared('DROP TRIGGER reject_letter_issue');}
  $this->assertSame(503,$response->getStatusCode());
  $this->assertSame($before,(array)DB::table('correspondence_letters')->find($id));
  $this->assertSame($this->pdf(),PrintSnapshot::read(1,$existing));
  $this->assertCount(2,Storage::disk('local')->allFiles('correspondence'));
  $retry=$this->controller()->issue($id,$renderer);
  $this->assertSame(200,$retry->getStatusCode());
  $this->assertSame('SYS-2026-0001',$retry->getData()->serial);
 }
 public function test_post_snapshot_notice_batch_failure_rolls_back_all_rows():void
 {
  $a=$this->draft();$b=$this->draft();
  foreach([$a,$b] as $i=>$id)DB::table('correspondence_letters')->where('id',$id)->update([
   'status'=>'Generated','serial'=>'NTC-2026-000'.($i+1),'notice_booking_id'=>$id,'notice_data'=>'{}','events'=>'[]',
  ]);
  $before=DB::table('correspondence_letters')->orderBy('id')->get()->toJson();
  $existing=PrintSnapshot::save(1,$this->pdf(),$this->layout,'Existing');
  DB::unprepared("CREATE TRIGGER reject_second_notice BEFORE UPDATE ON correspondence_letters WHEN OLD.id = ".(int)$b." BEGIN SELECT RAISE(ABORT, 'injected batch failure'); END");
  $renderer=new class extends PdfRenderer {
   public function render(string $html):string{return "%PDF-1.4\nfixture\n%%EOF";}
  };
  $request=Request::create('/','POST',['ids'=>[$a,$b],'layout'=>$this->layout,'preview'=>false]);
  try{$response=app(\App\Http\Controllers\CorrespondenceNoticeController::class)->printBatch($request,$renderer);}
  finally{DB::unprepared('DROP TRIGGER reject_second_notice');}
  $this->assertSame(503,$response->getStatusCode());
  $this->assertSame($before,DB::table('correspondence_letters')->orderBy('id')->get()->toJson());
  $this->assertCount(2,Storage::disk('local')->allFiles('correspondence'));
  $this->assertSame($this->pdf(),PrintSnapshot::read(1,$existing));
  $retry=app(\App\Http\Controllers\CorrespondenceNoticeController::class)->printBatch($request,$renderer);
  $this->assertSame(200,$retry->getStatusCode());
  $this->assertSame(2,$retry->getData()->count);
 }
 public function test_snapshot_roundtrip_and_corruption_rejection():void
 {
  $id=PrintSnapshot::save(1,$this->pdf(),$this->layout,'<p>Test</p>');
  $this->assertSame($this->pdf(),PrintSnapshot::read(1,$id));
  Storage::disk('local')->put("correspondence/1/$id/document.pdf",'%PDF-corrupted');
  $this->expectExceptionMessage('Snapshot checksum mismatch');
  PrintSnapshot::read(1,$id);
 }
 public function test_discard_removes_only_target_snapshot():void
 {
  $a=PrintSnapshot::save(1,$this->pdf(),$this->layout,'A');
  $b=PrintSnapshot::save(1,$this->pdf(),$this->layout,'B');
  PrintSnapshot::discard(1,$a);
  $this->assertFalse(Storage::disk('local')->exists("correspondence/1/$a/document.pdf"));
  $this->assertSame($this->pdf(),PrintSnapshot::read(1,$b));
 }
 public function test_cross_project_controller_access_is_denied():void
 {
  $id=$this->draft(2);
  foreach(['show','preview','pdf'] as $method){
   try{$this->controller()->$method($id);$this->fail("$method allowed foreign project");}
   catch(HttpExceptionInterface $e){$this->assertSame(404,$e->getStatusCode());}
  }
  $this->assertSame(0,$this->controller()->index(Request::create('/'))->getData()->total);
 }
 public function test_existing_issued_letter_retries_preserve_serial_and_snapshot():void
 {
  $id=$this->draft();
  $snapshot=PrintSnapshot::save(1,$this->pdf(),$this->layout,'Test');
  DB::table('correspondence_letters')->where('id',$id)->update([
   'serial'=>'SYS-2026-0001','serial_year'=>2026,'serial_sequence'=>1,'status'=>'Issued','snapshot'=>$snapshot,
  ]);
  config(['correspondence.python'=>null]);
  $this->assertSame('SYS-2026-0001',$this->controller()->issue($id,new PdfRenderer)->getData()->serial);
  $this->assertSame($this->pdf(),$this->controller()->pdf($id)->getContent());
  $this->assertSame($snapshot,DB::table('correspondence_letters')->find($id)->snapshot);
 }
 public function test_database_rejects_duplicate_global_sequence_across_projects():void
 {
  $a=$this->draft(1);$b=$this->draft(2);
  DB::table('correspondence_letters')->where('id',$a)->update(['serial_year'=>2026,'serial_sequence'=>1]);
  $this->expectException(\Illuminate\Database\QueryException::class);
  DB::table('correspondence_letters')->where('id',$b)->update(['serial_year'=>2026,'serial_sequence'=>1]);
 }
}
