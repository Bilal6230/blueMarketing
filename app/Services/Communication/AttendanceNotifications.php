<?php

namespace App\Services\Communication;

use App\Models\Punch;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Log;

/** Notifications for accepted live punch transitions, not raw device receipts. */
final class AttendanceNotifications
{
    public static function mayRead(User $user, int $project, ?int $owner): bool
    {
        if ((int)$user->status_id !== 1 || $user->deleted_at !== null || !$user->can('read attendance')) return false;
        $super = $user->hasRole('superadmin');
        if (!$super && (int)$user->project_id !== $project) return false;
        return $super || $user->hasRole('admin') || ($owner !== null && (int)$user->id === $owner);
    }

    public function recorded(Punch $punch, string $direction): void
    {
        if (!in_array($direction,['in','out'],true)) return;
        $id=(int)$punch->id;
        $project=(int)$punch->project_id;
        $owner=$punch->user_id ? (int)$punch->user_id : null;
        $deliver=function () use ($id,$project,$owner,$direction): void {
            try {
                $current=Punch::query()->whereKey($id)->where('project_id',$project)->first();
                if (!$current || !DB::table('projects')->where('id',$project)->where('is_active',1)->whereNull('deleted_at')->exists()) return;
                $time=$direction==='in'?$current->punch_in:$current->punch_out;
                if (!$time) return;
                app(NotificationRealtime::class)->attendanceChanged($project,$owner);
                if (!Schema::hasTable('notifications')) return;
                $name=null;
                if ($current->employee_profile_id) {
                    $name=DB::table('employee_profiles')->where('id',$current->employee_profile_id)
                        ->where('project_id',$project)->value('name');
                }
                if (!$name && $owner) $name=User::query()->whereKey($owner)->where('project_id',$project)->value('name');
                $name=mb_substr((string)($name ?: 'Employee'),0,150);
                $title=$direction==='in'?'Employee Punch In':'Employee Punch Out';
                foreach (User::query()->where('status_id',1)->whereNull('deleted_at')->lazyById(100) as $user) {
                    if (!self::mayRead($user,$project,$owner)) continue;
                    $key='attendance-inbox:'.$project.':'.$id.':'.$direction.':'.$user->id;
                    $uuid=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,$key);
                    $inserted=DB::table('notifications')->insertOrIgnore([
                        'id'=>$uuid,'type'=>'App\\Notifications\\AttendancePunchRecorded',
                        'notifiable_type'=>$user->getMorphClass(),'notifiable_id'=>$user->id,
                        'data'=>json_encode(['project_id'=>$project,'punch_id'=>$id,'event'=>'attendance.'.$direction,
                            'title'=>$title,'message'=>$name.' — '.$title.' at '.$time,'priority'=>'low'],JSON_THROW_ON_ERROR),
                        'created_at'=>now(),'updated_at'=>now(),
                    ]);
                    if ($inserted) app(NotificationRealtime::class)->changed($user);
                }
            } catch (\Throwable) {
                Log::warning('Attendance notification delivery unavailable.');
            }
        };
        $connection=$punch->getConnection();
        if ($connection->transactionLevel()>0) $connection->afterCommit($deliver);
        else $deliver();
    }
}
