<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Repair the imported legacy punches DDL, which defined "id INT NOT NULL"
 * with a non-unique KEY but no primary key or AUTO_INCREMENT.
 * Hikvision imports need normal Eloquent-generated punch IDs.
 *
 * Existing punch rows, IDs, event links and payroll history are never changed.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('punches')) {
            throw new \RuntimeException('punches table is missing. Run the original schema migrations first.');
        }

        $column = DB::selectOne(
            'SELECT COLUMN_TYPE AS column_type, EXTRA AS extra
             FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['punches', 'id']
        );
        if (!$column || !preg_match('/^int(?:\\([0-9]+\\))?(?: unsigned)?$/i', $column->column_type)) {
            throw new \RuntimeException('Unexpected punches.id column type. Review schema manually before repair.');
        }

        // Fail closed instead of silently re-numbering existing attendance.
        $duplicate = DB::selectOne(
            'SELECT id, COUNT(*) AS total FROM punches GROUP BY id HAVING COUNT(*) > 1 LIMIT 1'
        );
        if ($duplicate) {
            throw new \RuntimeException('Duplicate punches.id values exist. Resolve them before adding a primary key.');
        }

        $keys = DB::select(
            'SELECT COLUMN_NAME AS column_name
             FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?
               AND CONSTRAINT_NAME = ?
             ORDER BY ORDINAL_POSITION',
            ['punches', 'PRIMARY']
        );
        $primaryColumns = array_map(static fn ($item) => $item->column_name, $keys);
        if ($primaryColumns && $primaryColumns !== ['id']) {
            throw new \RuntimeException('punches has a different primary key. No automatic schema changes were made.');
        }

        $isAutoIncrement = stripos((string) $column->extra, 'auto_increment') !== false;
        if ($isAutoIncrement && $primaryColumns === ['id']) {
            return; // Already repaired, safe to rerun.
        }

        $type = strtoupper($column->column_type);
        $sql = 'ALTER TABLE `punches` MODIFY COLUMN `id` '.$type.' NOT NULL AUTO_INCREMENT';
        if (!$primaryColumns) {
            $sql .= ', ADD PRIMARY KEY (`id`)';
        }
        DB::statement($sql);
    }

    public function down(): void
    {
        // Intentionally non-destructive: removing AUTO_INCREMENT/PRIMARY from
        // punches would break later attendance imports and existing references.
    }
};
