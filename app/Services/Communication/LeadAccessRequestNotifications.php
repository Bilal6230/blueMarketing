<?php
namespace App\Services\Communication;

use App\Models\Lead;
use App\Models\PendingUpdate;
use App\Models\User;
use App\Support\Crm\LeadAccessRequest;
use App\Support\Crm\LeadRecordAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LeadAccessRequestNotifications
{
    public const TYPE='App\\Notifications\\LeadAccessRequestRecorded';

    public static function mayRead(User $user,PendingUpdate $pending,Lead $lead,string $event): bool
    {
        $project=(int)$lead->project_id;
        if($pending->table_name!==LeadAccessRequest::TYPE || (int)$pending->record_id!==(int)$lead->id
            || (int)($pending->new_values['project_id']??0)!==$project || (int)$lead->is_active!==1
            || !LeadApprovalNotifications::projectAccess($user,$project) || !$user->can('read lead'))return false;
        if($event==='request')return $pending->status==='pending' && LeadAccessRequest::mayDecide($user,$pending,$lead);
        if(!in_array($event,['approved','rejected'],true)||$pending->status!==$event)return false;
        if((int)$pending->submitted_by===(int)$user->id)return LeadAccessRequest::eligible($user,$project)
            && ($event==='rejected'||LeadRecordAccess::allows($user,$lead,'view'));
        return $event==='approved' && ($pending->new_values['request_type']??null)==='transfer'
            && (int)($pending->old_values['owner_id']??0)===(int)$user->id
            && LeadRecordAccess::allows($user,$lead,'view');
    }

    public function record(PendingUpdate $pending,Lead $lead,string $event): void
    {
        $project=(int)$lead->project_id;
        if(Schema::hasTable('notifications')){
            $title=match($event){'request'=>'CRM access approval requested','approved'=>'CRM access request approved',default=>'CRM access request rejected'};
            foreach(User::where('status_id',1)->whereNull('deleted_at')->lazyById(100) as $user){
                if((int)$user->id===(int)$pending->approved_by || !self::mayRead($user,$pending,$lead,$event))continue;
                $uuid=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,'crm-access:'.$pending->id.':'.$event.':'.$user->id);
                $inserted=DB::table('notifications')->insertOrIgnore(['id'=>$uuid,'type'=>self::TYPE,
                    'notifiable_type'=>$user->getMorphClass(),'notifiable_id'=>$user->id,
                    'data'=>json_encode(['project_id'=>$project,'pending_id'=>(int)$pending->id,'event'=>$event,
                        'title'=>$title,'message'=>$title.' (#'.$pending->id.').','priority'=>$event==='rejected'?'high':'medium'],JSON_THROW_ON_ERROR),
                    'created_at'=>now(),'updated_at'=>now()]);
                if($inserted)DB::afterCommit(fn()=>app(NotificationRealtime::class)->changed($user));
            }
        }
        app(NotificationRealtime::class)->leadChanged($project,[(int)$pending->submitted_by]);
    }
}
