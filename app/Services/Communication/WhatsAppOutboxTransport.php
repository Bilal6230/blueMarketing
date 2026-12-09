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
            $service = app(WhatsAppService::class);
            $identity = $service->noticeIdentity($notice);
            if ($identity === null) {
                throw new \DomainException('WHATSAPP_NOTICE_NOT_ISSUED');
            }
            $canonical = $service->normalizePhone($projectId, (string) $notice->contact);
            if (($phone !== null && ! $service->matchesPhone($projectId, $phone, $canonical))
                || ($serial !== null && $serial !== (string) $notice->serial)) {
                throw new \DomainException('WHATSAPP_SOURCE_MISMATCH');
            }
            $phone = $canonical;
            $serial = (string) $notice->serial;
            $key = hash('sha256', $event->value.':'.$projectId.':'.$sourceId);
            $lookup = fn () => DB::table('whatsapp_outbox')->where('project_id', $projectId)->where('idempotency_key', $key);
            $message = $service->renderTemplate(WhatsAppService::NOTICE_TEMPLATE, WhatsAppService::NOTICE_LANGUAGE, $serial);
            $mode = app(WhatsAppConfiguration::class)->preparationMode($projectId);
            try {
                $id = DB::transaction(fn () => DB::table('whatsapp_outbox')->insertGetId([
                    'project_id' => $projectId, 'source_type' => 'correspondence_notice', 'source_id' => $sourceId,
                    'recipient_phone' => $phone, 'message' => $message, 'mode' => $mode, 'status' => 'prepared',
                    'idempotency_key' => $key, 'created_by' => $actorId,
                    'metadata' => WhatsAppOutbox::audit([
                        'delivery_blocked' => true, 'consent_verified' => false,
                        'template' => WhatsAppService::NOTICE_TEMPLATE, 'language' => WhatsAppService::NOTICE_LANGUAGE,
                        'recipient_identity' => $identity,
                    ], 'prepared', 0, null, $actorId),
                    'created_at' => now('UTC'), 'updated_at' => now('UTC'),
                ]));
                return (string) $id;
            } catch (UniqueConstraintViolationException) {
                $existing = $lookup()->lockForUpdate()->first();
                if (! $existing) {
                    throw new \RuntimeException('WHATSAPP_PERSISTENCE_FAILED');
                }
                if ($existing->recipient_phone !== $phone || $existing->message !== $message
                    || (WhatsAppOutbox::metadata($existing)['recipient_identity'] ?? null) !== $identity) {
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
