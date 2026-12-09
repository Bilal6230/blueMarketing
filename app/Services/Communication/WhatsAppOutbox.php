<?php

namespace App\Services\Communication;

use App\Models\User;
use App\Services\Correspondence\PrintSnapshot;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Internal prepared-intent and audit policy. No queue release, public URLs or provider I/O. */
final class WhatsAppOutbox
{
    private const HISTORY_LIMIT = 32;
    private const ACTIONS = ['prepared', 'configured', 'claimed', 'request_started',
        'queued', 'failed', 'accepted', 'uncertain', 'manual_opened', 'manual_confirmed'];
    private const ERRORS = ['PRE_REQUEST_FAILURE', 'PROVIDER_OUTCOME_UNKNOWN', 'WORKER_LEASE_EXPIRED'];

    /**
     * Bind the source's first individual private snapshot and optional UTC schedule.
     * Caller supplies authenticated actor context, never a storage path or client-provided hash.
     * Prepared intents remain blocked; W05/W06 own release.
     */
    public function configurePrepared(int $projectId, int $id, int $actorId, ?DateTimeInterface $scheduledAt = null): void
    {
        $schedule = $scheduledAt === null ? null : DateTimeImmutable::createFromInterface($scheduledAt)
            ->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
        try {
            DB::transaction(function () use ($projectId, $id, $actorId, $schedule) {
                $project = DB::table('projects')->where('id', $projectId)->where('is_active', 1)
                    ->whereNull('deleted_at')->lockForUpdate()->first();
                $actor = User::query()->whereKey($actorId)->where('project_id', $projectId)
                    ->where('status_id', 1)->whereNull('deleted_at')->lockForUpdate()->first();
                if (! $project || ! $actor || ! $actor->can(CommunicationEvent::NoticeWhatsAppRequested->permission())) {
                    throw new AuthorizationException();
                }
                $query = DB::table('whatsapp_outbox')->where('project_id', $projectId)->where('id', $id);
                $row = (clone $query)->lockForUpdate()->first();
                if (! $row) {
                    throw new AuthorizationException();
                }
                $meta = self::metadata($row);
                if ($row->status !== 'prepared' || (int) $row->attempts !== 0
                    || $row->claim_token !== null || $row->claimed_until !== null
                    || $row->provider_message_id !== null || $row->source_type !== 'correspondence_notice'
                    || ($meta['delivery_blocked'] ?? null) !== true) {
                    throw new \DomainException('WHATSAPP_INTENT_NOT_EDITABLE');
                }
                $notice = DB::table('correspondence_letters')->where('project_id', $projectId)
                    ->where('id', $row->source_id)->whereNotNull('notice_booking_id')->lockForUpdate()->first();
                $service = app(WhatsAppService::class);
                if ($service->noticeIdentity($notice) === null
                    || ($meta['recipient_identity'] ?? null) !== $service->noticeIdentity($notice)
                    || ! $service->matchesPhone($projectId, (string) $notice->contact, $row->recipient_phone)
                    || $service->renderTemplate(WhatsAppService::NOTICE_TEMPLATE,
                        WhatsAppService::NOTICE_LANGUAGE, (string) $notice->serial) !== $row->message) {
                    throw new \DomainException('WHATSAPP_INTENT_CONFLICT');
                }
                [$path, $hash] = $this->snapshot($projectId, $notice);
                if (($row->attachment_path !== null || $row->attachment_sha256 !== null)
                    && ($row->attachment_path !== $path || $row->attachment_sha256 !== $hash)) {
                    throw new \DomainException('WHATSAPP_SNAPSHOT_IMMUTABLE');
                }
                if ($row->attachment_path === $path && $row->attachment_sha256 === $hash
                    && $row->scheduled_at === $schedule) {
                    return;
                }
                $query->update([
                    'attachment_path' => $path, 'attachment_sha256' => $hash, 'scheduled_at' => $schedule,
                    'metadata' => self::audit($meta, 'configured', 0, null, $actorId),
                    'updated_at' => now('UTC'),
                ]);
            }, 3);
        } catch (QueryException) {
            throw new \RuntimeException('WHATSAPP_PERSISTENCE_FAILED');
        }
    }

