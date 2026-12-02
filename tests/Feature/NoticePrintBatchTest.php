<?php
namespace Tests\Feature;
use App\Services\Correspondence\{NoticePrintBatch,PrintLayout,PrintSnapshot,PdfRenderer};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema,Storage};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class NoticePrintBatchTest extends TestCase
{
 protected function setUp():void
 {
  parent::setUp();
  $this->assertSame('sqlite',DB::connection()->getDriverName());
  $this->assertSame(':memory:',DB::connection()->getDatabaseName());
  Schema::create('correspondence_letters',function(Blueprint $t){
   $t->id();$t->integer('project_id');$t->integer('notice_booking_id')->nullable();
   $t->string('serial');$t->string('status');$t->text('body_html');$t->date('issue_date');$t->text('notice_data')->nullable();
  });
  foreach([[1,3,240,'Generated'],[2,3,239,'Generated'],[3,4,240,'Generated'],[4,3,null,'Issued'],[5,3,238,'Revoked']] as [$id,$project,$booking,$status])
   DB::table('correspondence_letters')->insert(['id'=>$id,'project_id'=>$project,'notice_booking_id'=>$booking,'serial'=>'NTC-2026-000'.$id,'status'=>$status,'body_html'=>'<p>Saved recipient '.$id.'</p>','issue_date'=>'2026-12-02']);
  Storage::fake('local');
 }
 private function layout():array{return PrintLayout::normalize(['size'=>'a4','top'=>35,'bottom'=>25,'left'=>20,'right'=>20,'serial'=>true,'date'=>true,'qr'=>false]);}
 public function test_saved_content_order_and_page_breaks():void
 {
  $rows=NoticePrintBatch::rows(3,[2,1]);$layout=$this->layout();
  $docs=NoticePrintBatch::documents(3,$rows,$layout);
  $this->assertSame(['NTC-2026-0002','NTC-2026-0001'],array_column($docs,'serial'));
  $html=PrintLayout::html($layout,$docs);
  $this->assertSame(2,substr_count($html,'<section>'));
  $this->assertStringContainsString('section+section{break-before:page}',$html);
  $this->assertStringContainsString('35mm 20mm 25mm 20mm',$html);
  $this->assertStringContainsString('Saved recipient 2',$html);
  $this->assertStringNotContainsString('PREVIEW',$html);
  $pdf="%PDF-1.4\nfixture\n%%EOF";
  $id=PrintSnapshot::save(3,$pdf,$layout,$html);
  $this->assertSame($pdf,PrintSnapshot::read(3,$id));
 }
 public function test_qr_batch_uses_two_scoped_queries_and_rejects_changed_plot():void
 {
  Schema::create('bookings',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('plot_id');});
  Schema::create('plots',function(Blueprint $t){$t->id();$t->integer('project_id');$t->softDeletes();});
  DB::table('bookings')->insert([['id'=>240,'project_id'=>3,'plot_id'=>10],['id'=>239,'project_id'=>3,'plot_id'=>11]]);
  DB::table('plots')->insert([['id'=>10,'project_id'=>3],['id'=>11,'project_id'=>3]]);
  foreach([1=>10,2=>11] as $id=>$plot)DB::table('correspondence_letters')->where('id',$id)->update(['notice_data'=>json_encode(['financial'=>['plot_id'=>$plot]])]);
  $rows=NoticePrintBatch::rows(3,[2,1]);$layout=array_replace($this->layout(),['qr'=>true]);
  DB::flushQueryLog();DB::enableQueryLog();
  try{$docs=NoticePrintBatch::documents(3,$rows,$layout,fn($url)=>$url);$queries=DB::getQueryLog();}
  finally{DB::disableQueryLog();DB::flushQueryLog();}
  $this->assertCount(2,$queries);
  $this->assertSame(route('correspondence.print.plot',['id'=>11]),$docs[0]['qr_png']);
  $this->assertSame(route('correspondence.print.plot',['id'=>10]),$docs[1]['qr_png']);
  DB::table('plots')->where('id',10)->update(['project_id'=>4]);
  try{NoticePrintBatch::documents(3,$rows,$layout,fn($url)=>$url);$this->fail('Foreign plot QR accepted');}
  catch(HttpExceptionInterface $e){$this->assertSame(409,$e->getStatusCode());}
 }
 public function test_foreign_letter_and_revoked_notice_are_rejected():void
 {
  foreach([[3,404],[4,404],[5,409]] as [$id,$status]){
   try{NoticePrintBatch::rows(3,[$id]);$this->fail('Unexpected access');}
   catch(HttpExceptionInterface $e){$this->assertSame($status,$e->getStatusCode());}
  }
 }
 public function test_failed_renderer_does_not_change_generated_records():void
 {
  config(['correspondence.python'=>null]);
  try{(new PdfRenderer)->render(PrintLayout::html($this->layout(),NoticePrintBatch::documents(3,NoticePrintBatch::rows(3,[1]),$this->layout())));$this->fail('Unexpected render');}
  catch(\RuntimeException $e){$this->assertStringContainsString('PDF_CONFIG_PYTHON',$e->getMessage());}
  $this->assertSame('Generated',DB::table('correspondence_letters')->find(1)->status);
  $this->assertSame([],Storage::disk('local')->allFiles('correspondence'));
 }
}
