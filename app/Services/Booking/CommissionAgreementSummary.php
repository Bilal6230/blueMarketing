<?php
namespace App\Services\Booking;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use DomainException;

final class CommissionAgreementSummary
{
    public function read(int $project,int $id,int $page=1):array
    {
        abort_unless(Schema::hasColumn('commision_voucher_details','booking_dealer_agreement_id'),409,'Commission attribution schema is unavailable.');
        return DB::transaction(function()use($project,$id,$page){
            abort_unless(DB::table('projects')->where('id',$project)->where('is_active',1)->lockForUpdate()->first(),404);
            $agreement=DB::table('booking_dealer_agreements as a')->join('bookings as b','b.id','=','a.booking_id')
                ->join('dealers as dealer','dealer.id','=','a.dealer_id')
                ->where('a.id',$id)->where('b.project_id',$project)->where('dealer.project_id',$project)
                ->select('a.id','a.booking_id','a.agreed_amount','a.commission_type','a.basis','a.percentage','a.dealer_name','a.dealer_id')->first();
            abort_unless($agreement,404);
            $evidence=[];
            try{$evidence=app(DealerCommissionEligibility::class)->estimate($project,$id);}
            catch(DomainException $e){$evidence=['authorization_ready'=>false,'blocker'=>$e->getMessage()];}
            catch(\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e){$evidence=['authorization_ready'=>false,'blocker'=>'SALE_RECONCILIATION_REQUIRED'];}
            catch(\Illuminate\Database\Eloquent\ModelNotFoundException $e){$evidence=['authorization_ready'=>false,'blocker'=>'BOOKING_UNAVAILABLE'];}
            // Independent verified evidence remains useful when sale/policy
            // verification blocks authority to post (including cancelled sales).
            $booking=\App\Models\Booking::lifecycleQuery()->where('project_id',$project)->findOrFail($agreement->booking_id);
            $evidence['recorded_sale']=(string)$booking->total_price;
            $evidence['threshold']=$evidence['threshold']??($booking->agreement_details['dealer_commission_policy']['threshold']??null);
            if(!isset($evidence['paid']) && $booking->lifecycle_status==='approved' && $booking->status==='active' && (string)$booking->cancel_status==='0'){
                try{
                    $position=app(BookingPaidAmountResolver::class)->currentPosition($booking,true);
                    $evidence['paid']=bcadd($position['paid_to_date'],$position['transferred_credit'],2);
                }catch(DomainException|\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface){}
            }
            if(!isset($evidence['approved'])){
                try{$evidence+=app(DealerCommissionAttribution::class)->resolve($project,$agreement);}catch(DomainException){}
            }
            if(isset($evidence['approved'],$evidence['pending'])&&empty($evidence['unattributed_detail_ids'])){
                $evidence['created']=bcadd($evidence['approved'],$evidence['pending'],2);
                $evidence['remaining']=bcsub((string)$agreement->agreed_amount,$evidence['created'],2);
            }
            // Include archived details, but never add them into current commitments.
            // Exact agreement FK + voucher project, never dealer-name matching.
            $query=DB::table('commision_voucher_details as d')->join('commision_vouchers as v','v.id','=','d.commision_voucher_id')
                ->where('d.booking_dealer_agreement_id',$id)->where('v.project_id',$project)
                ->select('d.id','d.credit','d.deleted_at as detail_deleted','v.id as voucher_id','v.voucher_number','v.date','v.status','v.deleted_at as voucher_deleted');
            $history=$query->orderByDesc('v.id')->orderByDesc('d.id')->paginate(10,['*'],'page',max(1,$page));
            $rows=collect($history->items());
            $voucherIds=$rows->pluck('voucher_id')->unique();
            $reversed=DB::table('finance_posting_commission_sources as s')->join('finance_posting_batches as original','original.id','=','s.posting_batch_id')
                ->join('finance_posting_batches as reversal','reversal.reversal_of_batch_id','=','original.id')
                ->where('original.project_id',$project)->where('reversal.project_id',$project)->whereIn('s.commision_voucher_id',$voucherIds)
                ->pluck('s.commision_voucher_id')->map(fn($id)=>(int)$id)->all();
            $central=DB::table('daily_voucher_approvals')->where('project_id',$project)->where('voucher_type','CV')
                ->where('source_table','commision_vouchers')->whereIn('source_id',$voucherIds)->pluck('status','source_id');
            $numbers=Schema::hasTable('project_voucher_display_numbers')?DB::table('project_voucher_display_numbers')
                ->where('project_id',$project)->where('source_kind','commission_voucher')->whereIn('source_id',$voucherIds)->pluck('display_number','source_id'):collect();
            $rows=$rows->map(function($row)use($evidence,$reversed,$central,$numbers){
                $detail=(int)$row->id;
                $state=match(true){
                    $row->detail_deleted!==null||$row->voucher_deleted!==null=>'Archived',
                    in_array((int)$row->voucher_id,$reversed,true)=>'Reversed',
                    ($central[$row->voucher_id]??null)==='rejected'||$row->status==='rejected'=>'Rejected',
                    in_array($detail,$evidence['approved_detail_ids']??[],true)=>'Posted (verified)',
                    in_array($detail,$evidence['pending_detail_ids']??[],true)=>'Reserved (verified)',
                    default=>'Unverified',
                };
                return ['number'=>$numbers[$row->voucher_id]??\App\Services\Finance\CommissionVoucherNumber::display($row->voucher_number),
                    'date'=>$row->date,'credit'=>(string)$row->credit,'state'=>$state,'detail_id'=>$detail];
            })->all();
            return compact('agreement','evidence','rows')+['page'=>$history->currentPage(),'lastPage'=>$history->lastPage(),'total'=>$history->total()];
        },3);
    }
}
