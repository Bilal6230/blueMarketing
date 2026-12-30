<?php

namespace App\Support\Crm;

use App\Models\EmployeeTask;
use App\Models\PendingUpdate;
use App\Models\User;
use App\Notifications\TaskDeadlineNotification;
use App\Support\Mobile\EmployeeScope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Ramsey\Uuid\Uuid;

/** Idempotent minute scheduler. Deadline is the existing inclusive due-date clock. */
final class TaskDeadlineReminders
{
    public function scan(): int
    {
        if(!Schema::hasTable('notifications')||!Schema::hasColumns('employee_tasks',['execution_history','due_date']))return 0;
        $now=TaskClock::now();$sent=0;$batch=new ReminderDeliveryBatch();
        // Date-only deadline boundaries: 24h at midnight on the due date,
        // 60m at 23:00 on the due date, overdue at the following midnight.
        $today=$now->startOfDay();
        $freshDates=[];
        if ($now->timestamp-$today->timestamp <= ReminderDeliveryBatch::FRESH_SECONDS) {
            $freshDates=[$today->toDateString(),$today->subDay()->toDateString()];
        }
        $hourBoundary=$today->addHours(23);
        if ($now->gte($hourBoundary) && $now->timestamp-$hourBoundary->timestamp <= ReminderDeliveryBatch::FRESH_SECONDS) {
            $freshDates[]=$today->toDateString();
        }
        $base=EmployeeTask::query()->whereNotIn('status',['completed','cancelled'])->whereNotNull('due_date')
            ->whereDate('due_date','<=',$today->toDateString());
        $process=function($candidate)use($now,$batch):int {
            return DB::transaction(function()use($candidate,$now,$batch){
                $task=EmployeeTask::query()->with('staffAssignee')->lockForUpdate()->find($candidate->id);
                if(!$task||TaskEnforcement::finalized($task)||!$task->due_date)return 0;
                $deadline=CarbonImmutable::parse(TaskClock::snapshot($task,$now)['deadline_at']);
                $remaining=$deadline->timestamp-$now->timestamp;
                $options=TaskCollaboration::reminders($task);
                if($remaining>0 && !$options)return 0;
                $matching=array_values(array_filter($options,fn($n)=>$remaining<=($n*60)));
                if($remaining>0 && !$matching)return 0;
                // If cron missed an earlier reminder, send only the most urgent
                // current stage. Never send a stale day reminder after the hour reminder.
                $stage=$remaining<=0?'overdue':(string)min($matching);
                $project=(int)$task->project_id;
                $ids=[(int)$task->assigned_to,(int)$task->staffAssignee?->user_id,(int)$task->created_by];
                // Include authorized project admins even where a manager
                // created the task; project and per-record access are rechecked.
                if(Schema::hasTable('roles')&&Schema::hasTable('model_has_roles')){
                    $ids=array_merge($ids,User::where('status_id',1)->whereHas('roles',fn($q)=>$q->whereIn('name',['superadmin','super-admin','admin']))
                        ->where(fn($q)=>$q->where('project_id',$project)->orWhereHas('roles',fn($r)=>$r->whereIn('name',['superadmin','super-admin'])))->pluck('id')->all());
                }
                if(Schema::hasTable('pending_updates')){
                    foreach(PendingUpdate::where('table_name',TaskTeamAccess::TYPE)->where('record_id',$project)->where('status','approved')->get() as $grant){
                        $ids[]=(int)($grant->new_values['manager_id']??0);
                    }
                }
                $count=0;
                $recipientIds=array_values(array_unique(array_filter($ids)));
                $notificationIds=[];
                foreach($recipientIds as $recipientId) {
                    $notificationIds[(int)$recipientId]=(string)Uuid::uuid5(Uuid::NAMESPACE_URL,"erp-task-deadline:{$project}:{$task->id}:{$deadline->timestamp}:{$stage}:{$recipientId}");
                }
                $existing=DB::table('notifications')->whereIn('id',array_values($notificationIds))->pluck('id')->all();
                $pending=array_keys(array_diff($notificationIds,$existing));
                foreach(User::whereIn('id',$pending)->get() as $recipient){
                    $manager=EmployeeTask::canManageRecord($recipient,$task);
                    if(!TaskCollaboration::canRead($recipient,$task))continue;
                    if(!$manager&&!EmployeeScope::ownsTask($recipient,$task))continue;
                    $event=$stage==='overdue'?'task.overdue':'task.reminder';
                    $message=match($stage){
                        'overdue'=>'The task deadline has passed.',
                        '60'=>'Task deadline is within one hour.',
                        default=>'Task deadline is within one day.',
                    };
                    $id=$notificationIds[$recipient->id];
                    $fresh=ReminderDeliveryBatch::fresh(TaskDeadlineNotification::class,['deadline_at'=>$deadline->toIso8601String(),'stage'=>$stage],$now);
                    $inserted=DB::table('notifications')->insertOrIgnore([
                        'id'=>$id,'type'=>TaskDeadlineNotification::class,'notifiable_type'=>$recipient->getMorphClass(),'notifiable_id'=>$recipient->id,
                        'data'=>json_encode(['project_id'=>$project,'task_id'=>(int)$task->id,'title'=>$task->title,
                            'message'=>$message,'type'=>$event,'channel'=>'tasks','priority'=>$stage==='overdue'?'high':$task->priority,
                            'deadline_at'=>$deadline->toIso8601String(),'stage'=>$stage,'silent_backfill'=>!$fresh,'revision'=>$id],JSON_THROW_ON_ERROR),
                        'created_at'=>now(),'updated_at'=>now(),
                    ]);
                    if($inserted){$count++;$batch->record($recipient,$fresh);}
                }
                return $count;
            },3);
        };
        $window=new ReminderScanWindow();
        try {
            if ($freshDates) {
                $sent += $window->run((clone $base)->whereIn('due_date',$freshDates),'task-fresh',ReminderScanWindow::FRESH_LIMIT,$process);
            }
            $sent += $window->run((clone $base)->whereNotIn('due_date',$freshDates),'task-history',ReminderScanWindow::HISTORY_LIMIT,$process);
        } finally {
            $batch->flush();
        }
        return $sent;
    }
}
