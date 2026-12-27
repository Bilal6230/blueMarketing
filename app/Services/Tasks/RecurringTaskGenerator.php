<?php

namespace App\Services\Tasks;

use App\Models\EmployeeTask;
use App\Models\EmployeeTaskRecurrence;
use App\Models\EmployeeProfile;
use App\Models\User;
use App\Notifications\EmployeeTaskNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class RecurringTaskGenerator
{
    public function generateDue(int $limit = 100): array
    {
        if (!Schema::hasTable('employee_task_recurrences')) {
            throw new \RuntimeException('Run the recurring employee tasks migration first.');
        }
        $stats=['generated'=>0,'skipped'=>0,'processed'=>0];
        $ids=EmployeeTaskRecurrence::query()->where('is_active',true)
            ->where('next_run_at','<=',now())
            ->orderBy('next_run_at')->limit(max(1,min(500,$limit)))->pluck('id');

        foreach ($ids as $id) {
            $notification=null;
            $creatorId=EmployeeTaskRecurrence::whereKey($id)->value('created_by');
            DB::transaction(function () use ($id,$creatorId,&$stats,&$notification) {
                // Grant changes and task mutations use the creator/actor row first.
                $creator=User::whereKey($creatorId)->where('status_id',1)->lockForUpdate()->first();
                $rule=EmployeeTaskRecurrence::query()->whereKey($id)->lockForUpdate()->first();
                if (!$rule || !$rule->is_active || $rule->next_run_at->isFuture()) return;
                $time=CarbonImmutable::instance($rule->next_run_at);
                $firstDue=$time;
                $skippedIntervals=0;
                if ($rule->ends_at && $time->greaterThan($rule->ends_at)) {
                    $rule->update(['is_active'=>false]);
                    return;
                }
                $staff=$rule->employee_profile_id
                    ? EmployeeProfile::query()->whereKey($rule->employee_profile_id)
                        ->where('project_id',$rule->project_id)->where('is_active',true)->first()
                    : null;
                if ($rule->employee_profile_id && !$staff) {
                    $rule->update(['is_active'=>false]);
                    $stats['skipped']++;
                    return;
                }
                // Legacy schedules continue to support assigned_to. Standalone
                // staff don't need an ERP user account to receive a task.
                $assignee=$staff?->user_id
                    ? User::query()->whereKey($staff->user_id)
                        ->where('project_id',$rule->project_id)->where('status_id',1)->first()
                    : ($rule->employee_profile_id ? null : User::query()
                        ->whereKey($rule->assigned_to)->where('project_id',$rule->project_id)
                        ->where('status_id',1)->first());
                if (!$staff && !$assignee) {
                    $rule->update(['is_active'=>false]);
                    $stats['skipped']++;
                    return;
                }
                // An existing schedule may only continue creating future work while
                // its creator still has assignment rights for the selected staff.
                if (!$creator || (int)$creatorId!==(int)$rule->created_by || (!$creator->hasAnyRole(['superadmin','super-admin']) && (int)$creator->project_id!==(int)$rule->project_id)
                    || !$creator->can('create employee task')
                    || !(\App\Support\Crm\TaskTeamAccess::mayManage($creator,$rule)
                        || (int)$assignee?->id===(int)$creator->id)) {
                    $rule->update(['is_active'=>false]);
                    $stats['skipped']++;
                    return;
                }
                // Use only the most recent due occurrence after downtime.
                // Missed intervals are not emitted as a flood of old tasks.
                $now=CarbonImmutable::now();
                $next=$this->nextOccurrence($time,(int)$rule->repeat_every,$rule->repeat_unit);
                $steps=0;
                while ($next->lessThanOrEqualTo($now) && (!$rule->ends_at || $next->lessThanOrEqualTo($rule->ends_at)) && ++$steps < 10000) {
                    $time=$next;
                    $skippedIntervals++;
                    $next=$this->nextOccurrence($time,(int)$rule->repeat_every,$rule->repeat_unit);
                }
                if ($next->lessThanOrEqualTo($now) && (!$rule->ends_at || $next->lessThanOrEqualTo($rule->ends_at))) {
                    $rule->update(['is_active'=>false]);
                    $stats['skipped']++;
                    return;
                }
                $newId=EmployeeTask::withTrashed()->where('recurrence_id',$rule->id)->where('scheduled_for',$time->format('Y-m-d H:i:s'))->exists()?0:DB::table('employee_tasks')->insertOrIgnore([
                    'project_id'=>$rule->project_id,
                    'assigned_to'=>$assignee?->id,
                    'employee_profile_id'=>$staff?->id,
                    'created_by'=>$rule->created_by,
                    'title'=>$rule->title,
                    'description'=>$rule->description,
                    'priority'=>$rule->priority,
                    'status'=>'new',
                    'start_date'=>$time->toDateString(),
                    'due_date'=>$time->addDays($rule->due_after_days)->toDateString(),
                    'recurrence_id'=>$rule->id,
                    'scheduled_for'=>$time->format('Y-m-d H:i:s'),
                    // Retain factual missed intervals in the generated task's
                    // existing history. Future schedule edits cannot erase it.
                    'execution_history'=>$skippedIntervals ? json_encode([[
                        'event'=>'recurrence_skipped','actor_id'=>$creatorId,
                        'at'=>now()->utc()->toIso8601String(),
                        'details'=>['first'=>$firstDue->format('Y-m-d H:i:s'),'count'=>$skippedIntervals,
                            'repeat_every'=>(int)$rule->repeat_every,'repeat_unit'=>$rule->repeat_unit],
                    ]], JSON_THROW_ON_ERROR) : null,
                    'created_at'=>now(),'updated_at'=>now(),
                ]);

                $rule->last_run_at=$time;
                $rule->next_run_at=$next;
                if ($rule->ends_at && $next->greaterThan($rule->ends_at)) $rule->is_active=false;
                $rule->save();
                $stats['processed']++;
                if ($newId) {
                    $stats['generated']++;
                    $task=EmployeeTask::query()->where('recurrence_id',$rule->id)
                        ->where('scheduled_for',$time->format('Y-m-d H:i:s'))->first();
                    if ($task) $notification=[$assignee,$task];
                }
            },3);
            if($notification) {
                try {
                    [$recipient,$task]=$notification;
                    app(\App\Services\Communication\NotificationRealtime::class)->taskChanged((int)$task->project_id,
                        $recipient ? [(int)$recipient->id] : [],$task->employee_profile_id?[(int)$task->employee_profile_id]:[]);
                    if ($recipient && $recipient->deleted_at===null && $recipient->can('read employee task')) {
                        $recipient->notify(new EmployeeTaskNotification($task,'A new task was assigned to you.','task.assigned'));
                    }
                } catch (\Throwable) {
                    \Illuminate\Support\Facades\Log::warning('Recurring task notification unavailable.');
                }
            }
        }
        return $stats;
    }

    public function nextOccurrence(CarbonImmutable $from,int $every,string $unit): CarbonImmutable
    {
        if($every<1||$every>365)throw new \InvalidArgumentException('Invalid repeat interval.');
        return match($unit) {
            'days'=>$from->addDays($every),
            'weeks'=>$from->addWeeks($every),
            'months'=>$from->addMonthsNoOverflow($every),
            default=>throw new \InvalidArgumentException('Invalid repeat unit.'),
        };
    }
}
