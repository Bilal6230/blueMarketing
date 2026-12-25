<?php

namespace App\Services\Booking;

use App\Services\Finance\FinancialAmountColumns;

use App\Models\Booking;
use App\Models\CustomerLedger;
use App\Models\JournalVoucher;
use App\Models\JournalVoucherDetail;
use App\Models\Ledger;
use App\Models\ProjectHeadSubhead;

final class BookingSalesAccountingResolver
{
    public function resolve(Booking $booking): BookingSalesAccountingResult
    {
        $reasons = [];
        $data = [
            'booking_total' => $this->decimal($booking->total_price),
            'voucher_found' => false,
            'voucher_count' => 0,
            'voucher_id' => null,
            'voucher_number' => null,
            'voucher_status' => null,
            'customer_pivot_count' => 0,
            'customer_pivot_id' => null,
            'total_sale_pivot_count' => 0,
            'total_sale_pivot_id' => null,
            'customer_detail_count' => 0,
            'customer_detail_id' => null,
            'total_sale_detail_count' => 0,
            'total_sale_detail_id' => null,
            'customer_ledger_line_count' => 0,
            'customer_ledger_line_id' => null,
            'total_sale_ledger_line_count' => 0,
            'total_sale_ledger_line_id' => null,
            'initial_customer_ledger_id' => null,
            'customer_ledger_total' => null,
            'customer_jv_total' => null,
            'customer_sv_ledger_total' => null,
            'total_sale_jv_total' => null,
            'total_sale_ledger_total' => null,
            'voucher_total_debit' => null,
            'voucher_total_credit' => null,
            'voucher_detail_debit_sum' => null,
            'voucher_detail_credit_sum' => null,
            'unexpected_voucher_line_count' => 0,
        ];

        $vouchers = JournalVoucher::query()
            ->where('project_id', $booking->project_id)
            ->where('type', 'SV')
            ->where('reference', 'BOOKING-' . $booking->id)
            ->get();
        $data['voucher_count'] = $vouchers->count();
        $data['voucher_found'] = $vouchers->count() === 1;
        $this->expectOne($vouchers->count(), 'ORIGINAL_VOUCHER_MISSING', 'ORIGINAL_VOUCHER_DUPLICATE', $reasons);

        $originalAccounts = $vouchers->count() === 1 ? JournalVoucherDetail::where('journal_voucher_id',$vouchers->first()->id)->pluck('account_id') : collect();
        $customerPivots = ProjectHeadSubhead::query()
            ->where('project_id', $booking->project_id)
            ->whereIn('id',$originalAccounts)
            ->where('plot_id', $booking->plot_id)
            ->where('customer_id', $booking->customer_id)
            ->when($booking->lifecycle_status === 'approved' && $vouchers->count() === 1,
                fn ($query) => $query->whereIn('id', JournalVoucherDetail::where('journal_voucher_id', $vouchers->first()->id)->pluck('account_id')))
            ->get();
        $data['customer_pivot_count'] = $customerPivots->count();
        $data['customer_pivot_id'] = $customerPivots->count() === 1 ? $customerPivots->first()->id : null;
        $this->expectOne($customerPivots->count(), 'CUSTOMER_PIVOT_MISSING', 'CUSTOMER_PIVOT_AMBIGUOUS', $reasons);

        $split=null;
        if (\Illuminate\Support\Facades\Schema::hasTable('booking_edit_audits')) {
            $audits=\App\Models\BookingEditAudit::where('project_id',$booking->project_id)->where('booking_id',$booking->id)
                ->where('operation','resale_sale_split')->get();
            if($audits->count()>1)$reasons[]='RESALE_SPLIT_AMBIGUOUS';
            if($audits->count()===1){
                $split=$audits->first()->new_values;
                if(!is_array($split)||!isset($split['sales_account_id'],$split['legs'],$split['journal_id'],$split['principal'],$split['customer_profit'],$split['margin'],$split['journal_total'],$split['sale'],$split['customer_account_id'])){
                    $reasons[]='RESALE_SPLIT_EVIDENCE_INVALID';$split=null;
                }
            }
        }
        $data['resale_split']=$split;
        $totalSalePivots = ProjectHeadSubhead::query()
            ->where('project_id', $booking->project_id)
            ->whereIn('id',$originalAccounts)
            ->whereNull('plot_id')->whereNull('customer_id')
            ->when($split!==null,fn($q)=>$q->whereKey($split['sales_account_id']))
            ->get();
        $data['total_sale_pivot_count'] = $totalSalePivots->count();
        $data['total_sale_pivot_id'] = $totalSalePivots->count() === 1 ? $totalSalePivots->first()->id : null;
        $this->expectOne($totalSalePivots->count(), 'TOTAL_SALE_PIVOT_MISSING', 'TOTAL_SALE_PIVOT_AMBIGUOUS', $reasons);

        if ($vouchers->count() !== 1) {
            return $this->result($data, $reasons);
        }

        $voucher = $vouchers->first();
        $data['voucher_id'] = $voucher->id;
        $data['voucher_number'] = $voucher->voucher_number;
        $data['voucher_status'] = $voucher->status;
        $data['voucher_total_debit'] = $this->decimal($voucher->total_debit);
        $data['voucher_total_credit'] = $this->decimal($voucher->total_credit);
        if ($voucher->status !== 'pending') {
            $reasons[] = 'VOUCHER_NOT_PENDING';
        }

        $details = JournalVoucherDetail::where('journal_voucher_id', $voucher->id)->get();
        $ledgers = Ledger::query()
            ->where('type', 'SV')
            ->where('type_id', $voucher->id)
            ->where('voucher_number', $voucher->voucher_number)
            ->where('reference', $booking->id)
            ->get();

        $data['voucher_detail_debit_sum'] = $this->sum($details->pluck('debit')->all());
        $data['voucher_detail_credit_sum'] = $this->sum($details->pluck('credit')->all());

        $customerDetail = $this->resolveDetail($details, $data['customer_pivot_id'], 'customer', $data, $reasons);
        $totalSaleDetail = $this->resolveDetail($details, $data['total_sale_pivot_id'], 'total_sale', $data, $reasons);
        $customerLedgerLine = $this->resolveLedger($ledgers, $data['customer_pivot_id'], 'customer', $data, $reasons);
        $totalSaleLedgerLine = $this->resolveLedger($ledgers, $data['total_sale_pivot_id'], 'total_sale', $data, $reasons);

        $conventional=$booking->lifecycle_status==='approved';
        if($conventional){
            $batch=\Illuminate\Support\Facades\DB::table('finance_posting_journal_sources as s')->join('finance_posting_batches as b','b.id','=','s.posting_batch_id')
                ->where('s.journal_voucher_id',$voucher->id)->where('b.project_id',$booking->project_id)->where('b.voucher_series','SV')->whereNull('b.reversal_of_batch_id')->first(['b.id']);
            if(!$batch || \Illuminate\Support\Facades\DB::table('finance_posting_batches')->where('reversal_of_batch_id',$batch->id)->exists())$reasons[]='ORIGINAL_POSTING_CUSTODY_INVALID';
            else \App\Services\Finance\PostedVoucherLedgerGate::assertLinked((int)$booking->project_id,(int)$batch->id);
            if($ledgers->contains(fn($line)=>(int)$line->is_active!==1))$reasons[]='ORIGINAL_LEDGER_INACTIVE';
        }
        $detailDebitFirst=$conventional||FinancialAmountColumns::columns('ledgers',true)['debit']==='debit';
        if ($customerDetail) {
            $data['customer_jv_total'] = $this->decimal($detailDebitFirst?$customerDetail->debit:$customerDetail->credit);
            if (bccomp($this->decimal($detailDebitFirst?$customerDetail->credit:$customerDetail->debit), '0.00', 2) !== 0) {
                $reasons[] = 'CUSTOMER_DETAIL_DIRECTION_INVALID';
            }
        }
        if ($totalSaleDetail) {
            $data['total_sale_jv_total'] = $this->decimal($detailDebitFirst?$totalSaleDetail->credit:$totalSaleDetail->debit);
            if (bccomp($this->decimal($detailDebitFirst?$totalSaleDetail->debit:$totalSaleDetail->credit), '0.00', 2) !== 0) {
                $reasons[] = 'TOTAL_SALE_DETAIL_DIRECTION_INVALID';
            }
        }
        if ($customerLedgerLine) {
            $data['customer_sv_ledger_total'] = $this->decimal(FinancialAmountColumns::debit($customerLedgerLine,$conventional));
            if (bccomp($this->decimal(FinancialAmountColumns::credit($customerLedgerLine,$conventional)), '0.00', 2) !== 0) {
                $reasons[] = 'CUSTOMER_LEDGER_LINE_DIRECTION_INVALID';
            }
        }
        if ($totalSaleLedgerLine) {
            $data['total_sale_ledger_total'] = $this->decimal(FinancialAmountColumns::credit($totalSaleLedgerLine,$conventional));
            if (bccomp($this->decimal(FinancialAmountColumns::debit($totalSaleLedgerLine,$conventional)), '0.00', 2) !== 0) {
                $reasons[] = 'TOTAL_SALE_LEDGER_LINE_DIRECTION_INVALID';
            }
        }

        $expectedDetailIds = array_filter([$customerDetail?->id, $totalSaleDetail?->id]);
        $expectedLedgerIds = array_filter([$customerLedgerLine?->id, $totalSaleLedgerLine?->id]);
        if($split!==null){
            // Validate recorded allocation amounts against the prior full sale
            // and current principal, then prove every detail and legacy leg.
            // Posted typed custody is checked above; no mapping is guessed from
            // the set of noncustomer lines (losses add another debit).
            try{
                $prior=Booking::withTrashed()->where('project_id',$booking->project_id)->where('plot_id',$booking->plot_id)->find($split['prior_booking_id']??0);
                $expected=ResaleAmounts::allocation((string)$split['principal'],(string)$data['booking_total'],(string)$split['customer_profit']);
                if(!$prior || (int)$prior->cancel_status!==1 || bccomp((string)$prior->cancel_sale_amount,$expected['principal'],2)!==0
                    || bccomp($prior->cancel_effect==='give_profit'?(string)$prior->cancel_adjustment_amount:'0',$expected['customer_profit'],2)!==0
                    || (int)$split['journal_id']!==(int)$voucher->id || (int)$split['customer_account_id']!==(int)$data['customer_pivot_id']
                    || bccomp((string)$split['sale'],$data['booking_total'],2)!==0 || $split['margin']!==$expected['margin']
                    || $split['journal_total']!==$expected['journal_total'] || !is_array($split['legs'])){
                    throw new \DomainException('Invalid resale evidence');
                }
                $saleId=(int)$split['sales_account_id'];
                $actual=$split['legs'];
                if(!isset($actual[$saleId]) || bccomp((string)$actual[$saleId][0],'0',2)!==0
                    || bccomp((string)$actual[$saleId][1],$expected['principal'],2)!==0
                    || array_key_exists((int)$data['customer_pivot_id'],$actual))throw new \DomainException('Invalid resale principal');
                $extra=$actual;unset($extra[$saleId]);
                $required=[];
                if($expected['customer_profit']!=='0.00'){
                    $profitId=(int)($split['customer_profit_account_id']??0);
                    if(!$profitId || $profitId===$saleId)throw new \DomainException('Resale Customer Profit account missing');
                    if($prior->lifecycle_status==='approved'){
                        $priorAudit=\App\Models\BookingEditAudit::where('project_id',$booking->project_id)->where('booking_id',$prior->id)->where('operation','final_cancellation')->sole()->new_values;
                        if((int)($priorAudit['adjustment_account_id']??0)!==$profitId)throw new \DomainException('Customer Profit identity changed');
                    }
                    $required[$profitId]=['0.00',$expected['customer_profit']];
                }elseif(!empty($split['customer_profit_account_id']))throw new \DomainException('Unexpected Customer Profit account');
                if($expected['margin']!=='0.00'){
                    $marginId=(int)($split['resale_profit_account_id']??0);
                    if(!$marginId||$marginId===$saleId||isset($required[$marginId]))throw new \DomainException('Resale Profit/Loss identity invalid');
                    $required[$marginId]=bccomp($expected['margin'],'0',2)<0?[bcsub('0',$expected['margin'],2),'0.00']:['0.00',$expected['margin']];
                }elseif(!empty($split['resale_profit_account_id']))throw new \DomainException('Unexpected Resale Profit/Loss account');
                ksort($extra);ksort($required);
                if($extra!==$required)throw new \DomainException('Unexpected resale leg');
                foreach($actual as $account=>$pair){
                    if((int)$account===$saleId)continue;
                    $valid=ProjectHeadSubhead::where('project_id',$booking->project_id)->whereKey((int)$account)->whereNull('plot_id')->whereNull('customer_id')->exists();
                    $detailMatches=$details->where('account_id',(int)$account);
                    $ledgerMatches=$ledgers->where('project_head_subheads_id',(int)$account);
                    if(!$valid || $detailMatches->count()!==1 || $ledgerMatches->count()!==1)throw new \DomainException('Resale account evidence invalid');
                    $d=$detailMatches->first();$l=$ledgerMatches->first();
                    if((int)$l->journal_voucher_detail_id!==(int)$d->id
                        || $this->decimal($detailDebitFirst?$d->debit:$d->credit)!==$pair[0]
                        || $this->decimal($detailDebitFirst?$d->credit:$d->debit)!==$pair[1]
                        || $this->decimal(FinancialAmountColumns::debit($l,$conventional))!==$pair[0]
                        || $this->decimal(FinancialAmountColumns::credit($l,$conventional))!==$pair[1])throw new \DomainException('Resale posting amount changed');
                    $expectedDetailIds[]=$d->id;$expectedLedgerIds[]=$l->id;
                }
                $data['resale_split_valid']=true;
            }catch(\Throwable){
                $reasons[]='RESALE_SPLIT_EVIDENCE_INVALID';
                $data['resale_split_valid']=false;
            }
        }

        $unexpected = $details->whereNotIn('id', $expectedDetailIds)->count()
            + $ledgers->whereNotIn('id', $expectedLedgerIds)->count();
        $data['unexpected_voucher_line_count'] = $unexpected;
        if ($unexpected > 0) {
            $reasons[] = 'UNEXPECTED_VOUCHER_LINES';
        }

        if (
            bccomp($data['voucher_total_debit'], $data['voucher_total_credit'], 2) !== 0
            || bccomp($data['voucher_detail_debit_sum'], $data['voucher_detail_credit_sum'], 2) !== 0
            || bccomp($data['voucher_total_debit'], $data['voucher_detail_debit_sum'], 2) !== 0
            || bccomp($data['voucher_total_credit'], $data['voucher_detail_credit_sum'], 2) !== 0
        ) {
            $reasons[] = 'VOUCHER_UNBALANCED';
        }

        if ($conventional && $customerLedgerLine && $totalSaleLedgerLine && !$customerLedgerLine->customer_ledger_id && !$totalSaleLedgerLine->customer_ledger_id) {
            // Approved SV-only sales have no separate customer ledger source.
            $data['customer_ledger_total'] = $data['customer_sv_ledger_total'];
        } elseif (!$customerLedgerLine || !$customerLedgerLine->customer_ledger_id) {
            $reasons[] = 'INITIAL_CUSTOMER_LEDGER_INVALID';
        } else {
            $customerLedger = CustomerLedger::find($customerLedgerLine->customer_ledger_id);
            $data['initial_customer_ledger_id'] = $customerLedger?->id;
            $data['customer_ledger_total'] = $customerLedger ? $this->decimal(FinancialAmountColumns::debit($customerLedger,true)) : null;

            $allowedSharingIds = array_filter([$customerLedgerLine->id, $totalSaleLedgerLine?->id]);
            $sharedOutsidePrincipal = Ledger::where('customer_ledger_id', $customerLedgerLine->customer_ledger_id)
                ->whereNotIn('id', $allowedSharingIds)
                ->exists();
            $valid = $customerLedger
                && (string) $customerLedger->transaction_type === 'Bo'
                && (int) $customerLedger->project_id === (int) $booking->project_id
                && (int) $customerLedger->customer_id === (int) $booking->customer_id
                && (int) $customerLedger->plot_id === (int) $booking->plot_id
                && bccomp($this->decimal(FinancialAmountColumns::credit($customerLedger,true)), '0.00', 2) === 0
                && !$sharedOutsidePrincipal;
            if (!$valid) {
                $reasons[] = 'INITIAL_CUSTOMER_LEDGER_INVALID';
            }
        }

        return $this->result($data, $reasons);
    }

