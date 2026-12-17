<?php

namespace Tests\Unit\Attendance;

use PHPUnit\Framework\TestCase;

final class HikvisionPunchAutoIncrementRepairContractTest extends TestCase
{
    private function file(string $path): string
    {
        return file_get_contents(dirname(__DIR__, 3).'/'.$path);
    }

    public function test_original_imported_punches_schema_has_no_auto_increment(): void
    {
        $legacy = $this->file('database/migrations/2026_11_17_100000_create_punches_table.php');
        self::assertStringContainsString('`id` int NOT NULL', $legacy);
        self::assertStringNotContainsString('AUTO_INCREMENT', $legacy);
        self::assertStringContainsString('ADD KEY `id` (`id`)', $legacy);
    }

    public function test_followup_repair_preserves_ids_and_enforces_safe_primary_key(): void
    {
        $repair = $this->file('database/migrations/2026_11_30_130000_repair_legacy_punches_primary_key_autoincrement.php');
        self::assertStringContainsString('information_schema.COLUMNS', $repair);
        self::assertStringContainsString('information_schema.KEY_COLUMN_USAGE', $repair);
        self::assertStringContainsString('GROUP BY id HAVING COUNT(*) > 1', $repair);
        self::assertStringContainsString('punches has a different primary key', $repair);
        self::assertStringContainsString('NOT NULL AUTO_INCREMENT', $repair);
        self::assertStringContainsString('ADD PRIMARY KEY (`id`)', $repair);
        self::assertStringContainsString('if ($isAutoIncrement && $primaryColumns === [\'id\'])', $repair);
        self::assertStringNotContainsString('Schema::create(', $repair);
        self::assertStringNotContainsString('DROP TABLE', $repair);
        self::assertStringNotContainsString('TRUNCATE', $repair);
        self::assertStringNotContainsString('DELETE FROM punches', $repair);
        self::assertStringNotContainsString('UPDATE punches SET id', $repair);
    }

    public function test_import_continues_creating_eloquent_punch_rows_without_manual_id_assignment(): void
    {
        $writer = $this->file('app/Console/Commands/SyncHikvisionAttendance.php');
        self::assertStringContainsString('$punch = new Punch([', $writer);
        self::assertStringContainsString('$punch->save();', $writer);
        self::assertStringContainsString("DB::transaction(function () use (", $writer);
        self::assertStringContainsString("'employee_profile_id' => \$profileId", $writer);
        self::assertStringContainsString("'post_by' => null", $writer);
        self::assertStringNotContainsString("'id' => 0", $writer);
    }
}
