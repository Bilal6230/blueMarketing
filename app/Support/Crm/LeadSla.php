<?php
namespace App\Support\Crm;

use App\Models\Lead;
use App\Models\PendingUpdate;
use App\Models\User;
use App\Models\Work;
use App\Services\Communication\LeadApprovalNotifications;
use App\Services\Communication\NotificationRealtime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LeadSla
{
    public const TYPE='crm_first_response_sla';
    public const NOTICE='App\\Notifications\\LeadSlaRecorded';

    private static function rows(Lead $lead)
    {
        return PendingUpdate::where('table_name',self::TYPE)->where('record_id',$lead->id)
            ->where('new_values->project_id',(int)$lead->project_id);
    }

    // All mutation callers hold the lead lock in their existing transaction.
    public function start(Lead $lead,User $actor): void
    {
        if(config('crm_sla.enabled')!==true)return;
        $policy=config('crm_sla.projects',[])[(int)$lead->project_id]??null;
        if(!is_array($policy)||!(int)$lead->primary_owner_id||(int)$lead->is_active!==1)return;
        $owner=(int)$lead->primary_owner_id;
        if(self::rows($lead)->where('status','pending')->exists())return;
        $start=now()->timestamp;
        $due=SlaCalendar::deadline($start,$policy['response_minutes'],$policy,$owner);
        $warn=SlaCalendar::deadline($start,$policy['response_minutes']-$policy['warning_minutes'],$policy,$owner);
        PendingUpdate::create(['table_name'=>self::TYPE,'record_id'=>$lead->id,'submitted_by'=>$actor->id,
            'status'=>'pending','old_values'=>[],'new_values'=>[
                'project_id'=>(int)$lead->project_id,'owner_id'=>$owner,'assigned_at'=>$start,
                'due_at'=>$due,'warn_at'=>$warn,'policy'=>$policy,'state'=>'awaiting_response',
            ]]);
    }

    public function end(Lead $lead,string $reason): void
    {
        if(!Schema::hasTable('pending_updates'))return;
        foreach(self::rows($lead)->where('status','pending')->lockForUpdate()->get() as $row){
            $v=$row->new_values;$v['state']=$reason;$v['ended_at']=now()->timestamp;
            $row->update(['status'=>'rejected','new_values'=>$v]);
        }
    }

    public static function meaningful(Work $work): bool
    {
        return in_array($work->activity_type,['call','meeting','email','message','whatsapp'],true)
            && trim((string)$work->purpose)!=='' && trim((string)$work->response)!==''
            && trim((string)$work->comment)!=='' && (int)$work->call_status!==1
            && ($work->activity_type!=='call'||(int)$work->call_duration>0);
    }

    public function respond(Lead $lead,User $actor,Work $work): void
    {
        if(config('crm_sla.enabled')!==true||!self::meaningful($work)
            ||(int)$lead->primary_owner_id!==(int)$actor->id||(int)$work->lead_id!==(int)$lead->id
            ||(int)$work->user_id!==(int)$actor->id||(int)$lead->is_active!==1
            ||!LeadRecordAccess::allows($actor,$lead,'conversation'))return;
        $row=self::rows($lead)->where('status','pending')->latest('id')->lockForUpdate()->first();
        if(!$row)return;
        $v=$row->new_values;
        if((int)$v['owner_id']!==(int)$actor->id||!$work->activity_at)return;
        $activity=\Carbon\Carbon::parse($work->activity_at)->timestamp;
        $recorded=now()->timestamp;
        if($activity<(int)$v['assigned_at']||$activity>$recorded)return;
        // Server recording time determines punctuality; backdating cannot erase a breach.
        $v['state']=$recorded<=(int)$v['due_at']?'responded':'responded_late';
        $v['response_work_id']=(int)$work->id;$v['responded_at']=$recorded;
        $row->update(['status'=>'approved','new_values'=>$v]);
        app(NotificationRealtime::class)->leadChanged((int)$lead->project_id,[(int)$actor->id]);
    }

    public static function mayRead(User $user,PendingUpdate $row,Lead $lead,string $event): bool
    {
        $v=$row->new_values;$project=(int)$lead->project_id;
        if($row->table_name!==self::TYPE||(int)$row->record_id!==(int)$lead->id
            ||(int)($v['project_id']??0)!==$project||(int)$lead->is_active!==1
            ||(int)($v['owner_id']??0)!==(int)$lead->primary_owner_id
            ||!LeadApprovalNotifications::projectAccess($user,$project))return false;
        if(!in_array($event,['warning','breach'],true)||empty($v[$event.'_at']))return false;
        if($user->hasRole('superadmin'))return true;
        return (int)$user->id===(int)$v['owner_id']&&LeadRecordAccess::allows($user,$lead,'view');
    }

    private function notify(PendingUpdate $row,Lead $lead,string $event): void
    {
        $owner=(int)$lead->primary_owner_id;$project=(int)$lead->project_id;
        foreach(User::where('status_id',1)->whereNull('deleted_at')->lazyById(100) as $user){
            if(!self::mayRead($user,$row,$lead,$event))continue;
            $uuid=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,'crm-sla:'.$row->id.':'.$event.':'.$user->id);
            $title=$event==='warning'?'Lead first response due soon':'Lead first response SLA breached';
            $message=$title.' — Lead #'.$lead->id.'.';
            if($event==='breach'&&$user->hasRole('superadmin'))$message.=' Review or arrange an approved ownership transfer.';
            $inserted=DB::table('notifications')->insertOrIgnore(['id'=>$uuid,'type'=>self::NOTICE,
                'notifiable_type'=>$user->getMorphClass(),'notifiable_id'=>$user->id,
                'data'=>json_encode(['project_id'=>$project,'pending_id'=>(int)$row->id,'lead_id'=>(int)$lead->id,
                    'event'=>$event,'title'=>$title,'message'=>$message],JSON_THROW_ON_ERROR),
                'created_at'=>now(),'updated_at'=>now()]);
            if($inserted)app(NotificationRealtime::class)->changed($user);
        }
        app(NotificationRealtime::class)->leadChanged($project,[$owner]);
    }

    public function scan(): int
    {
        if(config('crm_sla.enabled')!==true)return 0;
        // Do not consume alert markers if durable delivery is unavailable.
        if(!Schema::hasTable('notifications')||!Schema::hasTable('pending_updates'))
            throw new \RuntimeException('SLA storage unavailable.');
        $count=0;
        foreach(PendingUpdate::where('table_name',self::TYPE)->where('status','pending')->lazyById(100) as $candidate){
            $count+=DB::transaction(function()use($candidate){
                $lead=Lead::whereKey($candidate->record_id)->where('project_id',(int)$candidate->new_values['project_id'])->lockForUpdate()->first();
                if(!$lead)return 0;
                $row=self::rows($lead)->whereKey($candidate->id)->where('status','pending')->lockForUpdate()->first();
                if(!$row)return 0;
                $v=$row->new_values;$time=now()->timestamp;
                if((int)$lead->is_active!==1||(int)$lead->primary_owner_id!==(int)$v['owner_id']){
                    $v['state']='assignment_ended';$v['ended_at']=$time;
                    $row->update(['status'=>'rejected','new_values'=>$v]);return 0;
                }
                $event=null;
                if($time>=(int)$v['due_at']&&empty($v['breach_at']))$event='breach';
                elseif($time<(int)$v['due_at']&&$time>=(int)$v['warn_at']&&empty($v['warning_at']))$event='warning';
                if(!$event)return 0;
                $v[$event.'_at']=$time;$v['state']=$event==='breach'?'breached':'warning';
                $row->update(['new_values'=>$v]);
                $this->notify($row,$lead,$event);
                return 1;
            },3);
        }
        return $count;
    }
}
