<?php

namespace App\Services\Finance;

/**
 * Immutable CCR/CDR source-to-ledger checks at first approval.
 * Rejected decisions stay available even if a posting has stale amounts.
 */
final class CashOnlyVoucherApprovalIntegrity
{
    public static function assert(string $series, object $source, object $leg): void
    {
        if (!in_array($series, ['CCR', 'CDR'], true)
            || (string)($source->transaction_type ?? '') !== $series
            || (string)($leg->type ?? '') !== $series
            || (int)($source->payment_type ?? 0) !== 1
            || (int)($source->type_id ?? 0) < 1
            || (int)($leg->type_id ?? 0) !== (int)$source->type_id
            || (int)($leg->voucher_number ?? 0) !== (int)$source->type_id
            || (int)($source->is_active ?? -1) !== 0
            || (int)($leg->is_active ?? -1) !== 0) {
            throw new \DomainException('Cash-only voucher approval identity or posting state mismatch.');
        }

        $sourceCredit=round((float)FinancialAmountColumns::credit($source,false),2);
        $sourceDebit=round((float)FinancialAmountColumns::debit($source,false),2);
        $legCredit=round((float)FinancialAmountColumns::credit($leg,false),2);
        $legDebit=round((float)FinancialAmountColumns::debit($leg,false),2);

        if (($series==='CCR' && ($sourceCredit<=0 || $sourceDebit!=0 || $legCredit!==$sourceCredit || $legDebit!=0))
            || ($series==='CDR' && ($sourceDebit<=0 || $sourceCredit!=0 || $legDebit!==$sourceDebit || $legCredit!=0))) {
            throw new \DomainException('Cash-only voucher incoming/outgoing ledger amount mismatch.');
        }
    }
}
