<?php

namespace App\Services\Communication;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Internal FREE-mode actions. No HTTP routes, provider calls or automatic sending. */
final class WhatsAppManualDispatch
{
    /**
     * Issue a click-to-chat link once, after the operator explicitly requests it.
     * A returned link records preparation/open intent, not proof that WhatsApp opened.
     * Reopening requires future explicit reconciliation; never silently issue duplicates.
     */
    public function open(int $projectId, int $id, int $actorId): string
    {
        return $this->transaction($projectId, $id, $actorId, function ($query, $row, $notice, $meta) use ($actorId) {
            if ($row->status !== 'prepared') {
                throw new \DomainException('WHATSAPP_MANUAL_NOT_PREPARED');
            }
            $meta['manual_opened_by'] = $actorId;
            $meta['manual_opened_at'] = now('UTC')->toDateTimeString();
            $query->update([
                'status' => 'manual_opened',
                'metadata' => WhatsAppOutbox::audit($meta, 'manual_opened', 0, null, $actorId),
                'updated_at' => now('UTC'),
            ]);
            return 'https://wa.me/'.substr($row->recipient_phone, 1).'?text='.rawurlencode($row->message);
        });
    }

    /** Private bytes for an authenticated download adapter in W05; never a public PDF link. */
    public function pdf(int $projectId, int $id, int $actorId): string
    {
        return $this->transaction($projectId, $id, $actorId, function ($query, $row, $notice, $meta, $pdf) use ($actorId) {
            if ($row->status !== 'manual_opened' || ($meta['manual_opened_by'] ?? null) !== $actorId) {
                throw new AuthorizationException();
            }
            return $pdf;
        });
    }

    /** Explicit operator attestation only; never marks provider sent/delivered/read. */
    public function confirmSent(int $projectId, int $id, int $actorId, bool $operatorAttestsSent): void
    {
        if (! $operatorAttestsSent) {
            throw new \DomainException('WHATSAPP_MANUAL_ATTESTATION_REQUIRED');
        }
        $this->transaction($projectId, $id, $actorId, function ($query, $row, $notice, $meta) use ($actorId) {
            if (($meta['manual_opened_by'] ?? null) !== $actorId) {
                throw new AuthorizationException();
            }
            if ($row->status === 'manual_confirmed' && (int) $row->manual_confirmed_by === $actorId
                && $row->manual_confirmed_at !== null) {
                return; // exact retry never rewrites the audit timestamp
            }
            if ($row->status !== 'manual_opened' || $row->manual_confirmed_at !== null
                || $row->manual_confirmed_by !== null) {
                throw new \DomainException('WHATSAPP_MANUAL_NOT_OPENED');
            }
            $query->update([
                'status' => 'manual_confirmed', 'manual_confirmed_by' => $actorId,
                'manual_confirmed_at' => now('UTC'),
                'metadata' => WhatsAppOutbox::audit($meta, 'manual_confirmed', 0, null, $actorId),
                'updated_at' => now('UTC'),
            ]);
        });
    }

    private function transaction(int $projectId, int $id, int $actorId, callable $action): mixed
    {
        // Do not disclose a link or PDF before the audit transaction commits.
        if (DB::transactionLevel() !== 0) {
            throw new \LogicException('WHATSAPP_MANUAL_REQUIRES_COMMITTED_TRANSACTION');
        }
        try {
            return DB::transaction(function () use ($projectId, $id, $actorId, $action) {
                $project = DB::table('projects')->where('id', $projectId)->where('is_active', 1)
                    ->whereNull('deleted_at')->lockForUpdate()->first();
                $actor = User::query()->whereKey($actorId)->where('project_id', $projectId)
                    ->where('status_id', 1)->whereNull('deleted_at')->lockForUpdate()->first();
                if (! $project || ! $actor || ! $actor->can(CommunicationEvent::NoticeWhatsAppRequested->permission())
                    || ! $actor->can('correspondence notice print')) {
                    throw new AuthorizationException();
                }
                $query = DB::table('whatsapp_outbox')->where('project_id', $projectId)->where('id', $id);
                $row = (clone $query)->lockForUpdate()->first();
                if (! $row) {
                    throw new AuthorizationException();
                }
                $config = app(WhatsAppConfiguration::class)->status($projectId);
                $meta = WhatsAppOutbox::metadata($row);
                if (! $config['enabled'] || $config['mode'] !== 'free' || $row->mode !== 'free'
                    || $row->source_type !== 'correspondence_notice' || (int) $row->attempts !== 0
                    || $row->claim_token !== null || $row->claimed_until !== null
                    || $row->provider_account_id !== null || $row->provider_message_id !== null
                    || $row->sent_at !== null || $row->delivered_at !== null || $row->read_at !== null
                    || ($meta['delivery_blocked'] ?? null) !== true
                    || ($row->scheduled_at !== null && $row->scheduled_at > now('UTC')->toDateTimeString())
                    || ! in_array($row->status, ['prepared', 'manual_opened', 'manual_confirmed'], true)
                    || ! preg_match('/^\+[1-9][0-9]{7,14}$/D', $row->recipient_phone)) {
                    throw new \DomainException('WHATSAPP_MANUAL_NOT_ELIGIBLE');
                }
                $notice = DB::table('correspondence_letters')->where('project_id', $projectId)
                    ->where('id', $row->source_id)->whereNotNull('notice_booking_id')->lockForUpdate()->first();
                $service = app(WhatsAppService::class);
                // Retain the existing fail-closed guard until W05 integrates the real notice lifecycle.
                if (! $notice || $notice->status !== 'Issued' || ! $notice->serial
                    || ! $service->matchesPhone($projectId, (string) $notice->contact, $row->recipient_phone)
                    || $service->renderTemplate(WhatsAppService::NOTICE_TEMPLATE,
                        WhatsAppService::NOTICE_LANGUAGE, (string) $notice->serial) !== $row->message
                    || ! $service->hasCurrentNoticeConsent($projectId, (int) $notice->notice_booking_id, $row->recipient_phone)) {
                    throw new \DomainException('WHATSAPP_MANUAL_NOT_ELIGIBLE');
                }
                $pdf = app(WhatsAppOutbox::class)->boundPdf($projectId, $notice, $row);
                return $action($query, $row, $notice, $meta, $pdf);
            }, 3);
        } catch (QueryException) {
            throw new \RuntimeException('WHATSAPP_PERSISTENCE_FAILED');
        }
    }
}
