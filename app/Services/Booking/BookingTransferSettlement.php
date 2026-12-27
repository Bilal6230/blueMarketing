<?php

namespace App\Services\Booking;

use App\Models\{Booking, BookingVoucher, CustomerLedger, JournalVoucher, JournalVoucherDetail, Ledger, ProjectHeadSubhead};
use App\Services\Finance\{CanonicalAccountBalances, CanonicalLedgerProjection, ExtraChargeAccounts, ExtraChargeBankSettlement, FinancialAmountColumns, ProjectVoucherAllocator, ProjectVoucherDisplayIdentity};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};
use Illuminate\Validation\ValidationException;

final class BookingTransferSettlement
{
    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    /** Capture verified, immutable receipts before changing ownership. */
    public function sourceReceipts(Booking $booking): array
    {
        if ($booking->lifecycle_status === 'approved') {
            $paid = app(BookingPaidAmountResolver::class)->currentPosition($booking, true);
            if ($paid['excluded_pending_ids']) $this->fail('transfer_mode', 'Resolve pending PPR receipts before transferring this booking.');
            $rows = CustomerLedger::whereIn('id', $paid['counted_receipt_ids'])->where('customer_id',$booking->customer_id)
                ->orderBy('date')->orderBy('id')->lockForUpdate()->get();
        } else {
            $rows = app(BookingRecoveryReport::class)->currentReceipts($booking);
            if (CustomerLedger::where('project_id',$booking->project_id)->where('plot_id',$booking->plot_id)
                ->where('customer_id',$booking->customer_id)->where('transaction_type','PPR')->where('is_active',1)
                ->whereIn('payment_type',[2,3])->where('passing_status',0)->exists()) {
                $this->fail('transfer_mode','Resolve pending PPR receipts before transferring this booking.');
            }
        }
        $latest = TransferSettlementStore::forBooking((int)$booking->project_id,(int)$booking->id)->last();
        if ($latest && (int)$latest->new_customer_id!==(int)$booking->customer_id) $latest=null;
        $receipts=[];
        // Retain a previous noncash transfer as a distinct evidence line; never
        // treat transferred credit as a second receipt or overwrite original PPR.
        if ($latest && bccomp((string)$latest->shift_amount,'0',2)>0) {
            $credit=app(BookingRecoveryReport::class)->transferredCredit($booking);
            if(bccomp($credit,(string)$latest->shift_amount,2)!==0) $this->fail('shift_amount','Previous transferred credit requires reconciliation.');
            $receipts[]=['source_id'=>null,'number'=>'TR-'.$latest->transfer_number,'date'=>$latest->transfer_date,
                'method'=>'Transferred credit','amount'=>(string)$latest->shift_amount,'previous_settlement_id'=>$latest->id];
        }
        foreach ($rows as $row) {
            if($booking->lifecycle_status!=='approved'){
                $amount=CanonicalLedgerProjection::cents(FinancialAmountColumns::credit($row,true));
                $legs=Ledger::where('customer_ledger_id',$row->id)->where('type','PPR')->where('is_active',1)->get();
                $partyCredit=0;$fundingDebit=0;
                foreach($legs as $leg){
                    $account=ProjectHeadSubhead::where('project_id',$booking->project_id)->whereKey($leg->project_head_subheads_id)->first();
                    if(!$account) $this->fail('shift_amount','Legacy receipt account is outside the project.');
                    $net=CanonicalLedgerProjection::net(CanonicalLedgerProjection::readById($leg->id));
                    if((int)$account->customer_id===(int)$booking->customer_id && (int)$account->plot_id===(int)$booking->plot_id) $partyCredit-=$net;
                    else $fundingDebit+=$net;
                }
                if($legs->count()!==2 || $partyCredit!==$amount || $fundingDebit!==$amount || $amount<=0)
                    $this->fail('shift_amount','Legacy receipt posting must reconcile before settlement.');
            }
            $number = app(ProjectVoucherDisplayIdentity::class)->lookup((int)$booking->project_id,'customer_ledger',(int)$row->id)
                ?: 'PPR-'.($row->bookingVoucher?->voucher_number ?? $row->type_id);
            $bankName=$row->bank_id ? (Schema::hasTable('banks') && Schema::hasColumn('banks','display_name') ? DB::table('banks')->where('id',$row->bank_id)->value('display_name') : getBankNameById($row->bank_id)) : '';
            $method=match((int)$row->payment_type) {
                2=>'Online '.($row->t_number ?? '').' '.$bankName, 3=>'Cheque #'.($row->t_number ?? '').' '.$bankName,default=>'Cash'
            };
            $receipts[]=['source_id'=>(int)$row->id,'number'=>$number,'date'=>substr((string)$row->date,0,10),
                'method'=>trim($method),'amount'=>CanonicalAccountBalances::money(CanonicalLedgerProjection::cents(FinancialAmountColumns::credit($row,true)))];
        }
        return $receipts;
    }

