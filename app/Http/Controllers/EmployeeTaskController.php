<?php

namespace App\Http\Controllers;

use App\Models\EmployeeTask;
use App\Models\EmployeeProfile;
use App\Models\EmployeeTaskRecurrence;
use Illuminate\Support\Facades\DB;
use Carbon\CarbonImmutable;
use App\Models\User;
use App\Notifications\EmployeeTaskNotification;
use App\Support\Crm\TaskClock;
use App\Support\Crm\TaskTeamAccess;
use App\Support\Crm\TaskCollaboration;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class EmployeeTaskController extends Controller
{
    private function project(): int
    {
        $project=(int)getSelectedTown();
        abort_unless(TaskTeamAccess::projectAllowed(auth()->user(),$project),403,'Select an authorized task project.');
        return $project;
    }

    private function canTask(string $action): bool
    {
        return auth()->user()->hasAnyRole(['superadmin','super-admin'])
            || auth()->user()->can($action.' employee task');
    }
    private function manager(): bool
    {
        return EmployeeTask::canManageFor(auth()->user());
    }
    private function mayManage(EmployeeTask $task): bool
    {
        return EmployeeTask::canManageRecord(auth()->user(), $task);
    }
    private function scope()
    {
        $q = EmployeeTask::with(['assignee:id,name','staffAssignee:id,name,employee_code,user_id,project_id','creator:id,name'])->where('project_id', $this->project());
        return $q->visibleTo(auth()->user());
    }
    public function index(Request $request)
    {
        $data = $request->validate(['status'=>['nullable','in:new,pending,pending_work,in_progress,completed,rework,cancelled,overdue,due_today'],
            'employee_id'=>['nullable','integer','min:1'],
            'search'=>['nullable','string','max:150'],
            'from_date'=>['nullable','date'],'to_date'=>['nullable','date','after_or_equal:from_date'],
            'per_page'=>['nullable','integer','in:10,25,50,100'],'scope'=>['nullable','in:mine'],
            'priority'=>['nullable','in:low,medium,high,urgent'],
            'sort'=>['nullable','in:id,title,assigned_to,priority,status,start_date,due_date,created_by'],
            'direction'=>['nullable','in:asc,desc']]);
        $q = $this->scope();
        if (($data['scope']??null)==='mine') $q->assignedToUser((int)auth()->id());
        if (($data['status'] ?? null) === 'overdue') $q->whereNotIn('status',['completed','cancelled'])->whereDate('due_date','<',now());
        elseif (($data['status'] ?? null) === 'due_today') $q->whereNotIn('status',['completed','cancelled'])->whereDate('due_date',now());
        elseif (($data['status'] ?? null) === 'pending_work') $q->whereIn('status', EmployeeTask::PENDING_STATES);
        elseif (!empty($data['status'])) $q->where('status',$data['status']);
        if ($this->manager() && !empty($data['employee_id'])) $q->where('employee_profile_id',$data['employee_id']);
        if(!empty($data['priority'])) $q->where('priority',$data['priority']);
        if (!empty($data['search'])) {
            $keyword = $data['search'];
            $q->where(fn($builder) => $builder->where('title','like','%'.$keyword.'%')
                ->orWhere('description','like','%'.$keyword.'%'));
        }
        if (!empty($data['from_date'])) $q->whereDate('start_date','>=',$data['from_date']);
        if (!empty($data['to_date'])) $q->whereDate('due_date','<=',$data['to_date']);
        $highlight=$request->query('highlight_task');
        if (is_string($highlight) && ctype_digit($highlight)) {
            $q->orderByRaw('CASE WHEN employee_tasks.id = ? THEN 0 ELSE 1 END', [(int)$highlight]);
        }
        $sort=$data['sort']??'id';
        $direction=$data['direction']??'desc';
        $tasks=$q->orderBy($sort,$direction)->get();
        $actorIds=$tasks->flatMap(fn($task)=>collect($task->execution_history??[])->pluck('actor_id'))->filter()->unique();
        $actorNames=User::withTrashed()->whereIn('id',$actorIds)->pluck('name','id');
        return view('admin.employee-tasks.index', ['title'=>'Employee Tasks','tasks'=>$tasks,'actorNames'=>$actorNames,'taskClockNow'=>TaskClock::now(),
            'employees'=>TaskTeamAccess::staff(auth()->user(),$this->project())
                ->orderBy('name')->get(['id','name','employee_code','user_id']),
            'canConfigureTeams'=>TaskTeamAccess::isAdmin(auth()->user()) && $this->canTask('update'),
            'needsTaskTeam'=>$this->canTask('create') && !$this->manager(),
            'canManage'=>$this->manager(),
            'canCreate'=>$this->manager() && $this->canTask('create'),
            'canUpdate'=>($this->manager() && $this->canTask('update')),
            'canDelete'=>$this->manager() && $this->canTask('delete')]);
    }
    public function store(Request $request)
    {
        abort_unless($this->manager() && $this->canTask('create'),403,'Task creation requires Create permission and an administrator-assigned task team.');
        $data=$this->validated($request, true);
        $repeat=$request->boolean('repeat_enabled');
        $repeatData=$repeat?$request->validate([
            'repeat_every'=>['required','integer','between:1,365'],
            'repeat_unit'=>['required',Rule::in(['days','weeks','months'])],
            'next_run_at'=>['required','date','after:now'],
            'repeat_ends_at'=>['nullable','date','after_or_equal:next_run_at'],
        ]):[];
        $staff=TaskTeamAccess::staff(auth()->user(),$this->project())->findOrFail($data['employee_profile_id']);
        $data['assigned_to']=User::whereKey($staff->user_id)->where('project_id',$staff->project_id)->where('status_id',1)->value('id');
        $data['project_id']=$this->project();
        $data['created_by']=auth()->id();
        $task=DB::transaction(function () use ($data,$repeat,$repeatData) {
            User::whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            abort_unless(TaskTeamAccess::staff(auth()->user(),(int)$data['project_id'])->whereKey($data['employee_profile_id'])->exists(),403,'Selected employee is outside your assigned task team.');
            $task=EmployeeTask::create($data);
            if ($repeat) {
                $first=CarbonImmutable::parse($repeatData['next_run_at'],'Asia/Karachi');
                $start=$task->start_date?CarbonImmutable::parse($task->start_date):CarbonImmutable::today('Asia/Karachi');
                $due=$task->due_date?CarbonImmutable::parse($task->due_date):$start;
                $dueDays=max(0,min(365,(int)$start->diffInDays($due,false)));
                EmployeeTaskRecurrence::create([
                    'project_id'=>$task->project_id,'assigned_to'=>$task->assigned_to,
                    'employee_profile_id'=>$task->employee_profile_id,
                    'created_by'=>$task->created_by,'title'=>$task->title,
                    'description'=>$task->description,'priority'=>$task->priority,
                    'repeat_every'=>$repeatData['repeat_every'],'repeat_unit'=>$repeatData['repeat_unit'],
                    'next_run_at'=>$first,'ends_at'=>$repeatData['repeat_ends_at']??null,
                    'due_after_days'=>$dueDays,'is_active'=>true,
                ]);
            }
            return $task;
        });
        $this->syncTask($task);
        $this->notify($task->assignee,$task,'A new task was assigned to you.','task.assigned');
        $message=$repeat?'Task created and repeat schedule enabled.':'Task created successfully.';
        return $request->expectsJson()?response()->json(['success'=>true,'message'=>$message]):back()->with('success',$message);
    }
    public function update(Request $request, EmployeeTask $employeeTask)
    {
        abort_unless(($this->mayManage($employeeTask) && $this->canTask('update')) && $employeeTask->project_id==$this->project(),403);
        $oldAssignee=$employeeTask->assigned_to;
        $oldStaffUser=$employeeTask->staffAssignee?->user_id;
        $oldProfile=(int)$employeeTask->employee_profile_id;
        $data=$this->validated($request);
        $staff=TaskTeamAccess::staff(auth()->user(),$this->project())->findOrFail($data['employee_profile_id']);
        $data['assigned_to']=User::whereKey($staff->user_id)->where('project_id',$staff->project_id)->where('status_id',1)->value('id');
        unset($data['status']);
        $employeeTask=DB::transaction(function()use($employeeTask,$data){
            User::whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            $task=EmployeeTask::where('project_id',$this->project())->lockForUpdate()->findOrFail($employeeTask->id);
            abort_unless($this->mayManage($task),403);
            abort_if(\App\Support\Crm\TaskEnforcement::finalized($task)||$task->timer_started_at,409,'Finalized or running tasks cannot be edited.');
            abort_unless(TaskTeamAccess::staff(auth()->user(),(int)$task->project_id)->whereKey($data['employee_profile_id'])->exists(),403,'Selected employee is outside your assigned task team.');
            \App\Services\Attendance\TaskFineEvidence::capture($task,(int)auth()->id());
            $task->update($data);
            return $task;
        },3);
        if ($employeeTask->wasChanged(array_keys($data))) $this->syncTask($employeeTask,[$oldAssignee,$oldStaffUser],[$oldProfile]);
        if ($employeeTask->wasChanged(array_keys($data))) $this->notify($employeeTask->assignee,$employeeTask,$oldAssignee===$employeeTask->assigned_to?'Your task was updated.':'A task was assigned to you.',$oldAssignee===$employeeTask->assigned_to?'task.updated':'task.assigned');
        return $request->expectsJson()
            ? response()->json(['success'=>true,'message'=>'Task updated successfully.'])
            : back()->with('success','Task updated successfully.');
    }
    public function status(Request $request, EmployeeTask $employeeTask)
    {
        return $this->statusInProject($request, $employeeTask, $this->project());
    }

    /** Shared web/mobile transition; mobile callers supply a validated project and require own assignment. */
    public function statusInProject(Request $request, EmployeeTask $employeeTask, int $projectId, bool $ownOnly = false)
    {
        abort_unless(TaskTeamAccess::projectAllowed(auth()->user(),$projectId),403,'Select an authorized task project.');
        abort_unless((int)$employeeTask->project_id === $projectId && (($this->mayManage($employeeTask) && $this->canTask('update')) || ($this->canTask('read') && $this->assignedToActor($employeeTask))),403);
        if ($ownOnly) abort_unless($this->canTask('read') && $this->assignedToActor($employeeTask), 403);
        $allowed=(!$ownOnly && $this->mayManage($employeeTask) && $this->canTask('update'))?['new','pending','in_progress','completed','rework','cancelled']:['pending','in_progress','completed'];
        $data=$request->validate(['status'=>['required',Rule::in($allowed)], 'completion_note'=>['nullable','string','max:2000'], 'proof'=>['nullable','string','max:2000'], 'delay_reason'=>['nullable','string','max:2000'],
            'evidence_file'=>['nullable','file','mimes:jpg,jpeg,png,webp,pdf','mimetypes:image/jpeg,image/png,image/webp,application/pdf','max:5120']]);
        $filePath=null;
        if ($request->hasFile('evidence_file')) {
            if($data['status']!=='completed') throw ValidationException::withMessages(['evidence_file'=>'Attach evidence when marking a task Completed.']);
            $file=$request->file('evidence_file');
            $id=(string)Str::uuid();
            $extension=match($file->getMimeType()) {'image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp','application/pdf'=>'pdf'};
            $original=pathinfo(basename(str_replace('\\','/',$file->getClientOriginalName())),PATHINFO_FILENAME);
            $name=trim(substr(preg_replace('/[^a-zA-Z0-9_-]+/','-',Str::ascii($original)),0,120),'-_');
            $filePath=TaskCollaboration::evidencePath($employeeTask,$id);
            if(!Storage::disk('local')->putFileAs(dirname($filePath),$file,basename($filePath),['visibility'=>'private']))
                throw ValidationException::withMessages(['evidence_file'=>'The file could not be saved. Please try again.']);
            $data['evidence_file']=['id'=>$id,'name'=>($name?:'work-evidence').'.'.$extension,'size'=>$file->getSize()];
        }
        try {
        [$employeeTask,$previousStatus,$changed]=DB::transaction(function()use($employeeTask,$data,$projectId,$ownOnly){
            User::whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            $task=EmployeeTask::where('project_id',$projectId)->lockForUpdate()->findOrFail($employeeTask->id);
            abort_unless(($this->mayManage($task) && $this->canTask('update'))||($this->canTask('read')&&$this->assignedToActor($task)),403);
            if ($ownOnly) abort_unless($this->canTask('read') && $this->assignedToActor($task), 403);
            $previous=$task->status;
            $changed=\App\Support\Crm\TaskEnforcement::status($task,(int)auth()->id(),(!$ownOnly && $this->mayManage($task) && $this->canTask('update')),$data);
            return [$task,$previous,$changed];
        },3);
        } catch (\Throwable $error) {
            if($filePath) Storage::disk('local')->delete($filePath);
            throw $error;
        }
        if (!$changed && $filePath) Storage::disk('local')->delete($filePath);
        if (!$changed) return $request->expectsJson()?response()->json(['success'=>true,'message'=>'Task unchanged.']):back()->with('success','Task unchanged.');
        $this->syncTask($employeeTask);
        $statusText=str_replace('_',' ',$data['status']);
        if ($data['status']==='completed' && $previousStatus!=='completed') {
            // The task's creator/administrator needs a completion alert even
            // when the operator who marks it complete can manage tasks.
            $message=auth()->user()->name.' completed the assigned task.';
            $recipients=User::query()->where('status_id',1)->whereNull('deleted_at')->get()->filter(fn($user)=>
                    $user->hasAnyRole(['superadmin','super-admin']) || ((int)$user->project_id===(int)$employeeTask->project_id
                    && $user->can('read employee task') && EmployeeTask::canManageRecord($user,$employeeTask)));
            if ($employeeTask->creator && EmployeeTask::canManageRecord($employeeTask->creator,$employeeTask)) $recipients->push($employeeTask->creator);
            $recipients->unique('id')->each(fn($user)=>
                $this->notify($user,$employeeTask,$message,'task.completed'));
            if ($employeeTask->assigned_to && $employeeTask->assigned_to!==auth()->id()
                && !$recipients->contains('id',$employeeTask->assigned_to))
                $this->notify($employeeTask->assignee,$employeeTask,'Task marked completed.','task.completed');
        } elseif ($data['status']==='completed') {
            // No duplicate completion alert when a completed task is saved again.
        } elseif (($this->mayManage($employeeTask) && $this->canTask('update'))) {
            $this->notify($employeeTask->assignee,$employeeTask,'Task status changed to '.$statusText.'.',$data['status']==='rework'?'task.rework':'task.updated');
        } else {
            $this->notify($employeeTask->creator,$employeeTask,
                auth()->user()->name.' changed task status to '.$statusText.'.');
        }
        return $request->expectsJson()
            ? response()->json(['success'=>true,'message'=>'Task status updated.'])
            : back()->with('success','Task status updated.');
    }
    private function assignedToActor(EmployeeTask $task): bool
    {
        return (int)$task->assigned_to === (int)auth()->id()
            || ((int)$task->staffAssignee?->project_id === (int)$task->project_id
                && (int)$task->staffAssignee?->user_id === (int)auth()->id());
    }

    public function timer(Request $request,EmployeeTask $employeeTask)
    {
        return $this->timerInProject($request, $employeeTask, $this->project());
    }

    public function timerInProject(Request $request, EmployeeTask $employeeTask, int $projectId)
    {
        abort_unless(TaskTeamAccess::projectAllowed(auth()->user(),$projectId),403,'Select an authorized task project.');
        $data=$request->validate(['action'=>'required|in:start,pause,stop,manual','request_key'=>'required|uuid',
            'minutes'=>'required_if:action,manual|nullable|integer|min:1|max:1440','note'=>'required_if:action,manual|nullable|string|max:1000']);
        $task=DB::transaction(function()use($employeeTask,$data,$projectId){
            User::whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            $task=EmployeeTask::where('project_id',$projectId)->lockForUpdate()->findOrFail($employeeTask->id);
            abort_unless($this->canTask('read') && $this->assignedToActor($task),403,'Only the assigned employee can run this task timer.');
            \App\Support\Crm\TaskEnforcement::timer($task,(int)auth()->id(),$data);
            return $task;
        },3);
        $this->syncTask($task);
        return response()->json(['success'=>true,'message'=>'Task time updated.']);
    }

    public function destroy(Request $request, EmployeeTask $employeeTask)
    {
        abort_unless($this->mayManage($employeeTask) && $this->canTask('delete') && $employeeTask->project_id==$this->project(),403);
        DB::transaction(function()use($employeeTask){
            User::whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            $task=EmployeeTask::where('project_id',$this->project())->lockForUpdate()->findOrFail($employeeTask->id);
            abort_unless($this->mayManage($task),403);
            abort_if(\App\Support\Crm\TaskEnforcement::finalized($task)||$task->timer_started_at||!empty($task->execution_history),409,'Task execution history must be retained.');
            \App\Services\Attendance\TaskFineEvidence::capture($task,(int)auth()->id());
            if($task->isDirty('execution_history'))$task->save();
            $task->delete();
        },3);
        $this->syncTask($employeeTask);
        return $request->expectsJson()?response()->json(['success'=>true,'message'=>'Task archived.']):back()->with('success','Task archived.');
    }
    public function readNotification(string $notification)
    {
        $item=auth()->user()->notifications()->whereKey($notification)
            ->whereIn('type',[EmployeeTaskNotification::class,\App\Notifications\TaskDeadlineNotification::class])->firstOrFail();
        app(\App\Services\Communication\NotificationInbox::class)->update(
            auth()->user(), $this->project(), $item->id, true);
        return redirect()->route('employee-tasks.index');
    }
    private function validated(Request $request, bool $creating = false): array
    {
        return $request->validate(['employee_profile_id'=>['required','integer',Rule::in(TaskTeamAccess::staff(auth()->user(),$this->project())->pluck('id')->all())],'title'=>['required','string','max:255'],
            'description'=>['nullable','string','max:5000'],'priority'=>['required','in:low,medium,high,urgent'],
            'status'=>$creating?['required',Rule::in(EmployeeTask::PENDING_STATES)]:['nullable','in:new,pending,in_progress,completed,rework,cancelled'],'start_date'=>['nullable','date'],
            'due_date'=>['nullable','date','after_or_equal:start_date']],['employee_profile_id.in'=>'Select an active employee in your assigned task team.','status.in'=>$creating?'New tasks must start as New or Pending.':'Select a valid task status.']);
    }
    private function syncTask(EmployeeTask $task, array $previous=[], array $previousProfiles=[]): void
    {
        $owners=array_merge($previous,[$task->assigned_to,$task->staffAssignee()->where('project_id',$task->project_id)->value('user_id'),$task->created_by]);
        app(\App\Services\Communication\NotificationRealtime::class)->taskChanged((int)$task->project_id,
            array_values(array_unique(array_map('intval',array_filter($owners)))),
            array_values(array_filter(array_merge($previousProfiles,[(int)$task->employee_profile_id]))));
    }
    private function notify(?User $user, EmployeeTask $task, string $message, string $type = 'task.updated'): void
    {
        if (!$user || $user->id===auth()->id() || ((int)$user->project_id!==(int)$task->project_id && !$user->hasAnyRole(['superadmin','super-admin']))
            || (int)$user->status_id!==1 || $user->deleted_at!==null || !$user->can('read employee task')) return;
        $changed=DB::transaction(function () use ($user,$task,$message,$type) {
            // Serialize the per-task inbox update; preserve legacy notification rows.
            $current=EmployeeTask::query()->whereKey($task->id)->where('project_id',$task->project_id)->lockForUpdate()->first();
            if (!$current) return false;
            $assigned=(int)$current->assigned_to===(int)$user->id
                || ((int)$current->staffAssignee?->project_id === (int)$current->project_id
                    && (int)$current->staffAssignee?->user_id === (int)$user->id);
            $manager=EmployeeTask::canManageRecord($user,$current);
            if (!$assigned && !$manager) return false;
            $payload=(new EmployeeTaskNotification($current,$message,$type))->toArray($user);
            $existing=$user->notifications()->where('type',EmployeeTaskNotification::class)
                ->where('data->task_id',(int)$current->id)->where('data->project_id',(int)$current->project_id)
                ->orderByDesc('created_at')->orderByDesc('id')->lockForUpdate()->first();
            $payload['revision']=(string)\Illuminate\Support\Str::uuid();
            $payload['activity_at']=now()->utc()->format('Y-m-d\TH:i:s.u\Z');
            if ($existing) {
                $existing->forceFill(['data'=>$payload,'read_at'=>null])->save();
            } else {
                $user->notifications()->create(['id'=>(string)\Illuminate\Support\Str::uuid(),
                    'type'=>EmployeeTaskNotification::class,'data'=>$payload,'read_at'=>null]);
            }
            return true;
        });
        if ($changed) app(\App\Services\Communication\NotificationRealtime::class)->changed($user);
    }
}
