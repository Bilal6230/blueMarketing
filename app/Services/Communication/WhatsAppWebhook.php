<?php

namespace App\Services\Communication;

use Illuminate\Support\Facades\DB;

/** Authenticated inbound delivery evidence only; never releases, retries or sends messages. */
final class WhatsAppWebhook
{
    private const RANK = ['accepted'=>0, 'sent'=>1, 'failed'=>2, 'delivered'=>3, 'read'=>4];

    /** Return true when an early callback needs provider retry. */
    public function apply(array $payload): bool
    {
        if (($payload['object'] ?? null) !== 'whatsapp_business_account') return false;
        $account = config('communication.whatsapp.api.business_account_id');
        $sender = config('communication.whatsapp.api.phone_number_id');
        if (! $this->numericId($account) || ! $this->numericId($sender)) throw new \RuntimeException('WHATSAPP_WEBHOOK_CONFIG_INVALID');
        $events = []; $incoming = [];
        foreach ($this->items($payload['entry'] ?? []) as $entry) {
            if (! is_array($entry) || ($entry['id'] ?? null) !== $account) continue;
            foreach ($this->items($entry['changes'] ?? []) as $change) {
                if (! is_array($change) || ($change['field'] ?? null) !== 'messages') continue;
                $value = $change['value'] ?? null;
                if (! is_array($value) || ($value['messaging_product'] ?? null) !== 'whatsapp'
                    || ($value['metadata']['phone_number_id'] ?? null) !== $sender) continue;
                if(CrmWhatsAppInbox::enabled()){
                    foreach($this->items($value['messages']??[]) as $message){
                        if(count($incoming)>=200)throw new \InvalidArgumentException('WHATSAPP_WEBHOOK_BATCH_LIMIT');
                        if(is_array($message))$incoming[]=$message;
                    }
                }
                foreach ($this->items($value['statuses'] ?? []) as $event) {
                    if (count($events) >= 200) throw new \InvalidArgumentException('WHATSAPP_WEBHOOK_BATCH_LIMIT');
                    if (! is_array($event)) continue;
                    $id = $event['id'] ?? null;
                    $status = $event['status'] ?? null;
                    $recipient = $event['recipient_id'] ?? null;
                    $timestamp = $event['timestamp'] ?? null;
                    if (! is_string($id) || ! preg_match('/^[A-Za-z0-9._=:+\/-]{1,191}$/D', $id)
                        || ! is_string($status) || ! in_array($status, ['sent','delivered','read','failed'], true)
                        || ! is_string($recipient) || ! preg_match('/^[1-9][0-9]{7,14}$/D', $recipient)
                        || ! is_string($timestamp) || ! preg_match('/^[0-9]{10}$/D', $timestamp)
                        || (int) $timestamp < 946684800 || (int) $timestamp > now('UTC')->timestamp + 300) continue;
                    // Local-only diagnostics for authenticated provider callbacks, including dashboard sends.
                    // Never persist message IDs, recipients, payloads, credentials or provider error text.
                    if (app()->environment('local') && config('communication.whatsapp.webhook_enabled') === true) {
                        $codes = [];
                        $errors = $event['errors'] ?? [];
                        if (is_array($errors)) {
                            foreach (array_slice($errors, 0, 10) as $error) {
                                $code = is_array($error) ? ($error['code'] ?? null) : null;
                                if (is_int($code) && $code > 0 && $code <= 999999999) $codes[] = $code;
                            }
                        }
                        try {
                            \Illuminate\Support\Facades\Log::info('WhatsApp delivery diagnostic', [
                                'status' => $status, 'error_codes' => array_values(array_unique($codes)),
                            ]);
                        } catch (\Throwable) {
                            // Diagnostics must not interfere with webhook processing.
                        }
                    }
                    $events[] = [$id, $status, '+'.$recipient, gmdate('Y-m-d H:i:s', (int) $timestamp)];
                }
            }
        }
        $retry = false;
        foreach ($events as [$id, $status, $recipient, $at]) {
            if ($this->transition($account, $sender, $id, $status, $recipient, $at)) $retry = true;
        }
        foreach($incoming as $message)app(CrmWhatsAppInbox::class)->receive($message,$account,$sender);
        return $retry;
    }

    private function items(mixed $value): array
    {
        if (! is_array($value) || ! array_is_list($value) || count($value) > 200)
            throw new \InvalidArgumentException('WHATSAPP_WEBHOOK_INVALID_LIST');
        return $value;
    }

    private function numericId(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[1-9][0-9]{0,31}$/D', $value) === 1;
    }

    private function transition(string $account, string $sender, string $id, string $status, string $recipient, string $at): bool
    {
        return DB::transaction(function () use ($account, $sender, $id, $status, $recipient, $at) {
            $query = DB::table('whatsapp_outbox')->where('provider_account_id', $account)->where('provider_message_id', $id);
            $row = (clone $query)->lockForUpdate()->first();
            if (! $row) {
                // A callback may beat persistence of the /messages response. Ask Meta to retry,
                // but NEVER bind an unknown message ID by phone or guess an uncertain intent.
                return DB::table('whatsapp_outbox')->where('provider_account_id', $account)
                    ->where('mode', 'api')->where('status', 'sending')->where('recipient_phone', $recipient)
                    ->whereNull('provider_message_id')->exists();
            }
            $meta = WhatsAppOutbox::metadata($row);
            if ($row->mode !== 'api' || $row->recipient_phone !== $recipient
                || ($meta['api_phone_number_id'] ?? null) !== $sender
                || ! isset(self::RANK[$row->status])
                || ! is_string($meta['request_started_at'] ?? null)
                || $at < $meta['request_started_at']) return false;

            // Preserve the highest proven state. A late failure cannot undo delivery/read;
            // later positive delivery evidence can supersede a failure. Exact retries are no-ops.
            if (self::RANK[$status] <= self::RANK[$row->status]) return false;
            if ($status === 'failed' && $row->sent_at !== null && $at < $row->sent_at) return false;
            if ($status === 'delivered' && $row->sent_at !== null && $at < $row->sent_at) return false;
            if ($status === 'read' && (($row->delivered_at !== null && $at < $row->delivered_at)
                || ($row->sent_at !== null && $at < $row->sent_at))) return false;

            $error = $status === 'failed' ? 'PROVIDER_DELIVERY_FAILED' : null;
            $changes = ['status'=>$status, 'last_error'=>$error, 'next_attempt_at'=>null,
                'updated_at'=>now('UTC')];
            // Only record timestamps actually evidenced by the provider; never infer earlier events.
            if (in_array($status, ['sent','delivered','read'], true)) $changes[$status.'_at'] = $at;
            $meta['provider_status_at'] = $at;
            $changes['metadata'] = WhatsAppOutbox::audit($meta, $status, (int) $row->attempts, $error);
            $query->where('id', $row->id)->where('project_id', $row->project_id)->update($changes);
            return false;
        }, 3);
    }
}
