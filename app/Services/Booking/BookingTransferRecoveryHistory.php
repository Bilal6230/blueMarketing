<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\JournalVoucher;
use App\Models\JournalVoucherDetail;
use App\Models\Ledger;
use App\Models\ProjectHeadSubhead;
use DomainException;

/** Read-only ownership history. Transfer drafts are operational ownership
 * records, not proof of posted cash. Cash custody is checked separately. */
final class BookingTransferRecoveryHistory
{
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
        $principal = JournalVoucherDetail::where('journal_voucher_id', $sale->first()->id)->get()
            ->filter(fn ($d) => bccomp((string) $d->debit, '0', 2) > 0);
        if ($principal->count() !== 1) $fail();
        $detail = $principal->first();
        $pivot = ProjectHeadSubhead::whereKey($detail->account_id)->where('project_id', $booking->project_id)
            ->where('plot_id', $booking->plot_id)->first();
        if (!$pivot || !$pivot->customer_id) $fail();
        $original = clone $booking;
        $original->customer_id = $pivot->customer_id;
        $original->total_price = $detail->debit;
        $owner = (int) $pivot->customer_id;
        $price = (string) $detail->debit;
        $customers = [$owner];
        $periods = [];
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
                $amount = (string) ($index === 0 ? $line->debit : $line->credit);
                if (!$source || (int) $source->customer_id !== (int) $account->customer_id
                    || (int) $source->project_id !== (int) $booking->project_id
                    || (int) $source->plot_id !== (int) $booking->plot_id
                    || $source->transaction_type !== 'Bo' || (int) $source->is_active !== 1
                    || bccomp($amount, '0', 2) <= 0
                    || bccomp((string) ($index === 0 ? \App\Services\Finance\FinancialAmountColumns::debit($source,true) : \App\Services\Finance\FinancialAmountColumns::credit($source,true)), $amount, 2) !== 0
                    || bccomp((string) ($index === 0 ? \App\Services\Finance\FinancialAmountColumns::credit($source,true) : \App\Services\Finance\FinancialAmountColumns::debit($source,true)), '0', 2) !== 0
                    || bccomp((string) \App\Services\Finance\FinancialAmountColumns::debit($legs->first(),true), (string) $line->debit, 2) !== 0
                    || bccomp((string) \App\Services\Finance\FinancialAmountColumns::credit($legs->first(),true), (string) $line->credit, 2) !== 0) $fail();
                $parties[] = [(int) $account->customer_id, $amount];
                $pivots[(int) $account->customer_id][] = (int) $account->id;
            }
            if ($parties[0][0] !== $owner || bccomp($parties[0][1], $price, 2) !== 0 || $parties[1][0] === $owner) $fail();
            $periods[] = ['customer_id'=>$owner, 'total_price'=>$price, 'transfer_date'=>$transfer->date ?? $transfer->created_at, 'next_customer_id'=>$parties[1][0]];
            [$owner, $price] = $parties[1];
            $customers[] = $owner;
        }
        if ($owner !== (int) $booking->customer_id || bccomp($price, (string) $booking->total_price, 2) !== 0) $fail();
        return ['original' => $original, 'customers' => array_values(array_unique($customers)), 'pivots' => $pivots, 'periods' => $periods];
    }
}
