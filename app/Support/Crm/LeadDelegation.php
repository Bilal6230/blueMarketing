<?php
namespace App\Support\Crm;

use App\Models\Lead;
use App\Models\PendingUpdate;
use App\Models\User;
use App\Models\Work;
use App\Services\Communication\LeadApprovalNotifications;
use App\Services\Communication\LeadDelegationNotifications;
use App\Services\Communication\NotificationRealtime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LeadDelegation
{
    public const TYPE='crm_lead_delegation';

    // One existing workflow record per lead and grant. No permanent assignment is created.
    public static function rows(int $employee)
    {
        return PendingUpdate::query()->where('table_name',self::TYPE)->where('status','approved')
            ->where('new_values->employee_id',$employee)
            ->where('new_values->starts_at','<=',now()->format('Y-m-d H:i:s'))
            ->where('new_values->ends_at','>',now()->format('Y-m-d H:i:s'));
    }

    public static function active(User $actor,Lead $lead): array
    {
        if(!Schema::hasTable('pending_updates') || (int)$lead->is_active!==1
            || (int)$actor->project_id!==(int)$lead->project_id || !$actor->can('read lead')
            || !LeadApprovalNotifications::projectAccess($actor,(int)$lead->project_id))return [];
        return self::rows((int)$actor->id)->where('record_id',$lead->id)->get()->filter(function($row)use($lead){
            $source=User::find($row->submitted_by);
            return $source && (int)$lead->primary_owner_id===(int)$source->id
                && $lead->users()->where('users.id',$source->id)->exists()
                && $source->can('read lead') && LeadApprovalNotifications::projectAccess($source,(int)$lead->project_id)
                && (int)$row->new_values['project_id']===(int)$lead->project_id;
        })->all();
    }

    public static function allows(User $actor,Lead $lead,string $operation): bool
    {
        if(in_array($operation,['share','delete','approve','delegate'],true))return false;
        $permission=match($operation){
            'update','pipeline','follow_up'=>'update lead',
            'conversation'=>'create calllog','proposal'=>'read booking proposal',default=>'read lead',
        };
        if(!$actor->can($permission))return false;
        foreach(self::active($actor,$lead) as $row){
            $source=User::find($row->submitted_by);
            if($source && $source->can($permission) && LeadRecordAccess::permits($row->new_values['level'],$operation))return true;
        }
        return false;
    }

    public static function scope($query,int $employee)
    {
        // Legacy/test schemas without any monitor or delegation support
        // must retain the existing assignment filter only.
        $monitorColumn=Schema::hasColumn('leads','follow_id');
        $delegationTable=Schema::hasTable('pending_updates');
        if (!$monitorColumn && !$delegationTable) return $query->whereRelation('users','user_id',$employee);
        $actor=User::find($employee);
        $eligible=$actor && $actor->can('read lead') && LeadApprovalNotifications::projectAccess($actor,(int)$actor->project_id);
        $ids=[];
        if($eligible && Schema::hasTable('pending_updates')){
            foreach(self::rows($employee)->get() as $row){
                $lead=Lead::where('project_id',$actor->project_id)->where('is_active',1)->find($row->record_id);
                if($lead && self::allows($actor,$lead,'view'))$ids[]=$lead->id;
            }
        }
        $creatorColumn=Schema::hasColumn('leads','create_by');
        return $query->where(function($q)use($employee,$ids,$actor,$eligible,$monitorColumn,$creatorColumn){
            $q->whereRelation('users','user_id',$employee)->orWhereIn('leads.id',array_unique($ids));
            if($eligible && $monitorColumn){
                $q->orWhere(function($m)use($actor,$employee,$creatorColumn){
                    $m->where('leads.project_id',(int)$actor->project_id)
                        ->where('leads.is_active',1)->where('leads.follow_id',$employee);
                    // The legacy intake automatically fills follow_id with
                    // the creator. That default must not restore revoked access.
                    if($creatorColumn)$m->where(fn($q)=>$q->whereNull('leads.create_by')->orWhereColumn('leads.create_by','<>','leads.follow_id'));
                });
            }
            if($actor)ManagerObservation::appendScope($q,$actor,(int)$actor->project_id);
        });
    }

    public function grant(User $actor,int $project,array $input): array
    {
        abort_unless((int)$actor->project_id===$project && $actor->can('read lead')
            && $actor->can('update lead') && LeadApprovalNotifications::projectAccess($actor,$project),403);
        abort_unless(PrimaryLeadOwner::available() && Schema::hasTable('pending_updates'),503);
        $data=validator($input,[
            'employee_id'=>'required|integer|min:1','scope'=>'required|in:all,selected',
            'lead_ids'=>'required_if:scope,selected|array|max:500','lead_ids.*'=>'integer|min:1|distinct',
            'level'=>'required|in:observer,follow_up,conversation,proposal,full',
            'starts_at'=>'required|date_format:Y-m-d H:i:s','ends_at'=>'required|date_format:Y-m-d H:i:s|after:starts_at|after:now',
            'request_key'=>'required|uuid',
        ])->validate();
        $target=User::find($data['employee_id']);
        abort_unless($target && (int)$target->id!==(int)$actor->id && (int)$target->project_id===$project
            && $target->can('read lead') && LeadApprovalNotifications::projectAccess($target,$project),403);
        return DB::transaction(function()use($actor,$project,$target,$data){
            User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $prior=PendingUpdate::where('table_name',self::TYPE)->where('submitted_by',$actor->id)
                ->where('new_values->request_key',$data['request_key'])->get();
            if($prior->isNotEmpty()){
                abort_unless(($prior->first()->new_values['input']??null)===$data,409);
                return $prior->pluck('id')->all();
            }
            $query=Lead::where('project_id',$project)->where('is_active',1)->where('primary_owner_id',$actor->id)
                ->whereRelation('users','user_id',$actor->id);
            if($data['scope']==='selected')$query->whereIn('id',$data['lead_ids']);
            $leads=$query->orderBy('id')->lockForUpdate()->get();
            abort_if($leads->isEmpty() || ($data['scope']==='selected' && $leads->count()!==count($data['lead_ids'])),403,'Only your active owned leads can be delegated.');
            $ids=[];
            foreach($leads as $lead){
                $row=PendingUpdate::create(['table_name'=>self::TYPE,'record_id'=>$lead->id,'submitted_by'=>$actor->id,
                    'status'=>'approved','approved_by'=>$actor->id,'old_values'=>['owner_id'=>$actor->id],
                    'new_values'=>$data+['project_id'=>$project,'input'=>$data]]);
                $ids[]=$row->id;
                Work::create(['lead_id'=>$lead->id,'user_id'=>$actor->id,'type'=>1,'comment'=>'Delegation #'.$row->id.' granted to employee #'.$target->id]);
                app(LeadDelegationNotifications::class)->record($row,$lead,'granted');
            }
            app(NotificationRealtime::class)->leadChanged($project,[(int)$actor->id,(int)$target->id]);
            return $ids;
        },3);
    }

    public function revoke(User $actor,int $project,int $id): void
    {
        abort_unless(LeadApprovalNotifications::projectAccess($actor,$project) && $actor->can('read lead'),403);
        DB::transaction(function()use($actor,$project,$id){
            $candidate=PendingUpdate::where('table_name',self::TYPE)->where('submitted_by',$actor->id)->findOrFail($id);
            $lead=Lead::where('project_id',$project)->lockForUpdate()->findOrFail($candidate->record_id);
            $row=PendingUpdate::where('table_name',self::TYPE)->lockForUpdate()->findOrFail($id);
            abort_unless((int)$row->submitted_by===(int)$actor->id && (int)$row->new_values['project_id']===$project,403);
            if($row->status==='rejected')return;
            abort_unless($row->status==='approved',409);
            $row->update(['status'=>'rejected']);
            Work::create(['lead_id'=>$lead->id,'user_id'=>$actor->id,'type'=>1,'comment'=>'Delegation #'.$row->id.' revoked.']);
            app(LeadDelegationNotifications::class)->record($row,$lead,'revoked');
            app(NotificationRealtime::class)->leadChanged($project,[(int)$actor->id,(int)$row->new_values['employee_id']]);
        },3);
    }
}
