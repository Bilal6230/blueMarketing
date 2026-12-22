<?php

namespace App\Services\Finance;

/**
 * Bank voucher postings represent ONE directional accounting movement.
 * This guard is shared by approval and audited allocation release/void.
 */
final class BankVoucherLegIntegrity
{
    public static function assert(
        string $series,
        object $source,
        object $leg,
        float $allocationAmount
    ): void {
        if (!in_array($series, ['CR','DR','BOR','BOP','PPR'], true)) {
            throw new \DomainException('Unsupported bank voucher direction.');
        }
        $incoming=in_array($series,['CR','BOR'],true);
        $sourceCredit=round((float)FinancialAmountColumns::credit($source,$series==='PPR'),2);
        $sourceDebit=round((float)FinancialAmountColumns::debit($source,$series==='PPR'),2);
        $legCredit=round((float)FinancialAmountColumns::credit($leg,false),2);
        $legDebit=round((float)FinancialAmountColumns::debit($leg,false),2);
        $amount=round($allocationAmount,2);
        if($series==='PPR'){
            // Both source and linked receivable represent customer credit.
            if($amount<=0 || $sourceCredit!==$amount || $sourceDebit!==0.0
                || $legCredit!==$amount || $legDebit!==0.0){
                throw new \DomainException('PPR verified bank allocation does not match its receipt ledger.');
            }
            return;
        }
        if ($amount<=0
            || ($incoming && ($sourceCredit!==$amount || $sourceDebit!==0.0
                || $legCredit!==$amount || $legDebit!==0.0))
            || (!$incoming && ($sourceDebit!==$amount || $sourceCredit!==0.0
                || $legDebit!==$amount || $legCredit!==0.0))) {
            throw new \DomainException('Bank voucher posting direction or allocated amount mismatch.');
        }
    }
}
