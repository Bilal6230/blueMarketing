<?php

namespace App\Http\Controllers\Api\V1\Mobile;

use App\Http\Controllers\Api\V1\Mobile\Concerns\ResolvesMobileProjectAccess;
use App\Http\Controllers\EmployeeTaskController;
use App\Models\EmployeeTask;
use App\Models\User;
use App\Support\Crm\TaskEnforcement;
use Illuminate\Http\Request;

final class MobileTaskController extends BaseMobileController
{
    use ResolvesMobileProjectAccess;

    private function project(Request $request): int
    {
        abort_unless($request->user()->can('read employee task'), 403);
        $request->validate(['project_id'=>'nullable|integer|min:1']);
        $project = $this->resolveSelectedProjectId($request, $request->user());
        if ($project === null) $request->validate(['project_id'=>'required|integer|min:1']);
        return (int)$project;
    }

    private function ownTasks(User $user, int $project)
    {
        return EmployeeTask::query()->where('project_id', $project)
            ->where(fn($q) => $q->where('assigned_to', $user->id)
                ->orWhereHas('staffAssignee', fn($staff) => $staff->where('project_id', $project)->where('user_id', $user->id)))
            ->with(['assignee:id,name', 'staffAssignee:id,name,employee_code,user_id,project_id', 'creator:id,name']);
    }

    public function index(Request $request)
    {
        $project = $this->project($request);
        $data = $request->validate([
            'status'=>'nullable|in:new,pending,pending_work,in_progress,completed,rework,cancelled,overdue,due_today',
            'priority'=>'nullable|in:low,medium,high,urgent',
            'search'=>'nullable|string|max:150',
            'page'=>'nullable|integer|min:1|max:10000',
            'per_page'=>'nullable|integer|min:1|max:100',
            'from_date'=>'nullable|date_format:Y-m-d',
            'to_date'=>'nullable|date_format:Y-m-d|after_or_equal:from_date',
        ]);
        $q = $this->ownTasks($request->user(), $project);
        $today = now()->toDateString();
        $status = $data['status'] ?? null;
        match ($status) {
            'overdue' => $q->whereNotIn('status', ['completed','cancelled'])->whereDate('due_date','<',$today),
            'due_today' => $q->whereNotIn('status', ['completed','cancelled'])->whereDate('due_date',$today),
            'pending_work' => $q->whereIn('status', EmployeeTask::PENDING_STATES),
            null => $q,
            default => $q->where('status',$status),
        };
        if (!empty($data['priority'])) $q->where('priority',$data['priority']);
        if (!empty($data['search'])) $q->where(fn($builder) => $builder->where('title','like','%'.$data['search'].'%')
            ->orWhere('description','like','%'.$data['search'].'%'));
        if (!empty($data['from_date'])) $q->whereDate('start_date','>=',$data['from_date']);
        if (!empty($data['to_date'])) $q->whereDate('due_date','<=',$data['to_date']);
        $tasks = $q->orderByDesc('id')->paginate((int)($data['per_page'] ?? 20));
        return $this->successResponse('Tasks loaded.', collect($tasks->items())
            ->map(fn(EmployeeTask $task) => $this->transform($task, $request->user()))->all(), [
                'selected_project_id'=>$project,'current_page'=>$tasks->currentPage(),
                'last_page'=>$tasks->lastPage(),'per_page'=>$tasks->perPage(),'total'=>$tasks->total(),
            ])->header('Cache-Control','private, no-store');
    }

    public function summary(Request $request)
    {
        $project = $this->project($request);
        $q = $this->ownTasks($request->user(), $project);
        return $this->successResponse('Task summary loaded.', [
            'total'=>(clone $q)->count(),
            'pending'=>(clone $q)->whereIn('status',EmployeeTask::PENDING_STATES)->count(),
            'in_progress'=>(clone $q)->where('status','in_progress')->count(),
            'completed'=>(clone $q)->where('status','completed')->count(),
            'overdue'=>(clone $q)->whereNotIn('status',['completed','cancelled'])->whereDate('due_date','<',now()->toDateString())->count(),
        ], ['selected_project_id'=>$project])->header('Cache-Control','private, no-store');
    }

