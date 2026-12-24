<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\BookingVoucher;
use App\Models\CustomerLedger;
use DomainException;
use Carbon\Carbon;

final class BookingPaidAmountResolver
{
    public function resolve(Booking $booking, bool $lock = false, bool $recovery = false): array
    {
        $history = $recovery ? BookingTransferRecoveryHistory::forCurrentOwner($booking) : null;
        $links = BookingVoucher::query()
            ->where('booking_id', $booking->id)
            ->where('voucher_series', 'PPR')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get();

        $linkedIds = $links->pluck('customer_ledger_id')->filter()->unique()->values();
        $receipts = CustomerLedger::query()
            ->whereIn('id', $linkedIds)
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->get()->keyBy('id');

        // Legacy rows are not assigned by plot or customer. A possibly relevant
        // unlinked receipt requires manual attribution before a price amendment.
        $unlinked = CustomerLedger::query()
            ->where('project_id', $booking->project_id)
            ->where('plot_id', $booking->plot_id)
            ->where('transaction_type', 'PPR')
            ->where('is_active', 1)
            ->whereDate('date', '>=', Carbon::parse($booking->booking_date)->toDateString())
            ->when((int)$booking->cancel_status === 1 && $booking->cancel_posted_at, fn ($query) => $query->whereDate('date', '<=', Carbon::parse($booking->cancel_posted_at)->toDateString()))
            ->whereDoesntHave('bookingVoucher', fn ($query) => $query->whereNotNull('booking_id'))
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->exists();
        if ($unlinked) {
            throw new DomainException('PAYMENT_ATTRIBUTION_REQUIRED');
        }

        $result = [
            'paid_to_date' => '0.00',
            'counted_receipt_ids' => [],
            'excluded_pending_ids' => [],
            'excluded_returned_ids' => [],
            'excluded_bounced_ids' => [],
        ];

        foreach ($links->unique('customer_ledger_id') as $link) {
            $receipt = $receipts->get($link->customer_ledger_id);
            if (!$receipt || (string) $receipt->transaction_type !== 'PPR'
                || (int) $receipt->project_id !== (int) $booking->project_id
                || (int) $receipt->plot_id !== (int) $booking->plot_id
                || !in_array((int) $receipt->customer_id, $history['customers'] ?? [(int) $booking->customer_id], true)) {
                throw new DomainException('PAYMENT_ATTRIBUTION_REQUIRED');
            }
            if ((int) $receipt->is_active !== 1) {
                if(\Illuminate\Support\Facades\Schema::hasTable('daily_voucher_approvals') &&
                    \Illuminate\Support\Facades\DB::table('daily_voucher_approvals')->where('project_id',$booking->project_id)
                        ->where('source_table','customer_ledger')->where('source_id',$receipt->id)->where('status','pending')->exists()){
                    $result['excluded_pending_ids'][]=$receipt->id;
                }
                continue;
            }

            if($booking->lifecycle_status==='approved' && ((int)$receipt->payment_type===1 || (int)$receipt->passing_status===1)){
                $this->assertFinalReceipt($booking,$link,$receipt,$history);

            }
            $status = $receipt->passing_status;
            if ((int) $receipt->payment_type === 1 && $status === null) {
                $result['paid_to_date'] = bcadd($result['paid_to_date'], (string) \App\Services\Finance\FinancialAmountColumns::credit($receipt,true), 2);
                $result['counted_receipt_ids'][] = (int) $receipt->id;
            } elseif (in_array((int) $receipt->payment_type, [2, 3], true) && (int) $status === 1) {
                $result['paid_to_date'] = bcadd($result['paid_to_date'], (string) \App\Services\Finance\FinancialAmountColumns::credit($receipt,true), 2);
                $result['counted_receipt_ids'][] = (int) $receipt->id;
            } elseif ($status === null || (int) $status === 0) {
                $result['excluded_pending_ids'][] = $receipt->id;
            } elseif ((int) $status === 2) {
                $result['excluded_returned_ids'][] = $receipt->id;
            } elseif ((int) $status === 3) {
                $result['excluded_bounced_ids'][] = $receipt->id;
            } else {
                throw new DomainException('PAYMENT_ATTRIBUTION_REQUIRED');
            }
        }

        return $result;
    }
    /** Verify all historical receipt custody, then isolate the current
     * ownership period and evidence-backed (non-cash) transferred credit. */
    public function currentPosition(Booking $booking,bool $lock=false): array
    {
        $history=BookingTransferRecoveryHistory::forCurrentOwner($booking);
        $result=$this->resolve($booking,$lock,true);
        if($history){
            $ids=collect($result['counted_receipt_ids'])->merge($result['excluded_pending_ids'])
                ->merge($result['excluded_returned_ids'])->merge($result['excluded_bounced_ids'])->unique();
            $rows=CustomerLedger::whereIn('id',$ids)->get()->keyBy('id');
            foreach(['counted_receipt_ids','excluded_pending_ids','excluded_returned_ids','excluded_bounced_ids'] as $key){
                $result[$key]=array_values(array_filter($result[$key],fn($id)=>BookingTransferRecoveryHistory::currentReceipt($booking,$rows[$id],$history)));
            }
            $result['paid_to_date']='0.00';
            foreach($result['counted_receipt_ids'] as $id)$result['paid_to_date']=bcadd($result['paid_to_date'],
                (string)\App\Services\Finance\FinancialAmountColumns::credit($rows[$id],true),2);
        }
        $result['transferred_credit']=BookingTransferRecoveryHistory::currentCredit($booking,$history);
        $result['history']=$history;
        return $result;
    }

