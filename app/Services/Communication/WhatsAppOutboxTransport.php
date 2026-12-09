<?php

namespace App\Services\Communication;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Internal only. No provider calls, jobs, links, or automatic sends. */
final class WhatsAppOutboxTransport implements WhatsAppTransport
{
    public function prepare(int $projectId, int $sourceId, int $actorId, ?string $phone = null, ?string $serial = null): string
    {
        return DB::transaction(function () use ($projectId, $sourceId, $actorId, $phone, $serial) {
            // Even direct internal calls must resolve and authorize the source again.
            $event = CommunicationEvent::NoticeWhatsAppRequested;
            $project = DB::table('projects')->where('id', $projectId)->where('is_active', 1)
                ->whereNull('deleted_at')->lockForUpdate()->first();
            $actor = User::query()->whereKey($actorId)->where('project_id', $projectId)
                ->where('status_id', 1)->whereNull('deleted_at')->lockForUpdate()->first();
            if (! $project || ! $actor || ! $actor->can($event->permission())) {
                throw new AuthorizationException();
            }
            $notice = DB::table('correspondence_letters')->where('project_id', $projectId)
                ->where('id', $sourceId)->whereNotNull('notice_booking_id')->lockForUpdate()->first();
            if (! $notice || $notice->status !== 'Issued' || ! $notice->serial) {
                throw new \DomainException('WHATSAPP_NOTICE_NOT_ISSUED');
            }
            if (($phone !== null && $phone !== trim((string) $notice->contact))
                || ($serial !== null && $serial !== (string) $notice->serial)) {
                throw new \DomainException('WHATSAPP_SOURCE_MISMATCH');
            }
            $phone = trim((string) $notice->contact);
            $serial = (string) $notice->serial;
            if (! preg_match('/^\+[1-9][0-9]{7,14}$/D', $phone)) {
                throw new \DomainException('WHATSAPP_PHONE_NOT_NORMALIZED');
            }
            $key = hash('sha256', $event->value.':'.$projectId.':'.$sourceId);
            $lookup = fn () => DB::table('whatsapp_outbox')->where('project_id', $projectId)->where('idempotency_key', $key);
            $message = $event->message($serial);
            $mode = app(WhatsAppConfiguration::class)->preparationMode($projectId);
            try {
                $id = DB::transaction(fn () => DB::table('whatsapp_outbox')->insertGetId([
                    'project_id' => $projectId, 'source_type' => 'correspondence_notice', 'source_id' => $sourceId,
                    'recipient_phone' => $phone, 'message' => $message, 'mode' => $mode, 'status' => 'prepared',
                    'idempotency_key' => $key, 'created_by' => $actorId,
                    'metadata' => json_encode(['delivery_blocked' => true, 'consent_verified' => false], JSON_THROW_ON_ERROR),
                    'created_at' => now('UTC'), 'updated_at' => now('UTC'),
                ]));
                return (string) $id;
            } catch (UniqueConstraintViolationException) {
                $existing = $lookup()->lockForUpdate()->first();
                if (! $existing) {
                    throw new \RuntimeException('WHATSAPP_PERSISTENCE_FAILED');
                }
                if ($existing->recipient_phone !== $phone || $existing->message !== $message) {
                    throw new \DomainException('WHATSAPP_INTENT_CONFLICT');
                }
                return (string) $existing->id;
            } catch (\Illuminate\Database\QueryException) {
                // The SQL bindings may contain phone numbers and message text.
                throw new \RuntimeException('WHATSAPP_PERSISTENCE_FAILED');
            }
        });
    }
}
