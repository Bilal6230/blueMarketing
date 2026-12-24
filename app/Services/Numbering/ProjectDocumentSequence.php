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
        'booking' => ['DRF', 8, 'bookings', ['draft_number','final_booking_number'], 'DOC:BOOKING'],
        'dealer' => ['DLR', 7, 'dealers', ['dealer_code'], 'DOC:DEALER'],
        'stock_bill' => ['B', 5, 'stock_bills', ['bill_no'], 'DOC:STOCKBILL'],
        'stock_slip' => ['S', 2, 'stock_entries', ['slip_no'], 'DOC:STOCKSLIP'],
        'site' => ['SITE', 6, 'sites', ['site_code'], 'DOC:SITE'],
    ];

    public function preview(int $projectId, string $kind): string
    {
        $this->definition($projectId, $kind);
        $last = $this->counter($projectId, $kind)->value('last_number');
        return $this->format($projectId, $kind, ((int)$last === 0 ? $this->baseline($projectId, $kind) : (int)$last) + 1);
    }

    public function next(int $projectId, string $kind): string
    {
        $this->definition($projectId, $kind);
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Document sequence allocation requires the source transaction.');
        }

        // The unique composite primary key serializes even the first writer.
        // A second writer waits for the first source + counter transaction.
        // Upsert the unchanged namespace rather than using INSERT IGNORE,
        // which can take a shared duplicate-key lock before the exclusive lock.
        $namespace = $this->definition($projectId, $kind)[4];
        DB::table('ledger_voucher_counters')->upsert([
            ['project_id'=>$projectId,'voucher_type'=>$namespace,'last_number'=>0,'created_at'=>now(),'updated_at'=>now()],
        ], ['project_id','voucher_type'], ['voucher_type']);
        $row = $this->counter($projectId, $kind)->lockForUpdate()->firstOrFail();
        $last = (int)$row->last_number;
        $next = ($last === 0 ? $this->baseline($projectId, $kind) : $last) + 1;
        $this->counter($projectId, $kind)->update(['last_number'=>$next,'updated_at'=>now()]);
        return $this->format($projectId, $kind, $next);
    }

    private function counter(int $projectId, string $kind)
    {
        return DB::table('ledger_voucher_counters')->where('project_id',$projectId)
            ->where('voucher_type',$this->definition($projectId,$kind)[4]);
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
