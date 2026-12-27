<?php

namespace App\Http\Controllers;

use App\Models\EmployeeTask;
use App\Models\User;
use App\Services\Communication\NotificationRealtime;
use App\Support\Crm\TaskCollaboration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class TaskCollaborationController extends Controller
{
    private function authorizeRead(Request $request,EmployeeTask $task,int $project): void
    {
        abort_unless((int)$task->project_id===$project && TaskCollaboration::canRead($request->user(),$task),403);
    }

    public function show(Request $request,EmployeeTask $employeeTask)
    {
        $this->authorizeRead($request,$employeeTask,(int)getSelectedTown());
        return response()->json(TaskCollaboration::snapshot($employeeTask,$request->user(),
            fn($id)=>route('employee-tasks.evidence',[$employeeTask,$id])))->header('Cache-Control','private, no-store');
    }

    public function update(Request $request,EmployeeTask $employeeTask)
    {
        return $this->updateInProject($request,$employeeTask,(int)getSelectedTown(),
            fn($id)=>route('employee-tasks.evidence',[$employeeTask,$id]));
    }

    public function updateInProject(Request $request,EmployeeTask $task,int $project,?callable $evidenceUrl=null)
    {
        $this->authorizeRead($request,$task,$project);
        $data=$request->validate([
            'action'=>['required',Rule::in(['comment','add','toggle','remove','reminders'])],
            'text'=>['required_if:action,comment','nullable','string','max:2000'],
            'title'=>['required_if:action,add','nullable','string','max:255'],
            'item_id'=>['required_if:action,toggle,remove','nullable','uuid'],
            'done'=>['required_if:action,toggle','nullable','boolean'],
            'minutes'=>['nullable','array','max:2'],
            'minutes.*'=>['required','integer',Rule::in(TaskCollaboration::REMINDER_OPTIONS),'distinct'],
        ]);
        [$task,$changed]=DB::transaction(function()use($request,$task,$project,$data){
            $actor=User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            $current=EmployeeTask::where('project_id',$project)->lockForUpdate()->findOrFail($task->id);
            return [$current,TaskCollaboration::mutate($current,$actor,$data)];
        },3);
        if($changed){
            app(NotificationRealtime::class)->taskChanged($project,array_values(array_filter([
                (int)$task->assigned_to,(int)$task->staffAssignee?->user_id,(int)$task->created_by])),[(int)$task->employee_profile_id]);
        }
        return response()->json(['success'=>true,'message'=>$changed?'Task updated.':'Task unchanged.',
            'data'=>TaskCollaboration::snapshot($task,$request->user(),$evidenceUrl)])->header('Cache-Control','private, no-store');
    }

    public function evidence(Request $request,EmployeeTask $employeeTask,string $attachment)
    {
        $this->authorizeRead($request,$employeeTask,(int)getSelectedTown());
        return TaskCollaboration::download($employeeTask,$attachment);
    }
}
