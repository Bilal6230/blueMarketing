<?php

namespace App\Support\Crm;

use App\Models\User;
use App\Notifications\TaskDeadlineNotification;
use App\Services\Communication\NotificationRealtime;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Keep every authorized obligation in the inbox, but only alert audibly when
 * its actual reminder boundary was recently crossed. Batch invalidations by recipient.
 */
final class ReminderDeliveryBatch
{
    public const FRESH_SECONDS = 300;
    public const PUSH_COOLDOWN_SECONDS = 60;

    private array $recipients = [];

    public static function isScheduled(string $type): bool
    {
        return in_array($type, [OverdueFollowUpNotifications::TYPE, TaskDeadlineNotification::class], true);
    }

    public static function boundary(string $type, array $data): ?CarbonImmutable
    {
        try {
            if ($type === OverdueFollowUpNotifications::TYPE) {
                return is_string($data['due_at'] ?? null)
                    ? CarbonImmutable::parse($data['due_at'], config('app.timezone')) : null;
            }
            if ($type !== TaskDeadlineNotification::class || !is_string($data['deadline_at'] ?? null)) return null;
            $boundary = CarbonImmutable::parse($data['deadline_at']);
            $stage = (string)($data['stage'] ?? '');
            if ($stage === 'overdue') return $boundary;
            if (!in_array($stage, ['60','1440'], true)) return null;
            return $boundary->subMinutes((int)$stage);
        } catch (\Throwable) {
            return null;
        }
    }

    public static function fresh(string $type, array $data, mixed $at): bool
    {
        if (!self::isScheduled($type)) return true;
        if (($data['silent_backfill'] ?? false) === true || !$at) return false;
        $boundary = self::boundary($type, $data);
        if (!$boundary) return false;
        try {
            $age = CarbonImmutable::parse($at, config('app.timezone'))->timestamp - $boundary->timestamp;
            return $age >= 0 && $age <= self::FRESH_SECONDS;
        } catch (\Throwable) {
            return false;
        }
    }

    public function record(User $user, bool $push): void
    {
        DB::afterCommit(function () use ($user, $push): void {
            $id = (int)$user->id;
            $this->recipients[$id] = [$user, $push || ($this->recipients[$id][1] ?? false)];
        });
    }

    public function flush(): void
    {
        $notify = function (): void {
            foreach ($this->recipients as [$user, $push]) {
                app(NotificationRealtime::class)->changed($user, $push);
            }
            $this->recipients = [];
        };
        if (DB::transactionLevel() > 0) DB::afterCommit($notify);
        else $notify();
    }
}