    /** Must run in the same transaction as the sale transfer and project lock. */
    public function settle(Booking $booking, int $oldCustomer, JournalVoucher $transfer, Request $request, array $receipts, int $actor, ?string $affidavitPath, array $financialTerms=[]): int
    {
        if (DB::transactionLevel()<1) throw new \LogicException('Transfer settlement requires a transaction.');
        $project=(int)$booking->project_id;
        $date=substr((string)$transfer->date,0,10);
        $old=$this->partyAccount($project,(int)$booking->plot_id,$oldCustomer,'booking.old_sale',$transfer,'Old Party Credit  - ');
        $new=$this->partyAccount($project,(int)$booking->plot_id,(int)$booking->customer_id,'booking.receivable',$transfer,'New Party Payment OUT - ');
        $balance=app(CanonicalAccountBalances::class);
        $payable=-$balance->available($project,$old,$date);
        $currentPayable=-$balance->available($project,$old,now()->toDateString());
        if($payable<0 || $payable!==$currentPayable) $this->fail('transfer_mode','Old owner payable does not reconcile at the transfer date.');
        $mode=(string)$request->input('transfer_mode');
        $shift=CanonicalLedgerProjection::cents($request->input('shift_amount') ?: '0');
        $refund=CanonicalLedgerProjection::cents($request->input('refund_amount') ?: '0');
        if(($mode==='refund' && $shift!==0)||($mode==='shift' && ($refund!==0 || $shift<=0))||
            ($mode==='mixed' && ($shift<=0 || $refund<=0)) || $shift+$refund!==$payable) {
            $this->fail('refund_amount','Refund plus shifted amount must equal the old owner payable: Rs. '.CanonicalAccountBalances::money($payable));
        }
        $newDue=$balance->available($project,$new,$date);
        $evidence=array_sum(array_map(fn($r)=>CanonicalLedgerProjection::cents($r['amount']),$receipts));
        if($shift>min($evidence,$newDue)) $this->fail('shift_amount','Shift cannot exceed verified receipts or the new owner outstanding.');
        // Attribute only the amount actually shifted; preserve partial-slip provenance.
        $remaining=$shift;
        foreach($receipts as &$receipt){
            $allocated=min($remaining,CanonicalLedgerProjection::cents($receipt['amount']));
            $receipt['shifted_amount']=CanonicalAccountBalances::money($allocated);
            $remaining-=$allocated;
        }
        unset($receipt);
        $transferNumber=1+(int)TransferSettlementStore::forProject($project)->max('transfer_number');
        $adjustment=null;
        if($shift>0){
            $amount=CanonicalAccountBalances::money($shift);
            $number=app(ProjectVoucherAllocator::class)->next($project,'TAV');
            $description='Transfer Adjustment: '.$transfer->description.' | '.$mode.' | '.implode(', ',array_column(array_filter($receipts,fn($r)=>bccomp($r['shifted_amount'],'0',2)>0),'number'));
            $adjustment=JournalVoucher::create(['project_id'=>$project,'voucher_number'=>$number,'type'=>'TAV',
                'reference'=>'TRANSFER-ADJUSTMENT-'.$transfer->id,'description'=>$description,'date'=>$date,
                'total_debit'=>$amount,'total_credit'=>$amount,'created_by'=>$actor,'status'=>'approved']);
            foreach([[$old,$amount,'0.00'],[$new,'0.00',$amount]] as [$account,$debit,$credit]){
                $line=JournalVoucherDetail::create(['journal_voucher_id'=>$adjustment->id,'account_id'=>$account,
                    'debit'=>$debit,'credit'=>$credit,'description'=>$description]);
                Ledger::create(['journal_voucher_detail_id'=>$line->id,'type'=>'TAV','type_id'=>$adjustment->id,'voucher_number'=>$number,
                    'project_head_subheads_id'=>$account,'reference'=>$booking->id,'date'=>$date,'detail'=>$description,
                    ...FinancialAmountColumns::amounts('ledgers',true,$debit,$credit),'is_active'=>1,'status'=>0,'create_by'=>$actor,'update_by'=>$actor]);
            }
        }
        $id=(int)$transfer->id;
        $chargeLinks=$this->settleCharges($booking,$oldCustomer,$id,$request->input('extra_charge_policy'),$date,$actor);
        TransferSettlementStore::write($project,$id,[
            'project_id'=>$project,'booking_id'=>$booking->id,'transfer_number'=>$transferNumber,'transfer_voucher_id'=>$transfer->id,'adjustment_voucher_id'=>$adjustment?->id,
            'old_customer_id'=>$oldCustomer,'new_customer_id'=>$booking->customer_id,'old_account_id'=>$old,'new_account_id'=>$new,
            'mode'=>$mode,'transfer_date'=>$date,'shift_amount'=>CanonicalAccountBalances::money($shift),'refund_amount'=>CanonicalAccountBalances::money($refund),
            'refund_method'=>$refund>0?$request->input('refund_method'):null,'refund_due_date'=>$refund>0?$request->input('refund_due_date'):null,
            'fee_method'=>$request->input('fee_method'),'affidavit_number'=>$request->input('affidavit_number'),'affidavit_date'=>$request->input('affidavit_date'),
            'affidavit_path'=>$affidavitPath,'original_slips_received'=>$shift>0,'source_receipts'=>json_encode($receipts,JSON_THROW_ON_ERROR),
            'extra_charge_policy'=>$request->input('extra_charge_policy'),'note'=>$request->input('transfer_note'),'created_by'=>$actor,
            'receipt_ids'=>array_column($receipts,'source_id'),'charge_links'=>$chargeLinks,
            'financial_terms'=>$financialTerms,
        ]);
        return $id;
    }

