<?php

namespace App\Jobs;

use App\Services\Communication\WhatsAppCloudDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

final class DeliverWhatsAppCloud implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable;
    public int $tries = 1;
    public int $timeout = 60;
    public int $uniqueFor = 300;

    public function __construct(public int $projectId, public int $outboxId)
    {
        $this->onConnection('database')->onQueue('whatsapp-delivery')->afterCommit();
    }

    public function uniqueId(): string
    {
        return $this->projectId.':'.$this->outboxId;
    }

    public function handle(WhatsAppCloudDelivery $delivery): void
    {
        try {
            $delivery->deliver($this->projectId, $this->outboxId);
        } catch (\Throwable) {
            throw new \RuntimeException('WHATSAPP_CLOUD_WORKER_FAILED');
        }
    }
}
