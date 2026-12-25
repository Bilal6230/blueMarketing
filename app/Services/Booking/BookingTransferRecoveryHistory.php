<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\JournalVoucher;
use App\Models\JournalVoucherDetail;
use App\Models\Ledger;
use App\Models\ProjectHeadSubhead;
use DomainException;
use App\Services\Finance\FinancialAmountColumns;

/** Read-only ownership history. Transfer drafts are operational ownership
 * records, not proof of posted cash. Cash custody is checked separately. */
final class BookingTransferRecoveryHistory
{
    /** A former owner's receipts remain recovery history but never count as
     * current-owner payments (including an owner who buys the plot back). */
    public static function currentReceipt(Booking $booking, object $receipt, ?array $history): bool
    {
        if ((int) $receipt->customer_id !== (int) $booking->customer_id) return false;
        if (!$history) return true;
        $periods = $history['periods'];
        $last = end($periods);
        // If the current owner never held this booking previously, the
        // customer/link identity is sufficient (even for backdated receipts).
        if (!in_array((int)$booking->customer_id, array_column($periods, 'customer_id'), true)) return true;
        // A returning owner needs immutable creation ordering, not only
        // an effective date which users can legitimately backdate.
        if (empty($receipt->created_at) || empty($last['transfer_created_at']))
            throw new DomainException('TRANSFER_RECEIPT_PERIOD_REQUIRED');
        $receiptTime = (string)$receipt->created_at;
        $transferTime = (string)$last['transfer_created_at'];
        if ($receiptTime === $transferTime) throw new DomainException('TRANSFER_RECEIPT_PERIOD_REQUIRED');
        return $receiptTime > $transferTime;
    }

    /** Legacy refund-only transfers historically lack reliable origin
     * custody; preserve current-customer reports. New explicit settlements
     * must have a verifiable transfer chain regardless of lifecycle era. */
    public static function forCurrentOwner(Booking $booking): ?array
    {
        if($booking->lifecycle_status==='approved')return self::resolve($booking);
        if(TransferSettlementStore::available() && TransferSettlementStore::forBooking((int)$booking->project_id,(int)$booking->id)->isNotEmpty()){
            $history=self::resolve($booking);
            if(!$history)throw new DomainException('TRANSFER_HISTORY_RECONCILIATION_REQUIRED');
            return $history;
        }
        return null;
    }

    /** A payment shift is evidence-backed credit, not collected cash. */
    public static function currentCredit(Booking $booking, ?array $history): string
    {
        if(!$history || !TransferSettlementStore::available()) return '0.00';
        $periods=$history['periods'];$last=end($periods);
        $row=TransferSettlementStore::find((int)$booking->project_id,(int)$last['transfer_journal_id']);
        if(!$row)return '0.00'; // historical refund-only transfer
        $fail=static function():never { throw new DomainException('TRANSFER_ADJUSTMENT_RECONCILIATION_REQUIRED'); };
        if((int)$row->booking_id!==(int)$booking->id || (int)$row->transfer_voucher_id!==(int)$last['transfer_journal_id'])$fail();
        if((int)$row->old_customer_id!==$last['customer_id'] || (int)$row->new_customer_id!==$last['next_customer_id'] ||
            (int)$row->old_account_id!==$last['old_account_id'] || (int)$row->new_account_id!==$last['new_account_id'])
            $fail();
        $amount=bcadd((string)$row->shift_amount,'0',2);
        if(bccomp($amount,'0',2)<0)$fail();
        if($amount==='0.00'){
            if($row->adjustment_voucher_id!==null)$fail();
            return $amount;
        }
        $journal=JournalVoucher::where('project_id',$booking->project_id)->whereKey($row->adjustment_voucher_id)
            ->where('type','TAV')->where('reference','TRANSFER-ADJUSTMENT-'.$last['transfer_journal_id'])->first();
        if(!$journal || $journal->status!=='approved' ||
            bccomp((string)$journal->total_debit,$amount,2)!==0 ||
            bccomp((string)$journal->total_credit,$amount,2)!==0)$fail();
        $details=JournalVoucherDetail::where('journal_voucher_id',$journal->id)->get();
        if($details->count()!==2)$fail();
        $legs=Ledger::where('type',$journal->type)->where('type_id',$journal->id)->where('reference',$booking->id)->where('is_active',1)->get();
        if($legs->count()!==2)$fail();
        foreach([[$row->old_account_id,$amount,'0.00'],[$row->new_account_id,'0.00',$amount]] as [$account,$debit,$credit]){
            $detail=$details->where('account_id',$account);
            if($detail->count()!==1)$fail();
            $detail=$detail->first();
            if(bccomp((string)$detail->debit,$debit,2)!==0 || bccomp((string)$detail->credit,$credit,2)!==0)$fail();
            $leg=$legs->where('project_head_subheads_id',$account)->where('journal_voucher_detail_id',$detail->id);
            if($leg->count()!==1)$fail();
            $leg=$leg->first();
            if(bccomp((string)FinancialAmountColumns::debit($leg,true),$debit,2)!==0 ||
                bccomp((string)FinancialAmountColumns::credit($leg,true),$credit,2)!==0)$fail();
        }
        return $amount;
    }

