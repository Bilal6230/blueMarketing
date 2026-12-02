<?php
namespace App\Http\Controllers;
use App\Services\Correspondence\{LetterRules,TemplateContent,PrintLayout,PrintSnapshot,PrintQr,PdfRenderer};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class CorrespondenceLetterController extends Controller {
 private function project():int {abort_unless(app()->environment('local','testing'),404);$id=(int)getSelectedTown();abort_unless($id>0&&\App\Models\Project::query()->whereKey($id)->where('is_active',1)->exists(),403);abort_unless(auth()->user()->hasRole('superadmin')||(int)auth()->user()->project_id===$id,403);return $id;}
 private function query(){return DB::table('correspondence_letters')->where('project_id',$this->project())->whereNull('notice_booking_id');}
 private function event($id,$action,$details=[]):void {
  DB::transaction(function()use($id,$action,$details){
   $row=$this->query()->where('id',$id)->lockForUpdate()->first();abort_unless($row,404);
   $events=json_decode($row->events??'[]',true,512,JSON_THROW_ON_ERROR);
   $events[]=['id'=>count($events)+1,'letter_id'=>$id,'user_id'=>auth()->id(),'action'=>$action,'details'=>$details,'created_at'=>now()->toDateTimeString()];
   $this->query()->where('id',$id)->update(['events'=>json_encode($events,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
  });
 }
 private function customCategories(int $project):array {
  return json_decode(DB::table('projects')->where('id',$project)->value('correspondence_categories')??'[]',true,512,JSON_THROW_ON_ERROR);
 }
 public function page(){ $this->project();return view('admin.correspondence.letters'); }
 public function index(Request $r){$q=$this->query();foreach(['serial','manual_no','recipient','subject'] as $k)if($r->filled($k))$q->where($k,'like','%'.$r->query($k).'%');foreach(['category','status','issue_date'] as $k)if($r->filled($k))$q->where($k,$r->query($k));return response()->json($q->orderByDesc('id')->paginate(25,['id','serial','manual_no','recipient','subject','category','issue_date','status','courier','tracking']));}
 public function categories(){return response()->json(array_values(array_unique(array_merge(LetterRules::CATEGORIES,$this->customCategories($this->project())))));}
 public function category(Request $r){
  $p=$this->project();$v=$r->validate(['name'=>'required|string|max:100']);$name=trim($v['name']);
  if($name==='')throw ValidationException::withMessages(['name'=>'Category name required.']);
  DB::transaction(function()use($p,$name){
   DB::table('projects')->where('id',$p)->lockForUpdate()->firstOrFail();
   $custom=$this->customCategories($p);
   foreach(array_merge(LetterRules::CATEGORIES,$custom) as $existing)if(mb_strtolower($existing)===mb_strtolower($name))return;
   if(count($custom)>=200)throw ValidationException::withMessages(['name'=>'Maximum 200 custom categories.']);
   $custom[]=$name;sort($custom,SORT_NATURAL|SORT_FLAG_CASE);
   DB::table('projects')->where('id',$p)->update(['correspondence_categories'=>json_encode($custom,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);
  });
  return response()->json(['ok'=>true]);
 }
 public function show(int $id){$r=$this->query()->where('id',$id)->first();abort_unless($r,404);unset($r->verification_hash);$r->body_html=TemplateContent::sanitize($r->body_html);$r->layout=json_decode($r->layout,true);$r->events=json_decode($r->events??'[]',true,512,JSON_THROW_ON_ERROR);return response()->json($r);}
 private function data(Request $r,?int $id=null):array {
 $v=$r->validate(['category'=>'required|string|max:100','recipient'=>'required|string|max:200','contact'=>'nullable|string|max:100','address'=>'nullable|string|max:2000','subject'=>'required|string|max:250','issue_date'=>'required|date_format:Y-m-d|after_or_equal:2000-01-01|before_or_equal:2100-12-31','manual_no'=>'nullable|string|max:100','body_html'=>'required|string|max:250000','layout'=>'required|array']);
 $p=$this->project();if(!in_array($v['category'],LetterRules::CATEGORIES,true)&&!in_array($v['category'],$this->customCategories($p),true))throw ValidationException::withMessages(['category'=>'Unknown category']);
 try{$v['body_html']=TemplateContent::sanitize($v['body_html']);if(trim(strip_tags($v['body_html']))==='')throw new \InvalidArgumentException('Empty letter');$v['layout']=json_encode(PrintLayout::normalize($v['layout']),JSON_THROW_ON_ERROR);}catch(\InvalidArgumentException $e){throw ValidationException::withMessages(['body_html'=>$e->getMessage()]);}
 $v['manual_no']=isset($v['manual_no'])?trim($v['manual_no']):null; if($v['manual_no']==='')$v['manual_no']=null;
 if($v['manual_no']!==null&&$this->query()->where('manual_no',$v['manual_no'])->when($id,fn($q)=>$q->where('id','!=',$id))->exists())throw ValidationException::withMessages(['manual_no'=>'Printed letterhead number already used.']);
 return $v+['updated_by'=>auth()->id(),'updated_at'=>now()];
 }
 public function store(Request $r){$p=$this->project();$v=$this->data($r);return DB::transaction(function()use($p,$v){$id=DB::table('correspondence_letters')->insertGetId($v+['project_id'=>$p,'created_by'=>auth()->id(),'created_at'=>now()]);$this->event($id,'Draft created');return response()->json(['id'=>$id],201);});}
 public function update(Request $r,int $id){$v=$this->data($r,$id);abort_unless(auth()->user()->can($v['status']==='Revoked'?'correspondence letter revoke':'correspondence letter dispatch'),403);return DB::transaction(function()use($id,$v){$row=$this->query()->where('id',$id)->lockForUpdate()->first();abort_unless($row,404);abort_unless($row->status==='Draft',409,'Issued letters cannot be edited');$this->query()->where('id',$id)->update($v);$this->event($id,'Draft updated');return response()->json(['id'=>$id]);});}
 private function html($row,$serial,$qr=null):string {
 $layout=json_decode($row->layout,true);$e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
 $body='<p>To: '.$e($row->recipient).'</p>'.($row->address?'<p>'.$e($row->address).'</p>':'').'<p><strong>Subject: '.$e($row->subject).'</strong></p>'.($row->manual_no?'<p>Letterhead No: '.$e($row->manual_no).'</p>':'').$row->body_html;
 return PrintLayout::html($layout,[['html'=>$body,'serial'=>$serial,'date'=>$row->issue_date,'qr_png'=>$qr]]);
 }
 public function preview(int $id){$row=$this->query()->where('id',$id)->first();abort_unless($row&&$row->status==='Draft',404);return response()->json(['html'=>$this->html($row,'DRAFT — NOT ISSUED')]);}
 public function issue(int $id,PdfRenderer $renderer){$p=$this->project();$snapshot=null;try{return DB::transaction(function()use($id,$p,$renderer,&$snapshot){
 // Lock a stable global project row to serialize the global yearly sequence.
 DB::table('projects')->orderBy('id')->lockForUpdate()->firstOrFail();
 $row=$this->query()->where('id',$id)->lockForUpdate()->first();abort_unless($row,404);
 if($row->status!=='Draft'){abort_unless($row->snapshot&&$row->status!=='Revoked',409);return response()->json(['id'=>$id,'serial'=>$row->serial]);}
 if(preg_match('/\{[^{}]*\}/',html_entity_decode(strip_tags($row->body_html),ENT_QUOTES,'UTF-8')))throw ValidationException::withMessages(['body_html'=>'Replace unresolved template variables before issuance.']);
 $year=(int)substr($row->issue_date,0,4);$previous=DB::table('correspondence_letters')->where('serial_year',$year)->orderByDesc('serial_sequence')->lockForUpdate()->first();$seq=(int)($previous->serial_sequence??0)+1;$serial=LetterRules::serial($year,$seq);
 $token=PrintQr::token();$layout=json_decode($row->layout,true);$qr=$layout['qr']?PrintQr::png(route('correspondence.letters.verify',['token'=>$token])):null;
 $html=$this->html($row,$serial,$qr);$pdf=$renderer->render($html);$snapshot=PrintSnapshot::save($p,$pdf,$layout,$html);
 $this->query()->where('id',$id)->update(['serial'=>$serial,'serial_year'=>$year,'serial_sequence'=>$seq,'status'=>'Issued','snapshot'=>$snapshot,'verification_hash'=>$layout['qr']?PrintQr::digest($token):null,'updated_by'=>auth()->id(),'updated_at'=>now()]);$this->event($id,'Issued',['serial'=>$serial]);return response()->json(['id'=>$id,'serial'=>$serial]);
 });}catch(\Throwable $e){
 if($snapshot!==null){
  try {
   // Never remove a committed snapshot if commit outcome was ambiguous.
   if(!DB::table('correspondence_letters')->where('project_id',$p)->where('snapshot',$snapshot)->exists())PrintSnapshot::discard($p,$snapshot);
  }catch(\Throwable $cleanup){report($cleanup);}
 }
 if($e instanceof \Illuminate\Validation\ValidationException||$e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface)throw $e;
 report($e);return response()->json(['message'=>'Issuance failed. Refresh the register and check renderer log.'],503);
 }}
 public function status(Request $r,int $id){$v=$r->validate(['status'=>'required|in:Printed,Hand Delivered,Couriered,Revoked','courier'=>'required_if:status,Couriered|nullable|string|max:100','tracking'=>'required_if:status,Couriered|nullable|string|max:100']);return DB::transaction(function()use($id,$v){$row=$this->query()->where('id',$id)->lockForUpdate()->first();abort_unless($row,404);abort_unless(LetterRules::transition($row->status,$v['status']),409,'Invalid status transition');if($v['status']!=='Couriered'){unset($v['courier'],$v['tracking']);}$this->query()->where('id',$id)->update($v+['updated_by'=>auth()->id(),'updated_at'=>now()]);$this->event($id,$v['status'],$v);return response()->json(['ok'=>true]);});}
 public function pdf(int $id){$p=$this->project();$row=$this->query()->where('id',$id)->first();abort_unless($row&&$row->snapshot,404);try{$pdf=PrintSnapshot::read($p,$row->snapshot);}catch(\Throwable $e){report($e);abort(404,'PDF unavailable');}$this->event($id,'PDF viewed');return response($pdf,200,['Content-Type'=>'application/pdf','Content-Disposition'=>'inline; filename="'.$row->serial.'.pdf"','Cache-Control'=>'private, no-store']);}
 public function verify(string $token){abort_unless(app()->environment('local','testing'),404);abort_unless(preg_match('/^[a-f0-9]{64}$/D',$token),404);$row=DB::table('correspondence_letters')->where('verification_hash',PrintQr::digest($token))->first();abort_unless($row&&$row->snapshot,404);try{PrintSnapshot::read($row->project_id,$row->snapshot);}catch(\Throwable $e){abort(404);}return response()->view('admin.correspondence.verify',['letter'=>$row],$row->status==='Revoked'?410:200)->header('Cache-Control','no-store');}
}
