<?php

namespace App\Console\Commands;

use App\Support\Crm\TaskDeadlineReminders;
use Illuminate\Console\Command;

final class SendTaskDeadlineReminders extends Command
{
    protected $signature='tasks:deadline-reminders';
    protected $description='Record authorized pre-deadline and overdue employee task inbox reminders';

    public function handle(TaskDeadlineReminders $reminders): int
    {
        $this->info('Task deadline reminders recorded: '.$reminders->scan());
        return self::SUCCESS;
    }
}
