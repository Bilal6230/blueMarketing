<?php

namespace App\Http\Controllers;

use App\Models\EmployeeTaskRecurrence;
use App\Models\EmployeeTask;
use App\Support\Crm\TaskTeamAccess;
use App\Models\EmployeeProfile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class TaskRecurrenceController extends Controller
{
    private function authorizeManager(): void
    {
        abort_unless(EmployeeTask::canManageFor(auth()->user()),403);
        abort_unless(TaskTeamAccess::projectAllowed(auth()->user(),(int)getSelectedTown()),403,'Select an authorized task project.');
    }

    public function index(Request $request)
    {
        $this->authorizeManager();
        $project=(int)getSelectedTown();
        $filters=$request->validate(['search'=>['nullable','string','max:150'],
            'employee_id'=>['nullable','integer','min:1'],
            'status'=>['nullable','in:active,paused'],
            'per_page'=>['nullable','integer','in:10,25,50,100'],'scope'=>['nullable','in:mine'],
            'repeat_unit'=>['nullable','in:days,weeks,months'],
            'next_from'=>['nullable','date'],
            'ends_before'=>['nullable','date'],
            'sort'=>['nullable','in:id,title,assigned_to,repeat_every,next_run_at,ends_at,due_after_days,is_active'],
            'direction'=>['nullable','in:asc,desc']]);
        $query=EmployeeTaskRecurrence::with(['assignee:id,name','staffAssignee:id,name,employee_code,user_id'])->where('project_id',$project)->visibleTo(auth()->user());
        if(($filters['scope']??null)==='mine')$query->where(fn($q)=>$q->where('assigned_to',auth()->id())
            ->orWhereHas('staffAssignee',fn($staff)=>$staff->where('user_id',auth()->id())->whereColumn('employee_profiles.project_id','employee_task_recurrences.project_id')));
        if(!empty($filters['search']))$query->where('title','like','%'.$filters['search'].'%');
        if(!empty($filters['employee_id']))$query->where('employee_profile_id',$filters['employee_id']);
        if(($filters['status']??'')==='active')$query->where('is_active',true);
        if(($filters['status']??'')==='paused')$query->where('is_active',false);
        if(!empty($filters['repeat_unit']))$query->where('repeat_unit',$filters['repeat_unit']);
        if(!empty($filters['next_from']))$query->whereDate('next_run_at','>=',$filters['next_from']);
        if(!empty($filters['ends_before']))$query->whereDate('ends_at','<=',$filters['ends_before']);
        $sort=$filters['sort']??'id';
        $direction=$filters['direction']??'desc';
        return view('admin.employee-tasks.recurrences',[
            'title'=>'Task Name & Repeat Setting',
            'rules'=>$query->orderBy($sort,$direction)->get(),
            'employees'=>TaskTeamAccess::staff(auth()->user(),$project)
                ->orderBy('name')->get(['id','name','employee_code','user_id']),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeManager();
        $data=$this->validateRule($request);
        $staff=TaskTeamAccess::staff(auth()->user(),(int)getSelectedTown())->findOrFail($data['employee_profile_id']);
        $data['assigned_to']=User::whereKey($staff->user_id)->where('project_id',$staff->project_id)->where('status_id',1)->value('id');
        $data['project_id']=(int)getSelectedTown();
        $data['created_by']=auth()->id();
        $data['is_active']=true;
        DB::transaction(function()use($data){
            User::whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            abort_unless(TaskTeamAccess::staff(auth()->user(),(int)$data['project_id'])->whereKey($data['employee_profile_id'])->exists(),403,'Selected employee is outside your task team.');
            EmployeeTaskRecurrence::create($data);
        },3);
        return $request->expectsJson()?response()->json(['success'=>true,'message'=>'Repeat task schedule created.']):redirect()->route('employee-task-recurrences.index')->with('success','Repeat task schedule created.');
    }

    public function update(Request $request, EmployeeTaskRecurrence $recurrence)
    {
        $this->authorizeManager();
        abort_unless((int)$recurrence->project_id===(int)getSelectedTown(),404);
        abort_unless(EmployeeTask::canManageRecord(auth()->user(),$recurrence),403);
        abort_unless(auth()->user()->hasAnyRole(['superadmin','super-admin'])
            || auth()->user()->can('update employee task'),403);
        $data=$this->validateRule($request);
        $staff=TaskTeamAccess::staff(auth()->user(),(int)getSelectedTown())->findOrFail($data['employee_profile_id']);
        $data['assigned_to']=User::whereKey($staff->user_id)->where('project_id',$staff->project_id)->where('status_id',1)->value('id');
        DB::transaction(function()use($recurrence,$data){
            User::whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            $current=EmployeeTaskRecurrence::where('project_id',(int)getSelectedTown())->lockForUpdate()->findOrFail($recurrence->id);
            abort_unless(EmployeeTask::canManageRecord(auth()->user(),$current)&&TaskTeamAccess::staff(auth()->user(),(int)$current->project_id)->whereKey($data['employee_profile_id'])->exists(),403,'Selected employee or schedule is outside your task team.');
            $current->update($data);
        },3);
        return $request->expectsJson()?response()->json(['success'=>true,'message'=>'Repeat task schedule updated.']):back()->with('success','Repeat task schedule updated.');
    }

    public function toggle(Request $request, EmployeeTaskRecurrence $recurrence)
    {
        $this->authorizeManager();
        abort_unless((int)$recurrence->project_id===(int)getSelectedTown(),404);
        abort_unless(EmployeeTask::canManageRecord(auth()->user(),$recurrence),403);
        abort_unless(auth()->user()->hasAnyRole(['superadmin','super-admin'])
            || auth()->user()->can('update employee task'),403);
        $data=$request->validate(['is_active'=>['required','boolean']]);
        if($data['is_active'] && $recurrence->next_run_at->isPast()) {
            if($request->expectsJson()){
                return response()->json(['message'=>'Set a future next-run date before resuming this schedule.',
                    'errors'=>['next_run_at'=>['Set a future next-run date before resuming this schedule.']]],422);
            }
            return back()->withErrors(['next_run_at'=>'Set a future next-run date before resuming this schedule.']);
        }
        DB::transaction(function()use($recurrence,$data){
            User::whereKey(auth()->id())->lockForUpdate()->firstOrFail();
            $current=EmployeeTaskRecurrence::where('project_id',(int)getSelectedTown())->lockForUpdate()->findOrFail($recurrence->id);
            abort_unless(EmployeeTask::canManageRecord(auth()->user(),$current),403,'Schedule is outside your task team.');
            abort_if($data['is_active']&&$current->next_run_at->isPast(),422,'Set a future next-run date before resuming this schedule.');
            $current->update(['is_active'=>(bool)$data['is_active']]);
        },3);
        $message=$data['is_active']?'Schedule resumed.':'Schedule paused.';
        return $request->expectsJson()?response()->json(['success'=>true,'message'=>$message]):back()->with('success',$message);
    }

    private function validateRule(Request $request): array
    {
        return $request->validate([
            'employee_profile_id'=>['required','integer',Rule::in(TaskTeamAccess::staff(auth()->user(),(int)getSelectedTown())->pluck('id')->all())],
            'title'=>['required','string','max:255'],
            'description'=>['nullable','string','max:5000'],
            'priority'=>['required',Rule::in(['low','medium','high','urgent'])],
            'repeat_every'=>['required','integer','between:1,365'],
            'repeat_unit'=>['required',Rule::in(['days','weeks','months'])],
            'next_run_at'=>['required','date','after:now'],
            'ends_at'=>['nullable','date','after_or_equal:next_run_at'],
            'due_after_days'=>['required','integer','between:0,365'],
        ]);
    }
}
