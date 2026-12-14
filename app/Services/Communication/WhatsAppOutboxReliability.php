<?php

namespace App\Services\Communication;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Internal worker lifecycle only. No provider call or scheduler is registered here. */
final class WhatsAppOutboxReliability
{
    private const MAX_ATTEMPTS = 3;
    private const LEASE_SECONDS = 120;

    /** A claim is committed before returning. W05 source/PDF and W07 provider gates remain mandatory. */
    public function claim(int $projectId, int $id): ?string
    {
        $this->outsideTransaction();
        if (! app(WhatsAppConfiguration::class)->status($projectId)['api_ready']) {
            return null;
        }

        return DB::transaction(function () use ($projectId, $id) {
            $now = now('UTC');
            $project = DB::table('projects')->where('id', $projectId)->where('is_active', 1)
                ->whereNull('deleted_at')->lockForUpdate()->first();
            if (! $project) {
                return null;
            }
            $row = $this->row($projectId, $id);
            if (! $row || $row->mode !== 'api' || $row->status !== 'queued'
                || $row->attempts >= self::MAX_ATTEMPTS || $row->claim_token !== null
                || $row->claimed_until !== null || $row->provider_message_id !== null
                || ! app(WhatsAppConfiguration::class)->allowsApi($projectId, $row->provider_account_id)
                || ($row->scheduled_at && $row->scheduled_at > $now->toDateTimeString())
                || ($row->next_attempt_at && $row->next_attempt_at > $now->toDateTimeString())) {
                return null;
            }
            $metadata = $this->metadata($row);
            if (($metadata['request_started_at'] ?? null) !== null
                || ! $this->eligible($row, $projectId, $metadata)) {
                return null;
            }
            $metadata['request_started_at'] = null;
            $now = now('UTC');
            $token = (string) Str::uuid();
            $this->query($projectId, $id)->update([
                'status' => 'sending', 'claim_token' => $token,
                'claimed_until' => $now->copy()->addSeconds(self::LEASE_SECONDS),
                'attempts' => $row->attempts + 1, 'next_attempt_at' => null,
                'last_error' => null, 'updated_at' => $now,
                'metadata' => WhatsAppOutbox::audit($metadata, 'claimed', (int) $row->attempts + 1),
            ]);
            return $token;
        }, 3);
    }

    /** Persist a one-use request boundary before external I/O. No network call here. */
    public function beginRequest(int $projectId, int $id, string $token, bool $requireCloudRelease = false): bool
    {
        $this->outsideTransaction();
        if (! app(WhatsAppConfiguration::class)->status($projectId)['api_ready']) {
            return false;
        }
        return DB::transaction(function () use ($projectId, $id, $token, $requireCloudRelease) {
            $project = DB::table('projects')->where('id', $projectId)->where('is_active', 1)
                ->whereNull('deleted_at')->lockForUpdate()->first();
            $row = $this->row($projectId, $id);
            $now = now('UTC');
            if (! $project || ! $this->validClaim($row, $token, $now)
                || ($requireCloudRelease && ! app(WhatsAppApiRelease::class)->released($row))) {
                return false;
            }
            $metadata = $this->metadata($row);
            if (! array_key_exists('request_started_at', $metadata) || $metadata['request_started_at'] !== null
                || ! $this->eligible($row, $projectId, $metadata)) {
                return false;
            }
            $now = now('UTC');
            if (! $this->validClaim($row, $token, $now)) {
                return false;
            }
            $metadata['request_started_at'] = $now->toDateTimeString();
            $this->query($projectId, $id)->update([
                'metadata' => WhatsAppOutbox::audit($metadata, 'request_started', (int) $row->attempts), 'updated_at' => $now,
            ]);
            return true;
        }, 3);
    }

    /** Only a proven pre-request failure may be retried. Never pass provider errors here. */
    public function retryBeforeRequest(int $projectId, int $id, string $token): bool
    {
        return $this->finish($projectId, $id, $token, function ($row, $now) {
            $metadata = $this->metadata($row);
            if (! array_key_exists('request_started_at', $metadata) || $metadata['request_started_at'] !== null) {
                return null;
            }
            $retry = $row->attempts < self::MAX_ATTEMPTS;
            return ['status' => $retry ? 'queued' : 'failed',
                'next_attempt_at' => $retry ? $now->copy()->addSeconds(30 * (2 ** ($row->attempts - 1))) : null,
                'last_error' => 'PRE_REQUEST_FAILURE'];
        });
    }

    /** Request may have reached provider: reconcile manually; do not resend. */
    public function uncertain(int $projectId, int $id, string $token): bool
    {
        return $this->finish($projectId, $id, $token, fn () => [
            'status' => 'uncertain', 'last_error' => 'PROVIDER_OUTCOME_UNKNOWN', 'next_attempt_at' => null,
        ]);
    }

