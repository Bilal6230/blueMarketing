<?php
namespace Tests\Feature;

use App\Services\Correspondence\{RegisterPage,NoticeDispatch,NoticePrintBatch,PdfRenderer,NoticeFinancialAudience};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

final class CorrespondenceRegisterPerformanceTest extends TestCase
{
 protected function setUp():void {
  parent::setUp();
  $this->assertSame('sqlite',DB::connection()->getDriverName());
  $this->assertSame(':memory:',DB::connection()->getDatabaseName());
  Schema::create('projects',function(Blueprint $t){$t->id();});
  Schema::create('plots',function(Blueprint $t){$t->id();$t->integer('project_id');$t->softDeletes();});
  (require database_path('migrations/2026_12_02_120000_create_correspondence_letters.php'))->up();
  (require database_path('migrations/2026_12_02_160000_add_notice_identity_to_correspondence_letters.php'))->up();
  (require database_path('migrations/2026_12_02_210000_add_correspondence_register_indexes.php'))->up();
  DB::table('plots')->insert([['id'=>1,'project_id'=>1],['id'=>2,'project_id'=>1]]);
  $rows=[];
  for($i=1;$i<=121;$i++){
   $rows[]=['id'=>$i,'project_id'=>$i===121?2:1,'category'=>$i<=60?'General Circular':'Payment Notice','recipient'=>$i===1?'Unique 100% recipient':'Common recipient','subject'=>'Fixture','issue_date'=>'2026-12-02','body_html'=>'<p>Private body</p>','layout'=>'{}','status'=>$i<=60?'Generated':'Printed','notice_booking_id'=>$i,'notice_data'=>json_encode(['variables'=>['Plot_No'=>'P-'.$i,'Total_Amount'=>number_format($i*1000,2)],'financial'=>['plot_id'=>$i<=60?1:2]]),'created_by'=>1,'updated_by'=>1];
  }
  foreach(array_chunk($rows,50) as $chunk)DB::table('correspondence_letters')->insert($chunk);
  DB::table('correspondence_letters')->insert(['id'=>122,'project_id'=>1,'category'=>'Official','recipient'=>'Letter recipient','subject'=>'Fixture','issue_date'=>'2026-12-02','body_html'=>'<p>Private</p>','layout'=>'{}','created_by'=>1,'updated_by'=>1]);
 }
 private function read(array $params=[],bool $notice=true):array {
  $base=$notice?NoticeDispatch::query(1):DB::table('correspondence_letters')->where('project_id',1)->whereNull('notice_booking_id');
  return RegisterPage::read($base,Request::create('/','GET',$params),$notice);
 }
 public function test_page_is_bounded_and_summary_covers_entire_project():void {
  $data=$this->read(['per_page'=>25]);
  $this->assertCount(25,$data['data']);
  $this->assertSame(120,$data['total']);
  $this->assertSame(120,$data['summary']['All']);
  $this->assertSame(60,$data['summary']['Printed']);
  $this->assertSame(120,$data['data'][0]->id);
  $this->assertObjectNotHasProperty('body_html',$data['data'][0]);
  $this->assertObjectNotHasProperty('notice_data',$data['data'][0]);
  $second=$this->read(['per_page'=>25,'page'=>2]);$this->assertSame(95,$second['data'][0]->id);
 }
 public function test_filters_and_numeric_json_sort_apply_to_all_rows():void {
  $d=$this->read(['recipient'=>'100%','per_page'=>10]);
  $this->assertSame(1,$d['total']);
  $this->assertSame(1,$d['data'][0]->id);
  $d=$this->read(['status'=>'Printed','sort'=>'Total_Amount','direction'=>'asc','per_page'=>10]);
  $this->assertSame(60,$d['total']);
  $this->assertSame(61,$d['data'][0]->id);
  $this->assertSame(120,$d['summary']['All']);
  $this->assertSame(0,$this->read(['from'=>'2026-12-03'])['total']);
  $this->assertSame(1,$this->read(['plot_no'=>'P-120'])['total']);
 }
 public function test_export_and_plot_history_keep_scope_and_full_filter_result():void {
  $d=$this->read(['status'=>'Printed','per_page'=>10,'export'=>1]);
  $this->assertCount(60,$d['data']);
  $d=RegisterPage::read(NoticeDispatch::plotQuery(1,1),Request::create('/','GET',['per_page'=>10]),true);
  $this->assertSame(60,$d['total']);
  $this->assertSame(60,$d['summary']['All']);
  $this->assertSame(1,$this->read([],false)['total']);
 }
 public function test_notice_category_filters_keep_project_and_document_scope():void {
  DB::table('correspondence_letters')->where('id',1)->update(['category'=>'First Notice']);
  DB::table('correspondence_letters')->where('id',2)->update(['category'=>'Final Warning']);
  DB::table('correspondence_letters')->whereIn('id',[121,122])->update(['category'=>'First Notice']);
  foreach (['First Notice'=>1,'Final Warning'=>1,'General Circular'=>58,'Payment Notice'=>60] as $category=>$count) {
   $page=$this->read(['category'=>$category]);
   $this->assertSame($count,$page['total']);
   $this->assertContains($category,$page['categories']);
   $this->assertCount($count,$this->read(['category'=>$category,'export'=>1])['data']);
  }
  $this->assertSame(1,$this->read(['category'=>'First Notice'])['data'][0]->id);
 }
 public function test_sort_and_page_size_are_whitelisted():void {
  foreach([['sort'=>'body_html'],['per_page'=>1000]] as $p){
   try{$this->read($p);$this->fail('Invalid input accepted');}
   catch(ValidationException $e){$this->assertNotEmpty($e->errors());}
  }
 }
 public function test_statement_totals_keep_financial_evidence_filters_and_use_one_query():void {
  Schema::create('customer_ledger',function(Blueprint $t){
   $t->id();$t->integer('project_id');$t->integer('plot_id');$t->integer('customer_id');$t->string('transaction_type');$t->integer('is_active');$t->date('date');$t->integer('is_approve');$t->integer('payment_type');$t->integer('passing_status');$t->date('bank_post_at')->nullable();$t->decimal('amount_in',16,2);$t->decimal('amount_out',16,2);
  });
  $base=['project_id'=>1,'plot_id'=>1,'customer_id'=>1,'transaction_type'=>'PPR','is_active'=>1,'date'=>'2026-12-01','is_approve'=>1,'payment_type'=>1,'passing_status'=>0,'bank_post_at'=>null,'amount_in'=>0,'amount_out'=>100];
  foreach([[],['payment_type'=>2,'passing_status'=>1,'bank_post_at'=>'2026-12-02','amount_in'=>20,'amount_out'=>200],['payment_type'=>2],['payment_type'=>2,'passing_status'=>1,'bank_post_at'=>'2026-12-03'],['is_approve'=>0],['is_active'=>0],['project_id'=>2],['date'=>'2026-12-03'],['transaction_type'=>'EC'],['customer_id'=>2],['plot_id'=>2]] as $changes)DB::table('customer_ledger')->insert(array_replace($base,$changes));
  DB::flushQueryLog();DB::enableQueryLog();
  try{$totals=NoticeFinancialAudience::statementTotals(1,[1],'2026-12-02');$queries=DB::getQueryLog();}
  finally{DB::disableQueryLog();DB::flushQueryLog();}
  $this->assertCount(1,array_filter($queries,fn($query)=>str_contains(strtolower($query['query']),'sum(')));
  $this->assertCount(2,$totals);
  $this->assertSame(0,bccomp('20',$totals['1:1']['debit'],2));
  $this->assertSame(0,bccomp('300',$totals['1:1']['credit'],2));
  $this->assertSame(0,bccomp('100',$totals['1:2']['credit'],2));
 }
 public function test_export_limit_is_explicit():void {
  $row=(array)DB::table('correspondence_letters')->where('id',1)->first();
  unset($row['id']);
  for($i=0;$i<100;$i++)DB::table('correspondence_letters')->insert(array_fill(0,50,$row));
  $this->expectException(ValidationException::class);
  $this->read(['export'=>1]);
 }
 public function test_pdf_resource_limits_reject_oversized_batches():void {
  $row=(object)['body_html'=>str_repeat('x',10000001),'serial'=>'TEST','issue_date'=>'2026-12-02'];
  try{NoticePrintBatch::documents(1,[$row],['qr'=>false]);$this->fail('Oversized batch accepted');}
  catch(ValidationException $e){$this->assertArrayHasKey('ids',$e->errors());}
  $this->expectExceptionMessage('PDF input exceeds 20 MB');
  (new PdfRenderer)->render(str_repeat('x',20000001));
 }
 public function test_register_index_migration_rolls_back_without_data_loss():void {
  $m=require database_path('migrations/2026_12_02_210000_add_correspondence_register_indexes.php');
  $this->assertTrue(Schema::hasIndex('correspondence_letters','cor_register_project_id'));
  $m->down();
  $this->assertFalse(Schema::hasIndex('correspondence_letters','cor_register_project_id'));
  $this->assertSame(122,DB::table('correspondence_letters')->count());
  $m->up();
  $this->assertTrue(Schema::hasIndex('correspondence_letters','cor_register_project_id'));
 }
}
