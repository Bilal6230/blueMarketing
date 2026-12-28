<?php

namespace App\Support\Crm;

use App\Models\EmployeeProfile;
use App\Models\PendingUpdate;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

/** Explicit administrator-configured task teams; CRM observation grants never confer task access. */
final class TaskTeamAccess
{
    public const TYPE = 'employee_task_team';

    public static function isAdmin(User $actor): bool
    {
        return $actor->hasAnyRole(['superadmin','super-admin','admin']);
    }

    public static function projectAllowed(User $actor,int $project): bool
    {
        return $project>0 && (int)$actor->status_id===1 && $actor->deleted_at===null
            && ($actor->hasAnyRole(['superadmin','super-admin'])||(int)$actor->project_id===$project)
            && Project::whereKey($project)->where('is_active',true)->exists();
    }

    public static function profileIds(User $actor, int $project): array
    {
        if ((int)$actor->project_id !== $project || !$actor->can('read employee task') || !Schema::hasTable('pending_updates')) return [];
        // Read-only HTTP requests can reuse the same scope while rendering
        // many task rows. Mutations and background work always re-read grants.
        $request=request();
        $key='task-team-profile-ids:'.$actor->id.':'.$project;
        $cacheable=!app()->runningInConsole() && $request->isMethod('GET');
        if ($cacheable && $request->attributes->has($key)) return $request->attributes->get($key);
        $ids=[];
        foreach (PendingUpdate::where('table_name',self::TYPE)->where('record_id',$project)
            ->where('status','approved')->where('new_values->manager_id',(int)$actor->id)->get() as $grant) {
            $values=$grant->new_values;
            if ((int)($values['project_id']??0)===$project)
                $ids=array_merge($ids,array_filter($values['employee_profile_ids']??[],fn($n)=>is_int($n)&&$n>0));
        }
        $ids=$ids?EmployeeProfile::where('project_id',$project)->where('is_active',true)
            ->whereIn('id',array_unique($ids))
            // A stale self-grant is not an independent authority grant. Own task
            // visibility continues through assignedToUser, not team management.
            ->where(fn($q)=>$q->whereNull('user_id')->orWhere('user_id','!=',(int)$actor->id))->pluck('id')->map(fn($id)=>(int)$id)->all():[];
        if ($cacheable) $request->attributes->set($key,$ids);
        return $ids;
    }

    public static function teamUsers(User $actor,int $project): array
    {
        return self::usersForProfiles($project,self::profileIds($actor,$project));
    }

    private static function usersForProfiles(int $project,array $ids): array
    {
        if (!$ids) return [];
        return User::where('project_id',$project)->where('status_id',1)
            ->whereIn('id',EmployeeProfile::where('project_id',$project)->whereIn('id',$ids)->select('user_id'))
            ->pluck('id')->map(fn($id)=>(int)$id)->all();
    }

    /** Restrict source records even when a crafted legacy task has an inconsistent profile. */
    public static function appendTeam($query,User $actor,int $project,string $table): void
    {
        $ids=self::profileIds($actor,$project);
        if (!$ids) return;
        $users=self::usersForProfiles($project,$ids);
        $query->orWhere(function($q)use($ids,$users,$table){
            $q->whereIn($table.'.employee_profile_id',$ids);
            if ($users) $q->orWhere(fn($legacy)=>$legacy->whereNull($table.'.employee_profile_id')->whereIn($table.'.assigned_to',$users));
        });
    }

    public static function mayManage(User $actor,object $task): bool
    {
        $project=(int)$task->project_id;
        if (self::isAdmin($actor)) return $actor->hasAnyRole(['superadmin','super-admin'])||(int)$actor->project_id===$project;
        $ids=self::profileIds($actor,$project);
        if ($task->employee_profile_id) return in_array((int)$task->employee_profile_id,$ids,true);
        return in_array((int)$task->assigned_to,self::usersForProfiles($project,$ids),true);
    }

    public static function staff(User $actor,int $project)
    {
        $q=EmployeeProfile::where('project_id',$project)->where('is_active',true);
        if ($actor->hasAnyRole(['superadmin','super-admin'])) return $q;
        if ((int)$actor->project_id!==$project) return $q->whereRaw('1=0');
        return self::isAdmin($actor)?$q:$q->where(fn($where)=>$where
            ->where('user_id',(int)$actor->id)->orWhereIn('id',self::profileIds($actor,$project)));
    }
}
