<?php

namespace App\Services\Communication;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Internal policy/consent boundary. No HTTP endpoint, queue, links or provider I/O. */
final class WhatsAppService
{
    public const NOTICE_TEMPLATE = 'notice_issued';
    public const NOTICE_LANGUAGE = 'en';

    /** Structural international validation; only unambiguous Pakistani local mobile numbers are expanded. */
    public function normalizePhone(int $projectId, string $raw): string
    {
        if (strlen($raw) > 64 || ! preg_match('/^[+0-9 ()-]+$/D', $raw)
            || ! preg_match('/^(?:[^()]|\([0-9]+\))*$/D', $raw)) {
            throw new \DomainException('WHATSAPP_PHONE_NOT_NORMALIZED');
        }
        $phone = str_replace([' ', '-', '(', ')'], '', $raw);
        if (str_starts_with($phone, '00')) {
            $phone = '+'.substr($phone, 2);
        } elseif (preg_match('/^03[0-9]{9}$/D', $phone)
            && app(WhatsAppConfiguration::class)->status($projectId)['default_country_code'] === '+92') {
            $phone = '+92'.substr($phone, 1);
        }
        if (! preg_match('/^\+[1-9][0-9]{7,14}$/D', $phone) || str_starts_with($phone, '+920')) {
            throw new \DomainException('WHATSAPP_PHONE_NOT_NORMALIZED');
        }
        return $phone;
    }

    public function matchesPhone(int $projectId, string $raw, string $canonical): bool
    {
        try {
            return $this->normalizePhone($projectId, $raw) === $canonical;
        } catch (\DomainException) {
            return false;
        }
    }

    /** Application-approved text only. Meta template approval is a separate W07 gate. */
    public function renderTemplate(string $template, string $language, string $serial): string
    {
        if ($template !== self::NOTICE_TEMPLATE || $language !== self::NOTICE_LANGUAGE) {
            throw new \DomainException('WHATSAPP_TEMPLATE_NOT_ALLOWED');
        }
        if ($serial === '' || trim($serial) === '' || strlen($serial) > 40
            || preg_match('/[\x00-\x1f\x7f]/', $serial)) {
            throw new \DomainException('WHATSAPP_TEMPLATE_VARIABLE_INVALID');
        }
        return CommunicationEvent::NoticeWhatsAppRequested->message($serial);
    }

