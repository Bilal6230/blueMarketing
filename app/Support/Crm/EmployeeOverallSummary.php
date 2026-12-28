<?php

namespace App\Support\Crm;

use App\Models\{Booking, EmployeeProfile, EmployeeTask, User, Work};
use App\Services\Tasks\EmployeeTaskReport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB, Schema};

/** Join independently authorized task, CRM and active-sale evidence; never infer a sales employee. */
final class EmployeeOverallSummary
{
    public function data(User $actor,int $project,array $input,CarbonImmutable $start,CarbonImmutable $end,bool $canTarget,bool $bookingAllowed): array
    {
        $taskAllowed=$actor->can('read employee task') && TaskTeamAccess::projectAllowed($actor,$project)
            && Schema::hasTable('employee_profiles') && Schema::hasTable('employee_tasks');
        $admin=TaskTeamAccess::isAdmin($actor);
        $teams=$taskAllowed?app(EmployeeTaskReport::class)->teams($actor,$project):collect();
        $monitorOptions=$teams->map(fn($team)=>$team['name'])->all();
        $monitor=(int)($input['monitor']??0);
        abort_if($monitor&&!$teams->has($monitor),403,'Team is outside the authorized report scope.');
        $team=$monitor?$teams->get($monitor):null;
        $users=User::where('project_id',$project)->where('status_id',1)->orderBy('name')->get(['id','name'])->keyBy('id');
        $profiles=$taskAllowed?TaskTeamAccess::staff($actor,$project)->orderBy('name')->get(['id','user_id','name','employee_code']):collect();
        $linked=$profiles->filter(fn($p)=>$p->user_id && $users->has((int)$p->user_id))->groupBy('user_id');
        $allowedUsers=$admin ? $users->keys()->map(fn($id)=>(int)$id)->all() : array_values(array_unique(array_merge(
            [(int)$actor->id],$taskAllowed?TaskTeamAccess::teamUsers($actor,$project):[])));
        if($team)$allowedUsers=array_values(array_intersect($allowedUsers,$team['users']));
        $employeeOptions=[];$profileKeys=[];
        foreach($profiles as $p){
            if($team&&!in_array((int)$p->id,$team['profiles'],true))continue;
            if($p->user_id && $users->has((int)$p->user_id) && $linked->get($p->user_id,collect())->count()===1){
                $uid=(int)$p->user_id;
                if(!in_array($uid,$allowedUsers,true))continue;
                $key=$uid;
            }else{$key='profile-'.$p->id;}
            $employeeOptions[$key]=$p->name.' ('.$p->employee_code.')';$profileKeys[(int)$p->id]=$key;
        }
        foreach($allowedUsers as $uid)if($users->has($uid)&&!isset($employeeOptions[$uid]))$employeeOptions[$uid]=$users->get($uid)->name;
        asort($employeeOptions);
        $employee=$input['employee']??null;
        if($employee!==null&&$employee!=='')abort_unless(array_key_exists($employee,$employeeOptions),403,'Employee is outside the authorized report scope.');
        $from=$start->toDateString();$to=$end->toDateString();$days=(int)$start->startOfDay()->diffInDays($end->startOfDay())+1;
        $cutoff=CarbonImmutable::now('Asia/Karachi')->min($end);
        $leadIds=[];
        foreach(app(CustomerProfile::class)->scope($actor,$project)->lazyById(300) as $lead){
            if($actor->hasRole('superadmin')||LeadRecordAccess::allows($actor,$lead,'view'))$leadIds[]=(int)$lead->id;
        }
        $calls=[];$visits=[];
        foreach(Work::whereIntegerInRaw('lead_id',$leadIds)->actualActivity()
            ->where(fn($q)=>$q->whereBetween('activity_at',[$start,$cutoff])->orWhere(fn($legacy)=>$legacy->whereNull('activity_at')->whereBetween('created_at',[$start,$cutoff])))
            ->cursor() as $work){
            $uid=(int)$work->user_id;if(!isset($employeeOptions[$uid]))continue;
            if($work->activity_type==='call'||(!$work->activity_type&&(int)$work->type===1))$calls[$uid]=($calls[$uid]??0)+1;
            if((int)$work->call_status===7)$visits[$uid]=($visits[$uid]??0)+1;
        }
        $tasks=[];$completed=[];$late=[];$unknownTiming=[];
        if($taskAllowed){
            $query=EmployeeTask::where('project_id',$project)->visibleTo($actor)
                ->where(fn($q)=>$q->whereNull('employee_profile_id')->orWhereHas('staffAssignee',fn($p)=>$p->where('project_id',$project)))
                ->where(fn($q)=>$q->whereBetween('start_date',[$from,$to])->orWhere(fn($legacy)=>$legacy->whereNull('start_date')->whereBetween('created_at',[$start,$end])));
            foreach($query->lazyById(300) as $task){
                $key=$task->employee_profile_id ? ($profileKeys[(int)$task->employee_profile_id]??null) : (int)$task->assigned_to;
                if($key===null||!isset($employeeOptions[$key]))continue;
                $tasks[$key]=($tasks[$key]??0)+1;
                if($task->status!=='completed')continue;
                $completed[$key]=($completed[$key]??0)+1;
                if(!$task->due_date||!$task->completed_at)$unknownTiming[$key]=($unknownTiming[$key]??0)+1;
                elseif(TaskClock::snapshot($task,TaskClock::now())['late_completed'])$late[$key]=($late[$key]??0)+1;
            }
        }
        $sales=[];$counts=[];$unattributedCount=0;$unattributedValue='0.00';
        if($bookingAllowed){
            foreach(Booking::query()->where('project_id',$project)->whereIntegerInRaw('customer_id',$leadIds)
                ->where('status','active')->where('cancel_status','0')->whereNull('cancel_posted_at')->whereBetween('booking_date',[$start,$cutoff])
                ->lazyById(300) as $booking){
                $uid=(int)($booking->agreement_details['sales_employee']['user_id']??0);
                if(!$uid||!$users->has($uid)){
                    $unattributedCount++;$unattributedValue=bcadd($unattributedValue,(string)$booking->total_price,2);continue;
                }
                if(!isset($employeeOptions[$uid]))continue;
                $sales[$uid]=bcadd($sales[$uid]??'0.00',(string)$booking->total_price,2);$counts[$uid]=($counts[$uid]??0)+1;
            }
        }
        $targets=[];
        if($bookingAllowed){
            foreach(DB::table('settings')->where('type','crm_operational_target')->whereNull('deleted_at')
                ->where('key','like',"crm.operational.target.$project.%.sale_value.$from.$to")->get(['key','value']) as $r){
                if(preg_match('/^crm\.operational\.target\.\d+\.(\d+)\.sale_value\./D',$r->key,$m)
                    && preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D',(string)$r->value)
                    && ($canTarget||(int)$m[1]===(int)$actor->id))$targets[(int)$m[1]]=(string)$r->value;
            }
        }
        $columns=['Employee','Tasks assigned','Tasks completed','Tasks completed late','Completion %','Total calls','Daily average calls','Site visits','Bookings','Sale value (PKR)','Sale target (PKR)','Achievement %'];
        $rows=[];
        foreach($employeeOptions as $key=>$name){
            if($employee!==null&&$employee!==''&&(string)$key!==(string)$employee)continue;
            $a=$tasks[$key]??0;$c=$completed[$key]??0;$l=$late[$key]??0;
            $crm=is_int($key);$callsTotal=$crm?($calls[$key]??0):null;
            $value=$crm&&$bookingAllowed?($sales[$key]??'0.00'):null;$target=$targets[$key]??null;
            $rows[]=[$name,$taskAllowed?$a:null,$taskAllowed?$c:null,$taskAllowed?$l:null,
                $taskAllowed&&$a?bcdiv(bcmul((string)$c,'100',4),(string)$a,2):null,
                $callsTotal,$crm?number_format($callsTotal/$days,2,'.',''):null,$crm?($visits[$key]??0):null,
                $crm&&$bookingAllowed?($counts[$key]??0):null,$value,$target,
                $value!==null&&$target!==null&&bccomp($target,'0',2)>0?bcdiv(bcmul($value,'100',4),$target,2):null];
        }
        $notes=['Task assignment cohort uses start date, legacy creation date otherwise; completion reflects current status and missing timing evidence is not counted late.',
            'CRM activities use authorized actual recording actor. Daily average uses inclusive calendar days. Site visits use recorded Town Visit outcomes.',
            'Sales count only approved active non-cancelled bookings with explicit Sales Employee. Targets are exact date-range sale-value targets; no target means unavailable. All values reflect authorized visible records, not necessarily full team totals.'];
        if($taskAllowed&&array_sum($unknownTiming))$notes[]='Completed tasks with missing timing evidence: '.array_sum($unknownTiming).'.';
        if($bookingAllowed&&!$monitor&&($employee===null||$employee===''))$notes[]="Visible unattributed / unavailable sales: $unattributedCount booking(s), PKR $unattributedValue; creator is not assumed to be the sales employee.";
        return compact('columns','rows','notes','employeeOptions','monitorOptions','employee','monitor','from','to');
    }
}
