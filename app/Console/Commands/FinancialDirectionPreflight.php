<?php

namespace App\Console\Commands;

use App\Services\Finance\FinancialDirectionSchemaPreflight;
use Illuminate\Console\Command;

final class FinancialDirectionPreflight extends Command
{
    protected $signature = 'finance:direction-preflight {--json : Emit inventory as JSON}';
    protected $description = 'READ ONLY: inventory physical debit/credit rename blockers and row counts';

    public function handle(FinancialDirectionSchemaPreflight $preflight): int
    {
        $references = $preflight->sourceReferences(base_path());
        $tables = $preflight->tables();
        $canonical=$references===[] && collect($tables)->every(fn($entry)=>$entry['state']==='canonical');
        $migrationReady = $references === [];
        foreach ($tables as $entry) {
            $migrationReady = $migrationReady && in_array($entry['state'], ['legacy', 'canonical', 'interrupted'], true) && $entry['rows'] === 0;
        }
        $ready=$canonical||$migrationReady;
        if ($this->option('json')) {
            $this->line(json_encode(['ready' => $ready, 'canonical' => $canonical, 'migration_ready' => $migrationReady, 'tables' => $tables, 'source_references' => $references], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
        } else {
            $this->table(['Table', 'Column state', 'Existing rows'], collect($tables)->map(fn ($entry, $table) => [$table, $entry['state'], $entry['rows'] ?? 'N/A'])->values());
            $this->line(count($references).' files still contain legacy financial amount references:');
            $this->table(['File', 'References'], collect($references)->map(fn ($count, $file) => [$file, $count])->values());
            $canonical ? $this->info('Canonical debit/credit schema already installed.') : ($ready ? $this->info('Ready for coordinated empty-database schema conversion.') : $this->warn('Physical rename is not ready; no changes made.'));
        }
        return $ready ? self::SUCCESS : self::FAILURE;
    }
}
