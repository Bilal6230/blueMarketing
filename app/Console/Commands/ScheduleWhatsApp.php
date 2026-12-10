<?php

namespace App\Console\Commands;

use App\Jobs\PrepareScheduledWhatsApp;
use App\Services\Communication\WhatsAppScheduler;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ScheduleWhatsApp extends Command
{
    protected $signature = 'whatsapp:schedule {--dry-run : Count due work without changing records or dispatching jobs}';
    protected $description = 'Stage explicitly opted-in WhatsApp reminders; never send messages';

    public function handle(WhatsAppScheduler $scheduler): int
    {
        if (! $scheduler->enabled()) {
            $this->info('WhatsApp scheduler disabled.');
            return self::SUCCESS;
        }
        try {
            if (DB::transactionLevel() !== 0 || ! Schema::hasTable('whatsapp_outbox')
                || ! Schema::hasTable('whatsapp_consent_events') || ! Schema::hasTable('jobs')) {
                $this->error('WhatsApp scheduler database setup incomplete.');
                return self::FAILURE;
            }
            $keys = $scheduler->dueKeys();
            if ($this->option('dry-run')) {
                $this->info('Due schedule candidates: '.count($keys).'; no changes.');
                return self::SUCCESS;
            }
            $recovered = $scheduler->recoverExpired();
            foreach ($keys as $key) PrepareScheduledWhatsApp::dispatch($key);
            $this->info('Due schedule candidates: '.count($keys).'; expired leases recovered: '.$recovered.'. No messages sent.');
            return self::SUCCESS;
        } catch (\Throwable) {
            $this->error('WhatsApp scheduling failed. Check schedule configuration and queue setup.');
            return self::FAILURE;
        }
    }
}
