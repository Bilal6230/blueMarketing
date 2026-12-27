<?php

namespace App\Services\Finance;

use App\Models\CustomerLedger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Collect an EC from a passed bank management instrument, atomically and exactly once. */
final class VerifiedExtraChargeReceipt
{
    public function post(Request $request, int $project, int $actor): array
    {
        $data=$request->validate([
            'extra_charge_id'=>'required|integer|min:1',
            'customer_id'=>'required|integer|min:1',
            'plot_id'=>'required|integer|min:1',
            'payment_type'=>'required|integer|in:2,3',
            'passed_source_method'=>'required|in:online,cheque',
            'passed_source_id'=>'required|integer|min:1',
            'amount'=>['required','regex:/^\d{1,10}(?:\.\d{1,2})?$/D'],
            'reference'=>['required','string','max:100','not_regex:/#/'],
            'date'=>'required|date_format:Y-m-d',
        ],[
            'passed_source_id.required'=>'Choose an eligible verified online or cheque source for this customer. If none is available, verify the source and check its configured project bank account.',
            'passed_source_method.required'=>'Select the verified payment method and source.',
        ]);
        $method=$data['passed_source_method'];
        if (($method==='online'?2:3)!==(int)$data['payment_type']) {
            throw new \DomainException('Select a verified source matching the payment method.');
        }
        $id=(int)$data['passed_source_id'];
        $customer=(int)$data['customer_id'];
        $plot=(int)$data['plot_id'];
        $amount=OriginalCustomerWorkflow::money($data['amount']);
        $reference=trim($data['reference']);
        $date=$data['date'];
        return DB::transaction(function () use ($request,$project,$actor,$data,$method,$id,$customer,$plot,$amount,$reference,$date): array {
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            $charge=CustomerLedger::query()->where('project_id',$project)->where('customer_id',$customer)
                ->where('plot_id',$plot)->where('transaction_type','EC')->where('is_active',1)
                ->whereKey((int)$data['extra_charge_id'])->lockForUpdate()->first();
            if (!$charge) throw new \DomainException('The selected Extra Charge no longer belongs to this customer and plot.');
            $party=app(VerifiedReceiptParty::class);
            $party->assertSource($project,$customer,$method,$id);
            $identity='EC_PAYMENT#'.$charge->id.'#'.$reference;
            $prior=CustomerLedger::query()->where('project_id',$project)->where('transaction_type','ECP')
                ->where('reference',$identity)->lockForUpdate()->first();
            if ($prior) {
                $claim=DB::table('finance_bank_voucher_allocations as a')->where('a.project_id',$project)
                    ->where('a.voucher_type','ECP')->where('a.voucher_id',$prior->id)
                    ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('finance_bank_voucher_allocation_releases as r')->whereColumn('r.allocation_id','a.id'))
                    ->first();
                if (!$claim || (int)$prior->is_active!==1 || (int)$prior->passing_status!==1
                    || (int)$prior->customer_id!==$customer || (int)$prior->plot_id!==$plot
                    || (int)$prior->payment_type!==(int)$data['payment_type'] || (string)$prior->date!==$date
                    || (string)$claim->source_method!==$method || (int)$claim->source_id!==$id
                    || OriginalCustomerWorkflow::money($claim->amount)!==$amount
                    || OriginalCustomerWorkflow::money(FinancialAmountColumns::credit($prior,false))!==$amount) {
                    throw new \DomainException('This payment slip reference already belongs to a different receipt.');
                }
                return ['source_id'=>(int)$prior->id,'replayed'=>true];
            }
            $instrument=app(VerifiedBankInstrument::class)->inspectLocked($project,'ECP',$method,$id,$amount);
            if ($date<$instrument['passing_date']) throw new \DomainException('Receipt date cannot precede verified clearance.');
            $bank=app(PprBankProfile::class)->resolve($project,$method,$id,true);
            $bankName=trim((string)$bank->bank_name);
            if ($bankName==='') throw new \DomainException('Verified source bank has no configured name.');
            $legacyBanks=DB::table('banks')->whereRaw('LOWER(TRIM(display_name)) = ?',[mb_strtolower($bankName)])->lockForUpdate()->get();
            if ($legacyBanks->count()>1 || ($legacyBanks->count()===1 && (int)$legacyBanks->first()->is_active!==1)) {
                throw new \DomainException('Verified bank master identity is ambiguous or inactive.');
            }
            $legacyBankId=$legacyBanks->isEmpty()?DB::table('banks')->insertGetId([
                'display_name'=>$bankName,'is_active'=>1,'created_at'=>now(),'updated_at'=>now(),
            ]):(int)$legacyBanks->first()->id;
            $metadata=['bank_id'=>$legacyBankId,'t_number'=>$instrument['reference'],'passing_date'=>$instrument['passing_date'],
                'cheque_purpose'=>$method==='cheque'?'Verified Extra Charge receipt':null];
            $request->merge($metadata);
            $settlement=app(ExtraChargeBankSettlement::class);
            if (Schema::hasTable('finance_extra_charge_sources') && DB::table('finance_extra_charge_sources')
                ->where('customer_ledger_id',$charge->id)->exists()) {
                $key='NORMAL-EC-'.substr(hash('sha256',$project.'|'.$charge->id.'|'.$reference),0,40);
                $result=app(OriginalBookingDepositWorkflow::class)->create($project,'ECP',$customer,$plot,
                    $metadata+['charge_id'=>(int)$charge->id,'request_key'=>$key,'date'=>$date,'amount'=>$amount,
                        'detail'=>'Verified Extra Charge receipt '.$instrument['reference'],
                        'reference'=>$reference,'payment_type'=>(int)$data['payment_type']],$actor);
                if ($result['replayed']) throw new \DomainException('Existing typed receipt requires reconciliation.');
                $paymentId=(int)$result['source_id'];
                app(PassedBankVoucherClaim::class)->claim($project,$method,$id,'ECP',$paymentId,$actor,(float)$amount,(int)$bank->id);
                $receivable=DB::table('finance_posting_cash_sources as claim')
                    ->join('finance_posting_batches as batch','batch.id','=','claim.posting_batch_id')
                    ->join('finance_posting_lines as line','line.posting_batch_id','=','batch.id')
                    ->join('project_head_subheads as account','account.id','=','line.project_head_subhead_id')
                    ->where('claim.customer_ledger_id',$charge->id)->where('batch.project_id',$project)
                    ->where('account.project_id',$project)->where('line.debit','>',0)->where('line.credit',0)
                    ->get(['line.project_head_subhead_id','line.debit']);
                if ($receivable->count()!==1 || OriginalCustomerWorkflow::money($receivable->first()->debit)
                    !==OriginalCustomerWorkflow::money(FinancialAmountColumns::debit($charge,true))) {
                    throw new \DomainException('Original Extra Charge receivable requires reconciliation.');
                }
                app(OriginalBankWorkflow::class)->settle($project,$paymentId,1,
                    'verified-ec-bank-'.hash('sha256',$key),$instrument['passing_date'],'Verified ECP '.$instrument['reference'],[
                        ['account_id'=>(int)$bank->account_mapping_id,'debit'=>$amount,'credit'=>'0.00'],
                        ['account_id'=>(int)$receivable->first()->project_head_subhead_id,'debit'=>'0.00','credit'=>$amount],
                    ],$actor,(int)$bank->id);
            } else {
                $mapping=app(ExtraChargeAccounts::class)->forProject($project,$customer,$plot);
                $payment=$settlement->recordPending($request,$charge,$project,$mapping,$amount,$reference,$date);
                $paymentId=(int)$payment->id;
                app(PassedBankVoucherClaim::class)->claim($project,$method,$id,'ECP',$paymentId,$actor,(float)$amount,(int)$bank->id);
                $request->merge(['extra_charge_payment_id'=>$paymentId,'passing_status'=>1,'bank_post_at'=>$instrument['passing_date']]);
                $settlement->resolve($request,$project,$bank);
            }
            return ['source_id'=>$paymentId,'replayed'=>false];
        },3);
    }
}
