<?php

namespace App\Support\Crm;

use App\Models\{Booking, Lead, PendingUpdate, User, Work};
use App\Services\Communication\LeadApprovalNotifications;
use App\Services\Crm\FollowUpStatus;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\Rule;

/** Existing CRM evidence only. Dates are Pakistan business time, record visibility is native CRM visibility. */
final class OperationalReports
{
    public const REPORTS = [
        'staff'=>'Staff Performance', 'overall'=>'Employee Overall Summary', 'targets'=>'Target-wise', 'activity'=>'Daily Activity',
        'overdue'=>'Overdue / Missed Follow-up', 'source'=>'Lead Source', 'funnel'=>'Conversion Funnel',
        'status'=>'Lead Status Summary', 'lost'=>'Lost / Not Interested', 'transfers'=>'Lead Transfer / Shift',
        'monitor'=>'Monitor Report', 'untouched'=>'Untouched / Unscheduled Leads', 'identity'=>'Duplicate / Identity Review',
        'dealer'=>'Dealer Leads', 'visits'=>'Site Visit Report', 'response'=>'Response Time',
    ];
    public const REFERRAL = 'crm_dealer_referral';
    public const METRICS = ['leads'=>'New leads','calls'=>'Calls','visits'=>'Recorded town/site visits','bookings'=>'Approved active bookings','sale_value'=>'Approved active sale value (PKR)'];
    private const PRIORITIES=['urgent'=>0,'high'=>1,'normal'=>2,'low'=>3];
    private const TZ='Asia/Karachi';

    public function authorize(User $actor, int $project): void
    {
        abort_unless($actor->can('read lead') && $actor->can('lead report')
            && LeadApprovalNotifications::projectAccess($actor,$project),403);
    }

    public function canTarget(User $actor,int $project): bool
    {
        return $actor->can('update setting') && LeadApprovalNotifications::mayApprove($actor,$project)
            && $actor->can('read lead') && $actor->can('lead report');
    }

    private static function date($value): ?CarbonImmutable
    {
        if (!$value) return null;
        try { return CarbonImmutable::parse($value,self::TZ)->setTimezone(self::TZ); }
        catch (\Throwable) { return null; }
    }

    private static function time($value): string
    {
        return self::date($value)?->format('Y-m-d H:i') ?? 'Not recorded';
    }

    private static function rate($n,$d): ?string
    {
        return bccomp((string)$d,'0',2)>0 ? bcdiv(bcmul((string)$n,'100',4),(string)$d,2) : null;
    }

    private static function targetKey(int $project,int $employee,string $metric,string $from,string $to): string
    {
        return "crm.operational.target.$project.$employee.$metric.$from.$to";
    }

    public function saveTarget(User $actor,int $project,array $input): void
    {
        $this->authorize($actor,$project);
        abort_unless($this->canTarget($actor,$project),403);
        $d=validator($input,[
            'project'=>'required|integer|in:'.$project,'employee'=>'required|integer|min:1',
            'metric'=>['required',Rule::in(array_keys(self::METRICS))],
            'from'=>'required|date_format:Y-m-d','to'=>'required|date_format:Y-m-d|after_or_equal:from',
            'target'=>['required','regex:/^\d{1,12}(?:\.\d{1,2})?$/D'],
        ])->validate();
        abort_unless(self::date($d['from'])->diffInDays(self::date($d['to']))<=366,422,'Select a target period of at most 367 days.');
        abort_unless(bccomp((string)$d['target'],'0',2)>0 && ($d['metric']==='sale_value' || preg_match('/^\d+$/D',(string)$d['target'])),422,'Enter a positive whole-number target, or a decimal sale value.');
        if (in_array($d['metric'],['sale_value','bookings'],true)) abort_unless($this->canBooking($actor),403);
        DB::transaction(function()use($actor,$project,$d){
            DB::table('projects')->where('id',$project)->where('is_active',1)->whereNull('deleted_at')->lockForUpdate()->firstOrFail();
            abort_unless($this->canTarget($actor,$project),403);
            $employee=User::where('project_id',$project)->where('status_id',1)->whereNull('deleted_at')->findOrFail($d['employee']);
            abort_unless($employee->can('read lead'),422,'Select an active CRM employee.');
            $key=self::targetKey($project,(int)$employee->id,$d['metric'],$d['from'],$d['to']);
            $old=DB::table('settings')->where('key',$key)->lockForUpdate()->first();
            abort_if($old && ($old->type!=='crm_operational_target' || $old->deleted_at!==null),409);
            $values=['name'=>'CRM '.self::METRICS[$d['metric']].' target','value'=>(string)$d['target'],
                'type'=>'crm_operational_target','category'=>'information','updated_at'=>now()];
            if($old) DB::table('settings')->where('id',$old->id)->update($values);
            else DB::table('settings')->insert($values+['key'=>$key,'created_at'=>now()]);
        },3);
    }

