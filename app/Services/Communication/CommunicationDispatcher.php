<?php

namespace App\Services\Communication;

use App\Models\EmployeeTask;
use App\Models\User;
use App\Notifications\EmployeeTaskNotification;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Ramsey\Uuid\Uuid;

/** Internal domain entry point; never expose directly as an HTTP action. */
final class CommunicationDispatcher
{
    /** Returns the persisted notification ID, or null when no eligible recipient exists. */
    public function dispatch(CommunicationEvent $event, int $sourceId, int $projectId): ?string
    {
        return match ($event) {
            CommunicationEvent::TaskAssigned => $this->taskAssigned($sourceId, $projectId),
        };
    }

    private function taskAssigned(int $sourceId, int $projectId): ?string
    {
        return DB::transaction(function () use ($sourceId, $projectId) {
            $task = EmployeeTask::query()->where('project_id', $projectId)
                ->whereKey($sourceId)->lockForUpdate()->firstOrFail();

            if (! DB::table('projects')->where('id', $projectId)->where('is_active', 1)
                ->whereNull('deleted_at')->exists() || ! $task->assigned_to || $task->status === 'cancelled') {
                return null;
            }

            // Strict project boundary; no implicit cross-project administrator exception.
            $recipient = User::query()->where('project_id', $projectId)
                ->where('status_id', 1)->whereNull('deleted_at')
                ->whereKey($task->assigned_to)->lockForUpdate()->first();

            if (! $recipient || ! $recipient->can('read employee task')) {
                return null;
            }

            // A staff-linked assignment must still agree with its current active profile.
            if ($task->employee_profile_id && ! DB::table('employee_profiles')
                ->where('id', $task->employee_profile_id)->where('project_id', $projectId)
                ->where('user_id', $recipient->getKey())->where('is_active', 1)
                ->exists()) {
                return null;
            }

            $id = Uuid::uuid5(Uuid::NAMESPACE_URL, 'bluemarketing:communication:v1:'.
                CommunicationEvent::TaskAssigned->value.':'.$projectId.':'.$sourceId.':'.$recipient->getKey())->toString();

            $notification = new EmployeeTaskNotification($task, 'A new task was assigned to you.',
                CommunicationEvent::TaskAssigned->value);
            $notification->id = $id;

            // Reuse Laravel's database channel and the existing task payload.
            // A savepoint isolates duplicate-key errors even inside a caller transaction.
            try {
                DB::transaction(fn () => $recipient->notifyNow($notification, ['database']));
            } catch (UniqueConstraintViolationException $exception) {
                if (! $recipient->notifications()->whereKey($id)->exists()) {
                    throw $exception;
                }
            }

            return $id;
        });
    }
}
