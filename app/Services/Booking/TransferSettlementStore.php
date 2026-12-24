<?php

namespace App\Services\Booking;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\{DB,Schema};

/**
 * Transfer settlement evidence belongs to its existing, exact SV journal.
 * The project lock serializes new settlement numbers and charge links.
 * JSON keys used for lookups are typed integer IDs, not account names.
 */
final class TransferSettlementStore
{
    public static function available(): bool
    {
        return Schema::hasTable('journal_vouchers') && Schema::hasColumn('journal_vouchers','transfer_settlement');
    }

    private static function query(int $project)
    {
        return DB::table('journal_vouchers')->where('project_id',$project)->where('type','SV')
            ->whereNull('deleted_at')->whereNotNull('transfer_settlement');
    }

    private static function decode(object $header): object
    {
        $data=json_decode((string)$header->transfer_settlement,true,512,JSON_THROW_ON_ERROR);
        if(!is_array($data) || (int)($data['project_id']??0)!==(int)$header->project_id ||
            (int)($data['transfer_voucher_id']??0)!==(int)$header->id ||
            (int)($data['booking_id']??0)<1 ||
            !preg_match('/^TRANSFER-'.preg_quote((string)$data['booking_id'],'/').'(?:-|$)/D',(string)$header->reference)){
            throw new \DomainException('TRANSFER_SETTLEMENT_HEADER_MISMATCH');
        }
        $data['id']=(int)$header->id;
        return (object)$data;
    }

    private static function rows($query): Collection
    {
        return $query->orderBy('id')->get(['id','project_id','reference','transfer_settlement'])
            ->map(fn($row)=>self::decode($row));
    }

    public static function forProject(int $project): Collection
    {
        return self::available()?self::rows(self::query($project)):collect();
    }

    public static function forBooking(int $project,int $booking): Collection
    {
        return self::available()?self::rows(self::query($project)->where('transfer_settlement->booking_id',$booking)):collect();
    }

    public static function find(int $project,int $journalId): ?object
    {
        if(!self::available()) return null;
        return self::rows(self::query($project)->where('id',$journalId))->first();
    }

    public static function forAdjustment(int $project,int $adjustmentId): ?object
    {
        if(!self::available()) return null;
        $rows=self::rows(self::query($project)->where('transfer_settlement->adjustment_voucher_id',$adjustmentId));
        if($rows->count()>1) throw new \DomainException('TRANSFER_ADJUSTMENT_NOT_UNIQUE');
        return $rows->first();
    }

    public static function forReceipt(int $project,int $sourceId): Collection
    {
        return self::available()?self::rows(self::query($project)->whereJsonContains('transfer_settlement->receipt_ids',$sourceId)):collect();
    }

    public static function chargeLinkForOld(int $project,int $chargeId): ?object
    {
        return self::chargeLink($project,$chargeId,'old');
    }

    public static function chargeLinkForNew(int $project,int $chargeId): ?object
    {
        return self::chargeLink($project,$chargeId,'new');
    }

    private static function chargeLink(int $project,int $chargeId,string $side): ?object
    {
        if(!self::available()) return null;
        $rows=self::rows(self::query($project)->whereJsonContains('transfer_settlement->'.$side.'_charge_ids',$chargeId));
        if($rows->isEmpty()) return null;
        if($rows->count()!==1) throw new \DomainException('EC_TRANSFER_LINK_NOT_UNIQUE');
        $settlement=$rows->first();
        $matches=collect($settlement->charge_links??[])->filter(fn($link)=>(int)($link[$side.'_charge_id']??0)===$chargeId);
        if($matches->count()!==1) throw new \DomainException('EC_TRANSFER_LINK_MISSING');
        return (object)($matches->first()+[
            'project_id'=>$project,'booking_id'=>$settlement->booking_id,'settlement_id'=>$settlement->id,
            'transfer_voucher_id'=>$settlement->id,'old_customer_id'=>$settlement->old_customer_id,
            'new_customer_id'=>$settlement->new_customer_id,'transfer_date'=>$settlement->transfer_date,
        ]);
    }

    /** Persist metadata once, on the newly written, exact transfer journal. */
    public static function write(int $project,int $journalId,array $data): void
    {
        if(!self::available() || DB::transactionLevel()<1 ||
            !DB::table('projects')->where('id',$project)->lockForUpdate()->exists()){
            throw new \DomainException('TRANSFER_SETTLEMENT_TRANSACTION_REQUIRED');
        }
        $row=DB::table('journal_vouchers')->where('project_id',$project)->where('id',$journalId)
            ->where('type','SV')->whereNull('deleted_at')->lockForUpdate()->first();
        if(!$row || $row->transfer_settlement!==null) throw new \DomainException('TRANSFER_SETTLEMENT_ALREADY_EXISTS_OR_MISSING');
        $data['project_id']=$project;$data['transfer_voucher_id']=$journalId;
        $data['receipt_ids']=array_values(array_unique(array_map('intval',array_filter($data['receipt_ids']??[]))));
        $data['old_charge_ids']=array_values(array_map('intval',array_column($data['charge_links']??[],'old_charge_id')));
        $data['new_charge_ids']=array_values(array_map('intval',array_column($data['charge_links']??[],'new_charge_id')));
        if(count(array_unique($data['old_charge_ids']))!==count($data['old_charge_ids']) ||
            count(array_unique($data['new_charge_ids']))!==count($data['new_charge_ids'])){
            throw new \DomainException('EC_TRANSFER_LINK_NOT_UNIQUE');
        }
        foreach($data['old_charge_ids'] as $id) if(self::chargeLinkForOld($project,$id)) throw new \DomainException('EC_TRANSFER_ALREADY_LINKED');
        foreach($data['new_charge_ids'] as $id) if(self::chargeLinkForNew($project,$id)) throw new \DomainException('EC_TRANSFER_ALREADY_LINKED');
        $json=json_encode($data,JSON_THROW_ON_ERROR);
        // Run the same identity checks before persistence as on reads.
        $row->transfer_settlement=$json;self::decode($row);
        $updated=DB::table('journal_vouchers')->where('project_id',$project)->where('id',$journalId)
            ->whereNull('transfer_settlement')->update(['transfer_settlement'=>$json]);
        if($updated!==1) throw new \DomainException('TRANSFER_SETTLEMENT_WRITE_CONFLICT');
    }
}
