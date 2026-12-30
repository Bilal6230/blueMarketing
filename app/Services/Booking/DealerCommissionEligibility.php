<?php
namespace App\Services\Booking;

use App\Models\Booking;
use Illuminate\Support\Facades\DB;
use DomainException;

/** Read-only eligibility foundation. No voucher authorization or posting. */
final class DealerCommissionEligibility
{
    public static function calculate(string $agreed,string $sale,string $paid,string $threshold,string $approved='0.00',string $pending='0.00'):array
    {
        foreach([$agreed,$sale,$paid,$threshold,$approved,$pending] as $v)
            if(!preg_match('/^\d{1,14}(?:\.\d{1,4})?$/D',$v))throw new DomainException('INVALID_ELIGIBILITY_INPUT');
        if(bccomp($sale,'0',4)<=0||bccomp($threshold,'0',4)<=0||bccomp($threshold,'100',4)>0)
            throw new DomainException('INVALID_ELIGIBILITY_POLICY');
        $denominator=bcmul($sale,$threshold,8);
        $numerator=bcmul(bcmul($agreed,$paid,8),'100',8);
        $eligible=bccomp($numerator,bcmul($agreed,$denominator,12),12)>=0?bcadd($agreed,'0',2):bcdiv($numerator,$denominator,2);
        $committed=bcadd($approved,$pending,2);
        $difference=bcsub($eligible,$committed,2);
        return ['agreed'=>bcadd($agreed,'0',2),'sale'=>bcadd($sale,'0',2),'paid'=>bcadd($paid,'0',2),
            'threshold'=>$threshold,'eligible'=>$eligible,'approved'=>bcadd($approved,'0',2),'pending'=>bcadd($pending,'0',2),
            'available'=>bccomp($difference,'0',2)>0?$difference:'0.00',
            'excess'=>bccomp($difference,'0',2)<0?bcsub('0',$difference,2):'0.00'];
    }

    /** Read-only recovery and commitment evidence; voucher authorization remains disabled. */
    public function estimate(int $project,int $agreementId):array
    {
        return DB::transaction(function()use($project,$agreementId){
            $projectRow=DB::table('projects')->where('id',$project)->where('is_active',1)->lockForUpdate()->first();
            if(!$projectRow)throw new DomainException('PROJECT_UNAVAILABLE');
            $agreement=DB::table('booking_dealer_agreements as a')->join('bookings as b','b.id','=','a.booking_id')
                ->where('a.id',$agreementId)->where('b.project_id',$project)->whereNull('b.deleted_at')->select('a.*')->first();
            if(!$agreement)throw new DomainException('AGREEMENT_UNAVAILABLE');
            $booking=Booking::lifecycleQuery()->where('project_id',$project)->lockForUpdate()->findOrFail($agreement->booking_id);
            if($booking->lifecycle_status!=='approved'||$booking->status!=='active'||(string)$booking->cancel_status!=='0'||$booking->cancel_posted_at)
                throw new DomainException('BOOKING_NOT_ELIGIBLE');
            // Transfers retain the original sale and exact ownership-period
            // journals; checking the current buyer against the original SV
            // falsely reports reconciliation failures after a valid transfer.
            $history=BookingTransferRecoveryHistory::forCurrentOwner($booking);
            $sale=app(BookingSalesAccountingResolver::class)->resolve($history['original']??$booking);
            if(!$sale->isStructurallyValid()||!$sale->amountsConsistent)throw new DomainException('SALE_RECONCILIATION_REQUIRED');
            $threshold=app(DealerCommissionPolicy::class)->frozenThreshold($booking);
            // Commission belongs to the original booking agreement, not to
            // an individual ownership period. Verify each actual posted PPR
            // exactly once across the immutable transfer chain. Shifted credit
            // is not new recovery and must never be counted twice.
            if($history){
                try{BookingCurrentSale::state($booking,true);}
                catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface){throw new DomainException('SALE_RECONCILIATION_REQUIRED');}
            }
            $paid=app(BookingPaidAmountResolver::class)->resolve($booking,true,true);
            $commitments=app(DealerCommissionAttribution::class)->resolve($project,$agreement);
            $result=self::calculate((string)$agreement->agreed_amount,(string)$booking->total_price,$paid['paid_to_date'],$threshold,$commitments['approved'],$commitments['pending']);
            $ambiguous=count($commitments['unattributed_detail_ids'])>0;
            if($ambiguous){$result['available']=null;$result['excess']=null;}
            return $result+$commitments+['agreement_id'=>$agreementId,'booking_id'=>$booking->id,'receipt_ids'=>$paid['counted_receipt_ids'],
                'recovery_evidence'=>$paid,'authorization_ready'=>!$ambiguous,
                'blocker'=>$ambiguous?'CV_ATTRIBUTION_REQUIRED':null];
        },3);
    }
}
