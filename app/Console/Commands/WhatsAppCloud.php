<?php

namespace App\Console\Commands;

use App\Jobs\DeliverWhatsAppCloud;
use App\Services\Communication\WhatsAppApiRelease;
use App\Services\Communication\WhatsAppOutboxReliability;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Trusted local CLI only; never accept operator IDs from public endpoints. */
final class WhatsAppCloud extends Command
{
    protected $signature = 'whatsapp:cloud {--release : Approve one prepared sandbox intent} {--project=} {--outbox=} {--actor=} {--confirm : Explicit sandbox approval} {--dry-run}';
    protected $description = 'Release explicitly approved sandbox intents or enqueue due Cloud API delivery jobs';

    public function handle(WhatsAppApiRelease $release): int
    {
        if (! $release->enabled()) {
            $this->info('WhatsApp Cloud delivery disabled.');
            return self::SUCCESS;
        }
        try {
            if (DB::transactionLevel() !== 0 || ! Schema::hasTable('jobs')
                || ! Schema::hasTable('whatsapp_outbox') || ! Schema::hasTable('whatsapp_consent_events')) return self::FAILURE;
            if ($this->option('release')) {
                if ($this->option('dry-run') || ! $this->option('confirm')) return self::FAILURE;
                foreach (['project', 'outbox', 'actor'] as $field) {
                    if (! preg_match('/^[1-9][0-9]{0,17}$/D', (string) $this->option($field))) return self::FAILURE;
                }
                $release->release((int) $this->option('project'), (int) $this->option('outbox'), (int) $this->option('actor'));
                $this->info('Sandbox intent released; no message sent by this command.');
                return self::SUCCESS;
            }
            // Refuse ambiguous CLI arguments rather than accidentally enqueueing all due work.
            if ($this->option('confirm') || $this->option('project') !== null
                || $this->option('outbox') !== null || $this->option('actor') !== null) return self::FAILURE;
            $now = now('UTC')->toDateTimeString();
            $rows = DB::table('whatsapp_outbox')->where('mode', 'api')->where('status', 'queued')
                ->where('attempts', '<', 3)->whereNull('provider_message_id')->whereNull('claim_token')
                ->where(fn ($q) => $q->whereNull('scheduled_at')->orWhere('scheduled_at', '<=', $now))
                ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now))
                ->orderBy('id')->limit(100)->get();
            $count = 0;
            foreach ($rows as $row) {
                if (! $release->released($row)) continue;
                $count++;
                if (! $this->option('dry-run')) DeliverWhatsAppCloud::dispatch((int) $row->project_id, (int) $row->id);
            }
            if (! $this->option('dry-run')) {
                $expired = DB::table('whatsapp_outbox')->where('mode', 'api')->where('status', 'sending')
                    ->where('claimed_until', '<=', $now)->orderBy('id')->limit(100)->get(['project_id', 'id']);
                foreach ($expired as $row) app(WhatsAppOutboxReliability::class)->recoverExpired((int) $row->project_id, (int) $row->id);
            }
            $this->info('Eligible sandbox delivery candidates: '.$count.'.');
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('WhatsApp Cloud operation rejected or failed.');
            return self::FAILURE;
        }
    }
}
