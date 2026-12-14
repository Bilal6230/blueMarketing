<?php
namespace App\Services\Communication;
use App\Models\PendingUpdate;
use App\Models\User;
use App\Support\Crm\ExternalLeadCapture;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ExternalCaptureNotifications
{
    public const TYPE='App\\Notifications\\ExternalLeadCaptureRecorded';
    public static function mayRead(User $user,PendingUpdate $receipt): bool
    {
        return $receipt->table_name===ExternalLeadCapture::TYPE && $receipt->status==='approved'
            && $user->hasRole('superadmin') && LeadApprovalNotifications::projectAccess($user,(int)$receipt->record_id);
    }
    public function record(PendingUpdate $receipt): void
    {
        if(!Schema::hasTable('notifications'))return;
        foreach(User::role('superadmin')->where('status_id',1)->whereNull('deleted_at')->get() as $user){
            if(!self::mayRead($user,$receipt))continue;
            $uuid=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,'crm-capture:'.$receipt->id.':'.$user->id);
            $title='External CRM inquiry received';
            $inserted=DB::table('notifications')->insertOrIgnore(['id'=>$uuid,'type'=>self::TYPE,
                'notifiable_type'=>$user->getMorphClass(),'notifiable_id'=>$user->id,
                'data'=>json_encode(['project_id'=>(int)$receipt->record_id,'pending_id'=>(int)$receipt->id,
                    'title'=>$title,'message'=>$title.' (Receipt #'.$receipt->id.').'],JSON_THROW_ON_ERROR),
                'created_at'=>now(),'updated_at'=>now()]);
            if($inserted)DB::afterCommit(fn()=>app(NotificationRealtime::class)->changed($user));
        }
    }
}
