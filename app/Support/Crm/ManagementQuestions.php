<?php
namespace App\Support\Crm;

use App\Models\{Lead,User,Work,PendingUpdate};
use App\Services\Communication\{LeadApprovalNotifications,NotificationRealtime};
use App\Services\Configuration\AiProvider;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Validation\ValidationException;
use Carbon\CarbonImmutable;

/** Fixed read models only. No user-supplied SQL, tools or external record payloads. */
final class ManagementQuestions
{
    public const NOTE='crm_accountability_note';
    public const NOTICE='App\\Notifications\\CrmAccountabilityMention';
    public const METRICS=[
        'leads'=>'New leads','won'=>'Won leads','lost'=>'Lost leads','conversion'=>'Conversion %',
        'overdue'=>'Overdue follow-ups','activities'=>'Structured activities','target'=>'Activity target achievement %',
        'unanswered'=>'Unanswered leads','inactivity'=>'Inactive leads',
    ];
    private const ALIASES=[
        'leads'=>['leads','new leads','lead count','leads created','total new leads'],
        'won'=>['won leads','closed won','converted leads','sales wins'],
        'lost'=>['lost leads','closed lost','lost opportunities'],
        'conversion'=>['conversion','conversion rate','conversion percentage','lead conversion','sales conversion'],
        'overdue'=>['overdue follow ups','pending follow ups','overdue leads','late follow ups','follow ups overdue'],
        'activities'=>['activities','structured activities','employee activities','activity count','recorded activities'],
        'target'=>['target achievement','activity target','target progress','activity target achievement','target attainment'],
        'unanswered'=>['unanswered leads','unanswered inquiries','unanswered enquiries','overdue first responses'],
        'inactivity'=>['inactive leads','lead inactivity','leads without activity','no activity leads'],
    ];

    public static function allowed(User $actor,int $project): bool
    {
        return $actor->can('read lead')&&LeadApprovalNotifications::projectAccess($actor,$project);
    }

    public static function manages(User $actor,int $project): bool
    {
        return self::allowed($actor,$project)&&LeadApprovalNotifications::mayApprove($actor,$project);
    }

    public static function canTarget(User $actor,int $project): bool
    {
        return self::manages($actor,$project)&&$actor->can('update setting');
    }

    /** Strict local grammar; filter selections carry entity scope, not free text. */
    public static function parse(string $question): ?string
    {
        $q=mb_strtolower(trim($question));
        if(!preg_match('/^[a-z ?%\-]+$/D',$q))return null;
        $q=trim(preg_replace('/\s+/',' ',str_replace('-',' ',$q)),' ?');
        $q=preg_replace('/^(?:(?:please )?(?:show me|show|tell me|give me|report|count|how many|what is the|what is|what are the|what are|how much is the) )/','',$q);
        $q=preg_replace('/^(?:the |number of )/','',$q);
        $q=preg_replace('/ (?:are there|do we have|in the selected period|for the selected period|for this period|please)$/','',$q);
        foreach(self::ALIASES as $key=>$phrases)if(in_array($q,$phrases,true))return $key;
        return null;
    }

    /** Only fixed operational words may be sent to the optional intent classifier. */
    public static function vocabulary(string $question): ?array
    {
        if(!preg_match('/^[a-zA-Z ?%\-]+$/D',$question))return null;
        $words=preg_split('/ +/',trim(strtolower(str_replace(['-','?','%'],' ',$question))),-1,PREG_SPLIT_NO_EMPTY);
        if(!$words||count($words)>24)return null;
        $allowed=explode(' ','how many much what is are the a of in for this selected period do we have show me tell give please report count number total new lead leads created won closed converted sales wins lost opportunities conversion rate percentage overdue pending follow ups late activities activity employee structured recorded target achievement progress attainment unanswered inquiries enquiries first responses inactive inactivity without no there recorded reached done completed current');
        return array_diff($words,$allowed)?null:$words;
    }

    public function intent(string $question): array
    {
        $local=self::parse($question);
        if($local!==null)return [$local,'local'];
        $words=self::vocabulary($question);
        if($words){
            try{
                $ai=app(AiProvider::class);
                if($profile=$ai->configuration()){
                    $key=$ai->classifyManagement($profile,$words);
                    if(isset(self::METRICS[$key]))return [$key,'ai_intent'];
                }
            }catch(\Throwable){}
        }
        throw ValidationException::withMessages(['question'=>'Unsupported question. Ask about new/won/lost leads, conversion, overdue follow-ups, structured activities, target achievement, unanswered leads or inactivity. Select dates and scope separately.']);
    }

