<?php
namespace App\Services\Communication;

use App\Models\PendingUpdate;
use App\Models\User;
use App\Support\Crm\IntakeWorkflow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class IdentityReviewNotifications
{
    public const TYPE='App\\Notifications\\IdentityReviewRecorded';

    public static function mayRead(User $user,PendingUpdate $review,string $event): bool
    {
        if ($review->table_name!==IntakeWorkflow::REVIEW || !LeadApprovalNotifications::projectAccess($user,(int)$review->record_id)) return false;
        if ($event==='request') return $review->status==='pending' && app(IntakeWorkflow::class)->mayDecide($user,$review,(int)$review->record_id);
        return in_array($event,['approved','rejected'],true) && $review->status===$event
            && (int)$review->submitted_by===(int)$user->id && $user->can('create lead');
    }

    public function record(PendingUpdate $review,string $event): void
    {
        if (!Schema::hasTable('notifications')) return;
        $title=match($event) {'request'=>'Customer identity review requested','approved'=>'Customer identity review approved',default=>'Customer identity review rejected'};
        foreach (User::query()->where('status_id',1)->whereNull('deleted_at')->lazyById(100) as $user) {
            if (!self::mayRead($user,$review,$event)) continue;
            $uuid=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,'crm-identity-review:'.$review->id.':'.$event.':'.$user->id);
            $inserted=DB::table('notifications')->insertOrIgnore([
                'id'=>$uuid,'type'=>self::TYPE,'notifiable_type'=>$user->getMorphClass(),'notifiable_id'=>$user->id,
                'data'=>json_encode(['project_id'=>(int)$review->record_id,'review_id'=>(int)$review->id,
                    'event'=>$event,'title'=>$title,'message'=>$title.' (#'.$review->id.').'],JSON_THROW_ON_ERROR),
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            if ($inserted) DB::afterCommit(function () use ($user) {
                try { app(NotificationRealtime::class)->changed($user); }
                catch (\Throwable) { \Illuminate\Support\Facades\Log::warning('CRM identity review notification refresh unavailable.'); }
            });
        }
    }
}
