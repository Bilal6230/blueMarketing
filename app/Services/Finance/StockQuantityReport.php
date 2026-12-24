<?php

namespace App\Services\Finance;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Quantities are meaningful only within the same unit. Never add a bag to a
 * kilogram. Project item definitions supply both the label and current unit.
 */
final class StockQuantityReport
{
    public function rows(int $projectId, ?string $from = null, ?string $to = null, ?int $itemId = null): array
    {
        $query = DB::table('stock_project_item_definitions as d')
            ->join('stock_items as i', 'i.id', '=', 'd.item_id')
            ->leftJoin('stock_project_item_balances as b', function ($join) {
                $join->on('b.project_id', '=', 'd.project_id')->on('b.item_id', '=', 'd.item_id');
            })
            ->where('d.project_id', $projectId)->where('d.is_active', 1)
            ->whereNull('d.deleted_at')->whereNull('i.deleted_at')
            ->when($itemId, fn ($q) => $q->where('d.item_id', $itemId));

        if ($from !== null && $to !== null && Schema::hasTable('stock_movements')) {
            $movements = DB::table('stock_movements as m')->where('m.project_id', $projectId)
                ->whereBetween(DB::raw('DATE(m.movement_date)'), [$from, $to])
                ->when(Schema::hasColumn('stock_movements', 'is_active'), fn ($q) => $q->where('m.is_active', 1))
                ->when(Schema::hasColumn('stock_movements', 'deleted_at'), fn ($q) => $q->whereNull('m.deleted_at'))
                ->groupBy('m.item_id')->selectRaw("m.item_id, SUM(CASE WHEN m.direction='IN' THEN m.qty ELSE 0 END) as purchase_qty, SUM(CASE WHEN m.direction='OUT' THEN m.qty ELSE 0 END) as sale_qty");
            $query->leftJoinSub($movements, 'movement', 'movement.item_id', '=', 'd.item_id')
                ->selectRaw('COALESCE(movement.purchase_qty,0) as purchase_qty, COALESCE(movement.sale_qty,0) as sale_qty');
        } else {
            $query->selectRaw('0 as purchase_qty, 0 as sale_qty');
        }

        return $query->addSelect(['d.item_id', 'd.name as item_name', 'd.unit as item_unit'])
            ->selectRaw('COALESCE(b.on_hand_qty,0) as available, COALESCE(b.on_hand_qty*d.default_rate_minor,0) as value_minor')
            ->orderBy('d.name')->orderBy('d.item_id')->get()->map(fn ($row) => [
                'item_id' => (int) $row->item_id,
                'item_name' => $row->item_name,
                'item_unit' => trim((string) $row->item_unit) ?: 'Unspecified',
                'purchase_qty' => (float) $row->purchase_qty,
                'sale_qty' => (float) $row->sale_qty,
                'available' => (float) $row->available,
                'value_minor' => (float) $row->value_minor,
            ])->all();
    }

    public static function byUnit(iterable $rows, array $columns): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $row = (array) $row;
            $unit = trim((string) ($row['item_unit'] ?? '')) ?: 'Unspecified';
            // Case-insensitive units, but no implicit conversion or aliasing.
            $key = mb_strtolower($unit);
            $groups[$key] ??= ['unit' => $unit] + array_fill_keys($columns, 0.0);
            foreach ($columns as $column) {
                $groups[$key][$column] = round($groups[$key][$column] + (float) ($row[$column] ?? 0), 3);
            }
        }

        ksort($groups, SORT_NATURAL | SORT_FLAG_CASE);
        return array_values($groups);
    }

    public static function singleUnitTotal(array $groups, string $column): ?float
    {
        return match (count($groups)) {
            0 => 0.0,
            1 => (float) ($groups[0][$column] ?? 0),
            default => null,
        };
    }
}
