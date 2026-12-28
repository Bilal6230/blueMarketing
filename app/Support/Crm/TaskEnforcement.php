<?php
namespace App\Support\Crm;

use App\Models\EmployeeTask;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

final class TaskEnforcement
{
    public static function finalized(EmployeeTask $task): bool
    {
        return in_array($task->status,['completed','cancelled'],true);
    }

    public static function append(EmployeeTask $task,int $actor,string $event,array $details=[],?CarbonImmutable $at=null): void
    {
        $history=$task->execution_history??[];
        if(count($history)>=2000)throw ValidationException::withMessages(['status'=>'Task history capacity reached. Contact an administrator.']);
        $history[]=['event'=>$event,'actor_id'=>$actor,'at'=>($at??TaskClock::now())->utc()->toIso8601String(),'details'=>$details];
        $task->execution_history=$history;
    }

    public static function status(EmployeeTask $task,int $actor,bool $manager,array $data): bool
    {
        $next=$data['status'];$previous=$task->status;
        if($next===$previous)return false;
        if($next==='rework' && (!$manager || $previous!=='completed'))
            throw ValidationException::withMessages(['status'=>'Only a manager may request rework on a completed task.']);
        if(!$manager && !in_array($next,['pending','in_progress','completed'],true))
            throw ValidationException::withMessages(['status'=>'This task status requires manager permission.']);
        if(self::finalized($task) && !($previous==='completed'&&$next==='rework'&&$manager))
            throw ValidationException::withMessages(['status'=>'Finalized tasks require manager rework.']);
        if($task->timer_started_at!==null)
            throw ValidationException::withMessages(['status'=>'Stop or pause the running timer first.']);
        if(in_array($next,['completed','rework'],true)&&trim((string)($data['completion_note']??''))==='')
            throw ValidationException::withMessages(['completion_note'=>'Enter a completion or rework note.']);
        $transitionAt=TaskClock::now();
        if($next==='completed'){
            if(trim((string)($data['proof']??''))===''&&empty($data['evidence_file']))
                throw ValidationException::withMessages(['proof'=>'Enter a work evidence reference or attach a photo/PDF.']);
            if(($deadline=TaskClock::deadline($task)) && $transitionAt->timestamp>=$deadline->timestamp&&trim((string)($data['delay_reason']??''))==='')
                throw ValidationException::withMessages(['delay_reason'=>'Explain the delay.']);
        }
        \App\Services\Attendance\TaskFineEvidence::capture($task,$actor);
        self::append($task,$actor,'status',['from'=>$previous,'to'=>$next,'note'=>$data['completion_note']??null,'proof'=>$next==='completed'?($data['proof']??null):null,'delay_reason'=>$next==='completed'?($data['delay_reason']??null):null,'evidence_file'=>$next==='completed'?($data['evidence_file']??null):null],$transitionAt);
        $task->status=$next;$task->completion_note=$data['completion_note']??null;
        $task->completed_at=$next==='completed'?$transitionAt:null;
        $task->save();
        return true;
    }

    public static function timer(EmployeeTask $task,int $actor,array $data): bool
    {
        if(self::finalized($task))throw ValidationException::withMessages(['action'=>'Finalized task cannot be timed.']);
        foreach($task->execution_history??[] as $entry){
            if(($entry['details']['request_key']??null)===$data['request_key']){
                abort_unless((int)$entry['actor_id']===$actor&&($entry['details']['input']??null)===$data,409,'Timer request changed.');
                return false;
            }
        }
        $action=$data['action'];$seconds=0;
        if($action==='start'){
            if($task->timer_started_at)throw ValidationException::withMessages(['action'=>'Timer already running.']);
            if(EmployeeTask::where('timer_actor_id',$actor)->whereNotNull('timer_started_at')->where('id','!=',$task->id)->exists())throw ValidationException::withMessages(['action'=>'Pause or stop your other running task timer first.']);
            $task->status='in_progress';
            $task->timer_started_at=now();$task->timer_actor_id=$actor;
        }elseif(in_array($action,['pause','stop'],true)){
            if(!$task->timer_started_at||(int)$task->timer_actor_id!==$actor)
                throw ValidationException::withMessages(['action'=>'No running timer owned by you.']);
            $seconds=now()->timestamp-$task->timer_started_at->timestamp;
            if($seconds<0)throw ValidationException::withMessages(['action'=>'Invalid timer interval.']);
            $task->timer_started_at=null;$task->timer_actor_id=null;
        }else{
            if($task->timer_started_at)throw ValidationException::withMessages(['action'=>'Stop the running timer before adding manual time.']);
            $seconds=(int)$data['minutes']*60;
        }
        $task->tracked_seconds=(int)$task->tracked_seconds+$seconds;
        self::append($task,$actor,'timer_'.$action,['seconds'=>$seconds,'request_key'=>$data['request_key'],'input'=>$data]);
        $task->save();
        return true;
    }
}
