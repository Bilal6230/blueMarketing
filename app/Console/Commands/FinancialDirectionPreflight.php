<?php

namespace App\Console\Commands;

use App\Services\Finance\FinancialDirectionSchemaPreflight;
use App\Services\Finance\FinancialDirectionDataMigration;
use Illuminate\Console\Command;

final class FinancialDirectionPreflight extends Command
{
    protected $signature = 'finance:direction-preflight {--json : Emit inventory as JSON}';
    protected $description = 'READ ONLY: inventory physical debit/credit rename blockers and row counts';

    public function handle(FinancialDirectionSchemaPreflight $preflight): int
    {
        $references = $preflight->sourceReferences(base_path());
        $tables = $preflight->tables();
        try {
            $conversion=app(FinancialDirectionDataMigration::class)->inspect();
            $blocker=null;
        } catch (\Throwable $e) {
            $conversion=['canonical'=>false,'migration_ready'=>false,'resuming'=>false,'rows'=>[]];
            $blocker=$e->getMessage();
        }
        $canonical=$references===[] && $conversion['canonical'];
        $migrationReady=$references===[] && $conversion['migration_ready'];
        $ready=$canonical||$migrationReady;
        if ($this->option('json')) {
            $this->line(json_encode(['ready' => $ready, 'canonical' => $canonical, 'migration_ready' => $migrationReady, 'tables' => $tables, 'source_references' => $references, 'conversion' => $conversion['rows'], 'resuming' => $conversion['resuming'], 'blocker' => $blocker], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT));
        } else {
            $this->table(['Table', 'Column state', 'Existing rows'], collect($tables)->map(fn ($entry, $table) => [$table, $entry['state'], $entry['rows'] ?? 'N/A'])->values());
            $this->line(count($references).' files still contain legacy financial amount references:');
            $this->table(['File', 'References'], collect($references)->map(fn ($count, $file) => [$file, $count])->values());
            $canonical ? $this->info('Canonical debit/credit schema already installed.') : ($ready ? $this->info('Ready for coordinated existing-database conversion (backup and maintenance required for populated data).') : $this->warn('Physical rename is not ready; no changes made.'));
        }
        if($blocker!==null && !$this->option('json')) $this->error($blocker);
        return $ready ? self::SUCCESS : self::FAILURE;
    }
}
