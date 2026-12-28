<?php
namespace App\Services\Booking;

use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Reservation is the exact active CV detail, not a second financial record. */
final class DealerCommissionReservation
{
    private function enabled():bool
    {
        return Schema::hasColumn('commision_voucher_details','booking_dealer_agreement_id');
    }
    public function linkFields(array $line):array
    {
        $id=$line['booking_dealer_agreement_id']??null;
        if(!$this->enabled()){
            if($id)throw new DomainException('CV_AGREEMENT_SCHEMA_REQUIRED');
            return [];
        }
        return ['booking_dealer_agreement_id'=>$id?(int)$id:null];
    }
    /** Only active approved sales are new choices; retain exact historical selections on edit. */
    public function options(int $project,array $retainedIds=[])
    {
        if(!$this->enabled())return collect();
        $retainedIds=array_values(array_unique(array_filter(array_map('intval',$retainedIds))));
        return DB::table('booking_dealer_agreements as a')->join('bookings as b','b.id','=','a.booking_id')
            ->join('dealers as d','d.id','=','a.dealer_id')
            ->leftJoin('plots as pl',fn($join)=>$join->on('pl.id','=','b.plot_id')->on('pl.project_id','=','b.project_id'))
            ->leftJoin('leads as customer',function($join){
                $join->on('customer.id','=','b.customer_id')->on('customer.project_id','=','b.project_id');
            })
            ->where('b.project_id',$project)->where('d.project_id',$project)
            ->where(function($q)use($retainedIds){
                $q->where(function($active){
                    $active->whereNull('b.deleted_at')->where('b.lifecycle_status','approved')
                        ->where('b.status','active')->where('b.cancel_status','0')->whereNull('b.cancel_posted_at')
                        ->whereExists(function($account){
                            $account->selectRaw('1')->from('project_head_subheads as p')
                                ->whereColumn('p.id','d.project_head_subhead_id')->whereColumn('p.project_id','b.project_id');
                        });
                });
                if($retainedIds)$q->orWhereIn('a.id',$retainedIds);
            })
            ->orderByDesc('a.id')->get(['a.id','a.dealer_name','a.agreed_amount','b.final_booking_number','pl.name as plot_name',
                'b.customer_id','b.buyer_snapshot','customer.first_name','customer.last_name','b.status as booking_status',
                'b.lifecycle_status','b.cancel_status','b.cancel_posted_at','b.deleted_at','d.project_head_subhead_id'])
            ->map(function($row){
                $snapshot=json_decode((string)$row->buyer_snapshot,true);
                $name=trim((string)($snapshot['buyer_name']??''));
                $row->customer_name=$name!==''?$name:trim(($row->first_name??'').' '.($row->last_name??''));
                if($row->customer_name==='')$row->customer_name='Customer #'.$row->customer_id;
                $row->historical=$row->deleted_at!==null||$row->lifecycle_status!=='approved'
                    ||$row->booking_status!=='active'||(string)$row->cancel_status!=='0'||$row->cancel_posted_at!==null;
                unset($row->buyer_snapshot,$row->first_name,$row->last_name);
                return $row;
            });
    }
    /** Derive both legs from server-owned active mappings, never from browser account IDs. */
    public function automaticLines(int $project,int $agreementId,string $amount,?string $description=null):array
    {
        if(!$this->enabled())throw new DomainException('CV_AGREEMENT_SCHEMA_REQUIRED');
        if(!preg_match('/^(0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D',$amount)||bccomp($amount,'0',2)<=0)
            throw new DomainException('CV_INVALID_AMOUNT');
        $agreement=DB::table('booking_dealer_agreements as a')->join('bookings as b','b.id','=','a.booking_id')
            ->join('dealers as dealer','dealer.id','=','a.dealer_id')->where('a.id',$agreementId)
            ->where('b.project_id',$project)->where('dealer.project_id',$project)
            ->where('dealer.is_active',1)->whereNull('b.deleted_at')->where('b.status','active')
            ->where('b.lifecycle_status','approved')->where('b.cancel_status','0')->whereNull('b.cancel_posted_at')
            ->first(['dealer.project_head_subhead_id']);
        if(!$agreement)throw new DomainException('BOOKING_NOT_ELIGIBLE');
        $expense=app(\App\Services\Finance\CommissionExpenseAccount::class)->lookup($project);
        if(!$expense)throw new DomainException('CV_COMMISSION_EXPENSE_REQUIRED');
        $payable=(int)$agreement->project_head_subhead_id;
        if($payable===$expense||!\App\Models\ProjectHeadSubhead::availableForPosting()->where('project_id',$project)->whereKey($payable)->exists())
            throw new DomainException('CV_AGREEMENT_ACCOUNT_MISMATCH');
        return [
            ['account_id'=>$expense,'booking_dealer_agreement_id'=>null,'debit'=>$amount,'credit'=>'0.00','description'=>$description],
            ['account_id'=>$payable,'booking_dealer_agreement_id'=>$agreementId,'debit'=>'0.00','credit'=>$amount,'description'=>$description],
        ];
    }