    private function partyAccount(int $project,int $plot,int $customer,string $role,JournalVoucher $transfer,string $prefix): int
    {
        $head=$role==='booking.old_sale'?BookingSalesAccounts::oldBuyerHead($project):app(\App\Services\Finance\FinancialAccountMapping::class)->head($project,$role);
        $ids=$transfer->details()->where('description','like',$prefix.'%')->pluck('account_id');
        $rows=ProjectHeadSubhead::availableForPosting()->whereIn('id',$ids)->where('project_id',$project)->where('plot_id',$plot)
            ->where('customer_id',$customer)->where('head_accounting_id',$head)->lockForUpdate()->get();
        if($rows->count()!==1) $this->fail('transfer_mode','Transfer party account is missing or ambiguous.');
        return (int)$rows->first()->id;
    }

    /** Read-only preview for the form. Submission still checks each charge
     * again under the project/booking transaction lock. */
    public function chargePreview(Booking $booking): array
    {
        $preview=['outstanding_cents'=>0,'pending_cents'=>0];
        foreach($this->chargeQuery($booking,(int)$booking->customer_id)->get() as $charge){
            $balance=app(ExtraChargeBankSettlement::class)->balances($charge);
            $preview['outstanding_cents']+=$balance['outstanding_cents'];
            $preview['pending_cents']+=$balance['pending_cents'];
        }
        return $preview;
    }

    private function chargeQuery(Booking $booking,int $oldCustomer)
    {
        return CustomerLedger::where('project_id',$booking->project_id)->where('plot_id',$booking->plot_id)->where('customer_id',$oldCustomer)
            ->where('transaction_type','EC')->where('is_active',1)->orderBy('id');
    }