    public function canReferral(User $actor,int $project): bool
    {
        return $this->canTarget($actor,$project) && $actor->can('update lead') && $actor->can('read dealer');
    }

    /** Explicit reviewed referral attribution, maintained outside historical bookings. */
    public function saveReferral(User $actor,int $project,array $input): void
    {
        $this->authorize($actor,$project);
        abort_unless($this->canReferral($actor,$project),403);
        $d=validator($input,[
            'project'=>'required|integer|in:'.$project,'lead'=>'required|integer|min:1',
            'dealer'=>'required|integer|min:0','reason'=>'required|string|min:3|max:500',
        ])->validate();
        DB::transaction(function()use($actor,$project,$d){
            DB::table('projects')->where('id',$project)->where('is_active',1)->whereNull('deleted_at')->lockForUpdate()->firstOrFail();
            abort_unless($this->canReferral($actor,$project),403);
            $lead=Lead::where('project_id',$project)->where('is_active',1)->whereNull('deleted_at')->bookingBuyers()->lockForUpdate()->findOrFail($d['lead']);
            LeadRecordAccess::require($actor,$lead,'update');
            $dealer=(int)$d['dealer'];
            if($dealer) abort_unless(DB::table('dealers')->where('project_id',$project)->where('is_active',1)->where('id',$dealer)->exists(),422,'Select an active dealer in the selected project.');
            $existing=PendingUpdate::where('table_name',self::REFERRAL)->where('record_id',$lead->id)->where('new_values->project_id',$project)
                ->where('status','approved')->latest('id')->first();
            $old=(int)($existing?->new_values['dealer_id']??0);
            if($old===$dealer)return;
            PendingUpdate::create(['table_name'=>self::REFERRAL,'record_id'=>$lead->id,'submitted_by'=>$actor->id,'approved_by'=>$actor->id,
                'status'=>'approved','old_values'=>['dealer_id'=>$old],'new_values'=>['project_id'=>$project,'dealer_id'=>$dealer,'reason'=>trim($d['reason'])]]);
        },3);
    }

    private function canBooking(User $actor): bool
    {
        return $actor->can('read booking') && $actor->can('view booking report') && $actor->can('read accounting');
    }

