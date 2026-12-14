<?php
namespace App\Services\Communication;
use App\Models\Lead;
use App\Models\PendingUpdate;
use App\Models\User;
use App\Support\Crm\LeadDelegation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class LeadDelegationNotifications
{
    public const TYPE='App\\Notifications\\LeadDelegationRecorded';
    public static function mayRead(User $user,PendingUpdate $row,Lead $lead,string $event): bool
    {
        return $row->table_name===LeadDelegation::TYPE && (int)$row->record_id===(int)$lead->id
            && (int)$row->new_values['project_id']===(int)$lead->project_id
            && (int)$row->new_values['employee_id']===(int)$user->id && $user->can('read lead')
            && LeadApprovalNotifications::projectAccess($user,(int)$lead->project_id)
            && ($event==='revoked'?$row->status==='rejected':($event==='granted' && $row->status==='approved'
                && (int)$lead->primary_owner_id===(int)$row->submitted_by && (int)$lead->is_active===1
                && $row->new_values['ends_at']>now()->format('Y-m-d H:i:s')));
    }
    public function record(PendingUpdate $row,Lead $lead,string $event): void
    {
        if(!Schema::hasTable('notifications'))return;
        $user=User::find($row->new_values['employee_id']);
        if(!$user||!self::mayRead($user,$row,$lead,$event))return;
        $title=$event==='granted'?'Temporary lead access granted':'Temporary lead access revoked';
        $uuid=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,'crm-delegation:'.$row->id.':'.$event.':'.$user->id);
        $inserted=DB::table('notifications')->insertOrIgnore(['id'=>$uuid,'type'=>self::TYPE,'notifiable_type'=>$user->getMorphClass(),'notifiable_id'=>$user->id,
            'data'=>json_encode(['project_id'=>(int)$lead->project_id,'pending_id'=>(int)$row->id,'event'=>$event,'title'=>$title,'message'=>$title.'.'],JSON_THROW_ON_ERROR),
            'created_at'=>now(),'updated_at'=>now()]);
        if($inserted)DB::afterCommit(fn()=>app(NotificationRealtime::class)->changed($user));
    }
}
