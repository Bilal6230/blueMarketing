<?php
namespace App\Support\Crm;
use App\Models\{CrmTicket,Lead,User};
use App\Services\Communication\LeadApprovalNotifications;
use Illuminate\Support\Facades\{DB,Schema,Storage};
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class Tickets {
 public const STATES=['open','in_progress','resolved','closed','reopened'];
 public const PRIORITIES=['low','medium','high','urgent'];
 public static function allowed(string $from,string $to,bool $manager): bool {
  return in_array($to,match($from){
   'open','reopened'=>['in_progress','resolved'],
   'in_progress'=>['resolved'],
   'resolved'=>$manager?['closed','reopened']:[],
   'closed'=>$manager?['reopened']:[],default=>[]},true);
 }
 public function authorize(User $actor,int $project): void {
  abort_unless($actor->can('read lead')&&LeadApprovalNotifications::projectAccess($actor,$project),403);
  abort_unless(Schema::hasTable('crm_tickets'),503,'Ticket migration required.');
 }
 public function manager(User $actor,int $project): bool {
  return $actor->can('update lead')&&LeadApprovalNotifications::mayApprove($actor,$project);
 }
 public function categories(): array {
  $out=['general'=>'General','support'=>'Support','complaint'=>'Complaint','service'=>'Service'];
  foreach(DB::table('settings')->where('type','crm_catalog')->where('key','like','crm.catalog.ticket_category.%')->whereNull('deleted_at')->get(['key','name','value']) as $r){
   $key=substr($r->key,strlen('crm.catalog.ticket_category.'));if(preg_match('/^[a-z][a-z0-9_]{0,39}$/D',$key)){if((string)$r->value==='1')$out[$key]=$r->name;else unset($out[$key]);}
  }return $out;
 }
 private function candidates(User $actor,int $project){
  $this->authorize($actor,$project);
  return CrmTicket::where('project_id',$project)->when(!$this->manager($actor,$project),fn($q)=>$q->where(fn($x)=>$x->where('created_by',$actor->id)->orWhere('assigned_to',$actor->id)));
 }
 public function scope(User $actor,int $project){
  $this->authorize($actor,$project);
  $leadIds=[];
  foreach(app(CustomerProfile::class)->scope($actor,$project)->whereIn('leads.id',$this->candidates($actor,$project)->select('lead_id'))->lazyById(200) as $lead)if(LeadRecordAccess::allows($actor,$lead,'view'))$leadIds[]=(int)$lead->id;
  return CrmTicket::where('project_id',$project)->whereIntegerInRaw('lead_id',$leadIds)
   ->when(!$this->manager($actor,$project),fn($q)=>$q->where(fn($x)=>$x->where('created_by',$actor->id)->orWhere('assigned_to',$actor->id)));
 }
 private function lead(User $actor,int $project,int $id): Lead {
  $lead=app(CustomerProfile::class)->scope($actor,$project)->findOrFail($id);
  LeadRecordAccess::require($actor,$lead,'view');return $lead;
 }
 private function assignee(User $actor,Lead $lead,int $id): User {
  $user=User::where('project_id',$lead->project_id)->where('status_id',1)->findOrFail($id);
  abort_unless($user->can('read lead')&&LeadRecordAccess::allows($user,$lead,'view'),422,'Assignee requires customer access.');
  abort_unless($id===(int)$actor->id||$this->manager($actor,(int)$lead->project_id),403);
  return $user;
 }
 public function row(CrmTicket $t): array {
  return ['reference'=>$t->public_id,'customer'=>trim($t->lead->first_name.' '.$t->lead->last_name),'subject'=>$t->subject,'category'=>$t->category,'priority'=>$t->priority,'status'=>$t->status,'assignee'=>$t->assignee?->name,'department'=>$t->department,'due_date'=>$t->due_date?->toDateString(),'version'=>$t->version];
 }
 public function rows(User $actor,int $project,array $input): array {
  $fields=['reference','customer','subject','category','priority','status','assignee','department','due_date'];
  $data=validator($input,['q'=>'nullable|string|max:120','status'=>['nullable',Rule::in(self::STATES)],'page'=>'nullable|integer|min:1|max:100000','length'=>'nullable|integer|in:10,25,50,100','sort'=>['nullable',Rule::in($fields)],'dir'=>'nullable|in:asc,desc','filters'=>'nullable|json|max:12000'])->validate();
  $filters=json_decode($data['filters']??'{}',true);
  $rules=['filters'=>'array:'.implode(',',$fields)];
  foreach($fields as $field)$rules['filters.'.$field]='nullable|string|max:255';
  $filters=validator(['filters'=>$filters],$rules)->validate()['filters'];
  $q=$this->scope($actor,$project)->with(['lead','assignee']);
  if(!empty($data['q']))$q->where(fn($x)=>$x->where('subject','like','%'.$data['q'].'%')->orWhere('public_id','like','%'.$data['q'].'%'));
  if(!empty($data['status']))$q->where('status',$data['status']);
  $rows=[];
  foreach($q->lazyById(200,'crm_tickets.id','id') as $t){
   if(!$t->lead||!LeadRecordAccess::allows($actor,$t->lead,'view'))continue;
   $row=$this->row($t);
   foreach($filters as $field=>$term){
    $value=(string)($row[$field]??'');
    if(in_array($field,['category','priority','status'],true))$value=ucfirst(str_replace('_',' ',$value));
    if($term!==null&&$term!==''&&!str_contains(mb_strtolower($value),mb_strtolower($term)))continue 2;
   }
   $rows[]=$row;
  }
  $sort=$data['sort']??'reference';$direction=($data['dir']??'desc')==='asc'?1:-1;
  usort($rows,fn($a,$b)=>$direction*(strnatcasecmp((string)($a[$sort]??''),(string)($b[$sort]??''))?:strcmp($a['reference'],$b['reference'])));
  $total=count($rows);$length=(int)($data['length']??25);$page=min((int)($data['page']??1),max(1,(int)ceil($total/$length)));
  return ['rows'=>array_slice($rows,($page-1)*$length,$length),'total'=>$total,'page'=>$page,'length'=>$length];
 }
 public function detail(User $actor,int $project,string $ref): array {
  $t=$this->candidates($actor,$project)->with(['lead','assignee'])->where('public_id',$ref)->firstOrFail();
  $this->lead($actor,$project,(int)$t->lead_id);
  $history=array_map(function($event){unset($event['request_key'],$event['fingerprint'],$event['path']);return $event;},$t->history);
  return $this->row($t)+['description'=>$t->description,'resolution'=>$t->resolution,'history'=>$history,'can_manage'=>$this->manager($actor,$project),'can_update'=>$actor->can('update lead')&&LeadRecordAccess::allows($actor,$t->lead,'update')];
 }
 public static function customerNotes(array $history): array {
  return array_values(array_map(fn($e)=>['at'=>$e['at'],'body'=>$e['body']],array_filter($history,fn($e)=>($e['event']??null)==='note'&&($e['visibility']??null)==='customer')));
 }
 private function append(CrmTicket $t,array $event): void {
  $h=$t->history??[];abort_if(count($h)>=1000,422,'Ticket history capacity reached.');
  $event['at']=now()->utc()->toIso8601String();$h[]=$event;$t->history=$h;
 }
 public function create(User $actor,int $project,Request $request): CrmTicket {
  $this->authorize($actor,$project);abort_unless($actor->can('update lead'),403);
  $d=$request->validate(['lead_id'=>'required|integer|min:1','assigned_to'=>'required|integer|min:1','category'=>['required',Rule::in(array_keys($this->categories()))],'priority'=>['required',Rule::in(self::PRIORITIES)],'subject'=>'required|string|max:255','description'=>'required|string|max:5000','due_date'=>'nullable|date_format:Y-m-d','request_key'=>'required|uuid']);
  return DB::transaction(function()use($actor,$project,$d){
   $lead=$this->lead($actor,$project,(int)$d['lead_id']);$lead=Lead::where('project_id',$project)->where('is_active',1)->lockForUpdate()->findOrFail($lead->id);LeadRecordAccess::require($actor,$lead,'update');
   $prior=CrmTicket::where('project_id',$project)->where('created_by',$actor->id)->where('request_key',$d['request_key'])->first();
   $fingerprint=hash('sha256',json_encode($d,JSON_THROW_ON_ERROR));
   if($prior){abort_unless(($prior->history[0]['fingerprint']??null)===$fingerprint,409);return $prior;}
   $user=$this->assignee($actor,$lead,(int)$d['assigned_to']);
   $t=new CrmTicket($d+['public_id'=>(string)Str::ulid(),'project_id'=>$project,'created_by'=>$actor->id,'department'=>$user->department,'status'=>'open','version'=>0,'history'=>[]]);
   $this->append($t,['event'=>'created','actor_id'=>$actor->id,'assigned_to'=>$user->id,'fingerprint'=>$fingerprint]);$t->save();app(TicketNotifications::class)->record($t,$lead,$actor,'created');return $t;
  },3);
 }
 public function change(User $actor,int $project,string $ref,Request $request): void {
  abort_unless($actor->can('update lead'),403);
  $d=$request->validate(['action'=>'required|in:note,status,assign','version'=>'required|integer|min:0','request_key'=>'required|uuid','body'=>'required|string|max:4000','visibility'=>'required_if:action,note|nullable|in:internal,customer','status'=>['required_if:action,status','nullable',Rule::in(self::STATES)],'assigned_to'=>'required_if:action,assign|nullable|integer|min:1']);
  DB::transaction(function()use($actor,$project,$ref,$d){
   $t=$this->candidates($actor,$project)->where('public_id',$ref)->lockForUpdate()->firstOrFail();
   $lead=$this->lead($actor,$project,(int)$t->lead_id);LeadRecordAccess::require($actor,$lead,'update');
   $hash=hash('sha256',json_encode($d,JSON_THROW_ON_ERROR));
   foreach($t->history as $e)if(($e['request_key']??null)===$d['request_key']){abort_unless((int)$e['actor_id']===(int)$actor->id&&$e['fingerprint']===$hash,409);return;}
   abort_unless($t->version===(int)$d['version'],409,'Ticket changed. Refresh and retry.');
   $event=['event'=>$d['action'],'actor_id'=>$actor->id,'body'=>$d['body'],'request_key'=>$d['request_key'],'fingerprint'=>$hash];
   if($d['action']==='status'){
    abort_unless(self::allowed($t->status,$d['status'],$this->manager($actor,$project)),422,'Invalid status transition.');
    $event+=['from'=>$t->status,'to'=>$d['status']];$t->status=$d['status'];
    if($t->status==='resolved')$t->resolution=$d['body'];
    if($t->status==='reopened')$t->resolution=null;
   }elseif($d['action']==='assign'){
    abort_unless($this->manager($actor,$project)&&$t->status!=='closed',403);
    $user=$this->assignee($actor,$lead,(int)$d['assigned_to']);$event+=['from'=>$t->assigned_to,'to'=>$user->id];$t->assigned_to=$user->id;$t->department=$user->department;
   }else{abort_if($t->status==='closed',422,'Reopen ticket first.');$event['visibility']=$d['visibility'];}
   $this->append($t,$event);$t->version++;$t->save();app(TicketNotifications::class)->record($t,$lead,$actor,$d['action']);
  },3);
 }
}