    /** A voucher-level selection is mapped only to its dealer's credit rows. */
    public function applyVoucherAgreement(int $project,array $lines,?int $agreementId):array
    {
        if(!$agreementId)return $lines;
        if(!$this->enabled())throw new DomainException('CV_AGREEMENT_SCHEMA_REQUIRED');
        $account=DB::table('booking_dealer_agreements as a')->join('bookings as b','b.id','=','a.booking_id')
            ->join('dealers as d','d.id','=','a.dealer_id')->where('a.id',$agreementId)
            ->where('b.project_id',$project)->where('d.project_id',$project)->whereNull('b.deleted_at')
            ->value('d.project_head_subhead_id');
        if(!$account)throw new DomainException('CV_AGREEMENT_ACCOUNT_MISMATCH');
        $matched=false;
        foreach($lines as &$line){
            if((int)$line['account_id']===(int)$account && bccomp((string)$line['credit'],'0',2)>0 && bccomp((string)$line['debit'],'0',2)===0){
                $line['booking_dealer_agreement_id']=$agreementId;$matched=true;
            }
        }
        unset($line);
        if(!$matched)throw new DomainException('CV_AGREEMENT_MATCHING_CREDIT_REQUIRED');
        return $lines;
    }
    public static function message(string $code):string
    {
        return match($code){
            'CV_AGREEMENT_MATCHING_CREDIT_REQUIRED','CV_AGREEMENT_ACCOUNT_MISMATCH'=>'The booked dealer’s active payable account is missing or does not match this project. Review the dealer account mapping.',
            'CV_AGREEMENT_REQUIRES_CREDIT'=>'Booking agreement can only be linked to a dealer credit row.',
            'CV_BOOKING_AGREEMENT_REQUIRED'=>'Select a booking agreement for the dealer credit.',
            'CV_COMMISSION_ELIGIBILITY_EXCEEDED'=>'Commission exceeds the available recovery-based eligibility.',
            'CV_ATTRIBUTION_REQUIRED'=>'Existing dealer commission requires reconciliation before another commission can be reserved.',
            'CV_MULTIPLE_AGREEMENTS_EDIT'=>'This existing voucher has multiple booking agreements and requires a reviewed correction.',
            'CV_EXISTING_AGREEMENT_IMMUTABLE'=>'Existing commission vouchers retain the original booked dealer/agreement. Create a new voucher for another agreement.',
            'CV_EXISTING_ACCOUNTS_IMMUTABLE'=>'Existing booked commission retains its original account identities and debit/credit directions. Use an authorized reviewed correction if needed.',
            'CV_INVALID_AMOUNT'=>'Enter a positive commission amount with up to two decimal places.',
            'CV_COMMISSION_EXPENSE_REQUIRED'=>'Configure an active Dealer Commission Expense Account in System Settings → Financial Account Mapping before saving.',
            'BOOKING_NOT_ELIGIBLE'=>'This booking is cancelled or not approved. New commission vouchers cannot be created. Existing unposted drafts may be released; posted history is retained.',
            'BOOKING_COMMISSION_POLICY_REQUIRED'=>'The approved booking has no frozen recovery threshold. Ask Administration to review the original policy; set the policy for new bookings in Sales & Plot Management → Dealer Commission Policy.',
            'SALE_RECONCILIATION_REQUIRED'=>'This booking sale is not reconciled. Ask Finance to review the original Sales Voucher, its customer and sales accounts, exact posted ledger links, and booking total before creating commission.',
            'PAYMENT_ATTRIBUTION_REQUIRED','FINAL_RECEIPT_POSTING_RECONCILIATION_REQUIRED'=>'The booking receipts cannot be verified. Review Plot Receive Payment and its posted receipt links before creating commission.',
            'TRANSFER_HISTORY_RECONCILIATION_REQUIRED','TRANSFER_ADJUSTMENT_RECONCILIATION_REQUIRED'=>'The booking transfer history requires reconciliation. Review the recorded owner/account changes before creating commission.',
            'DEALER_ACCOUNT_RECONCILIATION_REQUIRED'=>'The dealer payable account is missing or inconsistent. Review the dealer’s permanent account.',
            'CV_PENDING_RECONCILIATION_REQUIRED','CV_HEADER_DETAILS_RECONCILIATION_REQUIRED','CV_LEDGER_RECONCILIATION_REQUIRED','CV_POSTING_RECONCILIATION_REQUIRED'=>'Existing commission voucher accounting evidence needs review. Contact Finance to reconcile the source, details and ledger links.',
            'CV_CANCELLED_DRAFT_RECONCILIATION_REQUIRED'=>'The cancelled booking has an inconsistent or mixed-booking draft commission voucher. Ask Finance to review it before release; no posting was changed.',
            'CV_RECONCILIATION_REQUIRED'=>'Commission voucher accounting evidence needs review. Contact Finance before retrying.',
            'BOOKING_NOT_CANCELLED'=>'Only a cancelled booking’s unposted commission may be released.',
            'CV_AGREEMENT_SCHEMA_REQUIRED'=>'Commission attribution configuration is missing. Contact Administration.',
            'AGREEMENT_UNAVAILABLE','BOOKING_UNAVAILABLE'=>'Booking agreement is no longer available in the selected project.',
            'V2_CV_UNBALANCED','V2_CV_INVALID_LINE_SIDE','V2_CV_INVALID_LINES'=>'Commission debit and credit must be balanced and positive, with one amount per accounting side.',
            'V2_CV_FOREIGN_ACCOUNT'=>'One accounting account is not active in the selected project.',
            'CV_APPROVAL_SUBMISSION_FAILED','DAILY_VOUCHER_APPROVER_NOT_CONFIGURED_OR_SELF_APPROVAL'=>'Configure an authorized commission voucher approver before saving.',
            'CV_PENDING_CENTRAL_APPROVAL_LOCKED'=>'The voucher is awaiting centralized approval. Resolve that approval before editing.',
            default=>'Commission voucher cannot proceed safely. Ask Finance to review the related booking, accounts and voucher links.',
        };
    }
    public function sameLinks($old,array $lines):bool
    {
        foreach($old->values() as $i=>$row)
            if((int)($row->booking_dealer_agreement_id??0)!==(int)($lines[$i]['booking_dealer_agreement_id']??0))return false;
        return true;
    }
    public static function assertAmount(string $eligible,string $other,string $requested):void
    {
        if(bccomp(bcadd($other,$requested,2),$eligible,2)>0)
            throw new DomainException('CV_COMMISSION_ELIGIBILITY_EXCEEDED');
    }
    /** Caller owns the project lock; replace the current voucher only, never other reservations. */
    public function assertCapacity(int $project,array $lines,?int $source=null):void
    {
        if(DB::transactionLevel()<1)throw new \LogicException('CV reservation requires transaction.');
        if(!$this->enabled()){
            foreach($lines as $line)$this->linkFields($line);
            return;
        }
        $totals=[];
        foreach($lines as $line){
            $id=(int)($line['booking_dealer_agreement_id']??0);
            $credit=(string)$line['credit'];
            $account=(int)$line['account_id'];
            if(!$id){
                if(bccomp($credit,'0',2)>0 && DB::table('dealers as d')
                    ->join('booking_dealer_agreements as a','a.dealer_id','=','d.id')
                    ->join('bookings as b','b.id','=','a.booking_id')
                    ->where('d.project_id',$project)->where('b.project_id',$project)
                    ->where('d.project_head_subhead_id',$account)->where('b.lifecycle_status','approved')
                    ->whereNull('b.deleted_at')->exists())
                    throw new DomainException('CV_BOOKING_AGREEMENT_REQUIRED');
                continue;
            }
            if(bccomp($credit,'0',2)<=0||bccomp((string)$line['debit'],'0',2)!==0)
                throw new DomainException('CV_AGREEMENT_REQUIRES_CREDIT');
            $valid=DB::table('booking_dealer_agreements as a')->join('bookings as b','b.id','=','a.booking_id')
                ->join('dealers as d','d.id','=','a.dealer_id')->where('a.id',$id)
                ->where('b.project_id',$project)->where('d.project_id',$project)
                ->where('d.project_head_subhead_id',$account)->whereNull('b.deleted_at')->exists();
            if(!$valid)throw new DomainException('CV_AGREEMENT_ACCOUNT_MISMATCH');
            $totals[$id]=bcadd($totals[$id]??'0.00',$credit,2);
        }
        ksort($totals);
        foreach($totals as $id=>$requested){
            $estimate=app(DealerCommissionEligibility::class)->estimate($project,$id);
            if(!$estimate['authorization_ready'])throw new DomainException('CV_ATTRIBUTION_REQUIRED');
            $other=bcadd($estimate['approved'],$estimate['pending'],2);
            if($source){
                $ids=array_merge($estimate['approved_detail_ids'],$estimate['pending_detail_ids']);
                $own=DB::table('commision_voucher_details')->where('commision_voucher_id',$source)
                    ->where('booking_dealer_agreement_id',$id)->whereIn('id',$ids)->get(['credit']);
                foreach($own as $row)$other=bcsub($other,(string)$row->credit,2);
            }
            self::assertAmount($estimate['eligible'],$other,$requested);
        }
    }
    public function assertStoredCapacity(int $project,int $source):void
    {
        $lines=DB::table('commision_voucher_details')->where('commision_voucher_id',$source)
            ->whereNull('deleted_at')->get()->map(fn($row)=>(array)$row)->all();
        $this->assertCapacity($project,$lines,$source);
    }
    public function assertLegacyEditable(int $project,int $source,array $lines):void
    {
        if(!$this->enabled())return;
        DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
        if(DB::table('commision_voucher_details')->where('commision_voucher_id',$source)
            ->whereNull('deleted_at')->whereNotNull('booking_dealer_agreement_id')->exists())
            throw new DomainException('CV_LINKED_EDIT_REQUIRES_TYPED_WORKFLOW');
        foreach($lines as $line)if(!empty($line['booking_dealer_agreement_id']))
            throw new DomainException('CV_LINKED_EDIT_REQUIRES_TYPED_WORKFLOW');
        $this->assertCapacity($project,$lines,$source);
    }
}
