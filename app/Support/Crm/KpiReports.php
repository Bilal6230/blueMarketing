<?php
namespace App\Support\Crm;

use App\Models\{User,Lead,Work,PendingUpdate,EmployeeTask};
use App\Services\Communication\LeadApprovalNotifications;
use Illuminate\Support\Facades\{DB,Schema};
use Carbon\CarbonImmutable;

/** Read-only metrics; current record scope is applied before aggregation. */
final class KpiReports
{
    public static function rate(int $numerator,int $denominator): ?string
    {
        return $denominator>0?bcdiv(bcmul((string)$numerator,'100',4),(string)$denominator,2):null;
    }

    public function data(User $actor,int $project,array $input): array
    {
        abort_unless($actor->can('read lead')&&LeadApprovalNotifications::projectAccess($actor,$project),403);
        $d=validator($input,[
            'from'=>'nullable|date_format:Y-m-d','to'=>'nullable|date_format:Y-m-d',
            'business'=>'nullable|string|max:40','source'=>'nullable|string|max:40','campaign'=>'nullable|string|max:40',
            'employee'=>'nullable|integer|min:1',
        ])->validate();
        $from=$d['from']??now()->startOfMonth()->toDateString();$to=$d['to']??now()->toDateString();
        abort_unless($from<=$to&&CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to))<=366,422,'Select a date range of at most 367 days.');
        $start=CarbonImmutable::parse($from)->startOfDay();$end=CarbonImmutable::parse($to)->endOfDay();
        $manager=LeadApprovalNotifications::mayApprove($actor,$project);
        $employee=isset($d['employee'])?(int)$d['employee']:null;
        if($employee!==null)abort_unless(($manager||$employee===(int)$actor->id)&&User::where('project_id',$project)->whereKey($employee)->exists(),403);
        $scope=app(CustomerProfile::class)->scope($actor,$project);
        foreach(['business'=>'crm_business_type','source'=>'crm_source','campaign'=>'crm_campaign'] as $filter=>$field)
            if(!empty($d[$filter]))$scope->where($field,$d[$filter]);
        // Employee scope for lead cohorts is current primary ownership; activity attribution is independent.
        $activityIds=[];
        if($employee){foreach((clone $scope)->lazyById(200) as $l)if(LeadRecordAccess::allows($actor,$l,'view'))$activityIds[]=(int)$l->id;$scope->where('primary_owner_id',$employee);}
        $leads=[];$cohort=[];
        foreach($scope->lazyById(200) as $lead){
            if(!LeadRecordAccess::allows($actor,$lead,'view'))continue;
            $id=(int)$lead->id;$leads[$id]=$lead;
            if($lead->created_at&&$lead->created_at->betweenIncluded($start,$end))$cohort[$id]=$lead;
        }
        $ids=array_keys($leads);$rows=[];$details=[];
        $add=function(string $group,string $metric,mixed $value,string $definition,array $evidence=[])use(&$rows,&$details){
            $key=(string)count($rows);$rows[]=['key'=>$key,'group'=>$group,'metric'=>$metric,'value'=>$value,'definition'=>$definition];
            $details[$key]=$evidence;
        };
        $leadRef=fn($l)=>['reference'=>'Lead #'.$l->id,'label'=>trim($l->first_name.' '.$l->last_name),'value'=>$l->crm_stage??'Unclassified'];
        $won=array_filter($cohort,fn($l)=>$l->crm_stage===SalesPipeline::WON);
        $lost=array_filter($cohort,fn($l)=>$l->crm_stage===SalesPipeline::LOST);
        $add('Sales','New lead cohort',count($cohort),'Created in selected range; current authorized active records.',array_values(array_map($leadRef,$cohort)));
        $add('Sales','Cohort won',count($won),'Current Closed Won within creation cohort.',array_values(array_map($leadRef,$won)));
        $add('Sales','Cohort lost',count($lost),'Current Closed Lost within creation cohort.',array_values(array_map($leadRef,$lost)));
        $add('Sales','Conversion %',self::rate(count($won),count($cohort)),'Won / all leads in creation cohort × 100.',array_values(array_map($leadRef,$cohort)));
        $add('Sales','Closed win %',self::rate(count($won),count($won)+count($lost)),'Won / (won + lost) in creation cohort × 100.',array_values(array_map($leadRef,$won+$lost)));
        $closures=[];$seconds=0;$n=0;$reasons=[];
        foreach(PendingUpdate::where('table_name',SalesPipeline::REQUEST)->where('status','approved')->whereIntegerInRaw('record_id',$ids)->where('new_values->project_id',$project)->whereBetween('updated_at',[$start,$end])->lazyById(200) as $r){
            $v=$r->new_values['input']??[];$stage=$v['stage']??null;
            if(!in_array($stage,[SalesPipeline::WON,SalesPipeline::LOST],true)||isset($closures[$r->record_id]))continue;
            $l=$leads[$r->record_id];$closures[$r->record_id]=['reference'=>'Lead #'.$l->id,'label'=>$stage,'value'=>$r->updated_at->toDateTimeString()];
            if($l->created_at&&$r->updated_at->timestamp>=$l->created_at->timestamp){$seconds+=$r->updated_at->timestamp-$l->created_at->timestamp;++$n;}
            if($stage===SalesPipeline::LOST){$reason=trim((string)($v['reason']??''));$reasons[]=['reference'=>'Lead #'.$l->id,'label'=>'Recorded loss reason','value'=>$reason?:'Not recorded'];}
        }
        $add('Sales','Approved closures',count($closures),'Distinct leads with approved closing transition in selected range.',array_values($closures));
        $add('Sales','Average closing days',$n?bcdiv((string)$seconds,(string)($n*86400),2):null,'Elapsed days from lead creation to recorded closure decision; excludes missing timestamps.',array_values($closures));
        $add('Sales','Recorded loss reasons',count($reasons),'Approved lost decisions in range; see evidence.',$reasons);
        $sla=0;$onTime=0;$elapsed=0;$slaRows=[];
        foreach(PendingUpdate::where('table_name',LeadSla::TYPE)->where('status','approved')->where('new_values->project_id',$project)->whereIntegerInRaw('record_id',$ids)->lazyById(200) as $r){
            $v=$r->new_values;$t=(int)($v['responded_at']??0);$a=(int)($v['assigned_at']??0);
            if($t<$start->timestamp||$t>$end->timestamp||$a<=0||$t<$a)continue;
            if($employee&&(int)($v['owner_id']??0)!==$employee)continue;
            ++$sla;$elapsed+=$t-$a;if(($v['state']??null)==='responded')++$onTime;
            $slaRows[]=['reference'=>'Lead #'.$r->record_id,'label'=>$v['state']??'Unknown','value'=>bcdiv((string)($t-$a),'60',2)];
        }
        $add('Sales','Recorded first responses',$sla,'Completed SLA assignment cycles with response in date range.',$slaRows);
        $add('Sales','Average first response minutes',$sla?bcdiv((string)$elapsed,(string)($sla*60),2):null,'Elapsed minutes; not business-hours duration.',$slaRows);
        $add('Sales','On-time response %',self::rate($onTime,$sla),'On-time recorded responses / completed SLA response cycles.',$slaRows);
        $activities=[];$contributors=[];
        foreach(Work::whereIntegerInRaw('lead_id',$employee?$activityIds:$ids)->whereNotNull('activity_type')->whereBetween('activity_at',[$start,$end])->when($employee,fn($q)=>$q->where('user_id',$employee))->when(!$manager,fn($q)=>$q->where('user_id',$actor->id))->lazyById(200) as $w){
            $uid=(int)$w->user_id;$activities[$uid]['count']=($activities[$uid]['count']??0)+1;$activities[$uid]['leads'][(int)$w->lead_id]=true;$contributors[(int)$w->lead_id][$uid]=true;
        }
        $activityRows=[];foreach($activities as $uid=>$v){$u=User::withTrashed()->where('project_id',$project)->find($uid);if(!$u)continue;$activityRows[]=['reference'=>$u->name,'label'=>count($v['leads']).' distinct leads','value'=>$v['count']];}
        $add('Employee','Structured activities',array_sum(array_column($activityRows,'value')),'Actual activity actor; one count per recorded structured activity.',$activityRows);
        $targetRows=[];$targetTotal=0;$actualTotal=0;
        // Existing project settings store explicit period targets, never inferred quotas.
        if(!$manager||$employee!==null){
            $targetUsers=[$employee??(int)$actor->id];
        }else{
            $targetUsers=User::where('project_id',$project)->where('status_id',1)->pluck('id')->all();
        }
        if(empty($d['business'])&&empty($d['source'])&&empty($d['campaign'])){
            foreach($targetUsers as $uid){
                $key='crm.kpi.activity_target.'.$project.'.'.$uid.'.'.$from.'.'.$to;
                $raw=DB::table('settings')->where('type','crm_kpi_target')->where('key',$key)->whereNull('deleted_at')->value('value');
                if($raw===null||!preg_match('/^[0-9]{1,8}$/D',(string)$raw)||(int)$raw<1)continue;
                $u=User::where('project_id',$project)->find($uid);if(!$u)continue;
                $actual=(int)($activities[$uid]['count']??0);
                $targetTotal+=(int)$raw;$actualTotal+=$actual;
                $targetRows[]=['reference'=>$u->name,'label'=>'Target '.$raw.' / recorded '.$actual,'value'=>self::rate($actual,(int)$raw)];
            }
        }
        $add('Employee','Activity target achievement %',$targetTotal?self::rate($actualTotal,$targetTotal):null,'Recorded structured activities / explicitly configured activity targets for exact date range; no target means unavailable.',$targetRows);
        $joint=[];
        if($manager&&$employee===null){
            foreach($contributors as $id=>$actors)if(count($actors)>1)$joint[]=['reference'=>'Lead #'.$id,'label'=>'Distinct activity contributors','value'=>count($actors)];
        }
        $add('Employee','Jointly worked leads',$manager&&$employee===null?count($joint):null,'Distinct authorized leads with structured activity from multiple employees in the period; no inferred revenue split.',$joint);
        if($actor->can('read employee task')&&Schema::hasTable('employee_tasks')){
            $manageTasks=$actor->can('create employee task')||$actor->can('update employee task')||$actor->can('delete employee task')||$actor->hasRole('superadmin');
            $tasks=EmployeeTask::where('project_id',$project)->when(!$manageTasks,fn($q)=>$q->where(fn($x)=>$x->where('assigned_to',$actor->id)->orWhereHas('staffAssignee',fn($y)=>$y->where('user_id',$actor->id))));
            if($employee)$tasks->where(fn($q)=>$q->where('assigned_to',$employee)->orWhereHas('staffAssignee',fn($y)=>$y->where('user_id',$employee)));
            if(!empty($d['business'])||!empty($d['source'])||!empty($d['campaign'])){
                if(!Schema::hasTable('agency_projects')||!Schema::hasColumn('employee_tasks','agency_project_id'))$tasks->whereRaw('1=0');
                else $tasks->whereIn('agency_project_id',DB::table('agency_projects')->where('project_id',$project)->whereIntegerInRaw('lead_id',$ids)->select('id'));
            }
            $completed=(clone $tasks)->where('status','completed')->whereBetween('completed_at',[$start,$end]);
            $add('Operations','Tasks completed',(clone $completed)->count(),'Completed within selected dates; authorized task scope.');
            $add('Operations','Tasks currently overdue',(clone $tasks)->whereNotIn('status',['completed','cancelled'])->whereDate('due_date','<',now()->toDateString())->count(),'Current snapshot; date range does not apply.');
        }
        if(Schema::hasTable('agency_projects')){
            $q=DB::table('agency_projects')->where('project_id',$project)->whereIntegerInRaw('lead_id',$ids);
            $add('Operations','Active delivery projects',(clone $q)->where('status','<>','completed')->count(),'Current authorized delivery snapshot.');
            $add('Operations','Overdue delivery projects',(clone $q)->where('status','<>','completed')->whereDate('due_date','<',now()->toDateString())->count(),'Current authorized delivery snapshot.');
        }
        if(Schema::hasTable('crm_tickets')){
            $q=app(Tickets::class)->scope($actor,$project)->whereIntegerInRaw('lead_id',$ids);
            if($employee)$q->where('assigned_to',$employee);
            $add('Support','Tickets created',(clone $q)->whereBetween('created_at',[$start,$end])->count(),'Created within range; authorized ticket scope.');
            $add('Support','Currently open tickets',(clone $q)->whereIn('status',['open','in_progress','reopened'])->count(),'Current snapshot.');
            $add('Support','Currently overdue tickets',(clone $q)->whereIn('status',['open','in_progress','reopened'])->whereDate('due_date','<',now()->toDateString())->count(),'Current snapshot.');
        }
        if(RecurringBilling::allowed($actor,$project)&&$actor->can('finance sv view')){
            $billing=app(RecurringBilling::class)->listing($actor,$project);
            $refs=[];$mrr='0.00';$revenue='0.00';$received='0.00';$invoiceRows=[];$review=0;
            foreach($billing['schedules'] as $v){if(!isset($leads[(int)$v['lead_id']]))continue;$refs[$v['reference']]=true;if($v['status']==='active'&&$v['start_date']<=now()->toDateString())$mrr=bcadd($mrr,bcdiv($v['fee'],(string)RecurringBilling::FREQUENCIES[$v['frequency']],4),4);}
            foreach($billing['history'] as $v){
                if(!isset($refs[$v['schedule_ref']])||$v['due_date']<$from||$v['due_date']>$to)continue;
                if($v['state']!=='posted'||in_array($v['payment_status'],['review_required','not_posted'],true)){++$review;continue;}
                $revenue=bcadd($revenue,$v['fee'],2);$received=bcadd($received,$v['paid'],2);
                $invoiceRows[]=['reference'=>$v['invoice_reference'],'label'=>$v['payment_status'],'value'=>$v['fee']];
            }
            $add('Finance','Contracted MRR',bcadd($mrr,'0',2),'Current active schedule fees normalized by interval; not posted revenue.');
            $add('Finance','Verified recurring invoice count',count($invoiceRows),'Posted recurring invoices with reconciled evidence, due date in range.',$invoiceRows);
            $add('Finance','Verified recurring billed revenue',$revenue,'Sum of verified service invoice fees, due date in range; not whole-company revenue.');
            $add('Finance','Receipts against selected invoices',$received,'Lifetime verified receipts against invoices due in range, not cash flow for range.');
            $add('Finance','Billing records requiring review',$review,'Unposted or unverified invoices excluded from verified totals.');
        }
        if($actor->can('read accounting')&&app(Campaigns::class)->manage($actor,$project)&&$actor->hasRole('superadmin')){
            foreach(app(Campaigns::class)->data($actor,$project)['campaigns'] as $c){
                if(!empty($d['campaign'])&&$c['code']!==$d['campaign'])continue;
                if(!isset($c['spend'],$c['start_date'],$c['end_date'])||$c['start_date']!==$from||$c['end_date']!==$to||$employee||!empty($d['business'])||!empty($d['source']))continue;
                $total=count(array_filter($cohort,fn($l)=>$l->crm_campaign===$c['code']));
                $add('Marketing','CPL — '.$c['name'],$total?bcdiv($c['spend'],(string)$total,2):null,'Manually recorded full campaign spend / active creation cohort for matching campaign dates; excludes inactive leads.');
            }
            $add('Marketing','CPA',null,'Unavailable without verified paid-acquisition attribution; Closed Won alone is not acquisition evidence.');
            $add('Marketing','ROAS',null,'Unavailable without verified ad-attributed revenue and spend.');
        }
        if(RecoveryReadModel::permitted($actor)&&Schema::hasTable('bookings')&&Schema::hasTable('booking_details')){
            $recovery=app(RecoveryReadModel::class);$totals=$recovery->totals([]);$actual='0.00';$receiptRows=[];$seen=[];$receiptReview=0;$agingRows=[];
            foreach($recovery->query($project)->whereIntegerInRaw('customer_id',$ids)->lazyById(100) as $b){
                $booking=$recovery->booking($b);$part=$recovery->totals([$booking]);
                foreach($booking['aging']??[] as $bucket=>$amount)if(bccomp($amount,'0',2)>0)$agingRows[$bucket][]=['reference'=>$booking['reference'],'label'=>'Current overdue bucket '.$bucket,'value'=>$amount];
                $confirmation=$booking['confirmations']??[];
                if(!str_starts_with($confirmation['state']??'','Verified receipts')){++$receiptReview;}
                else foreach($confirmation['rows'] as $receipt){
                    $date=substr($receipt['date'],0,10);
                    if($date<$from||$date>$to||isset($seen[$receipt['id']]))continue;
                    $seen[$receipt['id']]=true;$actual=bcadd($actual,$receipt['amount'],2);
                    $receiptRows[]=['reference'=>$receipt['reference'],'label'=>$date,'value'=>$receipt['amount']];
                }
                foreach(['overdue','due_today','upcoming','credit'] as $k)$totals[$k]=bcadd($totals[$k],$part[$k],2);
                foreach($part['aging'] as $k=>$amount)$totals['aging'][$k]=bcadd($totals['aging'][$k],$amount,2);
                $totals['review']+=$part['review'];
            }
            foreach($totals['aging'] as $k=>$amount)$add('Recovery','Overdue '.$k.' days',$amount,'Current verified booking recovery projection.',$agingRows[$k]??[]);
            $add('Recovery','Bookings requiring review',$totals['review'],'Excluded from verified aging.');
            $promised='0.00';$count=0;$promiseRows=[];
            foreach(PendingUpdate::where('table_name',Commitments::TYPE)->where('new_values->project_id',$project)->whereIntegerInRaw('record_id',$ids)->lazyById(200) as $r){
                $v=$r->new_values;$due=(int)($v['due_at']??0);if($due<$start->timestamp||$due>$end->timestamp||($v['state']??null)==='cancelled')continue;
                $promised=bcadd($promised,$v['amount'],2);++$count;$promiseRows[]=['reference'=>'Lead #'.$r->record_id,'label'=>date('Y-m-d',$due),'value'=>$v['amount']];
            }
            $add('Recovery','Promised amount',$promised,'Noncancelled commitments due in range; not payment evidence.',$promiseRows);
            $add('Recovery','Commitments due',$count,'Noncancelled promises due in range.',$promiseRows);
            $add('Recovery','Actual verified booking receipts',$receiptReview?null:$actual,'Receipts dated in the same selected period and authorized customer scope; not individual promise settlement. Unavailable if receipt evidence requires review.',$receiptRows);
            $add('Recovery','Period receipts versus promises %',!$receiptReview&&bccomp($promised,'0',2)>0?bcdiv(bcmul($actual,'100',4),$promised,2):null,'Period-level comparison only: verified booking receipts / noncancelled promises due. No inferred individual allocation.',$receiptRows);
            $add('Recovery','Receipt evidence requiring review',$receiptReview,'Bookings with incomplete receipt reconciliation.');
            $add('Recovery','Actual against individual promises',null,'Unavailable: existing commitment records have no explicit verified receipt allocation.');
        }
        return ['rows'=>$rows,'details'=>$details,'from'=>$from,'to'=>$to];
    }
}
