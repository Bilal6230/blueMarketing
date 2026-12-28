<?php
namespace App\Services\Dashboard;

use App\Models\Dealer;
use App\Services\Finance\DealerCommissionLedger;
use Illuminate\Support\Facades\{DB,Schema};

final class PaymentOutstandingReport
{
    /** Existing customer report is the canonical selected-project recovery view. */
    public function customers(int $project):array
    {
        return app(CustomerWiseReport::class)->report($project);
    }
    private function reservations(int $project,int $dealer):array
    {
        $amount='0.00';$vouchers=[];$issues=[];
        if(!Schema::hasColumn('commision_voucher_details','booking_dealer_agreement_id'))return [$amount,$vouchers,['Commission attribution schema is unavailable.']];
        $agreements=DB::table('booking_dealer_agreements as a')->join('bookings as b','b.id','=','a.booking_id')
            ->where('b.project_id',$project)->where('a.dealer_id',$dealer)->select('a.*')->get();
        foreach($agreements as $agreement){
            try{
                $position=app(\App\Services\Booking\DealerCommissionAttribution::class)->resolve($project,$agreement);
                if($position['unattributed_detail_ids'])$issues[]='Unattributed dealer credits require review.';
                $amount=bcadd($amount,$position['pending'],2);
                foreach(DB::table('commision_voucher_details as d')->join('commision_vouchers as v','v.id','=','d.commision_voucher_id')
                    ->where('v.project_id',$project)->whereIn('d.id',$position['pending_detail_ids'])
                    ->get(['v.id','v.voucher_number','v.date','v.status','d.credit']) as $draft){
                    $vouchers[]=['number'=>app(\App\Services\Finance\ProjectVoucherDisplayIdentity::class)->lookup($project,'commission_voucher',(int)$draft->id)
                        ??\App\Services\Finance\CommissionVoucherNumber::display($draft->voucher_number),
                        'date'=>$draft->date,'status'=>$draft->status,'credit'=>(string)$draft->credit];
                }
            }catch(\DomainException $e){$issues[]='Agreement #'.$agreement->id.': '.\App\Services\Booking\DealerCommissionReservation::message($e->getMessage());}
        }
        return [$amount,$vouchers,array_values(array_unique($issues))];
    }

    public function report(int $project):array
    {
        return DB::transaction(function()use($project){
            DB::table('projects')->where('id',$project)->where('is_active',1)->lockForUpdate()->firstOrFail();
            $rows=[];
            foreach(Dealer::query()->where('project_id',$project)->orderBy('id')->get() as $dealer){
                $data=app(DealerCommissionLedger::class)->report($project,(int)$dealer->id);
                $credits=collect($data['credits'])->keyBy('id');
                foreach($data['payments'] as &$payment){
                    $payment['cv']=$credits->get($payment['detail_id'])['number']??'CV detail #'.$payment['detail_id'];
                    $payment['verified_credit']=isset($credits[$payment['detail_id']]);
                }
                unset($payment);
                [$reserved,$reservedVouchers,$reservationIssues]=$this->reservations($project,(int)$dealer->id);
                $rows[]=['reserved'=>$reserved,'reserved_vouchers'=>$reservedVouchers,'reservation_issues'=>$reservationIssues,'id'=>(int)$dealer->id,'code'=>$dealer->code,'name'=>$dealer->name,
                    'status'=>$dealer->is_active?'Active':'Inactive','complete'=>$data['complete'],
                    'issues'=>$data['issues'],'difference'=>$data['difference'],'credits'=>$data['credits'],'payments'=>$data['payments']]+$data['totals'];
            }
            return $rows;
        },3);
    }
}
