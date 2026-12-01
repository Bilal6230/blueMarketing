<?php

namespace App\Http\Controllers;

use App\Models\EmployeeTaskRecurrence;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class TaskRecurrenceController extends Controller
{
    private function authorizeManager(): void
    {
        abort_unless(auth()->user()->hasAnyRole(['superadmin','super-admin'])
            || auth()->user()->can('create employee task')
            || auth()->user()->can('update employee task'),403);
        abort_unless((int)getSelectedTown()>0,400);
    }

    public function index()
    {
        $this->authorizeManager();
        $project=(int)getSelectedTown();
        return view('admin.employee-tasks.recurrences',[
            'title'=>'Task Name & Repeat Setting',
            'rules'=>EmployeeTaskRecurrence::with('assignee:id,name')
                ->where('project_id',$project)->orderByDesc('id')->paginate(25),
            'employees'=>User::where('project_id',$project)->where('status_id',1)
                ->orderBy('name')->get(['id','name']),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeManager();
        $data=$this->validateRule($request);
        $data['project_id']=(int)getSelectedTown();
        $data['created_by']=auth()->id();
        $data['is_active']=true;
        EmployeeTaskRecurrence::create($data);
        return redirect()->route('employee-task-recurrences.index')->with('success','Repeat task schedule created.');
    }

    public function update(Request $request, EmployeeTaskRecurrence $recurrence)
    {
        $this->authorizeManager();
        abort_unless((int)$recurrence->project_id===(int)getSelectedTown(),404);
        abort_unless(auth()->user()->hasAnyRole(['superadmin','super-admin'])
            || auth()->user()->can('update employee task'),403);
        $recurrence->update($this->validateRule($request));
        return back()->with('success','Repeat task schedule updated.');
    }

    public function toggle(Request $request, EmployeeTaskRecurrence $recurrence)
    {
        $this->authorizeManager();
        abort_unless((int)$recurrence->project_id===(int)getSelectedTown(),404);
        abort_unless(auth()->user()->hasAnyRole(['superadmin','super-admin'])
            || auth()->user()->can('update employee task'),403);
        $data=$request->validate(['is_active'=>['required','boolean']]);
        if($data['is_active'] && $recurrence->next_run_at->isPast()) {
            return back()->withErrors(['next_run_at'=>'Set a future next-run date before resuming this schedule.']);
        }
        $recurrence->update(['is_active'=>(bool)$data['is_active']]);
        return back()->with('success',$data['is_active']?'Schedule resumed.':'Schedule paused.');
    }

    private function validateRule(Request $request): array
    {
        return $request->validate([
            'assigned_to'=>['required','integer',Rule::exists('users','id')->where(
                fn($q)=>$q->where('project_id',(int)getSelectedTown())->where('status_id',1)
            )],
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
