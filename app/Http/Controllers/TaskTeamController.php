<?php

namespace App\Http\Controllers;

use App\Models\EmployeeProfile;
use App\Models\PendingUpdate;
use App\Models\Project;
use App\Models\User;
use App\Support\Crm\TaskTeamAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TaskTeamController extends Controller
{
    private function project(Request $request): int
    {
        $actor=$request->user();$project=(int)getSelectedTown();
        abort_unless(TaskTeamAccess::isAdmin($actor) && $actor->can('read employee task') && $actor->can('update employee task')
            && TaskTeamAccess::projectAllowed($actor,$project),403,'Task teams may only be managed by an authorized administrator.');
        return $project;
    }

    public function index(Request $request)
    {
        $project=$this->project($request);
        $managers=User::where('project_id',$project)->where('status_id',1)->orderBy('name')->get()->filter(
            fn($user)=>!TaskTeamAccess::isAdmin($user)&&$user->can('read employee task'))->values();
        $staff=EmployeeProfile::where('project_id',$project)->where('is_active',true)->orderBy('name')->get(['id','name','employee_code','user_id']);
        $ownProfiles=$staff->whereNotNull('user_id')->groupBy('user_id');
        $grants=PendingUpdate::where('table_name',TaskTeamAccess::TYPE)->where('record_id',$project)->where('status','approved')->get();
        return response()->json(['managers'=>$managers->map(fn($u)=>['id'=>$u->id,'name'=>$u->name,
                'own_profile_ids'=>$ownProfiles->get($u->id,collect())->pluck('id')->values()->all()]),
            'employees'=>$staff->map(fn($profile)=>$profile->only(['id','name','employee_code'])),'teams'=>$grants->filter(fn($g)=>(int)($g->new_values['project_id']??0)===$project)
                ->map(fn($g)=>['manager_id'=>$g->new_values['manager_id'],'employee_profile_ids'=>$g->new_values['employee_profile_ids']])->values()]);
    }

    /** Replace the administrator's explicit team; empty selection revokes access. No schema changes. */
    public function store(Request $request)
    {
        $project=$this->project($request);
        $input=$request->validate(['manager_id'=>'required|integer|min:1','employee_profile_ids'=>'nullable|array|max:500',
            'employee_profile_ids.*'=>'integer|min:1|distinct']);
        $ids=array_map('intval',$input['employee_profile_ids']??[]);sort($ids);
        DB::transaction(function()use($project,$request,$input,$ids){
            $manager=User::where('project_id',$project)->where('status_id',1)->lockForUpdate()->findOrFail($input['manager_id']);
            abort_unless(!TaskTeamAccess::isAdmin($manager)&&$manager->can('read employee task'),422,'Select an active non-admin manager with Employee Task Read permission.');
            if ($ids) {
                $selected=EmployeeProfile::where('project_id',$project)->where('is_active',true)->whereIn('id',$ids)
                    ->orderBy('id')->lockForUpdate()->get(['id','user_id']);
                if ($selected->count()!==count($ids))
                    throw ValidationException::withMessages(['employee_profile_ids'=>'Select active employees from this project only.']);
                if ($selected->contains(fn($profile)=>(int)$profile->user_id===(int)$manager->id))
                    throw ValidationException::withMessages(['employee_profile_ids'=>'A manager cannot be a member of their own monitored task team.']);
            }
            $existing=PendingUpdate::where('table_name',TaskTeamAccess::TYPE)->where('record_id',$project)->where('status','approved')
                ->where('new_values->manager_id',(int)$manager->id)->lockForUpdate()->get();
            $old=$existing->flatMap(fn($row)=>$row->new_values['employee_profile_ids']??[])->unique()->sort()->values()->all();
            if ($old===$ids) return;
            foreach ($existing as $row) {
                $row->update(['status'=>'rejected','approved_by'=>$request->user()->id]);
            }
            if ($ids) PendingUpdate::create(['table_name'=>TaskTeamAccess::TYPE,'record_id'=>$project,'status'=>'approved',
                'submitted_by'=>$request->user()->id,'approved_by'=>$request->user()->id,'old_values'=>['employee_profile_ids'=>$old],
                'new_values'=>['project_id'=>$project,'manager_id'=>(int)$manager->id,'employee_profile_ids'=>$ids]]);
            DB::afterCommit(function()use($manager,$project){
                $realtime=app(\App\Services\Communication\NotificationRealtime::class);
                $realtime->taskChanged($project,[(int)$manager->id]);
                $realtime->recurrenceChanged($project,[(int)$manager->id]);
                $realtime->changed($manager,false);
            });
        },3);
        return response()->json(['success'=>true,'message'=>$ids?'Task team saved.':'Task team access revoked.']);
    }
}
