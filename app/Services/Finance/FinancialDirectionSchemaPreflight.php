<?php

namespace App\Services\Finance;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Explicit, read-only readiness gate for the physical debit/credit rename.
 * Legacy customer sources, drafts and ledger mirrors do not all use the same
 * historical direction. Renaming alone cannot normalize existing data.
 */
final class FinancialDirectionSchemaPreflight
{
    public const TABLES = ['ledgers', 'customer_ledger', 'draft_ledgers'];

    /** Files still containing physical/JSON legacy amount references. */
    public function sourceReferences(string $root): array
    {
        $files = [];
        foreach (['app', 'resources/views', 'resources/js', 'public/js', 'routes', 'database/seeders', 'tools'] as $dir) {
            $directory = $root.DIRECTORY_SEPARATOR.$dir;
            if (!is_dir($directory)) {
                continue;
            }
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
                if (!$file->isFile() || $file->isLink() || !preg_match('/\.(?:php|js|ts|vue|py|sql)$/i', $file->getFilename())) {
                    continue;
                }
                $path = str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1));
                // Explicitly bounded historical evidence and compatibility code.
                // No live accounting workflow is exempt from the scan.
                if (in_array($path, [
                    'app/Services/Finance/TypedLedgerStorage.php',
                    'app/Services/Finance/FinancialAmountColumns.php',
                    'app/Services/Finance/FinancialDirectionSchemaPreflight.php',
                    'app/Services/Finance/FinancialDirectionDataMigration.php',
                    'app/Models/Finance/ImportedLedger.php',
                    'app/Models/Finance/ImportedCustomerLedger.php',
                    'tools/finance_archive/audit_local_jv_candidate_parity.php',
                    'tools/finance_archive/verify_mysql_finance_model_schema.php',
                    'tools/finance_archive/verify_mysql_schema.php',
                ], true)) {
                    continue;
                }
                $content = file_get_contents($file->getPathname());
                if ($content === false) {
                    throw new \RuntimeException('Cannot inspect financial direction references: '.$path);
                }
                $count = preg_match_all('/\b(?:amount_in|amount_out|total_amount_in|total_amount_out)\b/', $content);
                if ($count) {
                    $files[$path] = $count;
                }
            }
        }
        ksort($files);
        return $files;
    }

    /** @return array<string,array{state:string,rows:int|null}> */
    public function tables(): array
    {
        $result = [];
        foreach (self::TABLES as $table) {
            if (!Schema::hasTable($table)) {
                $result[$table] = ['state' => 'missing', 'rows' => null];
                continue;
            }
            $columns = Schema::getColumnListing($table);
            $legacy = in_array('amount_in', $columns, true) && in_array('amount_out', $columns, true);
            $canonical = in_array('debit', $columns, true) && in_array('credit', $columns, true);
            $creditCount = (int) in_array('amount_in', $columns, true) + (int) in_array('credit', $columns, true);
            $debitCount = (int) in_array('amount_out', $columns, true) + (int) in_array('debit', $columns, true);
            $state = match (true) {
                $creditCount !== 1 || $debitCount !== 1 => 'ambiguous',
                $legacy => 'legacy',
                $canonical => 'canonical',
                default => 'interrupted',
            };
            $result[$table] = ['state' => $state, 'rows' => DB::table($table)->count()];
        }
        return $result;
    }

    /** An empty staging database does not require historical-data reconciliation. */
    public function assertEmptyAndUnambiguous(): void
    {
        foreach ($this->tables() as $table => $entry) {
            if (!in_array($entry['state'], ['legacy', 'canonical', 'interrupted'], true)) {
                throw new \RuntimeException('Financial direction schema missing or ambiguous: '.$table);
            }
            if ($entry['rows'] !== 0) {
                throw new \RuntimeException('Financial direction rename requires an empty staging database or a separately reviewed data-conversion plan: '.$table);
            }
        }
    }

    public function assertSourceConverted(string $root): void
    {
        $references = $this->sourceReferences($root);
        if ($references !== []) {
            throw new \RuntimeException('Financial direction migration is blocked by unconverted source references in '.count($references).' files. Run finance:direction-preflight.');
        }
    }
}