    private static function staff(int $project)
    {
        return User::where('project_id',$project)->where('status_id',1)->whereNull('deleted_at');
    }

    public function options(User $actor,int $project): array
    {
        abort_unless(self::allowed($actor,$project),403);
        if(!self::manages($actor,$project))return ['employees'=>[],'departments'=>[],'businesses'=>[]];
        $staff=self::staff($project);
        return [
            'employees'=>(clone $staff)->orderBy('name')->get(['id','name']),
            'departments'=>(clone $staff)->whereNotNull('department')->where('department','<>','')->distinct()->orderBy('department')->pluck('department'),
            'businesses'=>array_filter(app(LeadCatalog::class)->all()['business_type'],fn($v)=>$v['active']),
        ];
    }

    private function filters(User $actor,int $project,array $input): array
    {
        abort_unless(self::manages($actor,$project),403);
        $d=validator($input,[
            'from'=>'required|date_format:Y-m-d','to'=>'required|date_format:Y-m-d|after_or_equal:from',
            'employee'=>'nullable|integer|min:1','department'=>'nullable|string|max:120','business'=>'nullable|string|max:40',
        ])->validate();
        $d['employee']=isset($d['employee'])?(int)$d['employee']:null;
        $d['department']=$d['department']??null;$d['business']=$d['business']??null;
        $from=CarbonImmutable::parse($d['from']);$to=CarbonImmutable::parse($d['to']);
        abort_unless($from->diffInDays($to)<=366,422,'Select a range of at most 367 days.');
        if($d['employee'])abort_unless(self::staff($project)->whereKey($d['employee'])->exists(),403);
        if($d['department'])abort_unless(self::staff($project)->where('department',$d['department'])->exists(),403);
        if($d['business'])abort_unless((app(LeadCatalog::class)->all()['business_type'][$d['business']]['active']??false),422,'Unknown business.');
        if($d['employee']&&$d['department'])abort_unless(self::staff($project)->whereKey($d['employee'])->where('department',$d['department'])->exists(),422,'Employee is not in the selected department.');
        return $d;
    }

    /** Reuse the employee KPI key; other exact-period scope combinations use a separate namespace. */
    public static function targetKey(int $project,array $d): string
    {
        if($d['employee']&&!$d['department']&&!$d['business'])return 'crm.kpi.activity_target.'.$project.'.'.$d['employee'].'.'.$d['from'].'.'.$d['to'];
        return 'crm.management.target.'.$project.'.'.hash('sha256',json_encode([$d['employee'],$d['department'],$d['business'],$d['from'],$d['to']],JSON_THROW_ON_ERROR));
    }

    public function saveTarget(User $actor,int $project,array $input): void
    {
        abort_unless(self::canTarget($actor,$project),403);
        $d=$this->filters($actor,$project,$input);
        $target=validator($input,['target'=>'required|integer|min:1|max:99999999'])->validate()['target'];
        DB::transaction(function()use($actor,$project,$d,$target){
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            abort_unless(self::canTarget($actor,$project),403);
            $this->filters($actor,$project,$d);
            $key=self::targetKey($project,$d);
            $old=DB::table('settings')->where('key',$key)->lockForUpdate()->first();
            $type=str_starts_with($key,'crm.kpi.')?'crm_kpi_target':'crm_management_target';
            abort_if($old&&($old->type!==$type||$old->deleted_at!==null),409);
            $v=['name'=>'CRM activity target','value'=>(string)$target,'type'=>$type,'category'=>'information','updated_at'=>now()];
            if($old)DB::table('settings')->where('id',$old->id)->update($v);
            else DB::table('settings')->insert($v+['key'=>$key,'created_at'=>now()]);
            app(NotificationRealtime::class)->campaignChanged($project);
        },3);
    }

