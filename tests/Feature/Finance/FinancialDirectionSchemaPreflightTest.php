<?php

namespace Tests\Feature\Finance;

use App\Services\Finance\FinancialDirectionSchemaPreflight;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class FinancialDirectionSchemaPreflightTest extends TestCase
{
    private function createLegacyTables(): void
    {
        foreach (FinancialDirectionSchemaPreflight::TABLES as $tableName) {
            Schema::create($tableName, function (Blueprint $table) {
                $table->id();
                $table->decimal('amount_in', 12, 2)->default(0);
                $table->decimal('amount_out', 12, 2)->default(0);
            });
        }
    }

    public function test_read_only_gate_counts_legacy_source_references_and_does_not_rename(): void
    {
        $this->createLegacyTables();
        $preflight = new FinancialDirectionSchemaPreflight();
        $tables = $preflight->tables();
        self::assertSame(['state' => 'legacy', 'rows' => 0], $tables['ledgers']);
        $references = $preflight->sourceReferences(base_path());
        self::assertSame([], $references);
        $preflight->assertEmptyAndUnambiguous();
        $root=sys_get_temp_dir().'/direction-preflight-'.bin2hex(random_bytes(6));
        mkdir($root.'/app',0700,true);
        file_put_contents($root.'/app/Unconverted.php',"<?php // amount_in");
        try {
            self::assertSame(['app/Unconverted.php'=>1],$preflight->sourceReferences($root));
            try {
                $preflight->assertSourceConverted($root);
                self::fail('Unconverted application must not permit physical rename.');
            } catch (\RuntimeException $e) {
                self::assertStringContainsString('unconverted source references',$e->getMessage());
            }
        } finally {
            unlink($root.'/app/Unconverted.php');rmdir($root.'/app');rmdir($root);
        }
        $migration = require database_path('migrations/2026_12_22_230000_rename_financial_direction_columns.php');
        $migration->up();
        foreach($preflight->tables() as $table) self::assertSame(['state'=>'canonical','rows'=>0],$table);
        $migration->down();
        self::assertSame($tables,$preflight->tables());
    }

    public function test_nonempty_or_ambiguous_schema_fails_before_any_ddl(): void
    {
        $this->createLegacyTables();
        DB::table('ledgers')->insert(['amount_in' => '10.00', 'amount_out' => '0.00']);
        $preflight = new FinancialDirectionSchemaPreflight();
        try {
            $preflight->assertEmptyAndUnambiguous();
            self::fail('Nonempty ledger must not silently rename typed debit-first data.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('separately reviewed data-conversion plan', $e->getMessage());
        }
        self::assertEquals(10, DB::table('ledgers')->value('amount_in'));
        self::assertFalse(Schema::hasColumn('ledgers', 'credit'));

        DB::table('ledgers')->delete();
        Schema::table('ledgers', fn (Blueprint $table) => $table->renameColumn('amount_in', 'credit'));
        self::assertSame('interrupted', $preflight->tables()['ledgers']['state']);
        $preflight->assertEmptyAndUnambiguous();

        Schema::table('ledgers', fn (Blueprint $table) => $table->decimal('amount_in')->default(0));
        self::assertSame('ambiguous', $preflight->tables()['ledgers']['state']);
        $this->expectExceptionMessage('Financial direction schema missing or ambiguous');
        $preflight->assertEmptyAndUnambiguous();
    }
}
