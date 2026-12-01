<?php

namespace App\Console\Commands;

use App\Services\Tasks\RecurringTaskGenerator;
use Illuminate\Console\Command;

final class GenerateRecurringEmployeeTasks extends Command
{
    protected $signature='tasks:generate-recurring {--limit=100 : Maximum schedules processed in one run}';
    protected $description='Create due recurring employee tasks once and notify their assignees';

    public function handle(RecurringTaskGenerator $generator): int
    {
        $limit=filter_var($this->option('limit'), FILTER_VALIDATE_INT);
        if (!$limit || $limit<1 || $limit>500) {
            $this->error('Limit must be between 1 and 500.');
            return self::INVALID;
        }
        $stats=$generator->generateDue($limit);
        $this->info("Processed {$stats['processed']} schedules; generated {$stats['generated']} tasks; skipped {$stats['skipped']} inactive assignees.");
        return self::SUCCESS;
    }
}
