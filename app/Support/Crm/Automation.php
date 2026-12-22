<?php
namespace App\Support\Crm;

use App\Models\{Lead,User,PendingUpdate,CrmTicket};
use App\Services\Communication\{LeadApprovalNotifications,NotificationRealtime};
use Illuminate\Support\Facades\{DB,Schema,Log};
use Illuminate\Validation\Rule;
use Illuminate\Support\Str;

final class Automation
{
    public const TYPE='crm_automation_rule';
    public const RUN='crm_automation_execution';
    public const NOTICE='App\\Notifications\\CrmAutomationRecorded';
    public const TRIGGERS=['lead_intake'=>'New lead','overdue'=>'Overdue follow-up','closed_won'=>'Closed Won','sla_breach'=>'SLA breach','approval_pending'=>'Pipeline approval pending','approval_decided'=>'Pipeline approval decided','delegation'=>'Delegation','commitment_due'=>'Payment commitment due','commitment_missed'=>'Payment commitment missed','ticket_open'=>'Open ticket','ticket_overdue'=>'Overdue ticket'];
    public const CONDITIONS=['any'=>'Any authorized record','source'=>'Lead source','business_type'=>'Business type','priority'=>'Lead priority'];
    public const RECIPIENTS=['owner'=>'Primary lead owner','ticket_assignee'=>'Assigned ticket employee'];
    public static function manages(User $actor,int $project): bool
    {
        return $actor->can('read lead')&&$actor->can('update setting')&&LeadApprovalNotifications::projectAccess($actor,$project);
    }
    private function rules(int $project)
    {
        return PendingUpdate::where('table_name',self::TYPE)->where('record_id',$project)->where('status','approved');
    }
    public static function conditionMatches(array $record,string $condition,?string $value): bool
    {
        if($condition==='any')return true;
        $field=match($condition){'source'=>'crm_source','business_type'=>'crm_business_type','priority'=>'crm_priority',default=>null};
        return $field!==null&&$value!==null&&($record[$field]??null)===$value;
    }
    private function validated(array $input): array
    {
        $d=validator($input,[
            'reference'=>'required|ulid','version'=>'required|integer|min:0','name'=>'required|string|max:120',
            'enabled'=>'required|boolean','trigger'=>['required',Rule::in(array_keys(self::TRIGGERS))],
            'condition'=>['required',Rule::in(array_keys(self::CONDITIONS))],
            'condition_value'=>'nullable|string|max:100','recipient'=>['required',Rule::in(array_keys(self::RECIPIENTS))],
            'template'=>'required|string|max:500','action'=>'required|in:internal_notification',
        ])->validate();
        $ticket=str_starts_with($d['trigger'],'ticket_');
        abort_unless($ticket||$d['recipient']==='owner',422,'Ticket recipient requires a ticket trigger.');
        if($d['condition']!=='any'){
            $options=app(LeadCatalog::class)->all()[$d['condition']]??[];
            abort_unless(isset($options[$d['condition_value']??'']),422,'Select a valid condition value.');
        }else $d['condition_value']=null;
        $d['enabled']=(bool)$d['enabled'];return $d;
    }
    public function save(User $actor,int $project,array $input): void
    {
        abort_unless(self::manages($actor,$project),403);
        $d=$this->validated($input);
        DB::transaction(function()use($actor,$project,$d){
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            abort_unless(self::manages($actor,$project),403);
            $ref=$d['reference']??null;
            $row=$this->rules($project)->where('new_values->reference',$ref)->lockForUpdate()->first();
            abort_if(!$row&&(int)$d['version']!==0,404);
            if($row&&(int)$d['version']===0){
                $prior=$row->new_values;
                abort_unless((int)$prior['actor_id']===(int)$actor->id&&(int)$prior['version']===1&&array_diff_key($prior,['version'=>true,'actor_id'=>true,'effective_at'=>true])==array_diff_key($d,['version'=>true]),409);
                return;
            }
            $old=$row?->new_values??[];
            abort_unless((int)($old['version']??0)===(int)$d['version'],409,'Rule changed. Reopen editor.');
            $value=$d;
            $value['reference']=$ref??(string)Str::ulid();
            $value['version']=(int)$d['version']+1;
            $value['actor_id']=(int)$actor->id;
            // Never process historical events when a rule is first enabled or edited.
            $value['effective_at']=now()->utc()->toIso8601String();
            if($row)$row->update(['new_values'=>$value]);
            else PendingUpdate::create(['table_name'=>self::TYPE,'record_id'=>$project,'status'=>'approved','submitted_by'=>$actor->id,'old_values'=>[],'new_values'=>$value]);
            app(NotificationRealtime::class)->campaignChanged($project);
        },3);
    }
    public function listing(User $actor,int $project): array
    {
        abort_unless(self::manages($actor,$project),403);
        $rules=$this->rules($project)->orderByDesc('id')->get()->map(fn($r)=>array_diff_key($r->new_values,['actor_id'=>true]))->all();
        $history=PendingUpdate::where('table_name',self::RUN)->where('new_values->project_id',$project)->latest('id')->limit(200)->get()->map(function($r)use($actor,$project){
            $v=$r->new_values;$lead=Lead::where('project_id',$project)->find($r->record_id);
            if(!$lead||!LeadRecordAccess::allows($actor,$lead,'view'))return null;
            return ['rule'=>$v['rule_name'],'trigger'=>$v['trigger'],'result'=>$v['result'],'at'=>$r->created_at?->toIso8601String(),'message'=>$v['result']==='success'?'Internal notification recorded':'Recipient unavailable or unauthorized'];
        })->filter()->values()->all();
        return ['rules'=>$rules,'history'=>$history];
    }
    private function candidates(User $actor,int $project,array $v)
    {
        $q=app(CustomerProfile::class)->scope($actor,$project);
        $since=\Carbon\Carbon::parse($v['effective_at']);
        return match($v['trigger']){
            'lead_intake'=>$q->where('created_at','>=',$since),
            'overdue'=>$q->whereIn('follow_status',\App\Services\Crm\FollowUpStatus::OPEN)
                ->where(fn($x)=>$x->whereNull('crm_stage')->orWhereNotIn('crm_stage',[SalesPipeline::WON,SalesPipeline::LOST]))
                ->whereNotNull('follow_up')->where('follow_up','<',now())->where('follow_up','>=',$since),
            'closed_won','sla_breach','approval_pending','approval_decided','delegation','commitment_due','commitment_missed'=>$q->whereIn('id',$this->sourceRows($project,$v)->select('record_id')),
            'ticket_open','ticket_overdue'=>$q->whereIn('id',CrmTicket::where('project_id',$project)->whereIn('status',['open','reopened','in_progress'])->where('created_at','>=',$since)->when($v['trigger']==='ticket_overdue',fn($x)=>$x->whereDate('due_date','<',now()->toDateString()))->select('lead_id')),
            default=>$q->whereRaw('1=0'),
        };
    }
    private function sourceRows(int $project,array $v)
    {
        $since=\Carbon\Carbon::parse($v['effective_at']);
        $q=PendingUpdate::where('new_values->project_id',$project);
        return match($v['trigger']){
            'closed_won'=>$q->where('table_name',SalesPipeline::REQUEST)->where('status','approved')->where('new_values->input->stage',SalesPipeline::WON)->where('updated_at','>=',$since),
            'sla_breach'=>$q->where('table_name',LeadSla::TYPE)->where('status','pending')->where('new_values->due_at','>=',$since->timestamp)->where('new_values->due_at','<=',now()->timestamp),
            'approval_pending'=>$q->where('table_name',SalesPipeline::REQUEST)->where('status','pending')->where('created_at','>=',$since),
            'approval_decided'=>$q->where('table_name',SalesPipeline::REQUEST)->whereIn('status',['approved','rejected'])->whereNotNull('approved_by')->where('updated_at','>=',$since),
            'delegation'=>$q->where('table_name',LeadDelegation::TYPE)->where('status','approved')->where('created_at','>=',$since),
            'commitment_due','commitment_missed'=>$q->where('table_name',Commitments::TYPE)->where('status','pending')->where('new_values->due_at','>=',$since->timestamp)->where('new_values->due_at',$v['trigger']==='commitment_due'?'>=':'<',now()->timestamp)->when($v['trigger']==='commitment_due',fn($x)=>$x->where('new_values->due_at','<=',now()->addHour()->timestamp)),
            default=>$q->whereRaw('1=0'),
        };
    }
    private function events(Lead $lead,array $v): array
    {
        if(in_array($v['trigger'],['closed_won','sla_breach','approval_pending','approval_decided','delegation','commitment_due','commitment_missed'],true)){
            return $this->sourceRows((int)$lead->project_id,$v)->where('record_id',$lead->id)->get()->map(fn($row)=>['key'=>$v['trigger'].':'.$row->id,'recipient'=>(int)$lead->primary_owner_id])->all();
        }
        if(!str_starts_with($v['trigger'],'ticket_')){
            $stamp=match($v['trigger']){'lead_intake'=>(string)$lead->created_at,'overdue'=>(string)$lead->follow_up,default=>(string)$lead->crm_pipeline_version};
            return [['key'=>$v['trigger'].':'.$lead->id.':'.$stamp,'recipient'=>(int)$lead->primary_owner_id]];
        }
        return CrmTicket::where('project_id',$lead->project_id)->where('lead_id',$lead->id)
            ->whereIn('status',['open','reopened','in_progress'])->where('created_at','>=',\Carbon\Carbon::parse($v['effective_at']))
            ->when($v['trigger']==='ticket_overdue',fn($q)=>$q->whereDate('due_date','<',now()->toDateString()))
            ->lockForUpdate()->get()->map(fn($t)=>['key'=>$v['trigger'].':'.$t->public_id,'recipient'=>$v['recipient']==='owner'?(int)$lead->primary_owner_id:(int)$t->assigned_to,'ticket_ref'=>$t->public_id])->all();
    }
    public function preview(User $actor,int $project,array $input): array
    {
        abort_unless(self::manages($actor,$project),403);
        $v=$this->validated($input);
        $v['effective_at']=now()->subDay()->utc()->toIso8601String();
        $count=0;
        foreach($this->candidates($actor,$project,$v)->lazyById(200) as $lead)
            if(LeadRecordAccess::allows($actor,$lead,'view')&&self::conditionMatches($lead->getAttributes(),$v['condition'],$v['condition_value']))$count+=count($this->events($lead,$v));
        return ['matches'=>$count,'message'=>'Read-only test of matching events within the last 24 hours. No notification sent.'];
    }
    public function scan(): int
    {
        if(!Schema::hasTable('pending_updates')||!Schema::hasTable('notifications'))return 0;
        $total=0;
        foreach(PendingUpdate::where('table_name',self::TYPE)->where('status','approved')->lazyById(100) as $rule){
            $v=$rule->new_values;$project=(int)$rule->record_id;$actor=User::find($v['actor_id']??0);
            if(empty($v['enabled'])||!$actor||!self::manages($actor,$project))continue;
            try{
                foreach($this->candidates($actor,$project,$v)->lazyById(200) as $candidate){
                    $total+=DB::transaction(function()use($rule,$v,$actor,$project,$candidate){
                        $locked=$this->rules($project)->whereKey($rule->id)->lockForUpdate()->first();
                        if(!$locked||$locked->new_values!==$v||!self::manages($actor,$project))return 0;
                        $lead=$this->candidates($actor,$project,$v)->whereKey($candidate->id)->lockForUpdate()->first();
                        if(!$lead||!LeadRecordAccess::allows($actor,$lead,'view')||!self::conditionMatches($lead->getAttributes(),$v['condition'],$v['condition_value']))return 0;
                        $count=0;
                        foreach($this->events($lead,$v) as $event){
                            $key=hash('sha256',$v['reference'].':'.$event['key']);
                            $prior=PendingUpdate::where('table_name',self::RUN)->where('record_id',$lead->id)->where('new_values->key',$key)->lockForUpdate()->first();
                            if($prior&&$prior->status==='approved')continue;
                            $user=User::find($event['recipient']);
                            $eligible=$user&&$user->can('read lead')&&LeadRecordAccess::allows($user,$lead,'view');
                            $values=['table_name'=>self::RUN,'record_id'=>$lead->id,'submitted_by'=>$actor->id,'status'=>$eligible?'approved':'rejected','old_values'=>[],'new_values'=>['project_id'=>$project,'key'=>$key,'rule_ref'=>$v['reference'],'rule_name'=>$v['name'],'trigger'=>$v['trigger'],'recipient_id'=>$event['recipient'],'recipient_kind'=>$v['recipient'],'ticket_ref'=>$event['ticket_ref']??null,'result'=>$eligible?'success':'error']];
                            if($prior){if(!$eligible)continue;$prior->update($values);$run=$prior;}else $run=PendingUpdate::create($values);
                            if(!$eligible){app(NotificationRealtime::class)->campaignChanged($project);continue;}
                            $id=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,'crm-automation:'.$key.':'.$user->id);
                            DB::table('notifications')->insertOrIgnore(['id'=>$id,'type'=>self::NOTICE,'notifiable_type'=>$user->getMorphClass(),'notifiable_id'=>$user->id,'data'=>json_encode(['project_id'=>$project,'pending_id'=>$run->id,'title'=>'CRM automation','message'=>$v['template'],'priority'=>'medium'],JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
                            DB::afterCommit(fn()=>app(NotificationRealtime::class)->changed($user));++$count;
                        }
                        if($count)app(NotificationRealtime::class)->campaignChanged($project);
                        return $count;
                    },3);
                }
            }catch(\Throwable){Log::warning('CRM automation rule execution failed.');}
        }
        return $total;
    }
    public static function mayRead(User $actor,PendingUpdate $run,int $project): bool
    {
        $v=$run->new_values;
        if($run->table_name!==self::RUN||$run->status!=='approved'||(int)($v['project_id']??0)!==$project||(int)($v['recipient_id']??0)!==(int)$actor->id||!$actor->can('read lead'))return false;
        $lead=Lead::where('project_id',$project)->where('is_active',1)->find($run->record_id);
        if(!$lead||!LeadRecordAccess::allows($actor,$lead,'view'))return false;
        if(($v['recipient_kind']??'owner')==='owner')return (int)$lead->primary_owner_id===(int)$actor->id;
        return CrmTicket::where('project_id',$project)->where('lead_id',$lead->id)->where('public_id',$v['ticket_ref']??'')->where('assigned_to',$actor->id)->exists();
    }
}