    /** Validate the same private bytes and authoritative individual-snapshot reference on release boundaries. */
    public function matchesSnapshot(int $projectId, object $notice, object $row): bool
    {
        if (! is_string($row->attachment_path) || ! is_string($row->attachment_sha256)) {
            return false;
        }
        try {
            [$path, $hash] = $this->snapshot($projectId, $notice);
            return $row->attachment_path === $path && hash_equals($hash, $row->attachment_sha256);
        } catch (\DomainException) {
            return false;
        }
    }

    /** Return verified private bytes only to an already-authorized internal caller. */
    public function boundPdf(int $projectId, object $notice, object $row): string
    {
        [$path, $hash, $pdf] = $this->snapshot($projectId, $notice);
        if ($row->attachment_path !== $path || ! is_string($row->attachment_sha256)
            || ! hash_equals($hash, $row->attachment_sha256)) {
            throw new \DomainException('WHATSAPP_SNAPSHOT_UNAVAILABLE');
        }
        return $pdf;
    }

    private function snapshot(int $projectId, object $notice): array
    {
        $id = $notice->snapshot ?? null;
        if (! is_string($id) || ! preg_match('/^[a-f0-9]{32}$/D', $id)) {
            throw new \DomainException('WHATSAPP_SNAPSHOT_UNAVAILABLE');
        }
        $events = json_decode((string) ($notice->events ?? ''), true);
        $individual = false;
        if (is_array($events)) {
            foreach ($events as $event) {
                if (($event['action'] ?? null) === 'PDF created'
                    && ($event['details']['snapshot'] ?? null) === $id
                    && ($event['details']['count'] ?? null) === 1) {
                    $individual = true;
                }
            }
        }
        if (! $individual) {
            throw new \DomainException('WHATSAPP_SNAPSHOT_UNAVAILABLE');
        }
        $base = "correspondence/{$projectId}/{$id}";
        try {
            $meta = json_decode(Storage::disk('local')->get($base.'/snapshot.json'), true, 512, JSON_THROW_ON_ERROR);
            if (($meta['kind'] ?? null) !== 'private') {
                throw new \DomainException('WHATSAPP_SNAPSHOT_UNAVAILABLE');
            }
            $pdf = PrintSnapshot::read($projectId, $id);
            if (! str_starts_with($pdf, '%PDF-') || strlen($pdf) > 50000000) {
                throw new \DomainException('WHATSAPP_SNAPSHOT_UNAVAILABLE');
            }
            return [$base.'/document.pdf', hash('sha256', $pdf), $pdf];
        } catch (\Throwable) {
            // Storage exceptions may include private paths or raw content.
            throw new \DomainException('WHATSAPP_SNAPSHOT_UNAVAILABLE');
        }
    }

    public static function metadata(object $row): array
    {
        $meta = json_decode((string) $row->metadata, true);
        return is_array($meta) ? $meta : [];
    }

    /** Append only server-defined fields; never copy arbitrary errors, tokens or message text. */
    public static function audit(array $meta, string $action, int $attempt, ?string $error = null, ?int $actor = null): string
    {
        if (! in_array($action, self::ACTIONS, true) || ($error !== null && ! in_array($error, self::ERRORS, true))) {
            throw new \LogicException('WHATSAPP_AUDIT_INVALID');
        }
        $history = [];
        foreach (is_array($meta['history'] ?? null) ? $meta['history'] : [] as $entry) {
            if (! is_array($entry) || ! in_array($entry['action'] ?? null, self::ACTIONS, true)
                || ! is_int($entry['attempt'] ?? null) || $entry['attempt'] < 0
                || ! is_string($entry['at'] ?? null)
                || ! preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $entry['at'])
                || (($entry['error'] ?? null) !== null && ! in_array($entry['error'], self::ERRORS, true))) {
                continue;
            }
            $history[] = [
                'action' => $entry['action'], 'attempt' => $entry['attempt'], 'at' => $entry['at'],
                'error' => $entry['error'] ?? null, 'actor_id' => is_int($entry['actor_id'] ?? null) ? $entry['actor_id'] : null,
            ];
        }
        $history[] = ['action' => $action, 'attempt' => $attempt, 'at' => now('UTC')->toDateTimeString(),
            'error' => $error, 'actor_id' => $actor];
        $meta['history'] = array_slice($history, -self::HISTORY_LIMIT);
        return json_encode($meta, JSON_THROW_ON_ERROR);
    }
}
