<?php

namespace App\Support\Crm;

use App\Models\EmployeeTask;
use Carbon\CarbonImmutable;

/** A single authoritative read-only clock for employee task displays. */
final class TaskClock
{
    public static function now(): CarbonImmutable
    {
        return CarbonImmutable::now(config('app.timezone'));
    }

    public static function deadline(EmployeeTask $task): ?CarbonImmutable
    {
        // A scheduled due date is inclusive. Its deadline is the following
        // local midnight, exactly when existing overdue logic changes status.
        return $task->due_date
            ? CarbonImmutable::parse($task->due_date->toDateString(), config('app.timezone'))->startOfDay()->addDay()
            : null;
    }

    public static function snapshot(EmployeeTask $task, CarbonImmutable $now): array
    {
        $deadline = self::deadline($task);
        $completed = $task->status === 'completed' && $task->completed_at
            ? CarbonImmutable::instance($task->completed_at)->setTimezone(config('app.timezone'))
            : null;
        $final = TaskEnforcement::finalized($task);
        $started = $task->timer_started_at;
        $tracked = max(0, (int) $task->tracked_seconds);
        $elapsed = $tracked + (!$final && $started ? max(0, $now->timestamp - $started->timestamp) : 0);
        $remaining = !$final && $deadline ? $deadline->timestamp - $now->timestamp : null;

        $completedLate = $completed && $deadline && $completed->timestamp >= $deadline->timestamp;
        $late = $completedLate ? $completed->timestamp - $deadline->timestamp : 0;

        return [
            'server_now' => $now->toISOString(),
            'deadline_at' => $deadline?->toISOString(),
            'completion_at' => $completed?->toISOString(),
            'deadline_local' => $deadline?->format('d M Y H:i:s T'),
            'completion_local' => $completed?->format('d M Y H:i:s T'),
            'timer_started_at' => $started?->toISOString(),
            'tracked_seconds' => $tracked,
            'elapsed_seconds' => $elapsed,
            'remaining_seconds' => $remaining === null ? null : max(0, $remaining),
            'overdue' => $remaining !== null && $remaining <= 0,
            'overdue_seconds' => $remaining === null ? 0 : max(0, -$remaining),
            'late_completed' => (bool)$completedLate,
            'late_seconds' => $late,
        ];
    }

    public static function formatSeconds(int $seconds): string
    {
        $seconds = max(0, $seconds);

        return sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
    }
}