    private function assertFinalReceipt(Booking $booking, BookingVoucher $link, CustomerLedger $receipt, ?array $history = null): void
    {
        $db = \Illuminate\Support\Facades\DB::class;
        $money = \App\Services\Finance\OriginalCustomerWorkflow::class;
        $fail = static function (): never { throw new DomainException('FINAL_RECEIPT_POSTING_RECONCILIATION_REQUIRED'); };
        $project = (int) $booking->project_id;
        $amount = $money::money(\App\Services\Finance\FinancialAmountColumns::credit($receipt,true));
        if ($amount === '0.00' || $money::money(\App\Services\Finance\FinancialAmountColumns::debit($receipt,true)) !== '0.00'
            || (int) $link->project_id !== $project || (int) $link->customer_id !== (int) $receipt->customer_id
            || (int) $link->plot_id !== (int) $booking->plot_id || (int) $link->is_active !== 1
            || $money::money($link->amount) !== $amount || !$link->ledger_id) {
            $fail();
        }
        $links = BookingVoucher::where('customer_ledger_id', $receipt->id)->where('voucher_series', 'PPR')->count();
        $batches = $db::table('finance_posting_cash_sources')->where('customer_ledger_id', $receipt->id)->pluck('posting_batch_id');
        if ($links !== 1 || $batches->count() !== 1) $fail();
        $batch = $db::table('finance_posting_batches')->where('id', $batches->first())->where('project_id', $project)->first();
        if (!$batch || !$batch->posted_at || ($batch->archived_at ?? null) !== null || $batch->reversal_of_batch_id !== null
            || $db::table('finance_posting_batches')->where('reversal_of_batch_id', $batch->id)->exists()) $fail();
        $sale = app(BookingSalesAccountingResolver::class)->resolve($history['original'] ?? $booking);
        if (!$sale->isStructurallyValid() || !$sale->amountsConsistent) $fail();
        $accounts = collect([$sale->data['customer_pivot_id']]);
        if ($history !== null) {
            $accounts = collect($history['pivots'][(int) $receipt->customer_id] ?? [])->unique();
        }
        if ($accounts->isEmpty()) $fail();
        $lines = $db::table('finance_posting_lines')->where('posting_batch_id', $batch->id)->where('is_active', 1)->get();
        if ($lines->count() !== 2 || !$lines->contains(fn ($line) => $accounts->contains((int) $line->project_head_subhead_id)
            && (int) $line->legacy_ledger_id === (int) $link->ledger_id
            && $money::money($line->debit) === '0.00' && $money::money($line->credit) === $amount)
            || !$lines->contains(fn ($line) => !$accounts->contains((int) $line->project_head_subhead_id)
            && $money::money($line->debit) === $amount && $money::money($line->credit) === '0.00')) $fail();
        \App\Services\Finance\PostedVoucherLedgerGate::assertLinked($project, (int) $batch->id);
    }
}
