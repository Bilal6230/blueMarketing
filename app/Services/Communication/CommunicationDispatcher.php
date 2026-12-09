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
    /** Returns the persisted channel record ID, or null for an ineligible task recipient.
     * Actor ID must come from trusted server authentication, never request input. */
    public function dispatch(CommunicationEvent $event, int $sourceId, int $projectId, ?int $actorId = null): ?string
    {
        return match ($event) {
            CommunicationEvent::TaskAssigned => $this->taskAssigned($sourceId, $projectId),
            CommunicationEvent::NoticeWhatsAppRequested => $this->noticeRequested($sourceId, $projectId, $actorId),
        };
    }

    private function taskAssigned(int $sourceId, int $projectId): ?string
    {
        return DB::transaction(function () use ($sourceId, $projectId) {
            $task = EmployeeTask::query()->where('project_id', $projectId)
                ->whereKey($sourceId)->lockForUpdate()->firstOrFail();

            if (! $this->activeProject($projectId) || ! $task->assigned_to || $task->status === 'cancelled') {
                return null;
            }

            $recipient = $this->eligibleUser((int) $task->assigned_to, $projectId, CommunicationEvent::TaskAssigned);
            if (! $recipient) {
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

            $notification = new EmployeeTaskNotification($task, CommunicationEvent::TaskAssigned->message(),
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

    private function activeProject(int $projectId): bool
    {
        return DB::table('projects')->where('id', $projectId)->where('is_active', 1)
            ->whereNull('deleted_at')->exists();
    }

    private function eligibleUser(int $userId, int $projectId, CommunicationEvent $event): ?User
    {
        $user = User::query()->where('project_id', $projectId)->where('status_id', 1)
            ->whereNull('deleted_at')->whereKey($userId)->lockForUpdate()->first();
        return $user && $user->can($event->permission()) ? $user : null;
    }

    private function noticeRequested(int $sourceId, int $projectId, ?int $actorId): string
    {
        return DB::transaction(function () use ($sourceId, $projectId, $actorId) {
            if (! $actorId || ! $this->activeProject($projectId)
                || ! $this->eligibleUser($actorId, $projectId, CommunicationEvent::NoticeWhatsAppRequested)) {
                throw new \Illuminate\Auth\Access\AuthorizationException();
            }
            $notice = DB::table('correspondence_letters')->where('project_id', $projectId)
                ->where('id', $sourceId)->whereNotNull('notice_booking_id')->lockForUpdate()->first();
            if (! $notice || $notice->status !== 'Issued' || ! $notice->serial) {
                throw new \DomainException('WHATSAPP_NOTICE_NOT_ISSUED');
            }
            // Only the persisted notice contact is used. W02/W05 must verify current consent,
            // recipient identity, attachment and settings before any operator/provider delivery.
            return $this->whatsAppTransport()->prepare($projectId, $sourceId, $actorId,
                trim((string) $notice->contact), (string) $notice->serial);
        });
    }
    private function whatsAppTransport(): WhatsAppTransport
    {
        return app(WhatsAppOutboxTransport::class);
    }
}
