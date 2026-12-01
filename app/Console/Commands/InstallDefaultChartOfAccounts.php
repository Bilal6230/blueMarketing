<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\Finance\DefaultChartOfAccountsService;
use Illuminate\Console\Command;

final class InstallDefaultChartOfAccounts extends Command
{
    protected $signature = 'accounts:install-default-chart
        {--project= : Only this project ID}
        {--dry-run : Show planned projects without writing anything}';

    protected $description = 'Idempotently install approved account definitions and project mappings (no ledger postings)';

    public function handle(DefaultChartOfAccountsService $installer): int
    {
        $projectId = $this->option('project');
        if ($projectId !== null && (!ctype_digit((string) $projectId) || (int)$projectId < 1)) {
            $this->error('The project option must be an existing positive project ID.');
            return self::INVALID;
        }

        $query = Project::query()->orderBy('id');
        if ($projectId !== null) $query->whereKey((int) $projectId);
        if (!$query->exists()) {
            $this->error('No matching projects found.');
            return self::FAILURE;
        }
        $processed = 0;
        $created = 0;
        // A small master list: buffer project IDs so the connection is free
        // for transactional account inserts on both MySQL and MariaDB.
        foreach ($query->get(['id','project']) as $project) {
            if ($this->option('dry-run')) {
                $this->line("Would ensure chart for Project #{$project->id}: {$project->project}");
                $processed++;
                continue;
            }
            try {
                $result = $installer->installForProject((int)$project->id);
                $created += $result['mappings'];
                $processed++;
                $this->line("Project #{$project->id}: {$result['categories']} categories; ".
                    "{$result['heads']} heads checked; {$result['children']} children checked; ".
                    "{$result['mappings']} new ledger mappings.");
            } catch (\Throwable $exception) {
                report($exception);
                $this->error("Failed for Project #{$project->id}: {$exception->getMessage()}");
                return self::FAILURE;
            }
        }

        $this->info($this->option('dry-run')
            ? "Dry-run: {$processed} project(s), no database changes."
            : "Installed/checked {$processed} project(s); {$created} new project mappings.");
        return self::SUCCESS;
    }
}
