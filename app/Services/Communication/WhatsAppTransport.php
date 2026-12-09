<?php

namespace App\Services\Communication;

/** Persistence boundary, not an external sending interface. */
interface WhatsAppTransport
{
    /** Persist an authorized, server-resolved intent and return its existing/new identity. */
    public function prepare(int $projectId, int $sourceId, int $actorId, string $phone, string $serial): string;
}
