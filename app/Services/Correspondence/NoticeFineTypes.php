<?php

namespace App\Services\Correspondence;

use App\Models\ChargeType;
use App\Models\Setting;
use DomainException;
use Illuminate\Support\Facades\Schema;

/** Explicit classification; an empty list means no fines only when explicitly confirmed. */
final class NoticeFineTypes
{
    public const TYPE = 'notice_fine_types';

    public static function key(int $project): string
    {
        return 'correspondence.notice-fine-types.'.$project;
    }

    public static function stored(int $project): ?Setting
    {
        if (!Schema::hasTable('settings')) return null;

        $records = Setting::query()->where('key', self::key($project))->limit(2)->get();
        if ($records->count() > 1 || ($records->count() === 1 && $records->first()->type !== self::TYPE)) {
            throw new DomainException('FINE_TYPE_MAPPING_INVALID');
        }
        return $records->first();
    }

    public static function configured(int $project): ?array
    {
        $record = self::stored($project);
        if ($record) {
            $configured = json_decode((string) $record->value, true);
        } else {
            $map = config('correspondence.project_fine_types', []);
            $configured = $map[$project] ?? null;
            if ($configured === null) {
                $legacy = trim((string) config('correspondence.fine_type_ids', ''));
                if ($legacy === '') return null;
                $configured = explode(',', $legacy);
            }
        }
        if (!is_array($configured) || !array_is_list($configured)) {
            throw new DomainException('FINE_TYPE_MAPPING_INVALID');
        }
        $ids = [];
        foreach ($configured as $id) {
            if (!is_scalar($id) || !ctype_digit((string) $id) || (int) $id < 1) throw new DomainException('FINE_TYPE_MAPPING_INVALID');
            $ids[] = (int) $id;
        }
        $ids = array_values(array_unique($ids));
        sort($ids, SORT_NUMERIC);
        return $ids;
    }

    public static function options(int $project)
    {
        $query = ChargeType::query();
        // Backward-compatible read only in older fixtures/legacy installations;
        // current production schema always enforces the selected project scope.
        if (Schema::hasColumn('charge_types', 'project_ids')) $query->forProject($project);
        return $query;
    }

    public static function classify(int $project, int $type): string
    {
        $ids = self::configured($project);
        if ($ids === null) throw new DomainException('FINE_TYPE_MAPPING_REQUIRED');
        $requested = array_values(array_unique(array_merge($ids, [$type])));
        $known = self::options($project)->whereIn('id', $requested)->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (array_diff($requested, $known)) throw new DomainException('FINE_TYPE_MAPPING_INVALID');
        return in_array($type, $ids, true) ? 'fine' : 'other';
    }
}