    public function answer(User $actor,int $project,array $input): array
    {
        $d=$this->filters($actor,$project,$input);
        $question=validator($input,['question'=>'required|string|max:200'])->validate()['question'];
        [$metric,$source]=$this->intent($question);
        // The optional classifier is called before querying records and never receives record data.
        $d=$this->filters($actor,$project,$d);
        $start=CarbonImmutable::parse($d['from'])->startOfDay();$end=CarbonImmutable::parse($d['to'])->endOfDay();
        $staff=self::staff($project)->when($d['employee'],fn($q)=>$q->whereKey($d['employee']))->when($d['department'],fn($q)=>$q->where('department',$d['department']));
        $staffIds=(clone $staff)->pluck('id')->map(fn($id)=>(int)$id)->all();
        $scope=app(CustomerProfile::class)->scope($actor,$project)->when($d['business'],fn($q)=>$q->where('crm_business_type',$d['business']));
        $activityMetric=in_array($metric,['activities','target'],true);
        if(!$activityMetric&&($d['employee']||$d['department']))$scope->whereIntegerInRaw('primary_owner_id',$staffIds);
        $rows=[];$value=0;$denominator=0;$eligible=0;$ids=[];
        $definition=match($metric){
            'leads'=>'Active authorized leads created in the selected period.',
            'won'=>'Current Closed Won leads in the selected creation cohort.',
            'lost'=>'Current Closed Lost leads in the selected creation cohort.',
            'conversion'=>'Current Closed Won / all active authorized leads in the selected creation cohort.',
            'overdue'=>'Current overdue follow-up on active nonclosed leads created by period end; not reconstructed historical state.',
            'unanswered'=>'Current overdue first-response SLA on active nonclosed leads created by period end.',
            'inactivity'=>'Active nonclosed leads created by period start without structured activity in the selected period; review only.',
            'activities','target'=>'Structured activities by current active project staff on authorized leads during the selected period. Employee and department filter the activity actor; business filters the lead. Target applies to exact selected scope and dates.',
        };
        foreach($scope->where('created_at','<=',$end)->lazyById(200) as $lead){
            if(!LeadRecordAccess::allows($actor,$lead,'view'))continue;
            ++$eligible;$id=(int)$lead->id;
            if($activityMetric){$ids[]=$id;continue;}
            $closed=in_array($lead->crm_stage,[SalesPipeline::WON,SalesPipeline::LOST],true);
            $cohort=$lead->created_at&&$lead->created_at->betweenIncluded($start,$end);
            if($metric==='conversion'&&$cohort)++$denominator;
            $match=match($metric){
                'leads'=>$cohort,
                'won','conversion'=>$cohort&&$lead->crm_stage===SalesPipeline::WON,
                'lost'=>$cohort&&$lead->crm_stage===SalesPipeline::LOST,
                'overdue'=>!$closed&&$lead->follow_up&&substr((string)$lead->follow_up,0,10)<now()->toDateString(),
                'unanswered'=>!$closed&&PendingUpdate::where('table_name',LeadSla::TYPE)->where('record_id',$id)->where('status','pending')->where('new_values->project_id',$project)->where('new_values->due_at','<=',now()->timestamp)->exists(),
                'inactivity'=>!$closed&&$lead->created_at&&$lead->created_at->lte($start)&&!Work::where('lead_id',$id)->whereNotNull('activity_type')->whereBetween('activity_at',[$start,$end])->exists(),
            };
            if($match){++$value;$rows[]=['reference'=>'Lead #'.$id,'value'=>1,'url'=>route('lead.work',['id'=>$id,'status'=>1],false)];}
        }
        if($activityMetric){
            foreach(array_chunk($ids,1000) as $chunk){
                $counts=Work::whereIntegerInRaw('lead_id',$chunk)->whereIntegerInRaw('user_id',$staffIds)->whereNotNull('activity_type')->whereBetween('activity_at',[$start,$end])->select('lead_id',DB::raw('COUNT(*) as total'))->groupBy('lead_id')->get();
                foreach($counts as $r){$n=(int)$r->total;$value+=$n;$rows[]=['reference'=>'Lead #'.$r->lead_id,'value'=>$n,'url'=>route('lead.work',['id'=>$r->lead_id,'status'=>1],false)];}
            }
        }
        $actual=$value;$target=null;
        if($metric==='conversion')$value=KpiReports::rate($value,$denominator);
        if($metric==='target'){
            $raw=DB::table('settings')->where('key',self::targetKey($project,$d))->whereIn('type',['crm_kpi_target','crm_management_target'])->whereNull('deleted_at')->value('value');
            $target=$raw!==null&&preg_match('/^[0-9]{1,8}$/D',(string)$raw)&&(int)$raw>0?(int)$raw:null;
            $value=$target?KpiReports::rate($actual,$target):null;
        }
        if(!$eligible)$value=null;
        return ['metric'=>$metric,'label'=>self::METRICS[$metric],'value'=>$value,'actual'=>$actual,'denominator'=>$metric==='conversion'?$denominator:null,'target'=>$target,'definition'=>$definition,'scope'=>$d,'intent_source'=>$source,'eligible'=>$eligible,'rows'=>$rows,'review_only'=>true,'message'=>$value===null?'Insufficient authorized evidence or no exact-period target configured.':'Calculated from currently authorized records; not a personnel decision.'];
    }

