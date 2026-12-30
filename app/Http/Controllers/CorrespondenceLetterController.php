<?php
namespace App\Http\Controllers;
use App\Services\Correspondence\{LetterRules,TemplateContent,PrintLayout,PrintSnapshot,PrintQr,PdfRenderer,NoticeRequest,RegisterMetadata};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
final class CorrespondenceLetterController extends Controller {
 private function project():int {abort_unless(config('correspondence.enabled'),404);$id=(int)getSelectedTown();abort_unless($id>0&&\App\Models\Project::query()->whereKey($id)->where('is_active',1)->exists(),403);abort_unless(auth()->user()->hasRole('superadmin')||(int)auth()->user()->project_id===$id,403);return $id;}
 private function query(){return RegisterMetadata::outward($this->project());}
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
 public function index(Request $r){return response()->json(\App\Services\Correspondence\RegisterPage::read($this->query(),$r,false))->header('Cache-Control','private, no-store');}
 public function inwardIndex(Request $r){
  $q=RegisterMetadata::inward($this->project());
  $page=\App\Services\Correspondence\RegisterPage::read($q,$r,false);
  $ids=array_column($page['data'],'id');$name=$q->getGrammar()->wrap('notice_data->assignee->name');$meta=$q->whereIn('id',$ids)->select('id')->selectRaw($name.' AS assignee_name')->pluck('assignee_name','id');
  foreach($page['data'] as $row)$row->assignee=$meta[$row->id]??null;
  return response()->json($page)->header('Cache-Control','private, no-store');
 }
 public function people(){return response()->json(['assignees'=>RegisterMetadata::people($this->project()),'signatories'=>RegisterMetadata::people($this->project(),true)])->header('Cache-Control','private, no-store');}
 public function inwardOptions(Request $r){
  $v=$r->validate(['search'=>'nullable|string|max:100']);
  $q=RegisterMetadata::inward($this->project());
  if(!empty($v['search'])){
   $term='%'.strtr($v['search'],['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
   $q->where(fn($q)=>$q->whereRaw("manual_no LIKE ? ESCAPE '!'",[$term])->orWhereRaw("subject LIKE ? ESCAPE '!'",[$term]));
  }
  return response()->json($q->orderByDesc('id')->paginate(25,['id','manual_no','subject','recipient']));
 }
 public function inwardStore(Request $r){
  $p=$this->project();
  $v=$r->validate(['manual_no'=>'required|string|max:100','recipient'=>'required|string|max:200','subject'=>'required|string|max:250','issue_date'=>'required|date_format:Y-m-d|before_or_equal:today','category'=>'required|string|max:100','contact'=>'nullable|string|max:100','address'=>'nullable|string|max:2000','body_html'=>'nullable|string|max:250000','assignee_id'=>'required|integer|min:1','attachments'=>'nullable|array|max:3','attachments.*.name'=>'required|string|max:250','attachments.*.content'=>'required|string|max:2796204']);
  $person=RegisterMetadata::person($p,(int)$v['assignee_id']);
  $metadata=['direction'=>'inward','assignee'=>$person,'attachments'=>RegisterMetadata::attachments($v['attachments']??[])];
  unset($v['assignee_id'],$v['attachments']);
  $v['manual_no']=trim($v['manual_no']);$v['body_html']=TemplateContent::sanitize($v['body_html']??'<p></p>');
  if($v['manual_no']==='')throw ValidationException::withMessages(['manual_no'=>'Diary number required.']);
  if(!in_array($v['category'],array_merge(LetterRules::CATEGORIES,$this->customCategories($p)),true))throw ValidationException::withMessages(['category'=>'Unknown category']);
  return DB::transaction(function()use($p,$v,$metadata){
   DB::table('projects')->where('id',$p)->lockForUpdate()->firstOrFail();
   if(DB::table('correspondence_letters')->where('project_id',$p)->where('manual_no',$v['manual_no'])->exists())throw ValidationException::withMessages(['manual_no'=>'Diary or printed letter number already used.']);
   $id=DB::table('correspondence_letters')->insertGetId($v+['project_id'=>$p,'status'=>RegisterMetadata::INWARD,'layout'=>'{}','notice_data'=>json_encode($metadata,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'events'=>json_encode([['action'=>'Received','user_id'=>auth()->id(),'created_at'=>now()->toDateTimeString(),'details'=>['assignee'=>$metadata['assignee']]]]),'created_by'=>auth()->id(),'updated_by'=>auth()->id(),'created_at'=>now(),'updated_at'=>now()]);
   return response()->json(['id'=>$id],201);
  });
 }
 public function inwardShow(int $id){
  $p=$this->project();$row=RegisterMetadata::inward($p)->where('id',$id)->first();abort_unless($row,404);
  $row->metadata=RegisterMetadata::publicMetadata(RegisterMetadata::decode($row->notice_data));$row->events=RegisterMetadata::publicEvents(RegisterMetadata::decode($row->events));
  $row->body_html=TemplateContent::sanitize($row->body_html);
  $row->replies=RegisterMetadata::outward($p)->where('notice_data->reply_to->id',$id)->get(['id','serial','manual_no','subject','status']);
  unset($row->notice_data,$row->notice_request_key,$row->verification_hash);
  return response()->json($row)->header('Cache-Control','private, no-store');
 }
 public function attachment(int $id,string $attachment){
  $row=DB::table('correspondence_letters')->where('project_id',$this->project())->whereNull('notice_booking_id')->where('id',$id)->first();
  abort_unless($row,404);return RegisterMetadata::download($row,$attachment);
 }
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
 public function show(int $id){$r=$this->query()->where('id',$id)->first();abort_unless($r,404);$r->metadata=RegisterMetadata::publicMetadata(RegisterMetadata::decode($r->notice_data));unset($r->verification_hash,$r->notice_request_key,$r->notice_data);$r->body_html=TemplateContent::sanitize($r->body_html);$r->layout=json_decode($r->layout,true);$r->events=RegisterMetadata::publicEvents(RegisterMetadata::decode($r->events));return response()->json($r)->header('Cache-Control','private, no-store');}
 private function data(Request $r,?int $id=null):array {
 $v=$r->validate(['category'=>'required|string|max:100','recipient'=>'required|string|max:200','contact'=>'nullable|string|max:100','address'=>'nullable|string|max:2000','subject'=>'required|string|max:250','issue_date'=>'required|date_format:Y-m-d|after_or_equal:2000-01-01|before_or_equal:2100-12-31','manual_no'=>'nullable|string|max:100','body_html'=>'required|string|max:250000','layout'=>'required|array','recipient_email'=>'nullable|email:rfc|max:254','recipient_phone'=>'nullable|string|max:64','cc'=>'nullable|string|max:1000','your_reference'=>'nullable|string|max:250','enclosures'=>'nullable|string|max:1000','signatory_id'=>'nullable|integer|min:1','reply_to'=>'nullable|integer|min:1','attachments'=>'nullable|array|max:3','attachments.*.name'=>'required|string|max:250','attachments.*.content'=>'required|string|max:2796204']);
 $p=$this->project();if(!in_array($v['category'],LetterRules::CATEGORIES,true)&&!in_array($v['category'],$this->customCategories($p),true))throw ValidationException::withMessages(['category'=>'Unknown category']);
 try{$v['body_html']=TemplateContent::sanitize($v['body_html']);if(trim(strip_tags($v['body_html']))==='')throw new \InvalidArgumentException('Empty letter');$v['layout']=json_encode(PrintLayout::normalize($v['layout']),JSON_THROW_ON_ERROR);}catch(\InvalidArgumentException $e){throw ValidationException::withMessages(['body_html'=>$e->getMessage()]);}
 $v['manual_no']=isset($v['manual_no'])?trim($v['manual_no']):null; if($v['manual_no']==='')$v['manual_no']=null;
 if($v['manual_no']!==null&&DB::table('correspondence_letters')->where('project_id',$p)->where('manual_no',$v['manual_no'])->when($id,fn($q)=>$q->where('id','!=',$id))->exists())throw ValidationException::withMessages(['manual_no'=>'Printed letterhead number already used.']);
 $old=$id?RegisterMetadata::decode($this->query()->where('id',$id)->value('notice_data')):[];
 if(!empty($v['recipient_phone'])&&!\App\Services\Correspondence\NoticeElectronicDelivery::phone($v['recipient_phone']))
  throw ValidationException::withMessages(['recipient_phone'=>'Enter a valid mobile number, including country code.']);
 $metadata=['direction'=>'outward','recipient_email'=>array_key_exists('recipient_email',$v)?$v['recipient_email']:($old['recipient_email']??null),
    'recipient_phone'=>array_key_exists('recipient_phone',$v)?\App\Services\Correspondence\NoticeElectronicDelivery::phone((string)$v['recipient_phone']):($old['recipient_phone']??null),'cc'=>$v['cc']??null,'your_reference'=>$v['your_reference']??null,'enclosures'=>$v['enclosures']??null];
 if(!empty($v['signatory_id']))$metadata['signatory']=RegisterMetadata::person($p,(int)$v['signatory_id'],true);
 if(!empty($v['reply_to'])){
  $inward=RegisterMetadata::inward($p)->where('id',$v['reply_to'])->first();
  if(!$inward)throw ValidationException::withMessages(['reply_to'=>'Select a received letter from the current project.']);
  $metadata['reply_to']=['id'=>(int)$inward->id,'diary'=>$inward->manual_no,'subject'=>$inward->subject];
 }
 $metadata['attachments']=!empty($v['attachments'])?RegisterMetadata::attachments($v['attachments']):($old['attachments']??[]);
 foreach(['recipient_email','recipient_phone','cc','your_reference','enclosures','signatory_id','reply_to','attachments'] as $field)unset($v[$field]);
 $v['notice_data']=json_encode($metadata,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
 return $v+['updated_by'=>auth()->id(),'updated_at'=>now()];
 }
 public function store(Request $r){$p=$this->project();$v=$this->data($r);return DB::transaction(function()use($p,$v){$id=DB::table('correspondence_letters')->insertGetId($v+['project_id'=>$p,'created_by'=>auth()->id(),'created_at'=>now()]);$this->event($id,'Draft created');return response()->json(['id'=>$id],201);});}
 public function update(Request $r,int $id){return DB::transaction(function()use($id,$r){$row=$this->query()->where('id',$id)->lockForUpdate()->first();abort_unless($row,404);abort_unless($row->status==='Draft',409,'Issued letters cannot be edited');$v=$this->data($r,$id);$this->query()->where('id',$id)->update($v);$this->event($id,'Draft updated');return response()->json(['id'=>$id]);});}
 private function html($row,$serial,$qr=null):string {
 $layout=json_decode($row->layout,true);$e=fn($v)=>htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');
 $body='<p>To: '.$e($row->recipient).'</p>'.($row->address?'<p>'.$e($row->address).'</p>':'').'<p><strong>Subject: '.$e($row->subject).'</strong></p>'.($row->manual_no?'<p>Letterhead No: '.$e($row->manual_no).'</p>':'').$row->body_html;
 $meta=RegisterMetadata::decode($row->notice_data);
 foreach(['your_reference'=>'Your reference','reply_to'=>'In reply to diary'] as $k=>$label)if(!empty($meta[$k]))$body.='<p>'.$label.': '.$e($k==='reply_to'?$meta[$k]['diary']:$meta[$k]).'</p>';
 if(!empty($meta['signatory']))$body.='<p><strong>Authorized signatory:</strong> '.$e($meta['signatory']['name']).'</p>';
 if(!empty($meta['cc']))$body.='<p>CC: '.$e($meta['cc']).'</p>';
 if(!empty($meta['enclosures']))$body.='<p>Enclosures: '.$e($meta['enclosures']).'</p>';
 foreach($meta['attachments']??[] as $file)$body.='<p>Enclosed: '.$e($file['name']).'</p>';
 return PrintLayout::html($layout,[['html'=>$body,'serial'=>$serial,'date'=>$row->issue_date,'qr_png'=>$qr]]);
 }
 public function preview(int $id){$row=$this->query()->where('id',$id)->first();abort_unless($row&&$row->status==='Draft',404);return response()->json(['html'=>$this->html($row,'DRAFT — NOT ISSUED')]);}
 public function issue(int $id,PdfRenderer $renderer){$p=$this->project();$snapshot=null;try{return DB::transaction(function()use($id,$p,$renderer,&$snapshot){
 // Lock a stable global project row to serialize the global yearly sequence.
 NoticeRequest::lockSequence();
 $row=$this->query()->where('id',$id)->lockForUpdate()->first();abort_unless($row,404);
 if($row->status!=='Draft'){abort_unless($row->snapshot&&$row->status!=='Revoked',409);return response()->json(['id'=>$id,'serial'=>$row->serial]);}
 if(preg_match('/\{[^{}]*\}/',html_entity_decode(strip_tags($row->body_html),ENT_QUOTES,'UTF-8')))throw ValidationException::withMessages(['body_html'=>'Replace unresolved template variables before issuance.']);
 $meta=RegisterMetadata::decode($row->notice_data);if(isset($meta['signatory'])){RegisterMetadata::person($p,(int)$meta['signatory']['id'],true);abort_unless((int)$meta['signatory']['id']===(int)auth()->id(),403,'The selected authorized signatory must issue this draft personally.');}
 $year=(int)substr($row->issue_date,0,4);$seq=NoticeRequest::lastSequence($year)+1;$serial=LetterRules::serial($year,$seq);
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
 public function status(Request $r,int $id){
  $v=$r->validate(['status'=>'required|in:Printed,Hand Delivered,Couriered,Delivered,Revoked','courier'=>'required_if:status,Couriered|nullable|string|max:100','tracking'=>'required_if:status,Couriered|nullable|string|max:100','delivery_date'=>'required_if:status,Hand Delivered,Delivered|nullable|date_format:Y-m-d|before_or_equal:today','proof'=>'nullable|array|max:3','proof.*.name'=>'required|string|max:250','proof.*.content'=>'required|string|max:2796204']);
  abort_unless(auth()->user()->can($v['status']==='Revoked'?'correspondence letter revoke':'correspondence letter dispatch'),403);
  return DB::transaction(function()use($id,$v){
   $row=$this->query()->where('id',$id)->lockForUpdate()->first();abort_unless($row,404);abort_unless(LetterRules::transition($row->status,$v['status']),409,'Invalid status transition');
   $details=$v;$changes=['status'=>$v['status']];
   if($v['status']==='Couriered')$changes+=['courier'=>$v['courier'],'tracking'=>$v['tracking']];
   if(in_array($v['status'],['Hand Delivered','Delivered'],true)){
    if($v['delivery_date']<$row->issue_date)throw ValidationException::withMessages(['delivery_date'=>'Delivery cannot precede issue date.']);
    $details['proof']=RegisterMetadata::attachments($v['proof']??[]);
   }else unset($details['proof'],$details['delivery_date']);
   $this->query()->where('id',$id)->update($changes+['updated_by'=>auth()->id(),'updated_at'=>now()]);$this->event($id,$v['status'],$details);return response()->json(['ok'=>true]);
  });
 }
 public function electronicReview(int $id,\App\Services\Correspondence\NoticeElectronicDelivery $service){
  return response()->json($service->review($this->project(),$id,true))->header('Cache-Control','private, no-store');
 }
 public function electronicSend(Request $r,int $id,\App\Services\Correspondence\NoticeElectronicDelivery $service){
  $v=$r->validate(['channel'=>'required|in:email,sms','expected_recipient'=>'required|string|max:254','confirmed'=>'accepted']);
  return response()->json($service->send($this->project(),$id,$v['channel'],$v['expected_recipient'],(int)auth()->id(),true))->header('Cache-Control','private, no-store');
 }
 public function pdf(int $id){$p=$this->project();$row=$this->query()->where('id',$id)->first();abort_unless($row&&$row->snapshot,404);try{$pdf=PrintSnapshot::read($p,$row->snapshot);}catch(\Throwable $e){report($e);abort(404,'PDF unavailable');}$this->event($id,'PDF viewed');return response($pdf,200,['Content-Type'=>'application/pdf','Content-Disposition'=>'inline; filename="'.$row->serial.'.pdf"','Cache-Control'=>'private, no-store']);}
 public function verify(string $token){abort_unless(config('correspondence.enabled'),404);abort_unless(preg_match('/^[a-f0-9]{64}$/D',$token),404);$row=DB::table('correspondence_letters')->where('verification_hash',PrintQr::digest($token))->first();abort_unless($row&&$row->snapshot,404);try{PrintSnapshot::read($row->project_id,$row->snapshot);}catch(\Throwable $e){abort(404);}return response()->view('admin.correspondence.verify',['letter'=>$row],$row->status==='Revoked'?410:200)->header('Cache-Control','no-store');}
}
