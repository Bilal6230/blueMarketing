<?php

use App\Services\Finance\FinancialDirectionSchemaPreflight;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// ACC-M01 step 1: staged outside automatic migration discovery.
// Activate only with the coordinated application conversion.
return new class extends Migration
{
    private const TABLES = ['ledgers', 'customer_ledger', 'draft_ledgers'];

    public function up(): void
    {
        $preflight = app(FinancialDirectionSchemaPreflight::class);
        $preflight->assertSourceConverted(base_path());
        $preflight->assertEmptyAndUnambiguous();
        $this->rename(['amount_in' => 'credit', 'amount_out' => 'debit']);
    }

    public function down(): void
    {
        app(FinancialDirectionSchemaPreflight::class)->assertEmptyAndUnambiguous();
        $this->rename(['credit' => 'amount_in', 'debit' => 'amount_out']);
    }

    private function rename(array $columns): void
    {
        // Preflight all tables before any MySQL DDL (which implicitly commits).
        foreach (self::TABLES as $table) {
            if (!Schema::hasTable($table)) {
                throw new RuntimeException("Missing financial table: {$table}");
            }
            foreach ($columns as $from => $to) {
                if (Schema::hasColumn($table, $from) === Schema::hasColumn($table, $to)) {
                    throw new RuntimeException("Ambiguous financial schema: {$table}.{$from}/{$to}");
                }
            }
        }

        foreach (self::TABLES as $table) {
            foreach ($columns as $from => $to) {
                // Permit retry after a partially completed DDL operation on an empty schema.
                if (Schema::hasColumn($table, $from)) {
                    Schema::table($table, function (Blueprint $blueprint) use ($from, $to): void {
                        $blueprint->renameColumn($from, $to);
                    });
                }
            }
        }
    }
};
