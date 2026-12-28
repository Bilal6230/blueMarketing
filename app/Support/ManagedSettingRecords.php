<?php

namespace App\Support;

use App\Models\Setting;

/** Typed project records are never exposed by generic global settings CRUD. */
final class ManagedSettingRecords
{
    public const TYPES = ['crm_operational_target', 'notice_fine_types', 'project_payroll_policy'];
    private const PREFIXES = ['crm.operational.target.', 'correspondence.notice-fine-types.', 'employee.payroll.policy.'];

    public static function exclude($query)
    {
        $query->whereNotIn('type', self::TYPES);
        foreach (self::PREFIXES as $prefix) $query->where('key', 'not like', $prefix.'%');
        return $query;
    }

    public static function reservedKey(string $key): bool
    {
        foreach (self::PREFIXES as $prefix) if (str_starts_with($key, $prefix)) return true;
        return false;
    }

    public static function protected(?Setting $setting): bool
    {
        return $setting !== null && (in_array($setting->type, self::TYPES, true)
            || self::reservedKey((string) $setting->key));
    }
}
