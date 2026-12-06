<?php
namespace App\Services\Booking;

use DomainException;
use Illuminate\Support\Facades\DB;
use App\Services\Finance\CommissionVoucherIntegrityInspector;
use App\Services\Finance\PostedVoucherLedgerGate;

final class DealerCommissionAttribution
{
    private function money(mixed $amount):string
    {
        if(!preg_match('/^\d{1,14}(?:\.\d{1,2})?$/D',(string)$amount))throw new DomainException('CV_INVALID_AMOUNT');
        return bcadd((string)$amount,'0',2);
    }
    /** Caller holds project lock. Legacy payable credits are never guessed into bookings. */
    public function resolve(int $project,object $agreement):array
    {
        if(DB::transactionLevel()<1)throw new \LogicException('Commission attribution requires locked transaction.');
        $dealer=DB::table('dealers')->where('id',$agreement->dealer_id)->where('project_id',$project)->first();
        if(!$dealer||!DB::table('project_head_subheads')->where('id',$dealer->project_head_subhead_id)->where('project_id',$project)->exists())
            throw new DomainException('DEALER_ACCOUNT_RECONCILIATION_REQUIRED');
        $account=(int)$dealer->project_head_subhead_id;
        $rows=DB::table('commision_voucher_details as d')->join('commision_vouchers as v','v.id','=','d.commision_voucher_id')
            ->whereNull('d.deleted_at')->where(function($q)use($account,$agreement){
                $q->where('d.booking_dealer_agreement_id',$agreement->id)->orWhere(fn($q)=>$q->where('d.account_id',$account)->where('d.credit','>',0));
            })->select('d.*','v.project_id as voucher_project','v.status as voucher_status','v.deleted_at as voucher_deleted')->orderBy('d.id')->lockForUpdate()->get();
        $result=['approved'=>'0.00','pending'=>'0.00','approved_detail_ids'=>[],'pending_detail_ids'=>[],'unattributed_detail_ids'=>[],'excluded_detail_ids'=>[]];
        foreach($rows as $row){
            if((int)$row->voucher_project!==$project)throw new DomainException('CV_FOREIGN_PROJECT');
            $id=(int)$row->id;$voucher=(int)$row->commision_voucher_id;
            $claims=DB::table('finance_posting_commission_sources')->where('commision_voucher_id',$voucher)->pluck('posting_batch_id');
            $active=DB::table('ledgers')->where('commision_voucher_detail_id',$id)->where('is_active',1)->exists();
            $central=DB::table('daily_voucher_approvals')->where('source_table','commision_vouchers')->where('source_id',$voucher)->first();
            if($central&&((int)$central->project_id!==$project||$central->voucher_type!=='CV'))throw new DomainException('CV_APPROVAL_SCOPE_MISMATCH');
            if($row->voucher_deleted!==null||$row->voucher_status==='rejected'||($central&&$central->status==='rejected'&&$row->voucher_status==='draft')){
                if($active||$claims->isNotEmpty())throw new DomainException('CV_INACTIVE_SOURCE_RECONCILIATION_REQUIRED');
                $result['excluded_detail_ids'][]=$id;continue;
            }
            if((int)$row->account_id!==$account||$this->money($row->debit)!=='0.00'||$this->money($row->credit)==='0.00')
                throw new DomainException('CV_DEALER_ACCOUNT_OR_AMOUNT_MISMATCH');
            if($row->booking_dealer_agreement_id===null){$result['unattributed_detail_ids'][]=$id;continue;}
            $linked=DB::table('booking_dealer_agreements as a')->join('bookings as b','b.id','=','a.booking_id')
                ->where('a.id',$row->booking_dealer_agreement_id)->where('a.dealer_id',$dealer->id)->where('b.project_id',$project)->first(['a.id']);
            if(!$linked)throw new DomainException('CV_AGREEMENT_MISMATCH');
            if((int)$linked->id!==(int)$agreement->id)continue;
            $amount=$this->money($row->credit);
            $inspection=app(CommissionVoucherIntegrityInspector::class)->inspect($project,$voucher);
            if(!$inspection['header_details_consistent'])throw new DomainException('CV_HEADER_DETAILS_RECONCILIATION_REQUIRED');
            $approval=DB::table('daily_voucher_approvals')->where('source_table','commision_vouchers')->where('source_id',$voucher)->first();
            if($approval&&((int)$approval->project_id!==$project||$approval->voucher_type!=='CV'))throw new DomainException('CV_APPROVAL_SCOPE_MISMATCH');
            if(in_array($row->voucher_status,['draft','pending'],true)){
                if($active||$claims->isNotEmpty()||($approval&&$approval->status!=='pending'))throw new DomainException('CV_PENDING_RECONCILIATION_REQUIRED');
                $result['pending']=bcadd($result['pending'],$amount,2);$result['pending_detail_ids'][]=$id;continue;
            }
            if($row->voucher_status!=='approved'||$claims->count()!==1||($approval&&$approval->status!=='approved'))throw new DomainException('CV_APPROVAL_RECONCILIATION_REQUIRED');
            $batch=DB::table('finance_posting_batches')->where('id',$claims->first())->where('project_id',$project)->where('voucher_series','CV')->first();
            if(!$batch||!$batch->posted_at||($batch->archived_at??null)!==null||$batch->reversal_of_batch_id!==null)throw new DomainException('CV_POSTING_RECONCILIATION_REQUIRED');
            if(DB::table('finance_posting_batches')->where('reversal_of_batch_id',$batch->id)->exists()){
                app(\App\Services\Finance\CommissionReversalEvidence::class)->assertVerified($project,$voucher,(int)$batch->id);
                $result['excluded_detail_ids'][]=$id;continue;
            }
            PostedVoucherLedgerGate::assertLinked($project,(int)$batch->id);
            $legs=DB::table('ledgers')->where('commision_voucher_detail_id',$id)->where('type','CV')->where('type_id',$voucher)->where('is_active',1)->get();
            if($legs->count()!==1)throw new DomainException('CV_LEDGER_RECONCILIATION_REQUIRED');
            $leg=$legs->first();
            $line=DB::table('finance_posting_lines')->where('posting_batch_id',$batch->id)->where('legacy_ledger_id',$leg->id)->first();
            if(!$line||(int)$line->project_head_subhead_id!==$account||$this->money($line->credit)!==$amount||$this->money($line->debit)!=='0.00')
                throw new DomainException('CV_POSTING_AMOUNT_MISMATCH');
            $result['approved']=bcadd($result['approved'],$amount,2);$result['approved_detail_ids'][]=$id;
        }
        return $result;
    }
}