    private function resolveDetail($details, ?int $accountId, string $prefix, array &$data, array &$reasons)
    {
        $matches = $accountId ? $details->where('account_id', $accountId)->values() : collect();
        $data[$prefix . '_detail_count'] = $matches->count();
        $data[$prefix . '_detail_id'] = $matches->count() === 1 ? $matches->first()->id : null;
        $this->expectOne(
            $matches->count(),
            strtoupper($prefix) . '_DETAIL_MISSING',
            strtoupper($prefix) . '_DETAIL_AMBIGUOUS',
            $reasons
        );
        return $matches->count() === 1 ? $matches->first() : null;
    }

    private function resolveLedger($ledgers, ?int $accountId, string $prefix, array &$data, array &$reasons)
    {
        $matches = $accountId ? $ledgers->where('project_head_subheads_id', $accountId)->values() : collect();
        $data[$prefix . '_ledger_line_count'] = $matches->count();
        $data[$prefix . '_ledger_line_id'] = $matches->count() === 1 ? $matches->first()->id : null;
        $this->expectOne(
            $matches->count(),
            strtoupper($prefix) . '_LEDGER_LINE_MISSING',
            strtoupper($prefix) . '_LEDGER_LINE_AMBIGUOUS',
            $reasons
        );
        return $matches->count() === 1 ? $matches->first() : null;
    }

