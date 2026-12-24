<?php
namespace App\Services\Finance;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class DealerPaymentAccount
{
    public static function dealer(int $project,int $account):?object
    {
        if(!Schema::hasTable('dealers'))return null;
        return DB::table('dealers')->where('project_id',$project)
            ->where('project_head_subhead_id',$account)->first();
    }

    public static function options(int $project): array
    {
        if(!Schema::hasTable('dealers'))return [];
        $accounts=\App\Models\ProjectHeadSubhead::availableForPosting()->where('project_id',$project)
            ->with(['headAccounting','subheadAccounting'])->get()->keyBy('id');
        return DB::table('dealers')->where('project_id',$project)->orderBy('name')->get()
            ->filter(fn($d)=>$accounts->has($d->project_head_subhead_id))
            ->map(function($d)use($accounts){
                $a=$accounts->get($d->project_head_subhead_id);
                return ['id'=>(int)$d->id,'name'=>$d->name,'code'=>$d->dealer_code ?? 'DLR-'.str_pad((string)$d->id,7,'0',STR_PAD_LEFT),'mapping'=>(int)$a->id,
                    'type'=>(int)$a->headAccounting->acct_type,'head'=>(int)$a->head_accounting_id,
                    'sub'=>(int)$a->subhead_accounting_id,'head_name'=>$a->headAccounting->name,
                    'sub_name'=>$a->subheadAccounting->name];
            })->values()->all();
    }

    public static function assertSelection(int $project,string $series,int $dealerId,int $party,int $counter,int $paymentType=1):void
    {
        if(!$dealerId)return;
        $mapping=$series==='BOP'?$party:$counter;
        $dealer=self::dealer($project,$mapping);
        if(!in_array($series,['DR','CP','BOP'],true)||!$dealer||(int)$dealer->id!==$dealerId
            || ($series==='BOP'? !in_array($paymentType,[2,3],true):$paymentType!==1))
            throw new \DomainException('Selected dealer does not match the project payable account.');
    }

    /** DR uses the existing debit counter; BOP uses an explicit dealer
     * debit party and the verified bank credit. Never infer CV allocation.
     */
    public static function assertOutgoing(int $project,string $series,int $party,int $counter,int $paymentType=1):void
    {
        if(!in_array($series,['DR','CP','BOP'],true))return;
        $partyDealer=self::dealer($project,$party);
        $counterDealer=self::dealer($project,$counter);
        if($series==='BOP'){
            if($counterDealer)throw new \DomainException('A dealer payable cannot be the bank account.');
            return;
        }
        if($partyDealer)
            throw new \DomainException('Select the cash account as Child Account and dealer as Debit Account for DR.');
        if(!$counterDealer)return;
        if($paymentType!==1)throw new \DomainException('Use BOP for a verified bank dealer payment.');
        if(!Schema::hasTable('project_cash_accounts')||!DB::table('project_cash_accounts')
            ->where('project_id',$project)->where('account_mapping_id',$party)->where('is_active',1)->exists())
            throw new \DomainException('Select a configured project Cash Account for the credit leg of a dealer payment.');
    }

    /** Validate the same account identity under the project-locked writer.
     * A dealer may remain inactive for new sales while old liabilities are paid.
     */
    public static function assertMappedSelection(int $project,string $series,int $dealerId,int $party,int $counter,int $paymentType):void
    {
        if(!in_array($series,['DR','CP','BOP'],true) && !$dealerId)return;
        self::assertSelection($project,$series,$dealerId,$party,$counter,$paymentType);
        self::assertOutgoing($project,$series,$party,$counter,$paymentType);
        if(!$dealerId)return;
        foreach([$party,$counter] as $mapping){
            if(!\App\Models\ProjectHeadSubhead::availableForPosting()
                ->where('project_id',$project)->whereKey($mapping)->lockForUpdate()->first())
                throw new \DomainException('Dealer payment accounts changed. Refresh the form.');
        }
    }

    /** Existing dealer identities remain usable for settlement even if their
     * registration is inactive; the account itself must be posting-enabled.
     */
    public static function bankDealerDebit(int $project,string $series,int $party):bool
    {
        return $series==='BOP' && self::dealer($project,$party)!==null;
    }
}
