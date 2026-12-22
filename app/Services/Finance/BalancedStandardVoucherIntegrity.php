<?php

namespace App\Services\Finance;

use Illuminate\Support\Collection;

/**
 * Validates new two-sided standard CR/DR/CP/CCR/CDR postings without
 * rewriting historic one-sided vouchers. The oldest ledger is the
 * operator-selected party account; the second ledger is its counterpart.
 */
final class BalancedStandardVoucherIntegrity
{
    public static function assert(string $series, object $source, Collection $legs): void
    {
        if (!in_array($series, ['CR', 'DR', 'CP', 'CCR', 'CDR'], true)
            || $legs->count() !== 2) {
            throw new \DomainException('STANDARD_VOUCHER_TWO_LEGS_REQUIRED');
        }
        $ordered = $legs->sortBy('id')->values();
        $party = $ordered[0];
        $counter = $ordered[1];
        if ((int) $party->project_head_subheads_id < 1
            || (int) $counter->project_head_subheads_id < 1
            || (int) $party->project_head_subheads_id === (int) $counter->project_head_subheads_id
            || (string) $party->type !== $series
            || (string) $counter->type !== $series) {
            throw new \DomainException('STANDARD_VOUCHER_ACCOUNT_OR_TYPE_INVALID');
        }
        $sourceDirection=FinancialAmountColumns::read($source,false);
        $amount=round(max((float)$sourceDirection['debit'],(float)$sourceDirection['credit']),2);
        $incoming=in_array($series,['CR','CCR'],true);
        if ($amount<=0 || round((float)$sourceDirection['credit'],2)!==($incoming?$amount:0.0)
            || round((float)$sourceDirection['debit'],2)!==($incoming?0.0:$amount)) {
            throw new \DomainException('STANDARD_VOUCHER_SOURCE_AMOUNT_INVALID');
        }
        $dealerPayment=in_array($series,['DR','CP'],true) && isset($source->project_id)
            && DealerPaymentAccount::dealer((int)$source->project_id,(int)$counter->project_head_subheads_id)!==null;
        $partyDirection=FinancialAmountColumns::read($party,$dealerPayment);
        $counterDirection=FinancialAmountColumns::read($counter,$dealerPayment);
        $partyDebit=!$incoming && !$dealerPayment;
        if (round((float)$partyDirection['debit'],2)!==($partyDebit?$amount:0.0)
            || round((float)$partyDirection['credit'],2)!==($partyDebit?0.0:$amount)
            || round((float)$counterDirection['debit'],2)!==($partyDebit?0.0:$amount)
            || round((float)$counterDirection['credit'],2)!==($partyDebit?$amount:0.0)) {
            throw new \DomainException('STANDARD_VOUCHER_UNBALANCED_POSTING');
        }
    }
}