    public function show(Request $request, int $task)
    {
        $project = $this->project($request);
        $task = $this->ownTasks($request->user(),$project)->findOrFail($task);
        return $this->successResponse('Task loaded.', $this->transform($task,$request->user(),true))
            ->header('Cache-Control','private, no-store');
    }

    public function status(Request $request, int $task, EmployeeTaskController $actions)
    {
        $project = $this->project($request);
        $task = $this->ownTasks($request->user(),$project)->findOrFail($task);
        // Always request the JSON response from the shared web action.
        $request->headers->set('Accept','application/json');
        $response = $actions->statusInProject($request,$task,$project,true);
        $task = $this->ownTasks($request->user(),$project)->findOrFail($task->id);
        return $this->successResponse($response->getData(true)['message'], $this->transform($task,$request->user(),true));
    }

    public function timer(Request $request, int $task, EmployeeTaskController $actions)
    {
        $project = $this->project($request);
        $task = $this->ownTasks($request->user(),$project)->findOrFail($task);
        $response = $actions->timerInProject($request,$task,$project);
        $task = $this->ownTasks($request->user(),$project)->findOrFail($task->id);
        return $this->successResponse($response->getData(true)['message'], $this->transform($task,$request->user(),true));
    }

    private function transform(EmployeeTask $task, User $user, bool $detail = false): array
    {
        $final = TaskEnforcement::finalized($task);
        $running = $task->timer_started_at !== null;
        $ownTimer = $running && (int)$task->timer_actor_id === (int)$user->id;
        $overdue = !$final && $task->due_date && $task->due_date->toDateString() < now()->toDateString();
        $manager = EmployeeTask::canManageFor($user) && ($user->can('update employee task') || $user->hasAnyRole(['superadmin','super-admin']));
        $statuses = $running || $final ? [] : ($manager ? ['new','pending','in_progress','completed','rework','cancelled'] : ['pending','in_progress','completed']);
        if (!$running && $task->status === 'completed' && $manager) $statuses = ['rework'];
        $statuses = array_values(array_diff($statuses,[$task->status]));
        $data = [
            'id'=>(int)$task->id,'project_id'=>(int)$task->project_id,
            'title'=>$task->title,'description'=>$task->description,'priority'=>$task->priority,
            'status'=>$task->status,'display_status'=>$overdue?'overdue':$task->status,
            'start_date'=>$task->start_date?->toDateString(),'due_date'=>$task->due_date?->toDateString(),
            'completed_at'=>$task->completed_at?->toISOString(),'completion_note'=>$task->completion_note,
            'assigned_to'=>$task->staffAssignee?->name ?? $task->assignee?->name,
            'created_by'=>$task->creator?->name,
            'recurring'=>$task->recurrence_id !== null,
            'tracked_seconds'=>(int)$task->tracked_seconds,
            'timer_started_at'=>$task->timer_started_at?->toISOString(),
            'elapsed_seconds'=>(int)$task->tracked_seconds+($running ? max(0,now()->timestamp-$task->timer_started_at->timestamp) : 0),
            'allowed_statuses'=>$statuses,
            'timer_actions'=>$final ? [] : ($running ? ($ownTimer ? ['pause','stop'] : []) : ['start','manual']),
            'delay_reason_required'=>(bool)$overdue,
        ];
        if ($detail) {
            $history = collect($task->execution_history ?? []);
            $names = User::withTrashed()->whereIn('id',$history->pluck('actor_id')->filter()->unique())->pluck('name','id');
            $data['history'] = $history->map(fn($row) => [
                'event'=>$row['event']??null,'actor'=>$names[$row['actor_id']??0]??'Employee',
                'at'=>$row['at']??null,
                'details'=>\Illuminate\Support\Arr::only($row['details']??[],['from','to','note','proof','delay_reason','seconds']),
            ])->values()->all();
        }
        return $data;
    }
}
