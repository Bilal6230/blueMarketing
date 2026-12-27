<?php
namespace App\Support\Crm;

use App\Models\Lead;
use App\Models\User;
use App\Models\Work;
use App\Services\Communication\LeadApprovalNotifications;
use App\Services\Communication\NotificationRealtime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class LeadRecordAccess
{
    public const LEVELS=['observer','follow_up','conversation','proposal','full'];
    private const OPERATIONS=[
        'observer'=>['view'],
        'follow_up'=>['view','follow_up'],
        'conversation'=>['view','conversation'],
        'proposal'=>['view','proposal'],
        'full'=>['view','follow_up','conversation','proposal','update','pipeline'],
    ];

    public static function permits(string $level,string $operation): bool
    {
        return in_array($operation,self::OPERATIONS[$level]??[],true);
    }

    public static function isAssignedMonitor(User $actor,Lead $lead): bool
    {
        // The legacy default self-monitor marker is not an independent grant.
        return (int)$lead->is_active===1 && (int)$lead->follow_id===(int)$actor->id
            && (int)$lead->create_by!==(int)$actor->id
            && $actor->can('read lead') && LeadApprovalNotifications::projectAccess($actor,(int)$lead->project_id);
    }

    public static function level(User $actor,Lead $lead): ?string
    {
        if (!$lead->users()->where('users.id',$actor->id)->exists()) return self::isAssignedMonitor($actor,$lead)?'observer':null;
        if ((int)$lead->primary_owner_id===(int)$actor->id) return 'owner';
        return Schema::hasColumn('lead_user','crm_access_level')
            ? ($lead->users()->where('users.id',$actor->id)->value('lead_user.crm_access_level') ?? 'full') : 'full';
    }

    public static function allows(User $actor,Lead $lead,string $operation): bool
    {
        if (!LeadApprovalNotifications::projectAccess($actor,(int)$lead->project_id)) return false;
        if ($actor->hasRole('superadmin')) return in_array($operation,['view','follow_up','conversation','proposal','update','pipeline','share','delete'],true);
        if (!$actor->can('read lead')) return false;
        $level=self::level($actor,$lead);
        if ($level===null && !$actor->hasRole('superadmin')) return LeadDelegation::allows($actor,$lead,$operation)
            || ($operation==='view' && ManagerObservation::allows($actor,$lead));
        if ($level!==null && !in_array($level,['owner','full'],true)) return self::permits($level,$operation);
        $admin=$actor->hasAnyRole(['admin','superadmin','super-admin']);
        if ($operation==='share') return ($level==='owner'||($admin&&($level!==null||$actor->hasRole('superadmin'))))
            && LeadApprovalNotifications::mayApprove($actor,(int)$lead->project_id);
        if ($operation==='delete') {
            // Preserve the pre-CRM-012 delete permission for unclassified legacy assignments only.
            // Explicit collaborators still cannot delete, even with the global permission.
            if (!$actor->can('delete lead')) return false;
            if ($level==='owner'||($admin&&($level!==null||$actor->hasRole('superadmin')))) return true;
            return $level==='full' && (!Schema::hasColumn('lead_user','crm_access_level')
                || $lead->users()->where('users.id',$actor->id)->wherePivotNull('crm_access_level')->exists());
        }
        if ($level==='owner'||$actor->hasRole('superadmin')) return true;
        return $level!==null && self::permits($level,$operation);
    }

    public static function require(User $actor,Lead $lead,string $operation): void
    {
        abort_unless(self::allows($actor,$lead,$operation),403,'Lead record permission denied.');
    }

    public static function capabilities(User $actor,Lead $lead): array
    {
        $out=[];
        foreach (['view','follow_up','conversation','proposal','update','pipeline','share','delete'] as $operation) {
            $permission=match($operation){
                'follow_up','pipeline','update'=>'update lead',
                'conversation'=>'create calllog',
                'proposal'=>'read booking proposal',
                'delete'=>'delete lead',
                default=>'read lead',
            };
            $out[$operation]=$actor->can($permission)&&self::allows($actor,$lead,$operation);
        }
        return $out;
    }

    public static function assignments(Lead $lead): array
    {
        return $lead->users()->get()->map(fn(User $u)=>['id'=>(int)$u->id,'name'=>$u->name,'level'=>self::level($u,$lead)])->all();
    }

    // Existing booking-only staff retain their separate ERP authority; CRM actors must pass record scope.
    public static function requireProposal(User $actor,Lead $lead): void
    {
        if ($actor->can('read lead') || self::level($actor,$lead)!==null) self::require($actor,$lead,'proposal');
    }

    public static function change(User $actor,int $project,int $leadId,array $data): array
    {
        abort_unless(Schema::hasColumn('lead_user','crm_access_level'),503,'CRM access migration required.');
        abort_unless(Schema::hasColumn('lead_user','deleted_at'),503,'Assignment archive migration required.');
        $data=validator($data,[
            'employee_id'=>'required|integer|min:1',
            'level'=>'required|in:observer,follow_up,conversation,proposal,full,revoke',
        ])->validate();
        return DB::transaction(function()use($actor,$project,$leadId,$data){
            $lead=Lead::where('project_id',$project)->where('is_active',1)->lockForUpdate()->findOrFail($leadId);
            self::require($actor,$lead,'share');
            $id=(int)$data['employee_id'];$level=$data['level'];
            abort_if($id===(int)$actor->id||$id===(int)$lead->primary_owner_id,403,'Primary owner and own access cannot be changed here.');
            $employee=User::find($id);
            if (!$employee||($level!=='revoke'&&(!LeadApprovalNotifications::projectAccess($employee,$project)
                ||(int)$employee->project_id!==$project||!$employee->can('read lead'))))
                throw ValidationException::withMessages(['employee_id'=>'Select an active employee with lead access in this project.']);
            $old=self::level($employee,$lead);
            if ($level==='revoke') {
                if (self::isAssignedMonitor($employee,$lead) && !$lead->users()->where('users.id',$id)->exists()) {
                    throw ValidationException::withMessages(['employee_id'=>'Change Monitoring By in the lead editor to remove the assigned monitor.']);
                }
                if ($old===null) return self::assignments($lead);
                $lead->users()->detach([$id]);
            } else {
                if ($old===$level) return self::assignments($lead);
                $lead->users()->syncWithoutDetaching([$id=>['crm_access_level'=>$level]]);
            }
            Work::create(['lead_id'=>$lead->id,'user_id'=>$actor->id,'type'=>1,
                'comment'=>'CRM access for employee #'.$id.' ('.$employee->name.'): '.($old??'none').' -> '.$level]);
            app(NotificationRealtime::class)->leadChanged($project,array_values(array_unique(array_merge(
                $lead->users()->pluck('users.id')->map(fn($v)=>(int)$v)->all(),[$id,(int)$actor->id]))));
            return self::assignments($lead);
        },3);
    }
}
