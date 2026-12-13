<?php

namespace App\Services\Communication;

use App\Models\Lead;
use App\Models\User;
use App\Models\Work;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class RepeatInquiryNotifications
{
    public const TYPE = 'App\\Notifications\\RepeatInquiryRecorded';

    public static function mayRead(User $user, Lead $lead): bool
    {
        return (int)$lead->is_active === 1
            && $lead->deleted_at === null
            && LeadApprovalNotifications::projectAccess($user,(int)$lead->project_id)
            && $user->can('read lead')
            && ($user->hasRole('superadmin') || $lead->users()->where('users.id',$user->id)->exists());
    }

    public function record(Lead $lead, Work $work): void
    {
        if (!Schema::hasTable('notifications')) return;
        $recipients=$lead->users()->get();
        if ($recipients->isEmpty()) {
            $recipients=User::role('superadmin')->where('status_id',1)->get();
        }
        foreach ($recipients as $user) {
            if (!self::mayRead($user,$lead)) continue;
            $uuid=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,
                'crm-repeat:'.$work->id.':'.$user->id);
            $inserted=DB::table('notifications')->insertOrIgnore([
                'id'=>$uuid,'type'=>self::TYPE,'notifiable_type'=>$user->getMorphClass(),
                'notifiable_id'=>$user->id,'data'=>json_encode([
                    'project_id'=>(int)$lead->project_id,'lead_id'=>(int)$lead->id,
                    'work_id'=>(int)$work->id,'title'=>'Repeat customer inquiry',
                    'message'=>'A repeat inquiry has been recorded on an existing lead.',
                ],JSON_THROW_ON_ERROR),'created_at'=>now(),'updated_at'=>now(),
            ]);
            if ($inserted) DB::afterCommit(function () use ($user) {
                try { app(NotificationRealtime::class)->changed($user); }
                catch (\Throwable) { \Illuminate\Support\Facades\Log::warning('CRM repeat notification refresh unavailable.'); }
            });
        }
    }
}
