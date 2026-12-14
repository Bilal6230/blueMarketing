<?php
namespace App\Support\Crm;

use App\Models\Lead;
use App\Models\PendingUpdate;
use App\Models\User;
use App\Models\Work;
use App\Services\Communication\LeadApprovalNotifications;
use App\Services\Communication\LeadDiscontinueNotifications;
use App\Services\Communication\NotificationRealtime;
use Illuminate\Support\Facades\DB;

final class LeadDiscontinue
{
    public const TYPE='crm_discontinue';

    public static function manager(User $actor,int $project): bool
    {
        return LeadApprovalNotifications::projectAccess($actor,$project)
            && ($actor->hasRole('superadmin') || ($actor->can('read lead') && $actor->can('update lead')
            && LeadApprovalNotifications::mayApprove($actor,$project)));
    }

    public static function mayDecide(User $actor,PendingUpdate $row,Lead $lead): bool
    {
        return $row->table_name===self::TYPE && (int)$row->record_id===(int)$lead->id
            && (int)($row->new_values['project_id']??0)===(int)$lead->project_id
            && self::manager($actor,(int)$lead->project_id)
            && ($actor->hasRole('superadmin') || ((int)$row->submitted_by!==(int)$actor->id
                && !ManagerObservation::observationOnly($actor,$lead)
                && !in_array(LeadRecordAccess::level($actor,$lead),['observer','follow_up','conversation','proposal'],true)));
    }

    public function submit(User $actor,int $project,array $input): array
    {
        abort_unless($actor->can('delete lead') && $actor->can('read lead')
            && LeadApprovalNotifications::projectAccess($actor,$project),403);
        $data=validator($input,[
            'lead_ids'=>'required|array|min:1|max:100','lead_ids.*'=>'required|integer|min:1|distinct',
            'reason'=>'required|string|min:3|max:250','remarks'=>'required|string|min:3|max:1000',
            'request_key'=>'required|uuid',
        ])->validate();
        foreach(['reason','remarks'] as $key)$data[$key]=trim($data[$key]);
        validator($data,['reason'=>'required|string|min:3|max:250','remarks'=>'required|string|min:3|max:1000'])->validate();
        $ids=array_map('intval',$data['lead_ids']);sort($ids);$data['lead_ids']=$ids;
        return DB::transaction(function()use($actor,$project,$data,$ids){
            User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            $leads=Lead::where('project_id',$project)->whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get();
            abort_unless($leads->count()===count($ids),404);
            $prior=PendingUpdate::where('table_name',self::TYPE)->where('submitted_by',$actor->id)
                ->where('new_values->request_key',$data['request_key'])->get();
            if($prior->isNotEmpty()){
                abort_unless($prior->count()===count($ids) && ($prior->first()->new_values['input']??null)===$data
                    && (int)$prior->first()->new_values['project_id']===$project,409);
                return $prior->pluck('id')->all();
            }
            $out=[];
            foreach($leads as $lead){
                abort_unless((int)$lead->is_active===1 && LeadRecordAccess::allows($actor,$lead,'delete'),403);
                abort_if(PendingUpdate::where('table_name',self::TYPE)->where('record_id',$lead->id)->where('status','pending')->exists(),409,'Discontinue approval already pending.');
                $row=PendingUpdate::create(['table_name'=>self::TYPE,'record_id'=>$lead->id,'submitted_by'=>$actor->id,
                    'status'=>'pending','old_values'=>['is_active'=>1,'owner_id'=>$lead->primary_owner_id],
                    'new_values'=>['project_id'=>$project,'request_key'=>$data['request_key'],'reason'=>$data['reason'],'remarks'=>$data['remarks'],'input'=>$data]]);
                $out[]=$row->id;
                Work::create(['lead_id'=>$lead->id,'user_id'=>$actor->id,'type'=>1,'comment'=>'Discontinue request #'.$row->id.' submitted.']);
                app(LeadDiscontinueNotifications::class)->record($row,$lead,'request');
            }
            return $out;
        },3);
    }

    public function decide(User $actor,int $project,int $id,string $decision,array $input): void
    {
        abort_unless(in_array($decision,['approved','rejected'],true),422);
        $reason=trim(validator($input,['decision_reason'=>'required|string|min:3|max:1000'])->validate()['decision_reason']);
        validator(['reason'=>$reason],['reason'=>'required|string|min:3|max:1000'])->validate();
        DB::transaction(function()use($actor,$project,$id,$decision,$reason){
            $candidate=PendingUpdate::where('table_name',self::TYPE)->findOrFail($id);
            $lead=Lead::where('project_id',$project)->lockForUpdate()->findOrFail($candidate->record_id);
            $row=PendingUpdate::where('table_name',self::TYPE)->lockForUpdate()->findOrFail($id);
            abort_unless(self::mayDecide($actor,$row,$lead),403);
            if($row->status===$decision)return;
            abort_unless($row->status==='pending' && (int)$lead->is_active===1,409);
            if($decision==='approved'){
                abort_unless((string)$lead->primary_owner_id===(string)($row->old_values['owner_id']??null),409,'Owner changed; reject stale request.');
                app(LeadSla::class)->end($lead,'discontinued');
                $lead->setCrmLifecycleState(false);
            }
            $values=$row->new_values;$values['decision_reason']=$reason;
            $row->update(['status'=>$decision,'approved_by'=>$actor->id,'new_values'=>$values]);
            Work::create(['lead_id'=>$lead->id,'user_id'=>$actor->id,'type'=>1,'comment'=>'Discontinue request #'.$id.' '.$decision.'.']);
            app(LeadDiscontinueNotifications::class)->record($row,$lead,$decision);
        },3);
    }

    public function reopen(User $actor,int $project,int $id,array $input): void
    {
        abort_unless(self::manager($actor,$project),403);
        $reason=trim(validator($input,['reason'=>'required|string|min:3|max:1000'])->validate()['reason']);
        validator(['reason'=>$reason],['reason'=>'required|string|min:3|max:1000'])->validate();
        DB::transaction(function()use($actor,$project,$id,$reason){
            $lead=Lead::where('project_id',$project)->lockForUpdate()->findOrFail($id);
            abort_if(!$actor->hasRole('superadmin') && (ManagerObservation::observationOnly($actor,$lead) || in_array(LeadRecordAccess::level($actor,$lead),['observer','follow_up','conversation','proposal'],true)),403);
            $row=PendingUpdate::where('table_name',self::TYPE)->where('record_id',$id)->where('status','approved')->latest('id')->lockForUpdate()->firstOrFail();
            if((int)$lead->is_active===1 && !empty($row->new_values['reopened_by']))return;
            abort_unless((int)$lead->is_active===0 && empty($row->new_values['reopened_by']),409);
            $lead->setCrmLifecycleState(true);
            app(LeadSla::class)->start($lead,$actor);
            $values=$row->new_values;$values['reopened_by']=$actor->id;$values['reopen_reason']=$reason;$values['reopened_at']=now()->toDateTimeString();
            $row->update(['new_values'=>$values]);
            Work::create(['lead_id'=>$id,'user_id'=>$actor->id,'type'=>1,'comment'=>'Lead reopened after discontinue request #'.$row->id.'.']);
            app(LeadDiscontinueNotifications::class)->record($row,$lead,'reopened');
        },3);
    }
}
