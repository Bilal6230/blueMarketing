<?php

namespace App\Jobs;

use App\Services\Communication\MobilePush;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

final class DeliverMobileInboxPush implements ShouldQueue
{
    use Queueable;
    public int $tries = 3;

    public function __construct(public int $userId) {}
    public function backoff(): array { return [30,120]; }

    public function handle(MobilePush $push): void
    {
        $push->deliver($this->userId);
    }
}
