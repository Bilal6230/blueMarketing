<?php
namespace App\Http\Controllers;
use App\Services\Correspondence\{PrintLayout,PrintSnapshot,PdfRenderer,PrintQr,TemplateContent};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage,Cache};
use Illuminate\Validation\ValidationException;
final class CorrespondencePrintController extends Controller {
 private function project():int {
  abort_unless(app()->environment('local','testing'),404);
  $id=(int)getSelectedTown();abort_unless($id>0&&\App\Models\Project::query()->whereKey($id)->where('is_active',1)->exists(),403);
  abort_unless(auth()->user()->hasRole('superadmin')||(int)auth()->user()->project_id===$id,403);return $id;
 }
 private function build(Request $r):array {
  $data=$r->validate(['layout'=>'required|array','body_html'=>'required|string|max:250000','copies'=>'nullable|integer|min:1|max:150','test'=>'nullable|boolean']);
  try{$layout=PrintLayout::normalize($data['layout']);$body=TemplateContent::preview($data['body_html']);$docs=[];$copies=$data['copies']??1;
   if(($data['test']??false))$body='<h2>LETTERHEAD ALIGNMENT TEST — NOT ISSUED</h2><p>Top and side alignment reference.</p><table><tr><td>Left edge</td><td>Right edge</td></tr></table><p dir="rtl" lang="ur">پرنٹ کی ترتیب کا نمونہ</p>';
   if(strlen($body)*$copies>8000000)throw new \InvalidArgumentException('Batch too large.');
   $token=PrintQr::token();$qr=$layout['qr']?PrintQr::png(route('correspondence.print.verify',['token'=>$token])):null;
   for($i=1;$i<=$copies;$i++)$docs[]=['html'=>'<p><strong>TEST / SAMPLE ONLY — NOT ISSUED — '.$i.'</strong></p>'.$body,'serial'=>'SAMPLE-'.str_pad((string)$i,4,'0',STR_PAD_LEFT),'date'=>now()->toDateString(),'qr_png'=>$qr];
   return [$layout,PrintLayout::html($layout,$docs),$token];
  }catch(\InvalidArgumentException $e){throw ValidationException::withMessages(['layout'=>$e->getMessage()]);}
 }
 public function preview(Request $r){$this->project();try{[$layout,$html]=$this->build($r);return response()->json(['html'=>$html]);}catch(\RuntimeException $e){return response()->json(['message'=>'Preview renderer unavailable. Check local Python/QR configuration.'],503);}}
 public function generate(Request $r,PdfRenderer $renderer){
  $project=$this->project();
  try{[$layout,$html,$token]=$this->build($r);$pdf=$renderer->render($html);$id=PrintSnapshot::save($project,$pdf,$layout,$html);
   if($layout['qr'])Storage::disk('local')->put('correspondence/test-verification/'.PrintQr::digest($token).'.json',json_encode(['sample'=>true,'created'=>now()->toIso8601String()],JSON_THROW_ON_ERROR));
   return response()->json(['id'=>$id,'url'=>route('correspondence.print.snapshot',['id'=>$id]),'sha256'=>hash('sha256',$pdf)]);
  }catch(\RuntimeException $e){report($e);return response()->json(['message'=>'PDF generation failed. Check configured Python, Chromium and local renderer dependencies.'],503);}
 }
 public function snapshot(string $id){$project=$this->project();try{$pdf=PrintSnapshot::read($project,$id);}catch(\RuntimeException|\InvalidArgumentException $e){abort(404);}return response($pdf,200,['Content-Type'=>'application/pdf','Content-Disposition'=>'inline; filename="letterhead-sample.pdf"','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);}
 public function plot(int $id){$project=$this->project();abort_unless(auth()->user()->can('read plot')&&auth()->user()->can('view booking report'),403);abort_unless(DB::table('plots')->where('id',$id)->where('project_id',$project)->whereNull('deleted_at')->exists(),404);return redirect()->route('project.plot.history',['id'=>$id]);}
 public function verify(string $token){abort_unless(app()->environment('local','testing'),404);abort_unless(preg_match('/^[a-f0-9]{64}$/D',$token),404);$exists=Storage::disk('local')->exists('correspondence/test-verification/'.PrintQr::digest($token).'.json');return response($exists?'VALID TEST QR — SAMPLE ONLY — NO OFFICIAL LETTER ISSUED':'Unrecognized or unissued test QR', $exists?200:404,['Content-Type'=>'text/plain; charset=UTF-8','Cache-Control'=>'no-store']);}
}
