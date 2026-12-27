<?php

namespace App\Services\Tasks;

use App\Models\EmployeeTask;
use App\Models\EmployeeTaskRecurrence;
use App\Models\EmployeeProfile;
use App\Models\PendingUpdate;
use App\Models\User;
use App\Support\Crm\TaskClock;
use App\Support\Crm\TaskTeamAccess;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

final class EmployeeTaskReport
{
    public const TITLES = [
        'performance' => 'Employee Task Performance',
        'overdue' => 'Overdue / Late Tasks',
        'timesheet' => 'Time Tracking (Timesheet)',
        'daily' => 'Daily Work Report',
        'rework' => 'Rework Report',
        'recurring' => 'Recurring Task Compliance',
        'team' => 'Monitor / Team Report',
        'status' => 'Task Status Summary',
    ];

    /** Each permission-safe current team; never infer monitoring from CRM. */
    public function teams(User $actor, int $project): Collection
    {
        $allowed = EmployeeTask::hasProjectManagement($actor);
        $grants = PendingUpdate::where('table_name', TaskTeamAccess::TYPE)
            ->where('record_id', $project)->where('status', 'approved');
        if (!$allowed) {
            $grants->where('new_values->manager_id', (int)$actor->id);
        }
        $grants = $grants->get()->filter(fn($row) => (int)($row->new_values['project_id'] ?? 0) === $project);
        $users = User::where('project_id', $project)->where('status_id', 1)
            ->whereIn('id', $grants->map(fn($row) => (int)($row->new_values['manager_id'] ?? 0)))
            ->orderBy('name')->get();
        $result = collect();
        foreach ($users as $manager) {
            if (!$manager->can('read employee task') || TaskTeamAccess::isAdmin($manager)) {
                continue;
            }
            $profiles = TaskTeamAccess::staff($manager, $project)->whereIn('id', TaskTeamAccess::profileIds($manager, $project))
                ->get(['id', 'user_id']);
            if ($profiles->isNotEmpty()) {
                $result->put((int)$manager->id, [
                    'name' => $manager->name, 'profiles' => $profiles->pluck('id')->map(fn($id)=>(int)$id)->all(),
                    'users' => User::where('project_id',$project)->where('status_id',1)
                        ->whereIn('id',$profiles->pluck('user_id')->filter())->pluck('id')->map(fn($id)=>(int)$id)->all(),
                ]);
            }
        }
        return $result;
    }

    private function member(object $task, array $team): bool
    {
        return $task->employee_profile_id ? in_array((int)$task->employee_profile_id, $team['profiles'], true)
            : in_array((int)$task->assigned_to, $team['users'], true);
    }

    private function applyIdentity($query, array $filters, Collection $teams, Collection $profiles)
    {
        if (!empty($filters['employee'])) {
            $profile = $profiles->get((int)$filters['employee']);
            $userId = $profile?->user_id;
            $query->where(fn($q) => $q->where('employee_profile_id', (int)$filters['employee'])
                ->orWhere(fn($legacy) => $legacy->whereNull('employee_profile_id')->whereNotNull('assigned_to')
                    ->where('assigned_to', $userId)));
        }
        if (!empty($filters['monitor'])) {
            $team = $teams->get((int)$filters['monitor']);
            $query->where(fn($q) => $q->whereIn('employee_profile_id', $team['profiles'])
                ->orWhere(fn($legacy) => $legacy->whereNull('employee_profile_id')->whereIn('assigned_to', $team['users'])));
        }
        if (!empty($filters['priority'])) $query->where('priority', $filters['priority']);
        return $query;
    }

    private function identity(object $task, Collection $profiles, Collection $users): array
    {
        $profile = $task->employee_profile_id ? $profiles->get((int)$task->employee_profile_id) : null;
        if ($profile) return ['p'.$profile->id, $profile->name.' ('.$profile->employee_code.')'];
        if (!$task->employee_profile_id && $task->assigned_to) {
            // Merge a legacy assigned_to row only when one scoped staff identity exists.
            $matches = $profiles->where('user_id', $task->assigned_to);
            if ($matches->count() === 1) {
                $profile = $matches->first();
                return ['p'.$profile->id, $profile->name.' ('.$profile->employee_code.')'];
            }
            return ['u'.$task->assigned_to, $users->get((int)$task->assigned_to, 'Legacy employee #'.$task->assigned_to)];
        }
        return ['unknown', 'Unavailable employee'];
    }

