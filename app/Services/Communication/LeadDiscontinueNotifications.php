<?php
namespace App\Services\Communication;
use App\Models\Lead;
use App\Models\PendingUpdate;
use App\Models\User;
use App\Support\Crm\LeadDiscontinue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LeadDiscontinueNotifications
{
    public const TYPE='App\\Notifications\\LeadDiscontinueRecorded';
    public static function mayRead(User $user,PendingUpdate $row,Lead $lead,string $event): bool
    {
        if($row->table_name!==LeadDiscontinue::TYPE || (int)$row->record_id!==(int)$lead->id
            || (int)$row->new_values['project_id']!==(int)$lead->project_id
            || (!$user->hasRole('superadmin') && !$user->can('read lead')) || !LeadApprovalNotifications::projectAccess($user,(int)$lead->project_id))return false;
        if($event==='request')return $row->status==='pending' && LeadDiscontinue::mayDecide($user,$row,$lead);
        if($event==='reopened'){if(empty($row->new_values['reopened_by']))return false;}
        elseif(!in_array($event,['approved','rejected'],true)||$row->status!==$event)return false;
        return $user->hasRole('superadmin') || (int)$row->submitted_by===(int)$user->id || $lead->users()->where('users.id',$user->id)->exists();
    }
    public function record(PendingUpdate $row,Lead $lead,string $event): void
    {
        if(Schema::hasTable('notifications')){
            foreach(User::where('status_id',1)->whereNull('deleted_at')->lazyById(100) as $user){
                if(!self::mayRead($user,$row,$lead,$event))continue;
                $actor=$event==='request'?$row->submitted_by:($event==='reopened'?$row->new_values['reopened_by']:$row->approved_by);
                if((int)$actor===(int)$user->id && !$user->hasRole('superadmin'))continue;
                $title=match($event){'request'=>'Lead discontinue approval requested','approved'=>'Lead discontinue approved','rejected'=>'Lead discontinue rejected',default=>'Lead reopened'};
                $uuid=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,'crm-discontinue:'.$row->id.':'.$event.':'.$user->id);
                $inserted=DB::table('notifications')->insertOrIgnore(['id'=>$uuid,'type'=>self::TYPE,'notifiable_type'=>$user->getMorphClass(),'notifiable_id'=>$user->id,
                    'data'=>json_encode(['project_id'=>(int)$lead->project_id,'pending_id'=>(int)$row->id,'event'=>$event,'title'=>$title,'message'=>$title.' (#'.$row->id.').'],JSON_THROW_ON_ERROR),
                    'created_at'=>now(),'updated_at'=>now()]);
                if($inserted)DB::afterCommit(fn()=>app(NotificationRealtime::class)->changed($user));
            }
        }
        app(NotificationRealtime::class)->leadChanged((int)$lead->project_id,array_values(array_unique(array_merge(
            $lead->users()->pluck('users.id')->map(fn($v)=>(int)$v)->all(),[(int)$row->submitted_by]))));
    }
}
