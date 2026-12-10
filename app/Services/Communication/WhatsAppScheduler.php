<?php

namespace App\Services\Communication;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;

/** Explicit one-time reminders for existing issued notices. No provider release in W06. */
final class WhatsAppScheduler
{
    public const LIMIT = 100;

    public function enabled(): bool
    {
        return app()->environment('local', 'testing')
            && config('communication.whatsapp.scheduler_enabled') === true;
    }

    /** Server-only opt-in configuration; job payload contains only an opaque schedule key. */
    public function entries(): array
    {
        if (! $this->enabled()) return [];
        try {
            $raw = config('communication.whatsapp.schedules');
            if (! is_string($raw) || strlen($raw) > 65536) throw new \DomainException();
            $entries = json_decode($raw, true, 16, JSON_THROW_ON_ERROR);
            if (! is_array($entries) || ! array_is_list($entries) || count($entries) > self::LIMIT) {
                throw new \DomainException();
            }
            $result = [];
            $sources = [];
            foreach ($entries as $entry) {
                if (! is_array($entry) || count($entry) !== 5) throw new \DomainException();
                foreach (['project_id', 'notice_id', 'actor_id'] as $field) {
                    if (! is_int($entry[$field] ?? null) || $entry[$field] < 1) throw new \DomainException();
                }
                $zone = $entry['timezone'] ?? null;
                $local = $entry['at'] ?? null;
                if (! is_string($zone) || ! in_array($zone, DateTimeZone::listIdentifiers(), true)
                    || ! is_string($local) || ! preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/D', $local)) {
                    throw new \DomainException();
                }
                $at = new DateTimeImmutable($local);
                // Round trip rejects nonexistent local times, invalid dates and incorrect DST offset.
                if ($at->setTimezone(new DateTimeZone($zone))->format('Y-m-d\TH:i:sP') !== $local) {
                    throw new \DomainException();
                }
                $source = $entry['project_id'].':'.$entry['notice_id'];
                if (isset($sources[$source])) throw new \DomainException();
                $sources[$source] = true;
                $entry['utc'] = $at->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
                $key = hash('sha256', $source.':'.$entry['actor_id'].':'.$entry['utc']);
                $result[$key] = $entry;
            }
            return $result;
        } catch (\Exception) {
            throw new \DomainException('WHATSAPP_SCHEDULE_CONFIG_INVALID');
        }
    }

    private function intent(array $entry)
    {
        return DB::table('whatsapp_outbox')->where('project_id', $entry['project_id'])
            ->where('idempotency_key', hash('sha256', CommunicationEvent::NoticeWhatsAppRequested->value.':'.$entry['project_id'].':'.$entry['notice_id']));
    }

    /** Only due configured notices, never existing completed/opened or already staged intents. */
    public function dueKeys(): array
    {
        $keys = [];
        foreach ($this->entries() as $key => $entry) {
            if ($entry['utc'] > now('UTC')->toDateTimeString()
                || ! app(WhatsAppConfiguration::class)->status($entry['project_id'])['enabled']) continue;
            $row = $this->intent($entry)->first();
            if ($row && ($row->status !== 'prepared' || (WhatsAppOutbox::metadata($row)['schedule_prepared_key'] ?? null) === $key)) continue;
            $keys[] = $key;
        }
        return $keys;
    }

    /** Re-resolve opt-in and eligibility when the queued job actually executes. */
    public function prepare(string $key): bool
    {
        if (DB::transactionLevel() !== 0) throw new \LogicException('WHATSAPP_SCHEDULER_REQUIRES_COMMITTED_TRANSACTION');
        $entry = $this->entries()[$key] ?? null;
        if (! $entry || $entry['utc'] > now('UTC')->toDateTimeString()) return false;
        return DB::transaction(function () use ($entry, $key) {
            $projectId = $entry['project_id'];
            $actorId = $entry['actor_id'];
            $project = DB::table('projects')->where('id', $projectId)->where('is_active', 1)
                ->whereNull('deleted_at')->lockForUpdate()->first();
            if (! $project || ! WhatsAppAccess::lockedActor($actorId, $projectId,
                'correspondence notice dispatch', 'correspondence notice print')) return false;
            $config = app(WhatsAppConfiguration::class)->status($projectId);
            if (! $config['enabled']) return false;
            $notice = DB::table('correspondence_letters')->where('project_id', $projectId)
                ->where('id', $entry['notice_id'])->whereNotNull('notice_booking_id')->lockForUpdate()->first();
            $service = app(WhatsAppService::class);
            if ($service->noticeIdentity($notice) === null) return false;
            $phone = $service->normalizePhone($projectId, (string) $notice->contact);
            if (! $service->hasNoticeConsent($projectId, $notice, $phone)) return false;
            $row = $this->intent($entry)->lockForUpdate()->first();
            if ($row && ($row->status !== 'prepared' || $row->mode !== $config['mode']
                || ($row->scheduled_at !== null && $row->scheduled_at !== $entry['utc'])
                || ($row->created_by !== null && (int) $row->created_by !== $actorId))) return false;
            if ($row && (WhatsAppOutbox::metadata($row)['schedule_prepared_key'] ?? null) === $key) return false;
            $id = (int) app(WhatsAppOutboxTransport::class)->prepare($projectId, $entry['notice_id'], $actorId);
            app(WhatsAppOutbox::class)->configurePrepared($projectId, $id, $actorId,
                new DateTimeImmutable($entry['utc'], new DateTimeZone('UTC')));
            $row = $this->intent($entry)->lockForUpdate()->first();
            $meta = WhatsAppOutbox::metadata($row);
            // Prepared reminders in both modes remain delivery-blocked. W07 owns API release.
            $meta['schedule_prepared_key'] = $key;
            $this->intent($entry)->update(['metadata' => WhatsAppOutbox::audit($meta, 'configured', 0, null, $actorId),
                'updated_at' => now('UTC')]);
            return true;
        }, 3);
    }

    /** Recovery only: never convert an ambiguous sending row back to queued. */
    public function recoverExpired(): int
    {
        if (! $this->enabled()) return 0;
        $rows = DB::table('whatsapp_outbox')->where('mode', 'api')->where('status', 'sending')
            ->whereNotNull('claimed_until')->where('claimed_until', '<=', now('UTC')->toDateTimeString())
            ->orderBy('claimed_until')->orderBy('id')->limit(self::LIMIT)->get(['project_id', 'id']);
        $count = 0;
        foreach ($rows as $row) {
            if (app(WhatsAppOutboxReliability::class)->recoverExpired((int) $row->project_id, (int) $row->id)) $count++;
        }
        return $count;
    }
}
