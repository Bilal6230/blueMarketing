<?php

namespace App\Services\Communication;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Internal only. No provider calls, jobs, links, or automatic sends. */
final class WhatsAppOutboxTransport implements WhatsAppTransport
{
    public function prepare(int $projectId, int $sourceId, int $actorId, string $phone, string $serial): string
    {
        if (! preg_match('/^\+[1-9][0-9]{7,14}$/D', $phone)) {
            throw new \DomainException('WHATSAPP_PHONE_NOT_NORMALIZED');
        }
        $event = CommunicationEvent::NoticeWhatsAppRequested;
        $key = hash('sha256', $event->value.':'.$projectId.':'.$sourceId);
        $lookup = fn () => DB::table('whatsapp_outbox')->where('project_id', $projectId)->where('idempotency_key', $key);
        $message = $event->message($serial);
        return DB::transaction(function () use ($lookup, $projectId, $sourceId, $actorId, $phone, $message, $key) {
            try {
                $id = DB::transaction(fn () => DB::table('whatsapp_outbox')->insertGetId([
                    'project_id' => $projectId, 'source_type' => 'correspondence_notice', 'source_id' => $sourceId,
                    'recipient_phone' => $phone, 'message' => $message, 'mode' => 'free', 'status' => 'prepared',
                    'idempotency_key' => $key, 'created_by' => $actorId,
                    'metadata' => json_encode(['delivery_blocked' => true, 'consent_verified' => false], JSON_THROW_ON_ERROR),
                    'created_at' => now(), 'updated_at' => now(),
                ]));
                return (string) $id;
            } catch (UniqueConstraintViolationException $exception) {
                $existing = $lookup()->lockForUpdate()->first();
                if (! $existing) {
                    throw $exception;
                }
                if ($existing->recipient_phone !== $phone || $existing->message !== $message) {
                    throw new \DomainException('WHATSAPP_INTENT_CONFLICT');
                }
                return (string) $existing->id;
            }
        });
    }
}