    public function generate(User $actor, int $project, string $kind, array $filters, CarbonImmutable $now): array
    {
        $teams = $this->teams($actor, $project);
        // Only visible active staff are selectable; inactive historical identities
        // are displayed only if the authorized row itself refers to them.
        $options = TaskTeamAccess::staff($actor, $project)->orderBy('name')->get(['id','name','employee_code','user_id'])->keyBy('id');
        abort_if(!empty($filters['employee']) && !$options->has((int)$filters['employee']),403,'Employee is outside your task access.');
        abort_if(!empty($filters['monitor']) && !$teams->has((int)$filters['monitor']),403,'Monitor is outside your task access.');
        $from = CarbonImmutable::parse($filters['from'], config('app.timezone'))->startOfDay();
        $until = CarbonImmutable::parse($filters['to'], config('app.timezone'))->startOfDay()->addDay();
        $query = EmployeeTask::where('project_id',$project)->visibleTo($actor);
        // Do not expose a mismatched profile from an inconsistent legacy task.
        $query->where(fn($q)=>$q->whereNull('employee_profile_id')->orWhereHas('staffAssignee',fn($p)=>$p->where('project_id',$project)));
        $this->applyIdentity($query,$filters,$teams,$options);
        if (!empty($filters['status']) && $filters['status'] !== 'overdue') $query->where('status',$filters['status']);
        // Restrict indexed/date-specific cohorts in SQL, not after hydration.
        // Keep null-start legacy rows only when their real creation date is in
        // range. History reports cannot assume an update timestamp reflects
        // all recorded events; only exclude rows with no relevant evidence.
        if (in_array($kind,['performance','team','status'],true)) {
            $query->where(fn($q)=>$q->whereBetween('start_date',[$from->toDateString(),$until->subDay()->toDateString()])
                ->orWhere(fn($legacy)=>$legacy->whereNull('start_date')->where('created_at','>=',$from)->where('created_at','<',$until)));
        } elseif ($kind==='overdue') {
            $query->whereBetween('due_date',[$from->toDateString(),$until->subDay()->toDateString()])
                ->where('status','!=','cancelled');
        } elseif ($kind==='timesheet') {
            $query->where(fn($q)=>$q->whereNotNull('execution_history')->orWhereNotNull('timer_started_at'));
        } elseif ($kind==='daily') {
            $query->where(fn($q)=>$q->whereNotNull('execution_history')->orWhereNotNull('timer_started_at')
                ->orWhere(fn($completion)=>$completion->where('completed_at','>=',$from)->where('completed_at','<',$until)));
        } elseif ($kind==='rework') {
            $query->whereNotNull('execution_history');
        } elseif ($kind==='recurring') {
            $query->whereNotNull('recurrence_id')
                ->where(fn($q)=>$q->whereNotNull('execution_history')
                    ->orWhere(fn($occurrence)=>$occurrence->where('scheduled_for','>=',$from)->where('scheduled_for','<',$until)));
        }
        $tasks = $query->orderBy('id')->get();
        if (($filters['status']??null)==='overdue') $tasks=$tasks->filter(fn($task)=>TaskClock::snapshot($task,$now)['overdue']);
        $profileIds=$tasks->pluck('employee_profile_id')->filter()->unique();
        $userIds=$tasks->pluck('assigned_to')->filter()->unique();
        $profiles=EmployeeProfile::where('project_id',$project)->where(fn($q)=>$q->whereIn('id',$profileIds)
            ->orWhereIn('user_id',$userIds))->get(['id','user_id','name','employee_code'])->keyBy('id');
        $users=User::withTrashed()->where('project_id',$project)->whereIn('id',$userIds)->pluck('name','id');
        $identity=fn($t)=>$this->identity($t,$profiles,$users);
        $within=fn($at)=>$at && $at->greaterThanOrEqualTo($from) && $at->lessThan($until);
        $dateAssigned=fn($t)=>$t->start_date?CarbonImmutable::parse($t->start_date->toDateString(),config('app.timezone')):($t->created_at?CarbonImmutable::instance($t->created_at):null);
        $cohort=in_array($kind,['performance','team','status'],true)?$tasks->filter(fn($t)=>$within($dateAssigned($t))):collect();
        $notes = '';
        switch ($kind) {
            case 'performance':
                $heads=['Employee','Assigned','Completed','On time','Late completed','Rework (current)','Cancelled','Completion %','Average late (completed)','Unknown completion timing','Ever reworked','Average recorded work (completed)','Completed with recorded work'];
                $employeesWithTasks=$cohort->groupBy(fn($t)=>$identity($t)[0]);
                $rows=$employeesWithTasks->map(function($group)use($identity,$now){
                    $completed=$group->where('status','completed');
                    $known=$completed->filter(fn($task)=>$task->completed_at && $task->due_date);
                    $late=$known->filter(fn($t)=>TaskClock::snapshot($t,$now)['late_completed']);
                    $seconds=$late->sum(fn($t)=>TaskClock::snapshot($t,$now)['late_seconds']);
                    $recorded=$completed->filter(fn($t)=>(int)$t->tracked_seconds>0);
                    $avgWork=$recorded->isNotEmpty()?TaskClock::formatSeconds((int)round($recorded->avg('tracked_seconds'))):'—';
                    return [$identity($group->first())[1],$group->count(),$completed->count(),$known->count()-$late->count(),$late->count(),
                        $group->where('status','rework')->count(),$group->where('status','cancelled')->count(),
                        round(100*$completed->count()/$group->count(),2),$late->count()?TaskClock::formatSeconds((int)round($seconds/$late->count())):'—',$completed->count()-$known->count(),$group->filter(fn($t)=>$t->status==='rework'||collect($t->execution_history??[])->contains(fn($entry)=>($entry['event']??'')==='status'&&($entry['details']['to']??'')==='rework'))->count(),$avgWork,$recorded->count()];
                })->values()->all();
                foreach ($options as $profile) {
                    if($employeesWithTasks->has('p'.$profile->id))continue;
                    if(!empty($filters['employee'])&&(int)$filters['employee']!==(int)$profile->id)continue;
                    if(!empty($filters['monitor'])&&!in_array((int)$profile->id,$teams->get((int)$filters['monitor'])['profiles'],true))continue;
                    $rows[]=[$profile->name.' ('.$profile->employee_code.')',0,0,0,0,0,0,'—','—',0,0,'—',0];
                }
                $notes='Tasks assigned in the period (start date, legacy creation date otherwise). Completion counts reflect current status; missing completion/deadline evidence is not counted as on time. Average recorded work uses completed tasks with recorded positive work time; untracked time is unknown, not zero.';
                break;
            case 'overdue':
                $heads=['Task ID','Employee','Task','Priority','Due date','Status','Late duration','Completed at'];
                $rows=[];
                foreach ($tasks as $t) {
                    $clock=TaskClock::snapshot($t,$now);
                    if (!$within($t->due_date?CarbonImmutable::parse($t->due_date->toDateString(),config('app.timezone')):null) || (!$clock['overdue']&&!$clock['late_completed'])) continue;
                    $rows[]=[$t->id,$identity($t)[1],$t->title,ucfirst($t->priority),$t->due_date->toDateString(),
                        $clock['late_completed']?'Completed late':'Open overdue',TaskClock::formatSeconds($clock['late_completed']?$clock['late_seconds']:$clock['overdue_seconds']),$t->completed_at?->format('Y-m-d H:i:s')??'—'];
                }
                $notes='Date filter uses due date. Incomplete overdue duration uses the current report time; late completion duration freezes at completion.';
                break;
            case 'timesheet':
                $groupEmployee=($filters['group_by']??'task')==='employee';
                $heads=$groupEmployee?['Period','Employee','Tasks with time','Timer time','Manual time','Total recorded time']
                    :['Period','Employee','Task ID','Task','Timer time','Manual time','Total recorded time'];
                $rows=[];$aggregates=[];
                foreach ($tasks as $t) {
                    foreach ($this->timeBuckets($t,$from,$until,$now,$filters['period']??'day') as $period=>$times) {
                        if($groupEmployee){
                            $key=$period.'|'.$identity($t)[0];
                            $aggregates[$key]??=[$period,$identity($t)[1],0,0,0];
                            $aggregates[$key][2]++;
                            $aggregates[$key][3]+=$times[0];$aggregates[$key][4]+=$times[1];
                        }else{
                            $rows[]=[$period,$identity($t)[1],$t->id,$t->title,TaskClock::formatSeconds($times[0]),TaskClock::formatSeconds($times[1]),TaskClock::formatSeconds(array_sum($times))];
                        }
                    }
                }
                foreach($aggregates as [$period,$employee,$count,$timer,$manual]){
                    $rows[]=[$period,$employee,$count,TaskClock::formatSeconds($timer),TaskClock::formatSeconds($manual),TaskClock::formatSeconds($timer+$manual)];
                }
                $notes='Recorded timer intervals are split at period boundaries; manual time is credited on its logged day. Legacy undated totals are excluded rather than presented as period hours. Running time is included through the report time.';
                break;
            case 'daily':
                $heads=['Day','Employee','Task ID','Task','Started / resumed','Completed','Timer + manual time'];
                $rows=[];
                foreach ($tasks as $t) {
                    $days=$this->timeBuckets($t,$from,$until,$now,'day');
                    $events=[];
                    foreach ($this->history($t) as [$entry,$at]) {
                        if (!$within($at)) continue;
                        $event=$entry['event']??'';
                        $status=$entry['details']['to']??'';
                        if ($event==='timer_start'||($event==='status'&&$status==='in_progress')) $events[$at->toDateString()][0]=true;
                        if ($event==='status'&&$status==='completed') $events[$at->toDateString()][1]=true;
                    }
                    if ($within($t->completed_at?CarbonImmutable::instance($t->completed_at):null)) $events[$t->completed_at->toDateString()][1]=true;
                    foreach (array_unique(array_merge(array_keys($days),array_keys($events))) as $day) {
                        $rows[]=[$day,$identity($t)[1],$t->id,$t->title,!empty($events[$day][0])?'Yes':'No',!empty($events[$day][1])?'Yes':'No',TaskClock::formatSeconds(array_sum($days[$day]??[0,0]))];
                    }
                }
                $notes='Actual time and status history, not planned start dates; includes work logged without a start/completion event on that day.';
                break;
            case 'rework':
                $heads=['Employee','Task ID','Task','Priority','Rework date','Reason','Current status','Employee rework events'];
                $rows=[];$countKeys=[];
                foreach ($tasks as $t) {
                    foreach ($this->history($t) as [$entry,$at]) {
                        if ($within($at) && ($entry['event']??'')==='status' && ($entry['details']['to']??'')==='rework') {
                            $countKeys[]=$identity($t)[0];
                            $rows[]=[$identity($t)[1],$t->id,$t->title,ucfirst($t->priority),$at->format('Y-m-d H:i:s'),$entry['details']['note']??'Not recorded',ucfirst(str_replace('_',' ',$t->status))];
                        }
                    }
                }
                $counts=array_count_values($countKeys);
                foreach($rows as $index=>&$row)$row[]=$counts[$countKeys[$index]];
                unset($row);
                $notes='One row per recorded rework event and employee event count; later completion does not erase the history. Legacy missing events are not reconstructed.';
                break;
            case 'recurring':
                $heads=['Schedule ID','Employee','Schedule / Task','Generated','On time','Completed late','Open overdue','Open not due','Cancelled','Timing unknown','Due not generated','Recorded skipped intervals'];
                $rows=[];
                $recurring=$tasks->filter(fn($t)=>$t->recurrence_id && $within($t->scheduled_for?CarbonImmutable::instance($t->scheduled_for):null));
                foreach ($recurring->groupBy(fn($t)=>$t->recurrence_id.'|'.$identity($t)[0]) as $group) {
                    $t=$group->first();$on=$late=$overdue=$pending=$cancel=$unknown=0;
                    foreach ($group as $item) {
                        $clock=TaskClock::snapshot($item,$now);
                        if ($item->status==='completed') {
                            if (!$item->due_date||!$item->completed_at) $unknown++;
                            elseif ($clock['late_completed']) $late++;
                            else $on++;
                        } elseif ($item->status==='cancelled') $cancel++;
                        elseif ($clock['overdue']) $overdue++;
                        else $pending++;
                    }
                    $rows[]=[$t->recurrence_id,$identity($t)[1],$t->title,$group->count(),$on,$late,$overdue,$pending,$cancel,$unknown,0,0];
                }
                if (empty($filters['status'])) {
                    // Skip evidence belongs to the generated task but may cover
                    // dates before it. Read history of all visible schedule tasks.
                    $generator=app(RecurringTaskGenerator::class);
                    $recorded=[];
                    foreach ($tasks->filter(fn($t)=>$t->recurrence_id) as $t) {
                        $skipped=0;
                        foreach($this->history($t) as [$entry,$at]) {
                            if (($entry['event']??'')!=='recurrence_skipped')continue;
                            $detail=$entry['details']??[];
                            $count=filter_var($detail['count']??null,FILTER_VALIDATE_INT);
                            $every=filter_var($detail['repeat_every']??null,FILTER_VALIDATE_INT);
                            $unit=$detail['repeat_unit']??null;
                            if(!$count||$count<1||$count>10000||!$every||$every<1||$every>365||!in_array($unit,['days','weeks','months'],true)||!is_string($detail['first']??null))continue;
                            try { $time=CarbonImmutable::createFromFormat('Y-m-d H:i:s',$detail['first'],config('app.timezone')); }
                            catch (\Throwable) { continue; }
                            if(!$time)continue;
                            for($i=0;$i<$count;$i++){
                                if($time->greaterThanOrEqualTo($until))break;
                                if($within($time))$skipped++;
                                $time=$generator->nextOccurrence($time,$every,$unit);
                            }
                        }
                        if($skipped){
                            $key=$t->recurrence_id.'|'.$identity($t)[0];
                            $recorded[$key]??=[$t->recurrence_id,$identity($t)[1],$t->title,0,0,0,0,0,0,0,0,0];
                            $recorded[$key][11]+=$skipped;
                        }
                    }
                    foreach($recorded as $row)$rows[]=$row;
                    $q=EmployeeTaskRecurrence::where('project_id',$project)->visibleTo($actor)->where('is_active',true)
                        ->where('next_run_at','<=',$now);
                    $q->where(fn($b)=>$b->whereNull('employee_profile_id')->orWhereHas('staffAssignee',fn($p)=>$p->where('project_id',$project)));
                    $rules=$this->applyIdentity($q,$filters,$teams,$options)->get();
                    $generator=app(RecurringTaskGenerator::class);
                    foreach ($rules as $rule) {
                        $time=CarbonImmutable::instance($rule->next_run_at);
                        $missing=0;$steps=0;
                        $existing=EmployeeTask::withTrashed()->where('project_id',$project)->where('recurrence_id',$rule->id)->pluck('scheduled_for')->map(fn($at)=>(string)$at)->flip();
                        while ($time->lessThanOrEqualTo($now)&&$time->lessThan($until)&&(!$rule->ends_at||$time->lessThanOrEqualTo($rule->ends_at))) {
                            if ($within($time) && !$existing->has($time->format('Y-m-d H:i:s'))) $missing++;
                            if (++$steps>=10000) break; // Corrupt/very old schedule, keep known evidence only.
                            if ($rule->repeat_every<1||$rule->repeat_every>365||!in_array($rule->repeat_unit,['days','weeks','months'],true)) break;
                            $time=$generator->nextOccurrence($time,$rule->repeat_every,$rule->repeat_unit);
                        }
                        if($missing) {
                            $profile=$options->get((int)$rule->employee_profile_id);
                            $label=$profile?$profile->name.' ('.$profile->employee_code.')':($rule->assigned_to?'Legacy employee #'.$rule->assigned_to:'Unavailable employee');
                            $rows[]=[$rule->id,$label,$rule->title,0,0,0,0,0,0,0,$missing,0];
                        }
                    }
                }
                $notes='Filter uses scheduled occurrence date. Open overdue, currently due-but-not-generated occurrences, and recorded scheduler-skipped intervals identify misses. Older skipped intervals before skip evidence was recorded cannot be reliably reconstructed after edits or downtime; they are not guessed. Cancelled/deleted work is not a completion.';
                break;
            case 'team':
                $heads=['Monitor','Assigned','Open','Open overdue','Completed','Late completed','Rework (current)','Cancelled','Elapsed task time','New / pending'];
                $rows=[];
                foreach ($teams as $id=>$team) {
                    if (!empty($filters['monitor'])&&(int)$filters['monitor']!==$id)continue;
                    $group=$cohort->filter(fn($t)=>$this->member($t,$team));$completed=$group->where('status','completed');$cancelled=$group->where('status','cancelled');
                    $rows[]=[$team['name'],$group->count(),$group->count()-$completed->count()-$cancelled->count(),
                        $group->filter(fn($t)=>TaskClock::snapshot($t,$now)['overdue'])->count(),$completed->count(),
                        $completed->filter(fn($t)=>TaskClock::snapshot($t,$now)['late_completed'])->count(),$group->where('status','rework')->count(),$cancelled->count(),
                        TaskClock::formatSeconds($group->sum(fn($t)=>TaskClock::snapshot($t,$now)['elapsed_seconds'])),$group->whereIn('status',EmployeeTask::PENDING_STATES)->count()];
                }
                $notes='Current explicit team grants only; start-date cohort with current task status and task-lifetime elapsed time. Overlapping teams are individually shown; do not add their totals.';
                break;
            default:
                $heads=['Status','Priority','Tasks'];
                $rows=$cohort->groupBy(fn($t)=>$t->status.'|'.$t->priority)->map(fn($group)=>[ucfirst(str_replace('_',' ',$group->first()->status)),ucfirst($group->first()->priority),$group->count()])->values()->all();
                $notes='Tasks assigned in the period, grouped by current status and priority.';
        }
        return compact('heads','rows','notes','options','teams');
    }

