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
        $result=\Illuminate\Support\Facades\Cache::lock('task-deadline-reminders-scan',900)->get(fn()=>$reminders->scan());
        $this->info($result===false?'Task deadline scan already running.':'Task deadline reminders recorded: '.$result);
        return self::SUCCESS;
    }
}