    /**
     * Record a verified consent decision. Trusted callers must authenticate the actor and
     * independently verify the customer's explicit evidence before passing its opaque reference.
     * Opt-out applies to the whole project/customer; opt-in is tied to the current phone.
     * No public input is wired to this method in W02.
     */
    public function recordConsent(int $projectId, int $customerId, int $actorId, bool $optedIn,
        string $evidenceReference, ?string $phone = null): int
    {
        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,119}$/D', $evidenceReference)
            || ($optedIn && $phone === null) || (! $optedIn && $phone !== null)) {
            throw new \DomainException('WHATSAPP_CONSENT_EVIDENCE_INVALID');
        }
        try {
            return DB::transaction(function () use ($projectId, $customerId, $actorId, $optedIn, $evidenceReference, $phone) {
                $project = DB::table('projects')->where('id', $projectId)->where('is_active', 1)
                    ->whereNull('deleted_at')->lockForUpdate()->first();
                $actor = User::query()->whereKey($actorId)->where('project_id', $projectId)
                    ->where('status_id', 1)->whereNull('deleted_at')->lockForUpdate()->first();
                if (! $project || ! $actor || ! $actor->can('update lead')) {
                    throw new AuthorizationException();
                }
                $customer = DB::table('leads')->where('project_id', $projectId)->where('id', $customerId)
                    ->lockForUpdate()->first();
                if (! $customer) {
                    throw new AuthorizationException();
                }
                $canonical = $optedIn ? $this->normalizePhone($projectId, $phone) : null;
                $existing = DB::table('whatsapp_consent_events')->where('project_id', $projectId)
                    ->where('customer_id', $customerId)->where('evidence_reference', $evidenceReference)
                    ->lockForUpdate()->first();
                // Replaying old opt-in evidence never appends a grant after a newer opt-out.
                if ($existing) {
                    if ((bool) $existing->opted_in !== $optedIn || $existing->phone !== $canonical
                        || $existing->evidence_reference !== $evidenceReference) {
                        throw new \DomainException('WHATSAPP_CONSENT_EVIDENCE_CONFLICT');
                    }
                    return (int) $existing->id;
                }
                if ($optedIn && ((int) $customer->is_active !== 1 || $customer->deleted_at !== null
                    || ! $this->matchesPhone($projectId, $this->preferredPhone($customer), $canonical))) {
                    throw new \DomainException('WHATSAPP_CONSENT_PHONE_MISMATCH');
                }
                return (int) DB::table('whatsapp_consent_events')->insertGetId([
                    'project_id' => $projectId, 'customer_id' => $customerId, 'recorded_by' => $actorId,
                    'opted_in' => $optedIn, 'phone' => $canonical, 'evidence_reference' => $evidenceReference,
                    'recorded_at' => now('UTC'),
                ]);
            }, 3);
        } catch (QueryException) {
            throw new \RuntimeException('WHATSAPP_CONSENT_PERSISTENCE_FAILED');
        }
    }

    /** Called under the worker's project lock/transaction, both at claim and before provider I/O. */
    public function hasCurrentNoticeConsent(int $projectId, int $bookingId, string $phone, ?int $customerId = null, ?int $plotId = null): bool
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('WHATSAPP_CONSENT_REQUIRES_TRANSACTION');
        }
        if (! Schema::hasTable('whatsapp_consent_events')) {
            return false;
        }
        try {
            $booking = DB::table('bookings')->where('project_id', $projectId)->where('id', $bookingId)
                ->where('status', 'active')->where('cancel_status', '0')->whereNull('deleted_at')
                ->where(fn ($q) => $q->whereNull('lifecycle_status')->orWhere('lifecycle_status', 'approved'))
                ->lockForUpdate()->first();
            if (! $booking || ($customerId !== null && (int) $booking->customer_id !== $customerId)
                || ($plotId !== null && (int) $booking->plot_id !== $plotId)) {
                return false;
            }
            $customer = DB::table('leads')->where('project_id', $projectId)->where('id', $booking->customer_id)
                ->where('is_active', 1)->whereNull('deleted_at')->lockForUpdate()->first();
            if (! $customer || ! $this->matchesPhone($projectId, $this->preferredPhone($customer), $phone)) {
                return false;
            }
            $latest = DB::table('whatsapp_consent_events')->where('project_id', $projectId)
                ->where('customer_id', $customer->id)->orderByDesc('id')->lockForUpdate()->first();
            return $latest && (bool) $latest->opted_in && $latest->phone === $phone;
        } catch (QueryException) {
            throw new \RuntimeException('WHATSAPP_CONSENT_LOOKUP_FAILED');
        }
    }

    /** Issued notice means a persisted notice in the actual correspondence lifecycle. */
    public function noticeIdentity(?object $notice): ?array
    {
        if (! $notice || ! $notice->serial || ! $notice->notice_booking_id
            || ! in_array($notice->status, \App\Services\Correspondence\NoticeDispatch::STATES, true)) {
            return null;
        }
        $data = json_decode((string) ($notice->notice_data ?? ''), true);
        $identity = $data['recipient_identity'] ?? null;
        if (! is_array($identity)) {
            return null; // Never infer historical identity from today's booking owner.
        }
        foreach (['customer_id', 'booking_id', 'plot_id'] as $key) {
            if (! is_int($identity[$key] ?? null) || $identity[$key] < 1) {
                return null;
            }
        }
        if ($identity['booking_id'] !== (int) $notice->notice_booking_id
            || $identity['plot_id'] !== ($data['financial']['plot_id'] ?? null)
            || $identity['booking_id'] !== ($data['financial']['booking_id'] ?? null)) {
            return null;
        }
        return $identity;
    }

    /** Source identity and current consent are checked together under the project transaction lock. */
    public function hasNoticeConsent(int $projectId, object $notice, string $phone): bool
    {
        $identity = $this->noticeIdentity($notice);
        return $identity !== null && $this->hasCurrentNoticeConsent($projectId, $identity['booking_id'],
            $phone, $identity['customer_id'], $identity['plot_id']);
    }

    private function preferredPhone(object $customer): string
    {
        // Match NoticeVariables' persisted contact selection, including blank/space-only mobile.
        $mobile = trim((string) $customer->mobile_number);
        return $mobile !== '' ? $mobile : trim((string) $customer->phone_number);
    }
}
