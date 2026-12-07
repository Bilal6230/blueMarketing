<?php
namespace App\Services\Dashboard;

use App\Models\Dealer;
use App\Services\Finance\DealerCommissionLedger;
use Illuminate\Support\Facades\DB;

final class PaymentOutstandingReport
{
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
                $rows[]=['id'=>(int)$dealer->id,'code'=>$dealer->code,'name'=>$dealer->name,
                    'status'=>$dealer->is_active?'Active':'Inactive','complete'=>$data['complete'],
                    'issues'=>$data['issues'],'difference'=>$data['difference'],'credits'=>$data['credits'],'payments'=>$data['payments']]+$data['totals'];
            }
            return $rows;
        },3);
    }
}
