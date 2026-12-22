<?php
namespace App\Services\Finance;

use Illuminate\Support\Facades\{DB,Schema};

final class DealerCommissionLedger
{
    public function report(int $project,int $dealer):array
    {
        return DB::transaction(function()use($project,$dealer){
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            $record=DB::table('dealers')->where('project_id',$project)->where('id',$dealer)->firstOrFail();
            $account=(int)$record->project_head_subhead_id;
            $totals=array_fill_keys(['credit','posted','pending','held','available','outstanding'],'0.00');
            $result=['totals'=>$totals,'credits'=>[],'payments'=>[],'issues'=>[],'complete'=>true,'difference'=>null,'ledger_balance'=>null];
            if(!Schema::hasTable(DealerCommissionPaymentAllocation::TABLE)
                ||!Schema::hasTable(DealerCommissionPaymentAllocation::RELEASES)){
                $result['complete']=false;$result['issues'][]='Commission payment migrations required.';return $result;
            }
            if(!DB::table('project_head_subheads')->where('project_id',$project)->where('id',$account)->exists()){
                $result['complete']=false;$result['issues'][]='Permanent dealer account is missing.';return $result;
            }
            $service=app(DealerCommissionPaymentAllocation::class);
            $identity=app(ProjectVoucherDisplayIdentity::class);
            $rows=DB::table('commision_voucher_details as d')->join('commision_vouchers as v','v.id','=','d.commision_voucher_id')
                ->where('v.project_id',$project)->where('d.account_id',$account)->where('d.credit','>',0)
                ->where('v.status','approved')->whereNull('v.deleted_at')->whereNull('d.deleted_at')
                ->orderBy('v.date')->orderBy('d.id')->get(['d.id','d.commision_voucher_id','d.booking_dealer_agreement_id']);
            foreach($rows as $row){
                if(!$row->booking_dealer_agreement_id){
                    $result['issues'][]='Unattributed CV credit #'.$row->id.' is excluded from commission totals.';continue;
                }
                try{
                    $agreement=DB::table('booking_dealer_agreements')->where('id',$row->booking_dealer_agreement_id)->first();
                    if(!$agreement||(int)$agreement->dealer_id!==$dealer)
                        throw new \DomainException('Commission agreement does not match dealer.');
                    $attribution=app(\App\Services\Booking\DealerCommissionAttribution::class)->resolve($project,$agreement);
                    if(in_array((int)$row->id,$attribution['excluded_detail_ids'],true)){
                        $result['issues'][]='Verified reversed or excluded CV detail #'.$row->id.' is not outstanding.';
                        continue;
                    }
                    $position=$service->available($project,$dealer,(int)$row->id);
                }
                catch(\DomainException $e){
                    $result['complete']=false;$result['issues'][]='CV detail #'.$row->id.': '.$e->getMessage();continue;
                }
                $position['number']=$identity->lookup($project,'commission_voucher',$position['voucher_id'])??'CV source #'.$position['voucher_id'];
                $position['outstanding']=bcsub($position['credit'],$position['posted'],2);
                $result['credits'][]=$position;
                foreach($totals as $key=>$value)$totals[$key]=bcadd($value,$position[$key],2);
            }
            $verified=array_column($result['credits'],'id');
            $allocations=DB::table(DealerCommissionPaymentAllocation::TABLE.' as p')
                ->leftJoin('customer_ledger as c',fn($j)=>$j->on('c.id','=','p.customer_ledger_id')->on('c.project_id','=','p.project_id'))
                ->where('p.project_id',$project)->where('p.dealer_id',$dealer)
                ->orderByDesc('c.date')->orderByDesc('p.id')->get(['p.*','c.date as payment_date']);
            foreach($allocations as $row){
                $status=$service->paymentStatus($project,(int)$row->customer_ledger_id,(int)$row->dealer_ledger_id,(string)$row->series);
                if(!in_array((int)$row->commision_voucher_detail_id,$verified,true)&&!in_array($status,['released','rejected'],true)){
                    $result['complete']=false;$result['issues'][]='Allocation #'.$row->id.' has no verified current CV credit.';
                }
                if($status==='held'){
                    $result['complete']=false;$result['issues'][]='Allocation #'.$row->id.' requires payment evidence reconciliation.';
                }
                $release=DB::table(DealerCommissionPaymentAllocation::RELEASES)->where('project_id',$project)
                    ->where('customer_ledger_id',$row->customer_ledger_id)->first();
                $result['payments'][]=['id'=>(int)$row->id,'detail_id'=>(int)$row->commision_voucher_detail_id,
                    'number'=>$identity->lookup($project,'customer_ledger',(int)$row->customer_ledger_id)??$row->series.' source #'.$row->customer_ledger_id,
                    'date'=>$row->payment_date,'amount'=>bcadd((string)$row->amount,'0',2),'status'=>$status,
                    'release_reason'=>$release?->reason,'released_at'=>$release?->created_at,'release_action'=>$release?->action];
            }
            $direction=CanonicalLedgerProjection::expressions();
            $ledger=DB::table('ledgers')->where('project_head_subheads_id',$account)->where('is_active',1)
                ->selectRaw("COALESCE(SUM({$direction['credit']}),0) as credit, COALESCE(SUM({$direction['debit']}),0) as debit")->first();
            $result['totals']=$totals;
            $result['ledger_balance']=bcsub((string)$ledger->credit,(string)$ledger->debit,2);
            if($result['complete'])$result['difference']=bcsub($result['ledger_balance'],$totals['outstanding'],2);
            return $result;
        },3);
    }
}
