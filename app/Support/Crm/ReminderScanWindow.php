<?php

namespace App\Support\Crm;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/** Bound minute-cron work without losing the historical reconciliation cursor. */
final class ReminderScanWindow
{
    public const FRESH_LIMIT = 60;
    public const HISTORY_LIMIT = 25;
    private const CPU_BUDGET_SECONDS = 20;

    private int $started;

    public function __construct()
    {
        $this->started = hrtime(true);
    }

    /** Fresh boundaries first; history resumes by ID. If the cache is cleared,
     * a replay is still bounded and the deterministic notification IDs dedupe it.
     */
    public function run(Builder $query, string $key, int $limit, callable $process): int
    {
        if ($this->expired()) return 0;
        $key = 'erp-reminder-scan-cursor:v2:'.$key;
        $cursor = max(0, (int)Cache::get($key, 0));
        $rows = (clone $query)->where('id','>',$cursor)->orderBy('id')->limit($limit)->get(['id']);
        $sent = 0;
        $processed = 0;
        foreach ($rows as $row) {
            if ($this->expired()) break;
            $sent += $process($row);
            $cursor = (int)$row->id;
            $processed++;
        }
        // If the scan reached the end, revisit from the beginning on the
        // next pass to catch reschedules, newly authorized owners or low IDs.
        if ($processed === $rows->count() && $rows->count() < $limit) {
            Cache::forget($key);
        } elseif ($processed > 0) {
            Cache::put($key, $cursor, now()->addDays(7));
        }
        return $sent;
    }

    private function expired(): bool
    {
        return hrtime(true) - $this->started >= self::CPU_BUDGET_SECONDS * 1_000_000_000;
    }
}
