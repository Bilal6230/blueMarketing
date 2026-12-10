<?php

namespace App\Jobs;

use App\Services\Communication\WhatsAppScheduler;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

final class PrepareScheduledWhatsApp implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;
    public int $timeout = 60;
    public int $uniqueFor = 300;

    public function __construct(public string $scheduleKey)
    {
        $this->onConnection('database')->onQueue('whatsapp-preparation')->afterCommit();
    }

    public function uniqueId(): string
    {
        return $this->scheduleKey;
    }

    public function backoff(): array
    {
        return [30, 60];
    }

    public function handle(WhatsAppScheduler $scheduler): void
    {
        try {
            $scheduler->prepare($this->scheduleKey);
        } catch (\DomainException | \Illuminate\Auth\Access\AuthorizationException) {
            // Invalid evidence or ineligible source is not a transient transport error.
            return;
        } catch (\Exception) {
            // Do not persist SQL bindings, paths or customer data in failed_jobs.
            throw new \RuntimeException('WHATSAPP_SCHEDULE_PREPARATION_FAILED');
        }
    }
}