    public static function mayReadNote(User $actor,int $project,PendingUpdate $row): bool
    {
        $v=$row->new_values;
        if(!self::allowed($actor,$project)||$row->table_name!==self::NOTE||$row->status!=='approved'||(int)($v['project_id']??0)!==$project)return false;
        if((int)$row->submitted_by!==(int)$actor->id&&!in_array((int)$actor->id,$v['mentions']??[],true))return false;
        $lead=Lead::where('project_id',$project)->where('is_active',1)->find($row->record_id);
        return $lead&&LeadRecordAccess::allows($actor,$lead,'view');
    }

    public function notes(User $actor,int $project): array
    {
        abort_unless(self::allowed($actor,$project),403);
        $rows=[];
        foreach(PendingUpdate::where('table_name',self::NOTE)->where('status','approved')->where('new_values->project_id',$project)->where(fn($q)=>$q->where('submitted_by',$actor->id)->orWhereJsonContains('new_values->mentions',(int)$actor->id))->latest('id')->cursor() as $r){
            if(!self::mayReadNote($actor,$project,$r))continue;
            $rows[]=['id'=>(int)$r->id,'reference'=>'Lead #'.$r->record_id,'note'=>$r->new_values['note'],'author'=>$r->submittedBy?->name??'Former user','date'=>$r->created_at->toDateTimeString(),'url'=>route('lead.work',['id'=>$r->record_id,'status'=>1],false)];
        }
        return $rows;
    }

    public function note(User $actor,int $project,array $input): void
    {
        abort_unless(self::manages($actor,$project),403);
        $d=validator($input,['lead'=>'required|integer|min:1','note'=>'required|string|min:3|max:2000','mentions'=>'nullable|array|max:20','mentions.*'=>'integer|min:1|distinct','request_key'=>'required|uuid'])->validate();
        $d['note']=trim($d['note']);$d['mentions']=array_map('intval',$d['mentions']??[]);sort($d['mentions']);
        validator($d,['note'=>'required|string|min:3|max:2000'])->validate();
        DB::transaction(function()use($actor,$project,$d){
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            abort_unless(self::manages($actor,$project),403);
            $lead=Lead::where('project_id',$project)->where('is_active',1)->lockForUpdate()->findOrFail($d['lead']);
            LeadRecordAccess::require($actor,$lead,'view');
            $users=self::staff($project)->whereIntegerInRaw('id',$d['mentions'])->get();
            if($users->count()!==count($d['mentions']))throw ValidationException::withMessages(['mentions'=>'Select active project users.']);
            foreach($users as $u)if(!self::allowed($u,$project)||!LeadRecordAccess::allows($u,$lead,'view'))throw ValidationException::withMessages(['mentions'=>'Every mentioned user must already have access to this lead.']);
            $v=['project_id'=>$project,'note'=>$d['note'],'mentions'=>$d['mentions'],'request_key'=>$d['request_key']];
            $prior=PendingUpdate::where('table_name',self::NOTE)->where('submitted_by',$actor->id)->where('new_values->project_id',$project)->where('new_values->request_key',$d['request_key'])->first();
            if($prior){abort_unless((int)$prior->record_id===(int)$lead->id&&$prior->new_values==$v,409,'Request key already used.');return;}
            if($users->isNotEmpty())abort_unless(Schema::hasTable('notifications'),503,'Notification inbox unavailable.');
            $row=PendingUpdate::create(['table_name'=>self::NOTE,'record_id'=>$lead->id,'submitted_by'=>$actor->id,'status'=>'approved','old_values'=>[],'new_values'=>$v]);
            app(NotificationRealtime::class)->managementChanged($project,array_values(array_unique(array_merge([(int)$actor->id],$d['mentions']))));
            foreach($users as $u){
                if((int)$u->id===(int)$actor->id)continue;
                $uuid=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,'crm-accountability:'.$row->id.':'.$u->id);
                DB::table('notifications')->insertOrIgnore(['id'=>$uuid,'type'=>self::NOTICE,'notifiable_type'=>$u->getMorphClass(),'notifiable_id'=>$u->id,'data'=>json_encode(['project_id'=>$project,'pending_id'=>(int)$row->id,'title'=>'CRM accountability mention','message'=>'You were mentioned in an internal CRM note.','priority'=>'medium'],JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now()]);
                DB::afterCommit(function()use($u){try{app(NotificationRealtime::class)->changed($u);}catch(\Throwable){}});
            }
        },3);
    }
}