    private function settleCharges(Booking $booking,int $oldCustomer,int $settlement,string $policy,string $date,int $actor): array
    {
        $project=(int)$booking->project_id;$plot=(int)$booking->plot_id;
        $links=[];
        $charges=$this->chargeQuery($booking,$oldCustomer)->lockForUpdate()->get();
        foreach($charges as $charge){
            $balance=app(ExtraChargeBankSettlement::class)->balances($charge);
            if($balance['pending_cents']>0) $this->fail('extra_charge_policy','Resolve pending extra charge payments before transfer.');
            if($balance['outstanding_cents']===0) continue;
            if($policy==='clear') $this->fail('extra_charge_policy','Clear all old owner extra charges or select Shift outstanding charges.');
            $amount=CanonicalAccountBalances::money($balance['outstanding_cents']);
            $old=app(ExtraChargeAccounts::class)->forProject($project,$oldCustomer,$plot)['debit_account_id'];
            $new=app(ExtraChargeAccounts::class)->forProject($project,(int)$booking->customer_id,$plot)['debit_account_id'];
            if($old===$new) $this->fail('extra_charge_policy','Extra charge accounts must be distinct.');
            // Require the old charge to have its actual receivable posting.
            $oldLegs=Ledger::where('customer_ledger_id',$charge->id)->where('type','EC')->where('is_active',1)->get();
            if(!$oldLegs->contains(fn($l)=>(int)$l->project_head_subheads_id===$old && CanonicalLedgerProjection::net(CanonicalLedgerProjection::readById($l->id))>0))
                $this->fail('extra_charge_policy','Old extra charge posting requires reconciliation.');
            $number=app(ProjectVoucherAllocator::class)->next($project,'EC');
            $reference='EC_TRANSFER#'.$charge->id.'#'.$settlement;
            $detail='EC | Booking:'.$booking->id.' | Transferred from EC-'.$charge->type_id.' | '.$charge->description;
            $source=CustomerLedger::create(['project_id'=>$project,'customer_id'=>$booking->customer_id,'plot_id'=>$plot,'transaction_type'=>'EC',
                'type_id'=>$number,'reference'=>$reference,'date'=>$date,'description'=>$detail,'is_active'=>1,'is_approve'=>0,
                ...FinancialAmountColumns::customerAmounts('EC',$amount,'0.00')]);
            app(ProjectVoucherDisplayIdentity::class)->assign($project,'customer_ledger',(int)$source->id,'EC',$date);
            foreach([[$new,$amount,'0.00'],[$old,'0.00',$amount]] as [$account,$debit,$credit]){
                Ledger::create(['customer_ledger_id'=>$source->id,'type'=>'EC','type_id'=>$number,'voucher_number'=>$number,
                    'project_head_subheads_id'=>$account,'reference'=>$reference,'date'=>$date,'detail'=>$detail,
                    ...FinancialAmountColumns::amounts('ledgers',false,$debit,$credit),'is_active'=>1,'status'=>0,'create_by'=>$actor,'update_by'=>$actor]);
            }
            $links[]=['old_charge_id'=>(int)$charge->id,'new_charge_id'=>(int)$source->id,'amount'=>$amount];
        }
        return $links;
    }

    public static function transferredChargeCents(CustomerLedger $charge): int
    {
        $link=TransferSettlementStore::chargeLinkForOld((int)$charge->project_id,(int)$charge->id);
        if(!$link) return 0;
        $settlement=TransferSettlementStore::find((int)$charge->project_id,(int)$link->settlement_id);
        $new=CustomerLedger::where('project_id',$charge->project_id)->whereKey($link->new_charge_id)->first();
        $amount=CanonicalLedgerProjection::cents($link->amount);
        if(!$settlement || (int)$settlement->booking_id!==(int)$link->booking_id || !$new || (int)$settlement->old_customer_id!==(int)$charge->customer_id
            || (int)$settlement->new_customer_id!==(int)$new->customer_id || (int)$new->plot_id!==(int)$charge->plot_id
            || $new->transaction_type!=='EC' || (int)$new->is_active!==1
            || $new->reference!=='EC_TRANSFER#'.$charge->id.'#'.$link->settlement_id
            || CanonicalLedgerProjection::cents(FinancialAmountColumns::debit($new,true))!==$amount) {
            throw new \DomainException('EC_TRANSFER_SOURCE_INVALID');
        }
        $legs=Ledger::where('customer_ledger_id',$new->id)->where('type','EC')->where('is_active',1)->get();
        if($legs->count()!==2) throw new \DomainException('EC_TRANSFER_POSTING_INVALID');
        $sides=[];
        foreach($legs as $leg){
            $acc=ProjectHeadSubhead::where('project_id',$charge->project_id)->where('plot_id',$charge->plot_id)->whereKey($leg->project_head_subheads_id)->first();
            if(!$acc) throw new \DomainException('EC_TRANSFER_ACCOUNT_INVALID');
            $sides[(int)$acc->customer_id]=CanonicalLedgerProjection::net(CanonicalLedgerProjection::readById($leg->id));
        }
        if(($sides[(int)$charge->customer_id]??null)!==-$amount || ($sides[(int)$new->customer_id]??null)!==$amount)
            throw new \DomainException('EC_TRANSFER_POSTING_INVALID');
        return $amount;
    }
}
