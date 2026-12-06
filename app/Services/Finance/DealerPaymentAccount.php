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

    /** DR uses the existing debit counter; BOP uses an explicit dealer
     * debit party and the verified bank credit. Never infer CV allocation.
     */
    public static function assertOutgoing(int $project,string $series,int $party,int $counter):void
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
        if(!Schema::hasTable('project_cash_accounts')||!DB::table('project_cash_accounts')
            ->where('project_id',$project)->where('account_mapping_id',$party)->where('is_active',1)->exists())
            throw new \DomainException('Select a configured project Cash Account for the credit leg of a dealer payment.');
    }

    /** Existing dealer identities remain usable for settlement even if their
     * registration is inactive; the account itself must be posting-enabled.
     */
    public static function bankDealerDebit(int $project,string $series,int $party):bool
    {
        return $series==='BOP' && self::dealer($project,$party)!==null;
    }
}