    private function history(EmployeeTask $task): iterable
    {
        foreach (($task->execution_history??[]) as $entry) {
            if (!is_array($entry)||!is_string($entry['at']??null)||!preg_match('/^\d{4}-\d{2}-\d{2}T/',$entry['at'])) continue;
            try { $at=CarbonImmutable::parse($entry['at'])->setTimezone(config('app.timezone')); }
            catch (\Throwable) { continue; }
            yield [$entry,$at];
        }
    }

    private function timeBuckets(EmployeeTask $task, CarbonImmutable $from, CarbonImmutable $until, CarbonImmutable $now, string $period): array
    {
        $buckets=[];
        $label=fn($date)=>match($period){'week'=>$date->startOfWeek()->toDateString().' (week)','month'=>$date->format('Y-m'),default=>$date->toDateString()};
        $addInterval=function(CarbonImmutable $start,CarbonImmutable $end)use(&$buckets,$from,$until,$now,$label){
            $start=$start->max($from);$end=$end->min($until)->min($now);
            while($start->lessThan($end)){
                $boundary=$start->startOfDay()->addDay()->min($end);$key=$label($start);
                $buckets[$key]??=[0,0];$buckets[$key][0]+=$boundary->timestamp-$start->timestamp;$start=$boundary;
            }
        };
        foreach ($this->history($task) as [$entry,$at]) {
            $seconds=filter_var($entry['details']['seconds']??null,FILTER_VALIDATE_INT);
            if (!$seconds||$seconds<0||$at->greaterThan($now)) continue;
            if (in_array($entry['event']??'',['timer_stop','timer_pause'],true)) $addInterval($at->subSeconds($seconds),$at);
            elseif (($entry['event']??'')==='timer_manual'&&$at->greaterThanOrEqualTo($from)&&$at->lessThan($until)){
                $key=$label($at);$buckets[$key]??=[0,0];$buckets[$key][1]+=$seconds;
            }
        }
        if ($task->timer_started_at && !in_array($task->status,['completed','cancelled'],true)) {
            $addInterval(CarbonImmutable::instance($task->timer_started_at)->setTimezone(config('app.timezone')),$now);
        }
        ksort($buckets);
        return $buckets;
    }
}
