<?php

namespace App\Services\Finance;

use Illuminate\Support\Facades\DB;

/**
 * Isolated V2 JV/CV posted-document lifecycle.
 * Original records remain immutable. A changed posted source must be handled
 * through a separately approved new document after reversing the original.
 */
final class VoucherLifecycleService
{
    public function reverse(
        int $projectId,
        string $kind,
        int $sourceId,
        string $requestKey,
        string $effectiveDate,
        string $reason,
        ?int $actorId = null
    ): int {
        FinanceConnectionGuard::assertAllowed();
        if (!in_array($kind, ['journal', 'commission'], true)
            || $projectId < 1 || $sourceId < 1) {
            throw new \DomainException('V2_VOUCHER_LIFECYCLE_INVALID_IDENTITY');
        }

        return DB::transaction(function () use (
            $projectId, $kind, $sourceId, $requestKey,
            $effectiveDate, $reason, $actorId
        ): int {
            // Use the same project-first lock order as commission reservation and correction.
            DB::table('projects')->where('id', $projectId)->lockForUpdate()->firstOrFail();
            $sourceTable = $kind === 'journal'
                ? 'finance_posting_journal_sources'
                : 'finance_posting_commission_sources';
            $sourceColumn = $kind === 'journal'
                ? 'journal_voucher_id'
                : 'commision_voucher_id';
            $batch = DB::table($sourceTable . ' as source')
                ->join('finance_posting_batches as batch', 'batch.id', '=', 'source.posting_batch_id')
                ->join('finance_posting_source_claims as claim', 'claim.posting_batch_id', '=', 'batch.id')
                ->where('source.' . $sourceColumn, $sourceId)
                ->where('claim.source_kind', $kind)
                ->where('batch.project_id', $projectId)
                ->whereNull('batch.reversal_of_batch_id')
                ->select('batch.id')
                ->lockForUpdate()
                ->first();
            if (!$batch) {
                throw new \DomainException('V2_VOUCHER_LIFECYCLE_SOURCE_NOT_POSTED');
            }
            if($kind==='commission')DealerCommissionPaymentAllocation::assertCommissionMutable($projectId,$sourceId);
            $reversal=(new PostingGateway())->reversePostedBatch(
                $projectId, (int) $batch->id, $requestKey,
                $effectiveDate, $reason, $actorId
            );
            if ($kind === 'commission') {
                // Keep original ledger legs active alongside their exact inverse.
                // Retiring only the original would leave a spurious negative balance.
                app(CommissionReversalEvidence::class)->assertVerified($projectId,$sourceId,(int)$batch->id);
            }
            return $reversal;
        }, 3);
    }
}
