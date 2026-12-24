<?php

namespace App\Services\Numbering;

use Illuminate\Support\Facades\DB;

/**
 * Internal document serials, allocated with the source record in the same
 * transaction. Historical display identities remain exactly as issued.
 */
final class ProjectDocumentSequence
{
    private const DEFINITIONS = [
        'booking' => ['DRF', 8, 'bookings', ['draft_number','final_booking_number']],
        'dealer' => ['DLR', 7, 'dealers', ['dealer_code']],
        'stock_bill' => ['B', 5, 'stock_bills', ['bill_no']],
        'stock_slip' => ['S', 2, 'stock_entries', ['slip_no']],
        'site' => ['SITE', 6, 'sites', ['site_code']],
    ];

    public function preview(int $projectId, string $kind): string
    {
        $this->definition($projectId, $kind);
        $next = $this->counter($projectId, $kind)->value('next_number');
        return $this->format($projectId, $kind, $next === null
            ? $this->baseline($projectId, $kind) + 1 : (int) $next);
    }

    public function next(int $projectId, string $kind): string
    {
        $this->definition($projectId, $kind);
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Document sequence allocation requires the source transaction.');
        }

        // The unique composite primary key serializes even the first writer.
        // A second writer waits for the first source + counter transaction.
        // Upsert the unchanged kind rather than using INSERT IGNORE,
        // which can take a shared duplicate-key lock before the exclusive lock.
        DB::table('project_document_sequences')->upsert([
            ['project_id'=>$projectId, 'kind'=>$kind, 'next_number'=>1],
        ], ['project_id','kind'], ['kind']);
        $row = $this->counter($projectId, $kind)->lockForUpdate()->firstOrFail();
        $next = (int) $row->next_number;
        if ($next === 1) {
            $next = $this->baseline($projectId, $kind) + 1;
        }
        $this->counter($projectId, $kind)->update(['next_number'=>$next + 1]);
        return $this->format($projectId, $kind, $next);
    }

    private function counter(int $projectId, string $kind)
    {
        return DB::table('project_document_sequences')->where('project_id',$projectId)->where('kind',$kind);
    }

    private function definition(int $projectId, string $kind): array
    {
        if ($projectId < 1 || !isset(self::DEFINITIONS[$kind])) {
            throw new \InvalidArgumentException('Invalid document numbering scope.');
        }
        return self::DEFINITIONS[$kind];
    }

    private function format(int $projectId, string $kind, int $number): string
    {
        [$prefix, $pad] = $this->definition($projectId, $kind);
        return $prefix.'-'.$projectId.'-'.str_pad((string)$number, $pad, '0', STR_PAD_LEFT);
    }

    private function baseline(int $projectId, string $kind): int
    {
        [$prefix, , $table, $columns] = $this->definition($projectId, $kind);
        $query = DB::table($table)->where('project_id',$projectId);
        // Legacy dealer code was computed from the row ID, not stored.
        $max = $kind === 'dealer' ? (int)(clone $query)->whereNull('dealer_code')->max('id') : 0;

        foreach ($columns as $column) {
            foreach ((clone $query)->whereNotNull($column)->pluck($column) as $value) {
                $pattern = match ($kind) {
                    'booking' => '/^(?:DRF|BK)-'.$projectId.'-([0-9]{1,15})$/D',
                    'stock_bill' => '/^B-(?:'.$projectId.'-)?([0-9]{1,15})$/D',
                    'stock_slip' => '/^(?:S-'.$projectId.'-)?([0-9]{1,15})$/D',
                    'dealer', 'site' => '/^'.$prefix.'-'.$projectId.'-([0-9]{1,15})$/D',
                };
                if (preg_match($pattern, (string)$value, $match)) {
                    $max = max($max, (int)$match[1]);
                }
            }
        }

        return $max;
    }
}