    /** Provider acceptance is not delivery. Provider/account identity stays unique. */
    public function accepted(int $projectId, int $id, string $token, string $providerId): bool
    {
        if (! preg_match('/^[A-Za-z0-9._=:+\/-]{1,191}$/D', $providerId)) {
            throw new \DomainException('WHATSAPP_INVALID_PROVIDER_ID');
        }
        try {
            return $this->finish($projectId, $id, $token, fn ($row) => is_string($this->metadata($row)['request_started_at'] ?? null) ? [
                'status' => 'accepted', 'provider_message_id' => $providerId,
                'last_error' => null, 'next_attempt_at' => null,
            ] : null);
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            // Do not expose provider identifiers in a duplicate SQL exception.
            throw new \DomainException('WHATSAPP_PROVIDER_ID_CONFLICT');
        } catch (\Illuminate\Database\QueryException) {
            throw new \RuntimeException('WHATSAPP_PERSISTENCE_FAILED');
        }
    }

    /** Expired leases are ambiguous, even if a worker crashed before sending. */
    public function recoverExpired(int $projectId, int $id): bool
    {
        $this->outsideTransaction();
        return DB::transaction(function () use ($projectId, $id) {
            $row = $this->row($projectId, $id);
            $now = now('UTC');
            if (! $row || $row->mode !== 'api' || $row->status !== 'sending' || ! $row->claimed_until
                || $row->claimed_until > $now->toDateTimeString()) {
                return false;
            }
            $this->query($projectId, $id)->update([
                'status' => 'uncertain', 'last_error' => 'WORKER_LEASE_EXPIRED',
                'claim_token' => null, 'claimed_until' => null, 'next_attempt_at' => null, 'updated_at' => $now,
                'metadata' => WhatsAppOutbox::audit($this->metadata($row), 'uncertain', (int) $row->attempts, 'WORKER_LEASE_EXPIRED'),
            ]);
            return true;
        }, 3);
    }

    private function finish(int $projectId, int $id, string $token, callable $transition): bool
    {
        $this->outsideTransaction();
        return DB::transaction(function () use ($projectId, $id, $token, $transition) {
            $row = $this->row($projectId, $id);
            $now = now('UTC');
            if (! $this->validClaim($row, $token, $now)) {
                return false;
            }
            $changes = $transition($row, $now);
            if ($changes === null) {
                return false;
            }
            $this->query($projectId, $id)->update($changes + [
                'claim_token' => null, 'claimed_until' => null, 'updated_at' => $now,
                'metadata' => WhatsAppOutbox::audit($this->metadata($row), $changes['status'],
                    (int) $row->attempts, $changes['last_error'] ?? null),
            ]);
            return true;
        }, 3);
    }

    private function metadata(object $row): array
    {
        return WhatsAppOutbox::metadata($row);
    }

    private function validClaim(?object $row, string $token, $now): bool
    {
        return $row && $row->mode === 'api' && $row->status === 'sending'
            && $row->provider_message_id === null && $row->claim_token
            && hash_equals($row->claim_token, $token) && $row->claimed_until
            && $row->claimed_until > $now->toDateTimeString();
    }

    public function eligible(object $row, int $projectId, array $metadata): bool
    {
        // Outbox markers are necessary but not evidence of consent. W02 rechecks durable history
        // at both the claim and the one-use request boundary; W07 provider eligibility remains separate.
        if (! app(WhatsAppConfiguration::class)->allowsApi($projectId, $row->provider_account_id)
            || ($metadata['delivery_blocked'] ?? null) !== false || ($metadata['consent_verified'] ?? null) !== true
            || ! $row->provider_account_id
            || ! preg_match('/^\+[1-9][0-9]{7,14}$/D', $row->recipient_phone)) {
            return false;
        }
        if($row->source_type===CrmWhatsAppIntents::SOURCE)
            return app(CrmWhatsAppIntents::class)->eligible($row,$projectId,$metadata);
        if($row->source_type!=='correspondence_notice')return false;
        $actor = WhatsAppAccess::lockedActor((int) $row->created_by, $projectId,
            CommunicationEvent::NoticeWhatsAppRequested->permission(), 'correspondence notice print');
        $notice = DB::table('correspondence_letters')->where('project_id', $projectId)
            ->where('id', $row->source_id)->whereNotNull('notice_booking_id')->lockForUpdate()->first();
        $service = app(WhatsAppService::class);
        if (! $actor
            || $service->noticeIdentity($notice) === null
            || ($metadata['recipient_identity'] ?? null) !== $service->noticeIdentity($notice)
            || ! $service->matchesPhone($projectId, (string) $notice->contact, $row->recipient_phone)) {
            return false;
        }
        try {
            $message = $service->renderTemplate(WhatsAppService::NOTICE_TEMPLATE,
                WhatsAppService::NOTICE_LANGUAGE, (string) $notice->serial);
        } catch (\DomainException) {
            return false;
        }
        return $message === $row->message
            && app(WhatsAppOutbox::class)->matchesSnapshot($projectId, $notice, $row)
            && $service->hasNoticeConsent($projectId, $notice, $row->recipient_phone);
    }

    private function outsideTransaction(): void
    {
        if (DB::transactionLevel() !== 0) {
            throw new \LogicException('WHATSAPP_WORKER_REQUIRES_COMMITTED_TRANSACTION');
        }
    }

    private function query(int $projectId, int $id)
    {
        return DB::table('whatsapp_outbox')->where('project_id', $projectId)->where('id', $id);
    }

    private function row(int $projectId, int $id): ?object
    {
        return $this->query($projectId, $id)->lockForUpdate()->first();
    }
}
