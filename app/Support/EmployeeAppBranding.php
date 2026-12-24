<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;

final class EmployeeAppBranding
{
    public const KEY = 'employee_app_launcher_icon';
    public const TYPE = 'employee_app_branding';
    public const DEFAULT = 'default';
    public const ICONS = [
        'default' => 'Smart ERP (original)',
        'erp_dashboard' => 'ERP Dashboard',
        'smart_buildings' => 'Smart Buildings',
        'erp_network' => 'ERP Network',
    ];

    public static function current(): string
    {
        $value = Setting::query()->where('key', self::KEY)
            ->where('type', self::TYPE)->value('value');

        return is_string($value) && array_key_exists($value, self::ICONS)
            ? $value : self::DEFAULT;
    }

    public static function select(string $icon): void
    {
        if (!array_key_exists($icon, self::ICONS)) {
            throw new \InvalidArgumentException('Unsupported employee app icon.');
        }

        // This is a global installation setting, not a project preference.
        // The unique settings.key prevents concurrent writes from creating duplicates.
        DB::table('settings')->upsert([[
            'key' => self::KEY,
            'value' => $icon,
            'name' => 'Employee App Icon',
            'type' => self::TYPE,
            'category' => 'information',
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => null,
        ]], ['key'], ['value', 'name', 'type', 'category', 'updated_at', 'deleted_at']);
    }

    public static function protectedSetting(?Setting $setting): bool
    {
        return $setting && ($setting->key === self::KEY || $setting->type === self::TYPE);
    }
}
