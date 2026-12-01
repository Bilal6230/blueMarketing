<?php

namespace App\Services\Finance;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Read-only voucher completion for a bank-verified online/cheque source.
 *
 * Allocation history is not itself proof of completion: released/voided
 * allocations are excluded. Multiple vouchers may cover a single source.
 * Status is based on allocated amount, not a guessed required voucher count.
 */
final class BankSourceVoucherCompletion
{
    public function activeAllocations(int $projectId, string $method, ?array $sourceIds = null): Builder
    {
        if (!in_array($method, ['online', 'cheque'], true)) {
            throw new \InvalidArgumentException('Invalid bank source method.');
        }

        $query = DB::table('finance_bank_voucher_allocations as a')
            ->where('a.project_id', $projectId)
            ->where('a.source_method', $method);

        if ($sourceIds !== null) {
            $query->whereIn('a.source_id', $sourceIds);
        }
        if (Schema::hasTable('finance_bank_voucher_allocation_releases')) {
            $query->whereNotExists(function (Builder $sub): void {
                $sub->selectRaw('1')
                    ->from('finance_bank_voucher_allocation_releases as rel')
                    ->whereColumn('rel.allocation_id', 'a.id')
                    ->whereColumn('rel.project_id', 'a.project_id');
            });
        }

        return $query->select('a.source_id')
            ->selectRaw('COALESCE(SUM(a.amount), 0) as allocated_total')
            ->groupBy('a.source_id');
    }

    public function forRows(int $projectId, string $method, array $rows): array
    {
        if (!$rows) {
            return [];
        }
        $ids = array_values(array_unique(array_map(
            static fn ($row): int => (int) $row->id, $rows
        )));
        $totals = Schema::hasTable('finance_bank_voucher_allocations')
            ? $this->activeAllocations($projectId, $method, $ids)
                ->pluck('allocated_total', 'source_id')
            : collect();

        $readyStatus = $method === 'online' ? 'confirmed' : 'cleared';
        $statuses = [];
        foreach ($rows as $row) {
            // Unverified bank sources cannot have a completed voucher status.
            if ($row->status !== $readyStatus) {
                $statuses[(int) $row->id] = 'not_ready';
                continue;
            }
            $allocated = (string) ($totals->get($row->id) ?? '0');
            $amount = (string) $row->amount;
            $statuses[(int) $row->id] = $this->classify($allocated, $amount);
        }

        return $statuses;
    }

    /**
     * Filter across the full verified source set BEFORE aggregation/pagination.
     * Reuses the same active-allocation semantics as forRows and the KPI.
     */
    /**
     * Sort by the exact same active amount completion bands used in filtering.
     * The correlated aggregate avoids changing selected columns or row cardinality.
     */
    public function orderByStatus(
        Builder $query,
        int $projectId,
        string $method,
        string $direction,
        string $statusColumn,
        string $amountColumn,
        string $idColumn
    ): void {
        if (!in_array($direction, ['asc', 'desc'], true)) {
            throw new \InvalidArgumentException('Invalid voucher status sort direction.');
        }
        $ready = $method === 'online' ? 'confirmed' : 'cleared';
        $bindings = [$ready];
        $total = '0';
        $allocationBindings = [];
        if (Schema::hasTable('finance_bank_voucher_allocations')) {
            $release = Schema::hasTable('finance_bank_voucher_allocation_releases')
                ? ' AND NOT EXISTS (SELECT 1 FROM finance_bank_voucher_allocation_releases rel WHERE rel.project_id = a.project_id AND rel.allocation_id = a.id)'
                : '';
            $total = '(SELECT COALESCE(SUM(a.amount),0) FROM finance_bank_voucher_allocations a WHERE a.project_id = ? AND a.source_method = ? AND a.source_id = '.$idColumn.$release.')';
            $allocationBindings = [$projectId, $method];
        }
        $expression = 'CASE WHEN '.$statusColumn.' <> ? THEN 0'
            .' WHEN '.$total.' >= '.$amountColumn.' THEN 3'
            .' WHEN '.$total.' > 0 THEN 2 ELSE 1 END';
        $bindings = array_merge($bindings, $allocationBindings, $allocationBindings);
        $query->orderByRaw($expression.' '.$direction, $bindings);
    }

    public function filterByStatus(
        Builder $query,
        int $projectId,
        string $method,
        string $selected,
        string $statusColumn,
        string $amountColumn,
        string $idColumn
    ): void {
        if (!in_array($selected, ['pending', 'partial', 'completed'], true)) {
            throw new \InvalidArgumentException('Invalid voucher completion filter.');
        }

        $query->where($statusColumn, $method === 'online' ? 'confirmed' : 'cleared');
        $sourceRows = (clone $query)->selectRaw(
            $idColumn.' as source_id, '.$amountColumn.' as source_amount'
        );
        $subquery = DB::query()->fromSub($sourceRows, 'voucher_sources');
        if (Schema::hasTable('finance_bank_voucher_allocations')) {
            $subquery->leftJoinSub(
                $this->activeAllocations($projectId, $method),
                'voucher_totals',
                'voucher_totals.source_id',
                '=',
                'voucher_sources.source_id'
            );
            $allocated = 'COALESCE(voucher_totals.allocated_total, 0)';
        } else {
            $allocated = '0';
        }

        if ($selected === 'pending') {
            $subquery->whereRaw($allocated.' <= 0');
        } elseif ($selected === 'partial') {
            $subquery->whereRaw($allocated.' > 0 AND '.$allocated.' < voucher_sources.source_amount');
        } else {
            $subquery->whereRaw($allocated.' >= voucher_sources.source_amount');
        }

        $query->whereIn($idColumn, $subquery->select('voucher_sources.source_id'));
    }

    public function incompleteSummary(
        Builder $filtered,
        int $projectId,
        string $method,
        string $statusColumn,
        string $amountColumn,
        string $idColumn
    ): array {
        $readyStatus = $method === 'online' ? 'confirmed' : 'cleared';
        $sources = (clone $filtered)->where($statusColumn, $readyStatus)
            ->selectRaw($idColumn.' as source_id, '.$amountColumn.' as source_amount');

        $query = DB::query()->fromSub($sources, 'verified');
        if (Schema::hasTable('finance_bank_voucher_allocations')) {
            $query->leftJoinSub(
                $this->activeAllocations($projectId, $method),
                'voucher_totals',
                'voucher_totals.source_id',
                '=',
                'verified.source_id'
            );
            $allocated = 'COALESCE(voucher_totals.allocated_total, 0)';
        } else {
            $allocated = '0';
        }

        $counts = $query->selectRaw(
            'COALESCE(SUM(CASE WHEN '.$allocated.' <= 0 THEN 1 ELSE 0 END),0) as pending_count'
        )->selectRaw(
            'COALESCE(SUM(CASE WHEN '.$allocated.' > 0 AND '.$allocated.' < verified.source_amount THEN 1 ELSE 0 END),0) as partial_count'
        )->first();

        $pending = (int) ($counts->pending_count ?? 0);
        $partial = (int) ($counts->partial_count ?? 0);

        return [
            'voucher_pending_count' => $pending,
            'voucher_partial_count' => $partial,
            'voucher_incomplete_count' => $pending + $partial,
        ];
    }

    public function classify(string $allocated, string $amount): string
    {
        if (bccomp($allocated, '0', 2) <= 0) {
            return 'pending';
        }
        return bccomp($allocated, $amount, 2) < 0 ? 'partial' : 'completed';
    }
}
