<?php

namespace App\Services\Booking;

use App\Models\Booking;

/** Resolve the active ownership period, not the first buyer's account. */
final class BookingCurrentSale
{
    public static function state(Booking $booking, bool $lock=false): array
    {
        $history=BookingTransferRecoveryHistory::forCurrentOwner($booking);
        $original=app(BookingSalesAccountingResolver::class)->resolve($history['original']??$booking);
        abort_unless($original->isStructurallyValid() && $original->amountsConsistent,409,'Original booking sale requires reconciliation.');
        if(!$history){
            $paid=app(BookingPaidAmountResolver::class)->resolve($booking,$lock);
            return ['journal_id'=>$original->data['voucher_id'],'customer_account_id'=>$original->data['customer_pivot_id'],
                'sales_account_id'=>$original->data['total_sale_pivot_id'],'paid'=>$paid,'cash_paid'=>$paid['paid_to_date'],'transferred_credit'=>'0.00','transfer_fee'=>'0.00'];
        }
        $periods=$history['periods'];$latest=end($periods);
        abort_unless(isset($latest['sales_account_id'],$latest['new_principal'],$latest['new_account_id'],$latest['transfer_journal_id'])
            && (int)$latest['next_customer_id']===(int)$booking->customer_id
            && bccomp((string)$latest['new_principal'],(string)$booking->total_price,2)===0,409,'Current transfer sale requires reconciliation.');
        $paid=app(BookingPaidAmountResolver::class)->currentPosition($booking,$lock);
        $cash=$paid['paid_to_date'];$shift=$paid['transferred_credit'];
        $paid['paid_to_date']=bcadd($cash,$shift,2);
        return ['journal_id'=>$latest['transfer_journal_id'],'customer_account_id'=>$latest['new_account_id'],
            'sales_account_id'=>$latest['sales_account_id'],'paid'=>$paid,'cash_paid'=>$cash,'transferred_credit'=>$shift,'transfer_fee'=>bcadd((string)($latest['new_fee']??0),'0',2)];
    }
}
