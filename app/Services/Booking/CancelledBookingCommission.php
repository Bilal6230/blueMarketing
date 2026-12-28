<?php

namespace App\Services\Booking;

use App\Models\DailyVoucherApproval;
use App\Services\Finance\{CommissionLedgerSynchronizer,CommissionVoucherIntegrityInspector,DailyVoucherApprovalWorkflow,FinanceConnectionGuard,ProjectVoucherDisplayIdentity};
use Illuminate\Support\Facades\{DB,Schema};
use DomainException;

/** Retire only a provably unposted draft wholly attributable to this booking.
 * Posted or mixed-ownership history is never changed by cancellation. */
final class CancelledBookingCommission
{
    public function candidates(int $project,int $booking): array
    {
        if(!Schema::hasColumn('commision_voucher_details','booking_dealer_agreement_id'))return [];
        return DB::table('commision_voucher_details as d')
            ->join('commision_vouchers as v','v.id','=','d.commision_voucher_id')
            ->join('booking_dealer_agreements as a','a.id','=','d.booking_dealer_agreement_id')
            ->join('bookings as b','b.id','=','a.booking_id')
            ->where('b.project_id',$project)->where('b.id',$booking)->where('v.project_id',$project)
            ->whereNull('v.deleted_at')->whereNull('d.deleted_at')->where('v.status','draft')
            ->distinct()->orderBy('v.id')->get(['v.id','v.voucher_number'])->map(fn($v)=>[
                'id'=>(int)$v->id,
                'number'=>app(ProjectVoucherDisplayIdentity::class)->lookup($project,'commission_voucher',(int)$v->id)
                    ??\App\Services\Finance\CommissionVoucherNumber::display($v->voucher_number),
            ])->all();
    }

    public function releaseAll(int $project,int $booking,int $actor):void
    {
        // Cancellation already holds the project lock, and its posting
        // transaction owns this release. Failure rolls back both operations.
        if(DB::transactionLevel()<1)throw new \LogicException('Cancellation release requires transaction.');
        foreach($this->candidates($project,$booking) as $candidate)
            $this->release($project,$booking,$candidate['id'],$actor);
    }

    public function release(int $project,int $booking,int $voucher,int $actor):void
    {
        FinanceConnectionGuard::assertAllowed();
        DB::transaction(function()use($project,$booking,$voucher,$actor){
            DB::table('projects')->where('id',$project)->where('is_active',1)->lockForUpdate()->firstOrFail();
            $source=DB::table('bookings')->where('project_id',$project)->where('id',$booking)->whereNull('deleted_at')->lockForUpdate()->first();
            if(!$source||(string)$source->cancel_status!=='1')throw new DomainException('BOOKING_NOT_CANCELLED');
            $header=DB::table('commision_vouchers')->where('project_id',$project)->where('id',$voucher)
                ->whereNull('deleted_at')->where('status','draft')->lockForUpdate()->first();
            if(!$header)throw new DomainException('CV_CANCELLED_DRAFT_RECONCILIATION_REQUIRED');
            if(DB::table('finance_posting_commission_sources')->where('commision_voucher_id',$voucher)->exists())
                throw new DomainException('CV_CANCELLED_DRAFT_RECONCILIATION_REQUIRED');
            $details=DB::table('commision_voucher_details')->where('commision_voucher_id',$voucher)->whereNull('deleted_at')->lockForUpdate()->get();
            $creditCount=0;
            foreach($details as $detail){
                if(bccomp((string)$detail->credit,'0',2)<=0){
                    if($detail->booking_dealer_agreement_id!==null)throw new DomainException('CV_CANCELLED_DRAFT_RECONCILIATION_REQUIRED');
                    continue;
                }
                $agreement=DB::table('booking_dealer_agreements as a')->join('dealers as d','d.id','=','a.dealer_id')
                    ->where('a.id',$detail->booking_dealer_agreement_id)->where('a.booking_id',$booking)
                    ->where('d.project_id',$project)->where('d.project_head_subhead_id',$detail->account_id)->exists();
                if(!$agreement||bccomp((string)$detail->debit,'0',2)!==0)throw new DomainException('CV_CANCELLED_DRAFT_RECONCILIATION_REQUIRED');
                $creditCount++;
            }
            if(!$creditCount||!app(CommissionVoucherIntegrityInspector::class)->inspect($project,$voucher)['header_details_consistent'])
                throw new DomainException('CV_CANCELLED_DRAFT_RECONCILIATION_REQUIRED');
            $allDetailIds=DB::table('commision_voucher_details')->where('commision_voucher_id',$voucher)->pluck('id');
            if(DB::table('ledgers')->whereIn('commision_voucher_detail_id',$allDetailIds)
                ->where(fn($q)=>$q->where('type','<>','CV')->orWhere('type_id','<>',$voucher)->orWhere('is_active',1))->exists())
                throw new DomainException('CV_CANCELLED_DRAFT_RECONCILIATION_REQUIRED');
            app(CommissionLedgerSynchronizer::class)->assertDraftCanReplace($project,$voucher);
            // Approval history is also preserved. Closing a linked pending
            // request is a business cancellation, not a forged human decision.
            $approvals=DailyVoucherApproval::where('source_table','commision_vouchers')->where('source_id',$voucher)->lockForUpdate()->get();
            if($approvals->count()>1)throw new DomainException('CV_CANCELLED_DRAFT_RECONCILIATION_REQUIRED');
            $approval=$approvals->first();
            if($approval && ((int)$approval->project_id!==$project||$approval->voucher_type!=='CV'||!in_array($approval->status,['pending','rejected'],true)))
                throw new DomainException('CV_CANCELLED_DRAFT_RECONCILIATION_REQUIRED');
            $reason='Booking #'.$booking.' cancelled; unposted commission reservation withdrawn.';
            if($approval && $approval->status==='pending'){
                $approval->forceFill(['status'=>'rejected','decided_by'=>$actor,'decided_at'=>now(),'rejection_reason'=>$reason])->save();
                DB::table('daily_voucher_approval_events')->insert(['approval_id'=>$approval->id,
                    'event'=>'rejected','actor_id'=>$actor,'remarks'=>$reason,'created_at'=>now()]);
                app(DailyVoucherApprovalWorkflow::class)->notifyApproval($approval,'rejected');
            }
            app(DealerCrmActivity::class)->commission($project,$voucher,'withdrawn: booking cancelled',$actor);
            DB::table('commision_voucher_details')->where('commision_voucher_id',$voucher)->whereNull('deleted_at')
                ->update(['deleted_at'=>now(),'updated_at'=>now()]);
            DB::table('commision_vouchers')->where('id',$voucher)->where('project_id',$project)->update(['deleted_at'=>now(),'updated_at'=>now()]);
            \App\Models\BookingEditAudit::create(['booking_id'=>$booking,'project_id'=>$project,'user_id'=>$actor,
                'operation'=>'cancelled_booking_cv_withdrawn','reason'=>$reason,
                'old_total'=>$source->total_price,'new_total'=>$source->total_price,'delta'=>'0.00',
                'new_values'=>['voucher_id'=>$voucher,'voucher_number'=>$header->voucher_number,'amount'=>(string)$header->total_credit]]);
            app(\App\Services\Communication\NotificationRealtime::class)->voucherChanged($project);
        },3);
    }
}
