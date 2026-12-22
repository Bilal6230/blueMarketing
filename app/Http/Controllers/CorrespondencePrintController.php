<?php
namespace App\Http\Controllers;

use App\Services\Finance\FinancialAmountColumns;
use App\Services\Correspondence\{PrintLayout,PrintSnapshot,PdfRenderer,PrintQr,TemplateContent};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
use Illuminate\Validation\ValidationException;
final class CorrespondencePrintController extends Controller {
 private function project():int {
  abort_unless(config('correspondence.enabled'),404);
  $id=(int)getSelectedTown();abort_unless($id>0&&\App\Models\Project::query()->whereKey($id)->where('is_active',1)->exists(),403);
  abort_unless(auth()->user()->hasRole('superadmin')||(int)auth()->user()->project_id===$id,403);return $id;
 }
 private function build(Request $r,int $project):array {
  $data=$r->validate(['layout'=>'required|array','body_html'=>'nullable|string|max:250000','copies'=>'nullable|integer|min:1|max:150','test'=>'nullable|boolean','plot_id'=>'nullable|integer|min:1']);
  try{$layout=PrintLayout::normalize($data['layout']);$body=($data['test']??false)?'':TemplateContent::preview($data['body_html']??'<p>Sample</p>');$docs=[];$copies=$data['copies']??1;
   if(($data['test']??false))$body='<h2>LETTERHEAD ALIGNMENT TEST — NOT ISSUED</h2><p>Top and side alignment reference.</p><table><tr><td>Left edge</td><td>Right edge</td></tr></table><p dir="rtl" lang="ur">پرنٹ کی ترتیب کا نمونہ</p>';
   if(strlen($body)*$copies>8000000)throw new \InvalidArgumentException('Batch too large.');
   $token=PrintQr::token();$qrUrl=route('correspondence.print.verify',['token'=>$token]);
   if($layout['qr']&&!empty($data['plot_id'])){abort_unless(auth()->user()->can('read plot')&&auth()->user()->can('view booking report'),403);abort_unless(DB::table('plots')->where('id',$data['plot_id'])->where('project_id',$project)->whereNull('deleted_at')->exists(),404);$qrUrl=route('correspondence.print.plot',['id'=>$data['plot_id']]);$token=null;}
   $qr=$layout['qr']?PrintQr::png($qrUrl):null;
   for($i=1;$i<=$copies;$i++)$docs[]=['html'=>'<p><strong>TEST / SAMPLE ONLY — NOT ISSUED — '.$i.'</strong></p>'.(($data['test']??false)?$body:TemplateContent::preview($data['body_html']??'<p>Sample</p>',$i)),'serial'=>'SAMPLE-'.str_pad((string)$i,4,'0',STR_PAD_LEFT),'date'=>now()->toDateString(),'qr_png'=>$qr];
   return [$layout,PrintLayout::html($layout,$docs),$token];
  }catch(\InvalidArgumentException $e){throw ValidationException::withMessages(['layout'=>$e->getMessage()]);}
 }
 public function preview(Request $r){$project=$this->project();try{[$layout,$html]=$this->build($r,$project);return response()->json(['html'=>$html]);}catch(\RuntimeException $e){return response()->json(['message'=>'Preview renderer unavailable. Check server Python/QR configuration.'],503);}}
 public function generate(Request $r,PdfRenderer $renderer){
  $project=$this->project();
  try{[$layout,$html,$token]=$this->build($r,$project);$pdf=$renderer->render($html);$id=PrintSnapshot::save($project,$pdf,$layout,$html,'sample');
   if($layout['qr']&&$token!==null&&!Storage::disk('local')->put('correspondence/test-verification/'.PrintQr::digest($token).'.json',json_encode(['sample'=>true,'project'=>$project,'snapshot'=>$id,'sha256'=>hash('sha256',$pdf),'created'=>now()->toIso8601String()],JSON_THROW_ON_ERROR)))throw new \RuntimeException('Verification record storage failed.');
   return response()->json(['id'=>$id,'url'=>route('correspondence.print.snapshot',['id'=>$id]),'sha256'=>hash('sha256',$pdf),'verification_url'=>$layout['qr']&&$token!==null?route('correspondence.print.verify',['token'=>$token]):null]);
  }catch(\RuntimeException $e){report($e);$stage='PDF_GENERATION_FAILED';
   if(preg_match('/^(PDF_CONFIG_PYTHON|PDF_CONFIG_CHROMIUM|PDF_PROCESS_START|PDF_STAGE_LAUNCH|PDF_STAGE_RENDER|PDF_PROCESS_EXIT):/',$e->getMessage(),$m))$stage=$m[1];
   return response()->json(['message'=>$stage.' — PDF generation failed. Check local renderer configuration and Laravel log.'],503);}
 }
 private function officialSnapshot(int $project,string $id):bool {
  return DB::table('correspondence_letters')->where('project_id',$project)->where(function($q)use($id){$q->where('snapshot',$id)->orWhere('events','like','%'.$id.'%');})->exists();
 }
 public function snapshots(){ $project=$this->project();$disk=Storage::disk('local');$rows=[];foreach($disk->directories('correspondence/'.$project) as $dir){$id=basename($dir);if(!preg_match('/^[a-f0-9]{32}$/D',$id)||!$disk->exists($dir.'/snapshot.json')||!$disk->exists($dir.'/document.pdf'))continue;if(!PrintSnapshot::isSample($project,$id)||$this->officialSnapshot($project,$id))continue;$rows[]=['id'=>$id,'created'=>$disk->lastModified($dir.'/snapshot.json'),'url'=>route('correspondence.print.snapshot',['id'=>$id])];}usort($rows,fn($a,$b)=>$b['created']<=>$a['created']);return response()->json(array_slice($rows,0,50));}
 public function snapshot(string $id){$project=$this->project();abort_unless(preg_match('/^[a-f0-9]{32}$/D',$id),404);abort_unless(PrintSnapshot::isSample($project,$id),404);abort_if($this->officialSnapshot($project,$id),404);try{$pdf=PrintSnapshot::read($project,$id);}catch(\RuntimeException|\InvalidArgumentException $e){abort(404);}return response($pdf,200,['Content-Type'=>'application/pdf','Content-Disposition'=>'inline; filename="letterhead-sample.pdf"','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);}
 public function plot(int $id){
  $project=$this->project();abort_unless(auth()->user()->can('read plot')&&auth()->user()->can('view booking report'),403);
  $plot=DB::table('plots')->where('id',$id)->where('project_id',$project)->whereNull('deleted_at')->first();abort_unless($plot,404);
  $bookings=\App\Models\Booking::with(['customer','plot','project','bookingDetails'])->where('project_id',$project)->where('plot_id',$id)->where('status','active')->where('cancel_status','0')->get();abort_unless($bookings->count()===1,409,'No unique active booking for this plot.');
  $booking=$bookings->first();abort_unless($booking->customer&&$booking->project&&(int)$booking->customer->project_id===$project,409,'Booking customer context needs review.');$rows=[];foreach($booking->bookingDetails as $d)$rows[]=['date'=>$d->due_date,'details'=>$d->installment_details,'debit'=>$d->amount,'credit'=>0];
  foreach(\App\Models\CustomerLedger::where('project_id',$project)->where('plot_id',$id)->where('customer_id',$booking->customer_id)->where('transaction_type','PPR')->where('is_active',1)->get() as $l)$rows[]=['date'=>$l->date,'details'=>'Slip:'.$l->reference.' '.$l->description,...FinancialAmountColumns::read($l,true)];
  usort($rows,fn($a,$b)=>strcmp((string)$a['date'],(string)$b['date']));
  return view('admin.reports.bookings.customer_recovery_by_details',['title'=>'Customer Payment Report','today'=>now()->format('d-m-Y'),'data'=>$booking,'customer_ledger_record'=>$rows]);
 }
 public function verify(string $token){abort_unless(config('correspondence.enabled'),404);abort_unless(preg_match('/^[a-f0-9]{64}$/D',$token),404);$disk=Storage::disk('local');$key='correspondence/test-verification/'.PrintQr::digest($token).'.json';$exists=false;
  if($disk->exists($key)){try{$record=json_decode($disk->get($key),true,512,JSON_THROW_ON_ERROR);$exists=($record['sample']??false)===true&&hash_equals($record['sha256'],hash('sha256',PrintSnapshot::read((int)$record['project'],$record['snapshot'])));}catch(\Throwable $e){$exists=false;}}
  return response($exists?'VALID TEST QR — SAMPLE ONLY — NO OFFICIAL LETTER ISSUED':'Unrecognized or unissued test QR', $exists?200:404,['Content-Type'=>'text/plain; charset=UTF-8','Cache-Control'=>'no-store']);}
}
