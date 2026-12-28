<?php
namespace App\Services\Attendance;
use App\Models\EmployeeProfile;
use App\Models\EmployeeTask;
use App\Support\Crm\TaskClock;
use App\Support\Crm\TaskEnforcement;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

/** One missed-deadline candidate per task; never a daily fine or automatic deduction posting. */
final class TaskFineEvidence
{
    public const EVENT='payroll_deadline_missed';

    private static function prior(EmployeeTask $task):?array
    {
        foreach($task->execution_history??[] as $event)if(($event['event']??null)===self::EVENT)return $event['details']??null;
        return null;
    }
    private static function onTimeCompletion(EmployeeTask $task,CarbonImmutable $deadline):bool
    {
        // A successfully completed task that is later reopened is not an
        // originally missed deadline. Native task history provides the timestamp.
        if($task->status==='completed'&&$task->completed_at&&$task->completed_at->timestamp<$deadline->timestamp)return true;
        foreach($task->execution_history??[]as $event){
            if(($event['event']??null)==='status'&&($event['details']['to']??null)==='completed'&&!empty($event['at'])
                &&CarbonImmutable::parse($event['at'])->timestamp<$deadline->timestamp)return true;
        }
        return false;
    }
    private static function candidate(EmployeeTask $task,Collection $policies,CarbonImmutable $now):?array
    {
        if($prior=self::prior($task))return $prior;
        $deadline=TaskClock::deadline($task);
        if(!$deadline||$deadline->timestamp>$now->timestamp||$task->status==='cancelled'||self::onTimeCompletion($task,$deadline))return null;
        $date=$task->due_date->toDateString();
        $policy=ProjectPayrollPolicy::effective($policies,$date);
        if(($policy['task']['method']??null)!=='fixed')return null;
        $profile=$task->employee_profile_id
            ? EmployeeProfile::where('project_id',$task->project_id)->whereKey($task->employee_profile_id)->first()
            : null;
        // Do not guess historic employee/payroll attribution from an unlinked login.
        return ['task_id'=>(int)$task->id,'project_id'=>(int)$task->project_id,'profile_id'=>$profile?(int)$profile->id:null,
            'due_date'=>$date,'policy_id'=>$policy['id']];
    }

    /** Before a mutable task's assignee/deadline/status can change, record the
     * earlier missed deadline in its existing append-only execution history. */
    public static function capture(EmployeeTask $task,int $actor):void
    {
        if(!$task->due_date||self::prior($task)||!Schema::hasTable('settings')||!Schema::hasColumn('employee_tasks','execution_history'))return;
        $deadline=TaskClock::deadline($task);$now=TaskClock::now();
        if(!$deadline||$deadline->timestamp>$now->timestamp)return;
        $p=ProjectPayrollPolicy::versions((int)$task->project_id);
        if($evidence=self::candidate($task,$p,$now))TaskEnforcement::append($task,$actor,self::EVENT,$evidence,$now);
    }

    public static function month(int $project,CarbonImmutable $start,CarbonImmutable $end,Collection $policies):Collection
    {
        if($policies->isEmpty()||!Schema::hasTable('employee_tasks')||!Schema::hasColumn('employee_tasks','execution_history'))return collect();
        $tasks=EmployeeTask::withTrashed()->where('project_id',$project)->where(fn($q)=>$q
            ->whereBetween('due_date',[$start->toDateString(),$end->toDateString()])
            ->orWhere('execution_history','like','%'.self::EVENT.'%'))->orderBy('id')->when(DB::transactionLevel()>0,fn($q)=>$q->lockForUpdate())->get();
        $now=TaskClock::now();$byPolicy=$policies->keyBy('id');
        return $tasks->map(function($task)use($project,$start,$end,$policies,$now,$byPolicy){
            // Archived/cancelled rows are chargeable only if a missed deadline
            // was preserved before that transition; otherwise no guessed fine.
            if($task->trashed()&&!self::prior($task))return null;
            $e=self::candidate($task,$policies,$now);
            if(!$e||($e['project_id']??null)!==$project||($e['task_id']??null)!==(int)$task->id
                ||($e['due_date']??'')<$start->toDateString()||($e['due_date']??'')>$end->toDateString())return null;
            $policy=$byPolicy->get($e['policy_id']??null);
            if(!$policy||($policy['task']['method']??null)!=='fixed')throw new \DomainException('Task fine evidence references an unavailable policy.');
            return $e+['amount_cents'=>PayrollSheet::cents($policy['task']['amount'])];
        })->filter()->values();
    }
}
