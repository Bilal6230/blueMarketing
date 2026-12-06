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

    /** Legacy DR/BOP party leg is credit; its counter leg is debit.
     * A dealer payable must therefore be the debit leg, not the party leg.
     * Bank BOP fixes the counter to the bank, so dealer settlement cannot
     * safely use that legacy polarity without a dedicated allocation contract.
     */
    public static function assertOutgoing(int $project,string $series,int $party,int $counter):void
    {
        if(!in_array($series,['DR','CP','BOP'],true))return;
        if(self::dealer($project,$party))
            throw new \DomainException('Dealer payable must be debited. Select the cash account as Child Account and dealer as Counter Account on DR.');
        $dealer=self::dealer($project,$counter);
        if(!$dealer)return;
        if($series==='BOP')throw new \DomainException('Dealer bank payment requires the dedicated dealer allocation workflow.');
        if(!Schema::hasTable('project_cash_accounts')||!DB::table('project_cash_accounts')
            ->where('project_id',$project)->where('account_mapping_id',$party)->where('is_active',1)->exists())
            throw new \DomainException('Select a configured project Cash Account for the credit leg of a dealer payment.');
    }
}