    private function expectOne(int $count, string $missing, string $duplicate, array &$reasons): void
    {
        if ($count === 0) {
            $reasons[] = $missing;
        } elseif ($count > 1) {
            $reasons[] = $duplicate;
        }
    }

    private function result(array $data, array $reasons): BookingSalesAccountingResult
    {
        $reasons = array_values(array_unique($reasons));
        $structuralCodes = array_filter($reasons, fn (string $reason) => $reason !== 'VOUCHER_NOT_PENDING');
        $amounts = [
            $data['booking_total'],
            $data['customer_ledger_total'],
            $data['customer_jv_total'],
            $data['customer_sv_ledger_total'],
            $data['total_sale_jv_total'],
            $data['total_sale_ledger_total'],
            $data['voucher_total_debit'],
            $data['voucher_total_credit'],
        ];
        $consistent = !in_array(null, $amounts, true);
        if ($consistent) {
            foreach (array_slice($amounts, 1) as $amount) {
                if (bccomp($amounts[0], $amount, 2) !== 0) {
                    $consistent = false;
                    break;
                }
            }
        }

        if($data['resale_split']??null){
            $split=$data['resale_split'];
            $consistent=($data['resale_split_valid']??false)
                && $data['booking_total']===$data['customer_ledger_total']
                && $data['booking_total']===$data['customer_jv_total']
                && $data['booking_total']===$data['customer_sv_ledger_total']
                && $split['principal']===$data['total_sale_jv_total']
                && $split['principal']===$data['total_sale_ledger_total']
                && $split['journal_total']===$data['voucher_total_debit']
                && $split['journal_total']===$data['voucher_total_credit'];
        }
        return new BookingSalesAccountingResult($data, $reasons, count($structuralCodes) > 0, $consistent);
    }

    private function decimal($value): string
    {
        $value = (string) ($value ?? '0');
        return strpos($value, '.') === false ? $value . '.00' : bcadd($value, '0', 2);
    }

    private function sum(array $values): string
    {
        $sum = '0.00';
        foreach ($values as $value) {
            $sum = bcadd($sum, (string) $value, 2);
        }
        return $sum;
    }
}
