<?php
namespace App\Support\Crm;

use App\Models\User;
use App\Models\Lead;
use App\Models\EmployeeTask;
use App\Models\PendingUpdate;
use App\Services\Communication\LeadApprovalNotifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class RoleDashboards
{
    public const LABELS=['sales'=>'Sales','creative'=>'Creative','media_buyer'=>'Media Buyer','operations'=>'Operations','management'=>'Management'];
    public static function profiles(array $roles,string $department,bool $manager): array
    {
        $names=array_map(fn($v)=>str_replace([' ','-'],'_',strtolower(trim($v))),array_merge($roles,[$department]));
        $result=['sales'];
        foreach(['creative','media_buyer','operations'] as $key)if(in_array($key,$names,true))$result[]=$key;
        if($manager)$result=array_keys(self::LABELS);
        return $result;
    }

    public function data(User $actor,int $project): array
    {
        abort_unless($actor->can('read lead')&&LeadApprovalNotifications::projectAccess($actor,$project),403);
        $manager=$actor->hasAnyRole(['admin','superadmin','super-admin']);
        $profiles=self::profiles($actor->getRoleNames()->all(),(string)$actor->department,$manager);
        $scope=app(CustomerProfile::class)->scope($actor,$project);
        $ids=[];
        foreach($scope->lazyById(200) as $lead)if(LeadRecordAccess::allows($actor,$lead,'view'))$ids[]=(int)$lead->id;
        $leads=Lead::where('project_id',$project)->where('is_active',1)->whereIntegerInRaw('id',$ids);
        $today=now()->toDateString();
        $sales=['Authorized leads'=>(clone $leads)->count(),'Closed Won'=>(clone $leads)->where('crm_stage','closed_won')->count(),
            'Closed Lost'=>(clone $leads)->where('crm_stage','closed_lost')->count()];
        $taskMetrics=null;
        if($actor->can('read employee task')&&Schema::hasTable('employee_tasks')){
            $canManage=$actor->can('create employee task')||$actor->can('update employee task')||$actor->can('delete employee task')||$actor->hasRole('superadmin');
            $tasks=EmployeeTask::where('project_id',$project)->when(!$canManage,fn($q)=>$q->where(fn($x)=>$x->where('assigned_to',$actor->id)->orWhereHas('staffAssignee',fn($staff)=>$staff->where('user_id',$actor->id))));
            $open=(clone $tasks)->whereNotIn('status',['completed','cancelled']);
            $taskMetrics=['Open tasks'=>(clone $open)->count(),'Due today'=>(clone $open)->whereDate('due_date',$today)->count(),
                'Overdue tasks'=>(clone $open)->whereDate('due_date','<',$today)->count(),
                'In progress'=>(clone $open)->where('status','in_progress')->count(),'Completed tasks'=>(clone $tasks)->where('status','completed')->count()];
        }
        $delivery=null;
        if(Schema::hasTable('agency_projects')){
            $q=DB::table('agency_projects')->where('project_id',$project)->whereIntegerInRaw('lead_id',$ids);
            $delivery=['Active delivery projects'=>(clone $q)->where('status','<>','completed')->count(),
                'Delivery overdue'=>(clone $q)->where('status','<>','completed')->whereDate('due_date','<',$today)->count(),
                'In review'=>(clone $q)->whereIn('status',['internal_review','client_review','approval'])->count()];
        }
        $approvals=null;
        if(app(SalesPipeline::class)->mayApprove($actor,$project)){
            $approvals=0;
            foreach(PendingUpdate::where('table_name',SalesPipeline::REQUEST)->where('status','pending')->whereIntegerInRaw('record_id',$ids)->where('submitted_by','<>',$actor->id)->lazyById(200) as $pending){
                if((int)($pending->new_values['project_id']??0)!==$project)continue;
                $lead=(clone $leads)->find($pending->record_id);
                if($lead&&LeadRecordAccess::allows($actor,$lead,'pipeline'))++$approvals;
            }
        }
        $out=[];
        foreach($profiles as $profile){
            $widgets=match($profile){
                'sales'=>$sales,
                'management'=>$sales+($taskMetrics??[])+($delivery??[]),
                'operations'=>($taskMetrics??[])+($delivery??[]),
                default=>$taskMetrics??[],
            };
            if(in_array($profile,['sales','management','operations'],true)&&$approvals!==null)$widgets['Pending closure approvals']=$approvals;
            $out[$profile]=$widgets;
        }
        return $out;
    }
}
