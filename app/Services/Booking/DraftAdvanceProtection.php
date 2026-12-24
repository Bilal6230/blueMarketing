<?php
namespace App\Services\Booking;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class DraftAdvanceProtection
{
    public static function source(int $project,int $id): void
    {
        if(Schema::hasTable('booking_transfer_receipt_links') && DB::table('booking_transfer_receipt_links')
            ->where('project_id',$project)->where('customer_ledger_id',$id)->exists())
            throw new \DomainException('This receipt is evidence in a file transfer settlement; reconcile the transfer before modifying the original.');
        if(Schema::hasTable('booking_transfer_charge_links') && DB::table('booking_transfer_charge_links')
            ->where('project_id',$project)->where(fn($q)=>$q->where('old_charge_id',$id)->orWhere('new_charge_id',$id))->exists())
            throw new \DomainException('This charge is part of a file transfer settlement; reconcile the transfer first.');
        if (!Schema::hasTable('customer_ledger') || !Schema::hasColumn('customer_ledger','reference')) return;
        if(DB::table('customer_ledger')->where('project_id',$project)->where('id',$id)->where('reference','like','DA-%')->exists())
            throw new \DomainException('Draft advance source is immutable; use the booking refund workflow.');
    }

    public static function journal(int $project,int $id): void
    {
        if(Schema::hasTable('booking_transfer_settlements') && DB::table('booking_transfer_settlements')
            ->where('project_id',$project)->where(fn($q)=>$q->where('transfer_voucher_id',$id)->orWhere('adjustment_voucher_id',$id))->exists())
            throw new \DomainException('File transfer settlement and adjustment journals are protected.');
        if (!Schema::hasTable('journal_vouchers') || !Schema::hasColumn('journal_vouchers','reference')) return;
        $journal=DB::table('journal_vouchers')->where('project_id',$project)->where('id',$id)->first();
        if($journal && preg_match('/^(?:BOOKING-|CANCEL-)(\d+)(?:-|$)/',(string)$journal->reference,$match)
            && Schema::hasTable('bookings') && Schema::hasColumn('bookings','lifecycle_status')
            && DB::table('bookings')->where('project_id',$project)->where('id',(int)$match[1])->where('lifecycle_status','approved')->exists())
            throw new \DomainException('Final booking sale and cancellation journal are protected.');
        if(DB::table('journal_vouchers')->where('project_id',$project)->where('id',$id)->where('reference','like','DA-SETTLE-%')->exists())
            throw new \DomainException('Booking advance settlement is protected.');
    }

    public static function batch(int $project,int $id): void
    {
        if(Schema::hasTable('finance_posting_cash_sources')){
            $source=DB::table('finance_posting_cash_sources')->where('posting_batch_id',$id)->value('customer_ledger_id');
            if($source)self::source($project,(int)$source);
        }
        if(Schema::hasTable('finance_posting_journal_sources')){
            $source=DB::table('finance_posting_journal_sources')->where('posting_batch_id',$id)->value('journal_voucher_id');
            if($source)self::journal($project,(int)$source);
        }
    }
}