    public function data(User $actor,int $project,array $input): array
    {
        $this->authorize($actor,$project);
        $d=validator($input,[
            'report'=>['nullable',Rule::in(array_keys(self::REPORTS))], 'project'=>'nullable|integer|in:'.$project,
            'from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d',
            'employee'=>($input['report']??null)==='overall'?['nullable','regex:/^(?:[1-9]\d*|profile-[1-9]\d*)$/D']:['nullable','integer','min:1'],'monitor'=>'nullable|integer|min:1',
            'source'=>'nullable|string|max:40','priority'=>'nullable|string|max:40','days'=>'nullable|integer|min:1|max:365',
        ])->validate();
        $report=$d['report']??'staff';
        $today=CarbonImmutable::now(self::TZ);
        $from=$d['from']??($report==='activity'?$today->toDateString():$today->startOfMonth()->toDateString());
        $to=$d['to']??$today->toDateString();
        $start=self::date($from)->startOfDay(); $end=self::date($to)->endOfDay();
        abort_unless($start <= $end && $start->diffInDays($end)<=367,422,'Select a date range of at most 367 days.');
        if($report==='overall'){
            if(!empty($d['source'])||!empty($d['priority'])||!empty($d['days'])){
                throw \Illuminate\Validation\ValidationException::withMessages(['report'=>'Employee Overall Summary supports date, employee and team filters only.']);
            }
            $canTarget=$this->canTarget($actor,$project);
            $bookingAllowed=$this->canBooking($actor)&&Schema::hasTable('bookings');
            $overall=app(EmployeeOverallSummary::class)->data($actor,$project,$d,$start,$end,$canTarget,$bookingAllowed);
            return $overall+['report'=>$report,'source'=>'','priority'=>'','days'=>7,'sources'=>[],'priorities'=>[],
                'canTarget'=>$canTarget,'bookingAllowed'=>$bookingAllowed,'canReferral'=>false,'dealerOptions'=>[]];
        }
        $within=fn($date)=>($date=self::date($date)) && $date->betweenIncluded($start,$end);
        $reference=$today->min($end);
        $employee=(int)($d['employee']??0); $monitor=(int)($d['monitor']??0);
        $source=$d['source']??''; $priority=$d['priority']??''; $days=(int)($d['days']??7);
        $users=User::withTrashed()->where('project_id',$project)->orderBy('name')->get(['id','name','status_id','deleted_at'])->keyBy('id');
        $name=fn($id)=>$users->get((int)$id)?->name ?? ((int)$id>0?'Recorded employee unavailable':'Unassigned (no recorded employee)');
        $scoped=app(CustomerProfile::class)->scope($actor,$project);
        $allLeads=[]; $employeeOptions=[]; $monitorOptions=[]; $sources=[]; $priorities=[];
        $isSuper=$actor->hasRole('superadmin');
        foreach($scoped->lazyById(300) as $lead){
            if(!$isSuper && !LeadRecordAccess::allows($actor,$lead,'view')) continue;
            $allLeads[(int)$lead->id]=$lead;
            if($users->has((int)$lead->primary_owner_id)) $employeeOptions[(int)$lead->primary_owner_id]=$name($lead->primary_owner_id);
            if($users->has((int)$lead->follow_id) && (int)$lead->follow_id!==(int)$lead->create_by) $monitorOptions[(int)$lead->follow_id]=$name($lead->follow_id);
            if($lead->crm_source) $sources[$lead->crm_source]=$lead->crm_source;
            if($lead->crm_priority) $priorities[$lead->crm_priority]=$lead->crm_priority;
        }
        $canTarget=$this->canTarget($actor,$project);
        if($users->has((int)$actor->id)) $employeeOptions[(int)$actor->id]=$name($actor->id);
        // Review permitted project-visible activity contributors, even after ownership transfer.
        $allIds=array_keys($allLeads);
        $activityScope=Work::query()->whereIntegerInRaw('lead_id',$allIds)->actualActivity();
        foreach((clone $activityScope)->whereIn('user_id',$users->keys())->distinct()->pluck('user_id') as $uid) $employeeOptions[(int)$uid]=$name($uid);
        if($isSuper || $canTarget) foreach(User::where('project_id',$project)->where('status_id',1)->get() as $u) if($u->can('read lead')) $employeeOptions[(int)$u->id]=$u->name;
        abort_if($employee && !isset($employeeOptions[$employee]),403,'Employee is outside the authorized report scope.');
        abort_if($monitor && !isset($monitorOptions[$monitor]),403,'Monitor is outside the authorized report scope.');
        $catalog=app(LeadCatalog::class)->all();
        foreach(['source'=>&$sources,'priority'=>&$priorities] as $kind=>&$options)
            foreach($catalog[$kind] as $key=>$item) if(isset($options[$key]) || $item['active']) $options[$key]=$item['label'];
        unset($options);
        asort($employeeOptions); asort($monitorOptions); asort($sources); asort($priorities);
        $leads=array_filter($allLeads,fn($l)=>(!$monitor || ((int)$l->follow_id===$monitor && (int)$l->follow_id!==(int)$l->create_by))
            && ($source===''||$l->crm_source===$source) && ($priority===''||$l->crm_priority===$priority));
        $ids=array_keys($leads);
        $leadName=fn($l)=>'#'.$l->id.' '.trim($l->first_name.' '.$l->last_name);
        $owner=fn($l)=>(int)$l->primary_owner_id;
        $mon=fn($l)=>(int)$l->follow_id!==(int)$l->create_by ? $name($l->follow_id) : 'Not assigned';
        $leadSource=fn($l)=>$sources[$l->crm_source]??'Not recorded';
        $leadPriority=fn($l)=>$priorities[$l->crm_priority]??'Not recorded';
        $rows=[]; $columns=[]; $notes=[];
        $row=function(array $values)use(&$rows){$rows[]=$values;};
        $metricNote='Lead cohorts use current visible/active records and current primary ownership; activities use actual recording actor. Historical ownership is not inferred.';
        $workByLead=[]; $activityByEmployee=[]; $latest=[]; $firstCall=[]; $visitByLead=[]; $interested=[]; $sold=[]; $lostEvidence=[];
        $pending=[]; $period=[];
        foreach(Work::query()->whereIntegerInRaw('lead_id',$ids)->actualActivity()
            ->where(fn($q)=>$q->where('activity_at','<=',$reference)->orWhere(fn($q)=>$q->whereNull('activity_at')->where('created_at','<=',$reference)))
            ->orderByRaw('COALESCE(activity_at,created_at)')->orderBy('id')->cursor() as $w){
            $date=self::date($w->activity_at??$w->created_at); if(!$date) continue;
            $lid=(int)$w->lead_id; $uid=(int)$w->user_id;
            $type=$w->activity_type?:((int)$w->type===1?'call':((int)$w->type===2?'meeting':'other'));
            $prev=$latest[$lid]??null; $due=self::date($prev?->follow_up);
            $late=$due && $date>$due ? max(0,$date->timestamp-$due->timestamp) : 0;
            $entry=['w'=>$w,'date'=>$date,'type'=>$type,'due'=>$due,'late'=>$late];
            $latest[$lid]=$w;
            if($type==='call' && !isset($firstCall[$lid]) && self::date($leads[$lid]->created_at)?->lte($date)) $firstCall[$lid]=$entry;
            if((int)$w->call_status===2) $interested[$lid]=true;
            if((int)$w->call_status===5) $sold[$lid]=true;
            if((int)$w->call_status===4) $lostEvidence[$lid]=$entry;
            if((int)$w->call_status===7) $visitByLead[$lid]=true;
            if($within($date)){
                $workByLead[$lid][]=$entry;
                if(!$employee || $employee===$uid){$activityByEmployee[$uid][]=$entry; $period[]=$entry;}
            }
        }
        $cohort=array_filter($leads,fn($l)=>$within($l->created_at) && (!$employee || $employee===$owner($l)));
        $ownerLeads=array_filter($leads,fn($l)=>!$employee || $employee===$owner($l));
        foreach($ownerLeads as $l){
            $due=self::date($l->follow_up);
            if(FollowUpStatus::isOpen((int)$l->follow_status) && $due && $within($due) && $due<$reference) $pending[(int)$l->id]=$l;
        }
        uasort($pending,fn($a,$b)=>(self::PRIORITIES[$a->crm_priority]??4)<=>(self::PRIORITIES[$b->crm_priority]??4) ?: strcmp((string)$a->follow_up,(string)$b->follow_up));
        $bookingAllowed=$this->canBooking($actor) && Schema::hasTable('bookings');
        $bookings=[]; $bookingByLead=[]; $bookingByActor=[]; $bookingsPeriod=[];
        if($bookingAllowed){
            foreach(Booking::query()->where('project_id',$project)->whereIntegerInRaw('customer_id',$ids)
                ->where('status','active')->where('cancel_status','0')->whereNull('cancel_posted_at')->whereNull('deleted_at')
                ->where('booking_date','<=',$reference)->get(array_merge(['id','customer_id','broker_id','booking_date','total_price','user_id'],Schema::hasColumn('bookings','agreement_details')?['agreement_details']:[])) as $b){
                $bookings[(int)$b->id]=$b; $bookingByLead[(int)$b->customer_id][]=$b;
                if($within($b->booking_date)){ $salesEmployee=(int)($b->agreement_details['sales_employee']['user_id']??0); if($salesEmployee&&$users->has($salesEmployee))$bookingByActor[$salesEmployee][]=$b; $bookingsPeriod[]=$b; }
            }
        }
        $sale=fn($list)=>array_reduce($list,fn($sum,$b)=>bcadd($sum,(string)$b->total_price,2),'0.00');
        $duration=fn($list)=>array_sum(array_map(fn($a)=>$a['type']==='call'&&preg_match('/^\d{1,6}$/D',(string)$a['w']->call_duration)?(int)$a['w']->call_duration:0,$list));
        $summary=function(array $entries): array {
            $calls=$visits=$onTime=$late=$lateSeconds=0;
            foreach($entries as $a){if($a['type']==='call')$calls++;if((int)$a['w']->call_status===7)$visits++;
                if($a['due']){if($a['late']){$late++;$lateSeconds+=$a['late'];}else $onTime++;}}
            return ['calls'=>$calls,'visits'=>$visits,'onTime'=>$onTime,'late'=>$late,'days'=>$late?number_format($lateSeconds/($late*86400),2,'.',''):null];
        };
        switch($report){
            case 'staff':
                $columns=['Employee','New leads','Activities','Calls','Call seconds','Follow-ups on time','Follow-ups late','Average late days','Interested','Sale Done','Not Interested','Conversion %'];
                $staffIds=array_unique(array_merge(array_keys($activityByEmployee),array_map($owner,$cohort),$isSuper?array_keys($employeeOptions):[]));
                if($employee) $staffIds=[$employee];
                foreach($staffIds as $uid){$ls=array_filter($cohort,fn($l)=>$owner($l)===$uid);$a=$activityByEmployee[$uid]??[];$s=$summary($a);
                    $n=count($ls);$won=count(array_filter($ls,fn($l)=>(int)$l->follow_status===5));
                    $row([$name($uid),$n,count($a),$s['calls'],$duration($a),$s['onTime'],$s['late'],$s['days'],
                        count(array_filter($ls,fn($l)=>(int)$l->follow_status===2)),$won,count(array_filter($ls,fn($l)=>(int)$l->follow_status===4)),self::rate($won,$n)]);}
                $notes=[$metricNote,'Follow-up timeliness compares actual activity with previous recorded due timestamp; unknown prior dues are not counted. Conversion is current Sale Done / creation cohort, not lead count across all assignments.'];break;
            case 'targets':
                $columns=['Employee','Metric','Target','Achieved','Remaining','Achievement %'];
                $targetIds=$employee?[$employee]:array_keys($employeeOptions);
                foreach($targetIds as $uid){
                    // An ordinary observer must not obtain an employee-wide target from a shared lead.
                    if(!$canTarget && $uid!==(int)$actor->id)continue;
                    $a=$summary($activityByEmployee[$uid]??[]);$bs=$bookingByActor[$uid]??[];
                    $actual=['leads'=>count(array_filter($cohort,fn($l)=>$owner($l)===$uid)),'calls'=>$a['calls'],'visits'=>$a['visits'],
                        'bookings'=>$bookingAllowed?count($bs):null,'sale_value'=>$bookingAllowed?$sale($bs):null];
                    foreach(self::METRICS as $key=>$label){
                        if($actual[$key]===null)continue;
                        $target=(!$monitor && $source==='' && $priority==='')?DB::table('settings')->where('key',self::targetKey($project,$uid,$key,$from,$to))
                            ->where('type','crm_operational_target')->whereNull('deleted_at')->value('value'):null;
                        if($target!==null && !preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D',(string)$target))$target=null;
                        $remaining=$target===null?null:bcsub((string)$target,(string)$actual[$key],2);
                        $row([$name($uid),$label,$target,$actual[$key],$remaining!==null && bccomp($remaining,'0',2)<0?'0.00':$remaining,
                            $target===null?null:self::rate($actual[$key],$target)]);
                    }
                }
                $notes=[$metricNote,'Targets match exact dates (day, week, month or custom period). Additional monitor/source/priority filters show achievement only, not unrelated total targets. Booking/sale attribution uses the explicit Sales Employee, never the creating operator; only visible, approved active sales are counted.'];break;
            case 'activity':
                $columns=['Employee','Date','Calls','WhatsApp','Meetings','Other activities','Site-visit outcomes','Follow-ups currently due'];
                $daily=[];
                foreach($period as $e){$uid=(int)$e['w']->user_id;$day=$e['date']->toDateString();$daily[$uid][$day][]=$e;}
                $dueCounts=[]; foreach($ownerLeads as $l){$due=self::date($l->follow_up);if($due&&$within($due)&&FollowUpStatus::isOpen((int)$l->follow_status)){$dueCounts[$owner($l)][$due->toDateString()]=($dueCounts[$owner($l)][$due->toDateString()]??0)+1;$daily[$owner($l)][$due->toDateString()]??=[];}}
                foreach($daily as $uid=>$dates)foreach($dates as $day=>$entries){$s=$summary($entries);$wa=count(array_filter($entries,fn($a)=>$a['type']==='whatsapp'));$meetings=count(array_filter($entries,fn($a)=>$a['type']==='meeting'));
                    $row([$name($uid),$day,$s['calls'],$wa,$meetings,count($entries)-$s['calls']-$wa-$meetings,$s['visits'],$dueCounts[$uid][$day]??0]);}
                $notes=['Recorded activities by actual actor/date. Follow-up counts reflect currently open lead schedules; legacy history without outcome is not counted.'];break;
            case 'overdue':
                $columns=['Lead','Employee','Monitor','Priority','Source','Due (PKT)','Days late','Hours late'];
                foreach($pending as $l){$due=self::date($l->follow_up);$seconds=$reference->timestamp-$due->timestamp;
                    $row([$leadName($l),$name($owner($l)),$mon($l),$leadPriority($l),$leadSource($l),self::time($due),FollowUpStatus::lateDays($due,$reference),number_format($seconds/3600,2,'.','')]);}
                $notes=['Open follow-ups due in the selected period and past the report cut-off. Urgent/high first. Current schedule only; historical missed appointments appear in Staff Performance when there is recorded due evidence.'];break;
            case 'source':
                $columns=['Lead source','New leads','Sale Done','Conversion %'];
                $groups=[];foreach($cohort as $l)$groups[$leadSource($l)][]=$l;
                foreach($groups as $label=>$ls){$won=count(array_filter($ls,fn($l)=>(int)$l->follow_status===5));$row([$label,count($ls),$won,self::rate($won,count($ls))]);}
                $notes=[$metricNote,'Sale Done is the recorded CRM outcome, not accounting revenue.'];break;
            case 'funnel':
                $columns=['Stage','Recorded evidence','Sequential reached','Drop from previous stage'];
                $co=array_keys($cohort);
                $stages=['New lead'=>$co,'Interested'=>array_values(array_filter($co,fn($id)=>isset($interested[$id])||(int)$cohort[$id]->follow_status===2)),
                    'Town/site visit'=>array_values(array_filter($co,fn($id)=>isset($visitByLead[$id])||(int)$cohort[$id]->follow_status===7)),
                    'Approved active booking'=>$bookingAllowed?array_values(array_filter($co,fn($id)=>isset($bookingByLead[$id]))):null,
                    'Sale Done'=>array_values(array_filter($co,fn($id)=>isset($sold[$id])||(int)$cohort[$id]->follow_status===5))];
                $last=null;
                foreach($stages as $stage=>$list){
                    $seq=$last===null&&$stage==='New lead'?$list:($last!==null&&$list!==null?array_intersect($last,$list):null);
                    $row([$stage,$list===null?null:count($list),$seq===null?null:count($seq),$last!==null&&$seq!==null?count($last)-count($seq):null]);$last=$seq;
                }
                $notes=['Creation cohort. Each evidence count uses actual recorded outcome or an authorized booking; sequential counts require preceding stage evidence. No invented visit or interest stages. Missing booking permission is shown as unavailable.'];break;
            case 'status':
                $columns=['Employee','New Lead','Schedule Later','Interested','Not Interested','Invalid Number','Sale Done','Town Visit','Outside Meeting','Other'];
                $groups=[];foreach($cohort as $l)$groups[$owner($l)][]=$l;
                foreach($groups as $uid=>$ls){$counts=array_count_values(array_map(fn($l)=>(int)$l->follow_status,$ls));$r=[$name($uid)];foreach([6,3,2,4,1,5,7,8] as $s)$r[]=$counts[$s]??0;$r[]=count($ls)-array_sum(array_slice($r,1));$row($r);}
                $notes=[$metricNote,'Current status of leads created in selected dates.'];break;
            case 'lost':
                $columns=['Lead','Employee','Monitor','Status','Latest recorded loss (PKT)','Recorded reason / note'];
                $pipelineLost=[];
                foreach(PendingUpdate::where('table_name',SalesPipeline::REQUEST)->where('status','approved')
                    ->where('new_values->project_id',$project)->whereIntegerInRaw('record_id',array_keys($ownerLeads))
                    ->where('updated_at','<=',$reference)->orderBy('updated_at')->orderBy('id')->cursor() as $change){
                    $data=$change->new_values['input']??[];
                    if(($data['stage']??null)===SalesPipeline::LOST) $pipelineLost[(int)$change->record_id]=$change;
                }
                foreach($ownerLeads as $lid=>$l){
                    $closedLost=$l->crm_stage===SalesPipeline::LOST;
                    if(!$closedLost && !in_array((int)$l->follow_status,[1,4],true))continue;
                    $last=$latest[$lid]??null;$e=$lostEvidence[$lid]??null;
                    $change=$pipelineLost[$lid]??null;
                    if($closedLost){
                        $date=self::date($change?->updated_at);
                        $reason=$change?->new_values['input']['reason']??'Not recorded';
                    }else{
                        $date=(int)$l->follow_status===4?($e['date']??null):($last&&(int)$last->call_status===1?self::date($last->activity_at??$last->created_at):null);
                        $work=(int)$l->follow_status===4?($e['w']??null):$last;
                        $reason=$date&&$work?($work->response?:($work->comment?:'Not recorded')):'Not recorded';
                    }
                    if($date?!$within($date):!$within($l->created_at))continue;
                    $row([$leadName($l),$name($owner($l)),$mon($l),$closedLost?'Closed Lost':FollowUpStatus::name($l->follow_status),self::time($date),$reason]);
                }
                $notes=['Current Closed Lost, Invalid or Not Interested leads; latest recorded matching closure/outcome in period, or creation cohort if no matching timestamp exists. Approved pipeline loss reasons and recorded work notes are not inferred.'];break;
            case 'transfers':
                $columns=['Lead','From employee','To employee','Transfer date (PKT)','Transferred by','Reason'];
                foreach(Work::query()->whereIntegerInRaw('lead_id',$ids)->whereBetween('created_at',[$start,$end])->where('comment','like','Primary owner transferred:%')->orderByDesc('id')->cursor() as $w){
                    if(!preg_match('/^Primary owner transferred: .*? \(#(\d+)\) -> .*? \(#(\d+)\)\. Reason: (.*)$/sD',(string)$w->comment,$m))continue;
                    if($employee && !in_array($employee,[(int)$m[1],(int)$m[2]],true))continue;
                    $row([$leadName($leads[(int)$w->lead_id]),$name($m[1]),$name($m[2]),self::time($w->created_at),$name($w->user_id),$m[3]]);
                }
                $notes=['Existing native primary ownership transfer timeline evidence. Employee filter matches either transfer participant.'];break;
            case 'monitor':
                $columns=['Monitor','Current visible assigned leads','Leads in creation cohort','Overdue in range','Distinct leads worked in range','Recorded activities in range'];
                $groups=[];
                foreach($ownerLeads as $lid=>$l){$uid=(int)$l->follow_id;if(!$uid||$uid===(int)$l->create_by)continue;
                    $groups[$uid]??=[0,0,0,0,0];$g=&$groups[$uid];
                    $g[0]++;$g[1]+=isset($cohort[$lid])?1:0;$g[2]+=isset($pending[$lid])?1:0;$g[3]+=!empty($workByLead[$lid])?1:0;$g[4]+=count($workByLead[$lid]??[]);unset($g);}
                foreach($groups as $uid=>$g)$row(array_merge([$name($uid)],$g));
                $notes=['Current explicit Monitoring By assignments only; creator/self default marker is not a monitoring grant. Activities include actual work recorded on monitored leads.'];break;
            case 'untouched':
                $columns=['Lead','Employee','Monitor','Priority','Last actual activity (PKT)','No activity days','Next follow-up (PKT)','Reason'];
                foreach($ownerLeads as $lid=>$l){if(!FollowUpStatus::isOpen((int)$l->follow_status))continue;
                    $w=$latest[$lid]??null;$last=self::date($w?->activity_at??$w?->created_at);$anchor=$last??self::date($l->created_at);
                    if(!$anchor||$anchor>$reference)continue;
                    $age=(int)$anchor->startOfDay()->diffInDays($reference->startOfDay());
                    if($age<$days&&$l->follow_up)continue;
                    $row([$leadName($l),$name($owner($l)),$mon($l),$leadPriority($l),self::time($last),$age,self::time($l->follow_up),!$l->follow_up?'Unscheduled'.($age>=$days?' and untouched':''):'Untouched']);
                }
                $notes=['Open leads with an ongoing inactivity period overlapping the selected range, checked as of the cut-off. Older untouched leads are retained. Unscheduled leads do not require the inactivity threshold.'];break;
            case 'identity':
                $columns=['Review','Submitted by','Submitted (PKT)','Status','Decision','Decided by','Decided (PKT)'];
                $workflow=app(IntakeWorkflow::class);
                foreach(PendingUpdate::query()->where('table_name',IntakeWorkflow::REVIEW)->where('record_id',$project)->whereBetween('created_at',[$start,$end])->orderByDesc('id')->cursor() as $review){
                    if((int)$review->submitted_by!==(int)$actor->id && !$workflow->mayReview($actor,$project))continue;
                    if($employee&&(int)$review->submitted_by!==$employee)continue;
                    if($monitor){$matched=false;foreach($review->new_values['candidates']??[] as $cid)if(isset($leads[(int)$cid])&&(int)$leads[(int)$cid]->follow_id===$monitor)$matched=true;if(!$matched)continue;}
                    if($source!==''||$priority!==''){
                        try{$v=$workflow->payload($review);}catch(\Throwable){continue;}
                        if(($source!==''&&($v['crm_source']??null)!==$source)||($priority!==''&&($v['crm_priority']??null)!==$priority))continue;
                    }
                    $row(['#'.$review->id,$name($review->submitted_by),self::time($review->created_at),ucfirst($review->status),
                        $review->new_values['decision']??'Pending',$review->approved_by?$name($review->approved_by):null,$review->status==='pending'?null:self::time($review->updated_at)]);
                }
                // Native exact-match repeat inquiries are separate from review decisions.
                // Exclude the event created by an approved review, which is already represented above.
                foreach(Work::whereIntegerInRaw('lead_id',$allIds)->whereBetween('created_at',[$start,$end])
                    ->where('comment','like','Repeat inquiry | Source:%')->where('comment','not like','% | Identity review #%')->orderByDesc('id')->cursor() as $w){
                    if($employee&&(int)$w->user_id!==$employee)continue;
                    $lead=$allLeads[(int)$w->lead_id];
                    if($monitor && ((int)$lead->follow_id!==$monitor || (int)$lead->follow_id===(int)$lead->create_by))continue;
                    if((int)$w->user_id!==(int)$actor->id && !$workflow->mayReview($actor,$project))continue;
                    preg_match('/^Repeat inquiry \| Source: ([a-z0-9_]+)/D',(string)$w->comment,$eventSource);
                    preg_match('/ \| Priority: ([a-z0-9_]+)(?: \||$)/D',(string)$w->comment,$eventPriority);
                    if(($source!==''&&($eventSource[1]??null)!==$source)||($priority!==''&&($eventPriority[1]??null)!==$priority))continue;
                    $row(['Inquiry #'.$w->id,$name($w->user_id),self::time($w->created_at),'Matched existing identity','Repeat inquiry linked',null,null]);
                }
                $notes=['Duplicate identity review submissions and exact-match repeat inquiries are distinct recorded events. No raw mobile/CNIC or encrypted customer details are exported. A review approval timeline entry is excluded from repeat inquiry counts to avoid double counting. Only own submissions or native authorized reviewer scope.'];break;
            case 'dealer':
                $columns=['Dealer','Customer lead','CRM status','Attribution','Active bookings in range','Booking sale in range (PKR)'];
                if($actor->can('read dealer') && Schema::hasTable('dealers')){
                    $dealers=DB::table('dealers')->where('project_id',$project)->get(['id','name'])->keyBy('id');
                    $referrals=[];
                    // Latest typed attribution is authoritative; explicit clear removes it.
                    foreach(PendingUpdate::where('table_name',self::REFERRAL)->where('status','approved')
                        ->where('new_values->project_id',$project)->whereIntegerInRaw('record_id',array_keys($ownerLeads))->orderBy('id')->cursor() as $r){
                        $referrals[(int)$r->record_id]=(int)($r->new_values['dealer_id']??0);
                    }
                    $shown=[];
                    foreach($referrals as $lid=>$did){
                        $l=$ownerLeads[$lid];if(!$did||!isset($dealers[$did])||!$within($l->created_at))continue;
                        $bs=array_values(array_filter($bookingByLead[$lid]??[],fn($b)=>$within($b->booking_date)));
                        $row([$dealers[$did]->name,$leadName($l),FollowUpStatus::name($l->follow_status),'Recorded referral',
                            $bookingAllowed?count($bs):null,$bookingAllowed?$sale($bs):null]);
                        $shown[$lid.':'.$did]=true;
                    }
                    // Historical booked broker evidence is separate from referral attribution.
                    if($bookingAllowed && Schema::hasTable('project_head_subheads')){
                        $mapped=DB::table('dealers as d')->join('project_head_subheads as p',fn($j)=>$j->on('p.id','=','d.project_head_subhead_id')->on('p.project_id','=','d.project_id'))
                            ->where('d.project_id',$project)->get(['d.id','d.name','p.subhead_accounting_id'])->groupBy('subhead_accounting_id');
                        $groups=[];
                        foreach($bookingsPeriod as $b){$l=$ownerLeads[(int)$b->customer_id]??null;if(!$l)continue;
                            $ds=$mapped->get($b->broker_id,collect());if($ds->count()!==1)continue;$dealer=$ds->first();
                            if(isset($shown[$l->id.':'.$dealer->id]))continue;
                            $key=$l->id.':'.$dealer->id;$groups[$key]['dealer']=$dealer;$groups[$key]['lead']=$l;$groups[$key]['bookings'][]=$b;
                        }
                        foreach($groups as $g){$l=$g['lead'];$row([$g['dealer']->name,$leadName($l),FollowUpStatus::name($l->follow_status),
                            'Booked broker (not referral evidence)',count($g['bookings']),$sale($g['bookings'])]);}
                    }
                }
                $notes=['Explicit reviewed dealer referrals use lead creation cohort; booking values use actual approved active bookings in selected dates. Booked broker rows use exact project ledger mapping and do not imply referral. Historical unrecorded dealer sources remain unattributed. Do not sum overlapping referral/broker values across dealers.'];break;
            case 'visits':
                $columns=['Lead','Employee','Visit outcome (PKT)','Activity type','Booking after visit','First later active booking (PKT)'];
                foreach($period as $e){$w=$e['w'];if((int)$w->call_status!==7)continue;
                    $b=array_values(array_filter($bookingByLead[(int)$w->lead_id]??[],fn($b)=>self::date($b->booking_date)>=$e['date']));
                    usort($b,fn($a,$b)=>strcmp((string)$a->booking_date,(string)$b->booking_date));
                    $row([$leadName($leads[(int)$w->lead_id]),$name($w->user_id),self::time($e['date']),ucfirst($e['type']),
                        $bookingAllowed?($b?'Yes':'No'):null,$b?self::time($b[0]->booking_date):null]);}
                $notes=['Actual recorded Town Visit outcome (the legacy status for site visits), not inferred completed visits from free text. Later bookings limited to approved active authorized records up to cut-off.'];break;
            case 'response':
                $columns=['Lead','Current owner','Lead created (PKT)','First recorded call actor','First call (PKT)','Minutes to first call','Actor average minutes'];
                $actorTotals=[];
                foreach($cohort as $lid=>$l){$e=$firstCall[$lid]??null;$created=self::date($l->created_at);if(!$e||!$created)continue;
                    $uid=(int)$e['w']->user_id;$actorTotals[$uid]??=[0,0];$actorTotals[$uid][0]+=$e['date']->timestamp-$created->timestamp;$actorTotals[$uid][1]++;}
                foreach($cohort as $lid=>$l){$e=$firstCall[$lid]??null;$created=self::date($l->created_at);
                    $row([$leadName($l),$name($owner($l)),self::time($created),$e?$name($e['w']->user_id):null,$e?self::time($e['date']):null,
                        $e&&$created?number_format(($e['date']->timestamp-$created->timestamp)/60,2,'.',''):null,
                        $e&&isset($actorTotals[(int)$e['w']->user_id])?number_format($actorTotals[(int)$e['w']->user_id][0]/(60*$actorTotals[(int)$e['w']->user_id][1]),2,'.',''):null]);}
                $notes=['Creation cohort. Elapsed minutes to first recorded call, not business-hours duration. Unanswered leads have no duration; actor averages include only recorded first calls in the filtered creation cohort. No inferred response.'];break;
        }
        $canReferral=$report==='dealer'&&$this->canReferral($actor,$project);
        $dealerOptions=$canReferral?DB::table('dealers')->where('project_id',$project)->where('is_active',1)->orderBy('name')->pluck('name','id')->all():[];
        return compact('canReferral','dealerOptions','report','columns','rows','notes','from','to','days','employee','monitor','source','priority','employeeOptions','monitorOptions','sources','priorities','canTarget','bookingAllowed');
    }
}
