<?php

namespace App\Services\Communication;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/** Sandbox-only explicit release; no browser route or implicit schedule approval. */
final class WhatsAppApiRelease
{
    public function enabled(): bool
    {
        return app()->environment('local', 'testing')
            && config('communication.whatsapp.api_delivery_enabled') === true;
    }

    public function allowed(object $row): bool
    {
        if (! $this->enabled() || ! app(WhatsAppConfiguration::class)->allowsApi((int) $row->project_id, $row->provider_account_id)) return false;
        $phones = json_decode((string) config('communication.whatsapp.sandbox_recipients'), true);
        if (! is_array($phones) || ! array_is_list($phones) || count($phones) < 1 || count($phones) > 10) return false;
        foreach ($phones as $phone) {
            if (! is_string($phone) || ! preg_match('/^\+[1-9][0-9]{7,14}$/D', $phone)) return false;
        }
        if(!in_array($row->recipient_phone,$phones,true))return false;
        return match($row->source_type){
            CrmWhatsAppIntents::SOURCE => CrmWhatsAppIntents::enabled()
                && CrmWhatsAppIntents::approvedTemplate(WhatsAppOutbox::metadata($row)['template']??''),
            'correspondence_notice' => config('communication.whatsapp.api_document_template_approved')===true,
            default => false,
        };
    }

    public function release(int $projectId, int $id, int $actorId): void
    {
        if (! $this->enabled()) throw new \DomainException('WHATSAPP_API_DISABLED');
        DB::transaction(function () use ($projectId, $id, $actorId) {
            $project = DB::table('projects')->where('id', $projectId)->where('is_active', 1)
                ->whereNull('deleted_at')->lockForUpdate()->first();
            if (!$project) throw new AuthorizationException();
            $query = DB::table('whatsapp_outbox')->where('project_id', $projectId)->where('id', $id);
            $row = (clone $query)->lockForUpdate()->first();
            if (!$row || (int)$row->created_by!==$actorId) throw new AuthorizationException();
            $permissions=match($row->source_type){
                CrmWhatsAppIntents::SOURCE=>['read lead','create calllog'],
                'correspondence_notice'=>['correspondence notice dispatch','correspondence notice print'],
                default=>throw new AuthorizationException(),
            };
            if(!WhatsAppAccess::lockedActor($actorId,$projectId,...$permissions))throw new AuthorizationException();
            $meta = WhatsAppOutbox::metadata($row);
            if ($row->mode !== 'api' || $row->status !== 'prepared' || (int) $row->attempts !== 0
                || $row->claim_token !== null || $row->claimed_until !== null || $row->provider_message_id !== null
                || $row->provider_account_id !== null || $row->manual_confirmed_at !== null
                || ($meta['delivery_blocked'] ?? null) !== true) throw new \DomainException('WHATSAPP_API_NOT_PREPARED');
            $row->provider_account_id = config('communication.whatsapp.api.business_account_id');
            $meta['delivery_blocked'] = false;
            $meta['consent_verified'] = true;
            $meta['api_release_actor'] = $actorId;
            $meta['api_phone_number_id'] = config('communication.whatsapp.api.phone_number_id');
            if (! $this->allowed($row) || ! app(WhatsAppOutboxReliability::class)->eligible($row, $projectId, $meta)) {
                throw new \DomainException('WHATSAPP_API_NOT_ELIGIBLE');
            }
            $query->update(['provider_account_id' => $row->provider_account_id, 'status' => 'queued',
                'metadata' => WhatsAppOutbox::audit($meta, 'queued', 0, null, $actorId), 'updated_at' => now('UTC')]);
        }, 3);
    }

    public function released(object $row): bool
    {
        $meta = WhatsAppOutbox::metadata($row);
        return $this->allowed($row)
            && ($meta['api_release_actor'] ?? null) === (int) $row->created_by
            && ($meta['api_phone_number_id'] ?? null) === config('communication.whatsapp.api.phone_number_id');
    }
}
