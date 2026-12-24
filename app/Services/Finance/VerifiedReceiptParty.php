<?php

namespace App\Services\Finance;

use Illuminate\Support\Facades\DB;

/** Party identity comes from the intake's exact project account mapping, never a name or bank. */
final class VerifiedReceiptParty
{
    public function accountIds(int $project, int $customer): array
    {
        if ($project < 1 || $customer < 1 || !DB::table('leads')
            ->where('project_id', $project)->where('id', $customer)->exists()) {
            throw new \DomainException('Select a customer in the active project.');
        }

        return DB::table('project_head_subheads')->where('project_id', $project)
            ->where('customer_id', $customer)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    public function assertSource(int $project, int $customer, string $method, int $sourceId): void
    {
        if (DB::transactionLevel() < 1 || !in_array($method, ['online', 'cheque'], true)) {
            throw new \DomainException('Verified customer receipt requires a valid posting transaction.');
        }
        $allowed = $this->accountIds($project, $customer);
        $table = $method === 'online' ? 'finance_online_intakes' : 'finance_cheque_intakes';
        $source = DB::table($table)->where('project_id', $project)
            ->where('id', $sourceId)->lockForUpdate()->first();
        if (!$source || !in_array((int) $source->account_mapping_id, $allowed, true)) {
            throw new \DomainException('Verified source does not belong to the selected customer.');
        }
    }
}
