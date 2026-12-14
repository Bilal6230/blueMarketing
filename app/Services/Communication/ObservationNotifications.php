<?php
namespace App\Services\Communication;
use App\Models\PendingUpdate;
use App\Models\User;
use App\Support\Crm\ManagerObservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ObservationNotifications
{
    public const TYPE='App\\Notifications\\ManagerObservationRecorded';
    public static function mayRead(User $user,PendingUpdate $row,string $event): bool
    {
        $project=(int)$row->record_id;
        return $row->table_name===ManagerObservation::TYPE && (int)$row->new_values['project_id']===$project
            && LeadApprovalNotifications::projectAccess($user,$project)
            && ($user->hasRole('superadmin') || ($user->can('read lead') && (int)$row->new_values['employee_id']===(int)$user->id))
            && (($event==='granted' && $row->status==='approved') || ($event==='revoked' && $row->status==='rejected'));
    }
    public function record(PendingUpdate $row,string $event): void
    {
        $project=(int)$row->record_id;
        if(Schema::hasTable('notifications')){
            foreach(User::where('status_id',1)->whereNull('deleted_at')->lazyById(100) as $user){
                if(!self::mayRead($user,$row,$event))continue;
                $title=$event==='granted'?'CRM observation access granted':'CRM observation access revoked';
                $uuid=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,'crm-observation:'.$row->id.':'.$event.':'.$user->id);
                $inserted=DB::table('notifications')->insertOrIgnore(['id'=>$uuid,'type'=>self::TYPE,'notifiable_type'=>$user->getMorphClass(),'notifiable_id'=>$user->id,
                    'data'=>json_encode(['project_id'=>$project,'pending_id'=>(int)$row->id,'event'=>$event,'title'=>$title,'message'=>$title.'.'],JSON_THROW_ON_ERROR),
                    'created_at'=>now(),'updated_at'=>now()]);
                if($inserted)DB::afterCommit(fn()=>app(NotificationRealtime::class)->changed($user));
            }
        }
        app(NotificationRealtime::class)->leadChanged($project,[(int)$row->new_values['employee_id']]);
    }
}
