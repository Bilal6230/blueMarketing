<?php
namespace App\Support\Crm;

use App\Models\Lead;
use App\Models\PendingUpdate;
use App\Models\User;
use App\Models\Work;
use App\Services\Communication\LeadApprovalNotifications;
use App\Services\Communication\LeadAccessRequestNotifications;
use App\Services\Communication\NotificationRealtime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LeadAccessRequest
{
    public const TYPE='crm_access_request';
    public const TYPES=['observation','joint','transfer'];

    public static function eligible(User $actor,int $project): bool
    {
        return (int)$actor->project_id===$project && LeadApprovalNotifications::projectAccess($actor,$project)
            && $actor->can('read lead') && $actor->can('lead search');
    }

    public static function mayDecide(User $actor,PendingUpdate $pending,Lead $lead): bool
    {
        return $pending->table_name===self::TYPE && (int)$pending->record_id===(int)$lead->id
            && (int)($pending->new_values['project_id']??0)===(int)$lead->project_id
            && (int)$lead->is_active===1 && (int)$pending->submitted_by!==(int)$actor->id
            && $actor->hasAnyRole(['admin','superadmin','super-admin'])
            && $actor->can('read lead') && LeadApprovalNotifications::mayApprove($actor,(int)$lead->project_id)
            && !ManagerObservation::observationOnly($actor,$lead)
            && !in_array(LeadRecordAccess::level($actor,$lead),['observer','follow_up','conversation','proposal'],true);
    }

    private static function schema(): void
    {
        abort_unless(PrimaryLeadOwner::available() && Schema::hasColumns('lead_user',['crm_access_level','deleted_at']),503,'CRM access and ownership migrations required.');
    }

    public function submit(User $actor,int $project,int $id,array $input): PendingUpdate
    {
        abort_unless(self::eligible($actor,$project),403);
        self::schema();
        $data=validator($input,[
            'request_type'=>'required|in:observation,joint,transfer',
            'reason'=>'required|string|min:3|max:1000',
            'request_key'=>'required|uuid',
        ])->validate();
        $data['reason']=trim($data['reason']);
        validator($data,['reason'=>'required|string|min:3|max:1000'])->validate();
        return DB::transaction(function()use($actor,$project,$id,$data){
            $lead=Lead::where('project_id',$project)->where('is_active',1)->lockForUpdate()->findOrFail($id);
            $previous=PendingUpdate::where('table_name',self::TYPE)->where('record_id',$id)
                ->where('submitted_by',$actor->id)->where('new_values->request_key',$data['request_key'])->first();
            if($previous){
                abort_unless(($previous->new_values['request_type']??null)===$data['request_type']
                    && ($previous->new_values['reason']??null)===$data['reason'],409,'Request key already used.');
                return $previous;
            }
            $level=LeadRecordAccess::level($actor,$lead);
            abort_if($level==='owner',409,'You are already the primary owner.');
            abort_if($data['request_type']==='observation'&&$level!==null,409,'You already have access.');
            abort_if($data['request_type']==='joint'&&$level==='full',409,'You already have full access.');
            $existing=PendingUpdate::where('table_name',self::TYPE)->where('record_id',$id)
                ->where('submitted_by',$actor->id)->where('status','pending')->first();
            abort_if($existing,409,'An access request is already pending.');
            $pending=PendingUpdate::create(['table_name'=>self::TYPE,'record_id'=>$id,'submitted_by'=>$actor->id,
                'old_values'=>['owner_id'=>$lead->primary_owner_id,'access_level'=>$level],
                'new_values'=>$data+['project_id'=>$project],'status'=>'pending']);
            Work::create(['lead_id'=>$id,'user_id'=>$actor->id,'type'=>1,
                'comment'=>'CRM access request #'.$pending->id.' submitted ('.$data['request_type'].').']);
            app(LeadAccessRequestNotifications::class)->record($pending,$lead,'request');
            return $pending;
        },3);
    }

    public function decide(User $actor,int $project,int $pendingId,string $decision,array $input): PendingUpdate
    {
        self::schema();
        abort_unless(in_array($decision,['approved','rejected'],true),422);
        $data=validator($input,['decision_reason'=>'required|string|min:3|max:1000'])->validate();
        $reason=trim($data['decision_reason']);
        validator(['decision_reason'=>$reason],['decision_reason'=>'required|string|min:3|max:1000'])->validate();
        return DB::transaction(function()use($actor,$project,$pendingId,$decision,$reason){
            $candidate=PendingUpdate::where('table_name',self::TYPE)->findOrFail($pendingId);
            // Lock lead first in every typed request/decision path.
            $lead=Lead::where('project_id',$project)->where('is_active',1)->lockForUpdate()->findOrFail($candidate->record_id);
            $pending=PendingUpdate::where('table_name',self::TYPE)->lockForUpdate()->findOrFail($pendingId);
            if($pending->status===$decision && (int)$pending->approved_by===(int)$actor->id
                && (int)$pending->new_values['project_id']===$project && $actor->can('read lead')
                && $actor->hasAnyRole(['admin','superadmin','super-admin'])
                && LeadApprovalNotifications::mayApprove($actor,$project))return $pending;
            abort_unless(self::mayDecide($actor,$pending,$lead),403);
            if($pending->status===$decision)return $pending;
            abort_unless($pending->status==='pending',409,'Request already decided.');
            $target=User::find($pending->submitted_by);
            $type=$pending->new_values['request_type']??null;
            abort_unless(in_array($type,self::TYPES,true),409);
            $oldOwner=$lead->primary_owner_id;
            if($decision==='approved'){
                abort_unless($target && self::eligible($target,$project),409,'Requester is no longer eligible.');
                abort_unless((string)$oldOwner===(string)($pending->old_values['owner_id']??null)
                    && LeadRecordAccess::level($target,$lead)===($pending->old_values['access_level']??null),409,'Ownership or access changed. Reject this stale request.');
                $level=$type==='observation'?'observer':'full';
                $lead->users()->syncWithoutDetaching([(int)$target->id=>['crm_access_level'=>$level]]);
                if($type==='transfer'){
                    // Preserve the old owner's assignment/history, but remove operational authority.
                    if($oldOwner!==null && (int)$oldOwner!==(int)$target->id
                        && $lead->users()->where('users.id',$oldOwner)->exists()){
                        $lead->users()->updateExistingPivot($oldOwner,['crm_access_level'=>'observer']);
                    }
                    app(LeadSla::class)->end($lead,'transferred');
                    $lead->forceFill(['primary_owner_id'=>$target->id])->save();
                    app(LeadSla::class)->start($lead,$actor);
                }
            }
            $values=$pending->new_values;
            $values['decision_reason']=$reason;
            $values['decided_owner_id']=$lead->primary_owner_id;
            $pending->update(['status'=>$decision,'approved_by'=>$actor->id,'new_values'=>$values]);
            Work::create(['lead_id'=>$lead->id,'user_id'=>$actor->id,'type'=>1,
                'comment'=>'CRM access request #'.$pending->id.' '.$decision.' ('.$type.') for '.($target?->name ?? 'Archived employee').' (#'.$pending->submitted_by.').']);
            app(LeadAccessRequestNotifications::class)->record($pending,$lead,$decision);
            app(NotificationRealtime::class)->leadChanged($project,array_values(array_unique(array_merge(
                $lead->users()->pluck('users.id')->map(fn($v)=>(int)$v)->all(),
                [(int)$pending->submitted_by,(int)$actor->id,(int)$oldOwner]))));
            return $pending;
        },3);
    }
}
