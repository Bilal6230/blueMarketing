<?php

namespace App\Services\Communication;

/** Persistence boundary, not an external sending interface. */
interface WhatsAppTransport
{
    /** Resolve and authorize the persisted source; optional legacy inputs must match it and return its existing/new identity. */
    public function prepare(int $projectId, int $sourceId, int $actorId, ?string $phone = null, ?string $serial = null): string;
}