    public static function resolve(Booking $booking): ?array
    {
        $reference = 'TRANSFER-' . $booking->id;
        $transfers = JournalVoucher::where('project_id', $booking->project_id)->where('type', 'SV')
            ->where(fn ($q) => $q->where('reference', $reference)->orWhere('reference', 'like', $reference . '-%'))
            ->orderBy('id')->get();
        if ($transfers->isEmpty()) return null;

        $fail = static function (): never { throw new DomainException('TRANSFER_HISTORY_RECONCILIATION_REQUIRED'); };
        $sale = JournalVoucher::where('project_id', $booking->project_id)->where('type', 'SV')
            ->where('reference', 'BOOKING-' . $booking->id)->get();
        if ($sale->count() !== 1) $fail();
        $canonical = FinancialAmountColumns::columns('ledgers',true)['debit'] === 'debit';
        $originalDebitColumn=($canonical || $booking->lifecycle_status==='approved')?'debit':'credit';
        // A resale with a loss contains another debit to an income account.
        // Resolve principal by exact original buyer/plot/project posting, never
        // simply by finding the only positive debit in the voucher.
        $partyIds=ProjectHeadSubhead::where('project_id',$booking->project_id)->where('plot_id',$booking->plot_id)
            ->whereNotNull('customer_id')->pluck('id');
        $principal = JournalVoucherDetail::where('journal_voucher_id', $sale->first()->id)->whereIn('account_id',$partyIds)->get()
            ->filter(fn ($d) => bccomp((string) $d->{$originalDebitColumn}, '0', 2) > 0);
        if ($principal->count() !== 1) $fail();
        $detail = $principal->first();
        $pivot = ProjectHeadSubhead::whereKey($detail->account_id)->where('project_id', $booking->project_id)
            ->where('plot_id', $booking->plot_id)->first();
        if (!$pivot || !$pivot->customer_id) $fail();
        $original = clone $booking;
        $original->customer_id = $pivot->customer_id;
        $original->total_price = $detail->{$originalDebitColumn};
        $owner = (int) $pivot->customer_id;
        $price = (string) $detail->{$originalDebitColumn};
        $customers = [$owner];
        $periods = [];
        // Transfer SVs used the reversed detail layout only before canonical conversion.
        $pivots = [$owner => [(int) $pivot->id]];
        foreach ($transfers as $transfer) {
            if (!in_array($transfer->status, ['pending', 'approved'], true)) $fail();
            $details = JournalVoucherDetail::where('journal_voucher_id', $transfer->id)->get();
            if (bccomp((string) $details->sum('debit'), (string) $details->sum('credit'), 2) !== 0
                || bccomp((string) $transfer->total_debit, (string) $details->sum('debit'), 2) !== 0
                || bccomp((string) $transfer->total_credit, (string) $details->sum('credit'), 2) !== 0) $fail();
            $old = $details->filter(fn ($d) => str_starts_with((string) $d->description, 'Old Party Credit  - '));
            $new = $details->filter(fn ($d) => str_starts_with((string) $d->description, 'New Party Payment OUT - '));
            if ($old->count() !== 1 || $new->count() !== 1) $fail();
            $parties = [];
            foreach ([$old->first(), $new->first()] as $index => $line) {
                $account = ProjectHeadSubhead::whereKey($line->account_id)->where('project_id', $booking->project_id)
                    ->where('plot_id', $booking->plot_id)->first();
                $legs = Ledger::where('type', 'SV')->where('type_id', $transfer->id)
                    ->where('reference', $booking->id)->where('journal_voucher_detail_id', $line->id)
                    ->where('project_head_subheads_id', $line->account_id)->where('is_active', 1)->get();
                if (!$account || !$account->customer_id || $legs->count() !== 1) $fail();
                $source = $legs->first()->customerLedger;
                $creditParty = $index === 0;
                $detailDebit = (string) ($canonical ? $line->debit : $line->credit);
                $detailCredit = (string) ($canonical ? $line->credit : $line->debit);
                $amount = $creditParty ? $detailCredit : $detailDebit;
                if (!$source || (int) $source->customer_id !== (int) $account->customer_id
                    || (int) $source->project_id !== (int) $booking->project_id
                    || (int) $source->plot_id !== (int) $booking->plot_id
                    || $source->transaction_type !== 'Bo' || (int) $source->is_active !== 1
                    || bccomp($amount, '0', 2) <= 0
                    || bccomp($creditParty ? $detailDebit : $detailCredit, '0', 2) !== 0
                    || bccomp((string) ($creditParty ? \App\Services\Finance\FinancialAmountColumns::credit($source,false) : \App\Services\Finance\FinancialAmountColumns::debit($source,false)), $amount, 2) !== 0
                    || bccomp((string) ($creditParty ? \App\Services\Finance\FinancialAmountColumns::debit($source,false) : \App\Services\Finance\FinancialAmountColumns::credit($source,false)), '0', 2) !== 0
                    || bccomp((string) \App\Services\Finance\FinancialAmountColumns::debit($legs->first(),false), $detailDebit, 2) !== 0
                    || bccomp((string) \App\Services\Finance\FinancialAmountColumns::credit($legs->first(),false), $detailCredit, 2) !== 0) $fail();
                $parties[] = [(int) $account->customer_id, $amount, (int)$account->id];
                $pivots[(int) $account->customer_id][] = (int) $account->id;
            }
            if ($parties[0][0] !== $owner || bccomp($parties[0][1], $price, 2) !== 0 || $parties[1][0] === $owner) $fail();
            $debitColumn=$canonical?'debit':'credit';
            $creditColumn=$canonical?'credit':'debit';
            $system=ProjectHeadSubhead::where('project_id',$booking->project_id)->whereNull('plot_id')->whereNull('customer_id')
                ->whereIn('id',$details->pluck('account_id'))->pluck('id');
            $pairs=[];
            foreach($details->whereIn('account_id',$system)->groupBy('account_id') as $account=>$lines){
                $debits=$lines->filter(fn($line)=>bccomp((string)$line->{$debitColumn},$price,2)===0&&bccomp((string)$line->{$creditColumn},'0',2)===0);
                $credits=$lines->filter(fn($line)=>bccomp((string)$line->{$creditColumn},$price,2)===0&&bccomp((string)$line->{$debitColumn},'0',2)===0);
                if($debits->count()===1 && $credits->count()===1){
                    $named=(str_contains((string)$debits->first()->description,'Total Sale Settlement OUT')||str_ends_with((string)$debits->first()->description,' | Sales debit'))
                        && (str_contains((string)$credits->first()->description,'Total Sale Settlement IN')||str_ends_with((string)$credits->first()->description,' | Sales credit'));
                    $pairs[]=['id'=>(int)$account,'named'=>$named,'lines'=>[$debits->first(),$credits->first()]];
                }
            }
            $named=array_values(array_filter($pairs,fn($pair)=>$pair['named']));
            if($named)$pairs=$named;
            if(count($pairs)!==1)$fail();
            foreach($pairs[0]['lines'] as $line){
                $legs=Ledger::where('type','SV')->where('type_id',$transfer->id)->where('reference',$booking->id)
                    ->where('journal_voucher_detail_id',$line->id)->where('project_head_subheads_id',$line->account_id)->where('is_active',1)->get();
                if($legs->count()!==1 || bccomp((string)FinancialAmountColumns::debit($legs->first(),false),(string)$line->{$debitColumn},2)!==0
                    || bccomp((string)FinancialAmountColumns::credit($legs->first(),false),(string)$line->{$creditColumn},2)!==0)$fail();
            }
            $newFee='0.00';
            $fees=$details->filter(fn($line)=>str_starts_with((string)$line->description,'File Transfer Fee OUT - '));
            if($fees->count()>1)$fail();
            if($fees->count()===1){
                $line=$fees->first();
                $feeAccount=(int)$line->account_id;
                $payer=$feeAccount===$parties[0][2]?$parties[0][0]:($feeAccount===$parties[1][2]?$parties[1][0]:null);
                $legs=Ledger::where('type','SV')->where('type_id',$transfer->id)->where('reference',$booking->id)
                    ->where('journal_voucher_detail_id',$line->id)->where('project_head_subheads_id',$feeAccount)->where('is_active',1)->get();
                $source=$legs->count()===1?$legs->first()->customerLedger:null;
                $fee=(string)$line->{$debitColumn};
                if(!$payer||!$source||$source->transaction_type!=='CP'||(int)$source->customer_id!==$payer
                    || (int)$source->project_id!==(int)$booking->project_id || (int)$source->plot_id!==(int)$booking->plot_id
                    || (int)$source->is_active!==1 || bccomp($fee,'0',2)<=0 || bccomp((string)$line->{$creditColumn},'0',2)!==0
                    || bccomp((string)FinancialAmountColumns::debit($source,false),$fee,2)!==0
                    || bccomp((string)FinancialAmountColumns::credit($source,false),'0',2)!==0
                    || bccomp((string)FinancialAmountColumns::debit($legs->first(),false),$fee,2)!==0
                    || bccomp((string)FinancialAmountColumns::credit($legs->first(),false),'0',2)!==0)$fail();
                if($payer===$parties[1][0])$newFee=bcadd($fee,'0',2);
            }
            $periods[] = ['customer_id'=>$owner, 'total_price'=>$price, 'transfer_date'=>$transfer->date ?? $transfer->created_at, 'next_customer_id'=>$parties[1][0], 'transfer_created_at'=>$transfer->created_at, 'transfer_journal_id'=>(int)$transfer->id, 'old_account_id'=>$parties[0][2], 'new_account_id'=>$parties[1][2],
                'sales_account_id'=>$pairs[0]['id'],'new_principal'=>bcadd($parties[1][1],'0',2),'new_fee'=>$newFee];
            [$owner, $price] = $parties[1];
            $customers[] = $owner;
        }
        if ($owner !== (int) $booking->customer_id || bccomp($price, (string) $booking->total_price, 2) !== 0) $fail();
        return ['original' => $original, 'customers' => array_values(array_unique($customers)), 'pivots' => $pivots, 'periods' => $periods];
    }
}
