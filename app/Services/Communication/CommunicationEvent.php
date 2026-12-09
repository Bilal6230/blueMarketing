<?php

namespace App\Services\Communication;

/** The central registry of implemented domain events and their channel contracts. */
enum CommunicationEvent: string
{
    case TaskAssigned = 'task.assigned';
    case NoticeWhatsAppRequested = 'notice.whatsapp_requested';

    public function channel(): string
    {
        return match ($this) {
            self::TaskAssigned => 'database',
            self::NoticeWhatsAppRequested => 'whatsapp',
        };
    }

    public function permission(): string
    {
        return match ($this) {
            self::TaskAssigned => 'read employee task',
            self::NoticeWhatsAppRequested => 'correspondence notice dispatch',
        };
    }

    /** Plain text only; no arbitrary template or HTML supplied by callers. */
    public function message(?string $serial = null): string
    {
        return match ($this) {
            self::TaskAssigned => 'A new task was assigned to you.',
            self::NoticeWhatsAppRequested => 'Your notice '.$serial.' has been issued. Please contact the project office for details.',
        };
    }
}
