<?php

namespace App\Services\Finance;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Collection;

/**
 * Real two-leg accounting for new BOR/BOP vouchers. Existing allocations
 * without bank_account_id retain their original historical single-leg shape.
 * Bank account is tied to the immutable allocation, not a browser-only field.
 */
final class BalancedBankVoucherIntegrity
{
    public static function bankAccount(int $projectId, int $bankId, int $partyMapping): object
    {
        if($projectId<1 || $bankId<1 || !Schema::hasTable('project_bank_accounts')){
            throw new \DomainException('BANK_VOUCHER_BANK_ACCOUNT_REQUIRED');
        }
        $bank=DB::table('project_bank_accounts')
            ->where('project_id',$projectId)->where('id',$bankId)
            ->where('is_active',1)->lockForUpdate()->first();
        if(!$bank || (int)$bank->account_mapping_id===$partyMapping
            || !\App\Models\ProjectHeadSubhead::availableForPosting()
                ->where('project_id',$projectId)
                ->where('id',$bank->account_mapping_id)->exists()){
            throw new \DomainException('BANK_VOUCHER_BANK_ACCOUNT_PROJECT_OR_MAPPING_INVALID');
        }
        return $bank;
    }

    /** Native and dealer payments have one canonical accounting convention.
     * The dealer exception applies only to the old physical ledger encoding. */
    public static function ledgerAmounts(string $series, bool $bank, mixed $amount, bool $dealerDebit=false): array
    {
        if (!in_array($series, ['BOR','BOP'], true)) {
            throw new \DomainException('BANK_VOUCHER_INVALID_SERIES');
        }
        $debit=($series==='BOR')===$bank;
        return FinancialAmountColumns::amounts('ledgers',$series==='BOP' && $dealerDebit,$debit?$amount:0,$debit?0:$amount);
    }

    public static function assert(int $projectId,string $series,object $source,
        object $allocation,Collection $legs): void
    {
        if(!in_array($series,['BOR','BOP'],true) || !$allocation->bank_account_id
            || $legs->count()!==2 || $projectId<1) {
            throw new \DomainException('BANK_VOUCHER_BALANCED_LEGS_REQUIRED');
        }
        $bank=DB::table('project_bank_accounts')
            ->where('project_id',$projectId)
            ->where('id',$allocation->bank_account_id)->first();
        if(!$bank)throw new \DomainException('BANK_VOUCHER_BANK_ACCOUNT_IDENTITY_INVALID');
        $amount=round((float)$allocation->amount,2);
        $incoming=$series==='BOR';
        $sourceCredit=round((float)FinancialAmountColumns::credit($source,false),2);
        $sourceDebit=round((float)FinancialAmountColumns::debit($source,false),2);
        if($amount<=0 || ($incoming && ($sourceCredit!==$amount || $sourceDebit!==0.0))
            || (!$incoming && ($sourceDebit!==$amount || $sourceCredit!==0.0))){
            throw new \DomainException('BANK_VOUCHER_SOURCE_DIRECTION_INVALID');
        }
        $bankLegs=$legs->filter(fn($leg)=>
            (int)$leg->project_head_subheads_id===(int)$bank->account_mapping_id);
        $otherLegs=$legs->reject(fn($leg)=>
            (int)$leg->project_head_subheads_id===(int)$bank->account_mapping_id);
        if($bankLegs->count()!==1 || $otherLegs->count()!==1) {
            throw new \DomainException('BANK_VOUCHER_COUNTER_ACCOUNT_INVALID');
        }
        $bankLeg=$bankLegs->first();
        $counter=$otherLegs->first();
        $dealerDebit=DealerPaymentAccount::bankDealerDebit($projectId,$series,(int)$counter->project_head_subheads_id);
        $bankDebit=round((float)FinancialAmountColumns::debit($bankLeg,$dealerDebit),2);
        $bankCredit=round((float)FinancialAmountColumns::credit($bankLeg,$dealerDebit),2);
        $partyDebit=round((float)FinancialAmountColumns::debit($counter,$dealerDebit),2);
        $partyCredit=round((float)FinancialAmountColumns::credit($counter,$dealerDebit),2);
        if($bankDebit!==($incoming?$amount:0.0) || $bankCredit!==($incoming?0.0:$amount)
            || $partyDebit!==($incoming?0.0:$amount) || $partyCredit!==($incoming?$amount:0.0)) {
            throw new \DomainException('BANK_VOUCHER_DOUBLE_ENTRY_DIRECTION_INVALID');
        }
        $expected=in_array((string)$source->transaction_type,['CR','BOR'],true)
            ? 'BOR':'BOP';
        if($expected!==$series ||
            $legs->contains(fn($leg)=>!in_array((string)$leg->type,
                [$series,$series==='BOR'?'CR':'CP'],true))){
            throw new \DomainException('BANK_VOUCHER_DOUBLE_ENTRY_IDENTITY_INVALID');
        }
    }
}
