<?php

namespace App\Support\Employees;

use Illuminate\Support\Facades\DB;

/**
 * Generates project-local codes inside a transaction that already holds
 * a FOR UPDATE lock on the selected projects row. No counter table required.
 */
final class ProjectEmployeeCode
{
    public static function nextStaff(int $projectId): string
    {
        return self::next('employee_profiles', 'employee_code', $projectId, 'STF');
    }

    public static function nextDefinition(int $projectId, string $kind): string
    {
        $prefix = match ($kind) {
            'department' => 'DEP',
            'designation' => 'DES',
            'category' => 'CAT',
            default => throw new \InvalidArgumentException('Unknown definition type.'),
        };
        return self::next('employee_definitions', 'code', $projectId, $prefix, $kind);
    }

    private static function next(string $table, string $field, int $projectId,
        string $prefix, ?string $kind = null): string
    {
        $query = DB::table($table)->where('project_id', $projectId)
            ->where($field, 'like', $prefix.'-%');
        if ($kind !== null) {
            $query->where('kind', $kind);
        }
        $max = 0;
        foreach ($query->pluck($field) as $code) {
            if (preg_match('/^'.preg_quote($prefix, '/').'-([0-9]+)$/i', (string)$code, $match)) {
                $max = max($max, (int)$match[1]);
            }
        }
        // Preserve arbitrary existing codes and never recycle a deleted code.
        return $prefix.'-'.str_pad((string)($max + 1), 4, '0', STR_PAD_LEFT);
    }
}
