<?php
namespace App\Services\Dashboard;

use App\Models\Booking;
use App\Services\Booking\BookingRecoveryReport;
use Illuminate\Support\Facades\DB;

final class CustomerWiseReport
{
    public function report(int $project): array
    {
        return DB::transaction(function()use($project){
            DB::table('projects')->where('id',$project)->where('is_active',1)->lockForUpdate()->firstOrFail();
            $rows=[];$seen=[];
            $query=Booking::query()->where('project_id',$project)->where('status','active')
                ->where('cancel_status','0')->whereNull('cancel_posted_at');
            foreach($query->lazyById(100) as $booking){
                $id=(int)$booking->customer_id;
                if(!isset($rows[$id])){
                    $customer=DB::table('leads')->where('project_id',$project)->where('id',$id)->first(['first_name','last_name']);
                    $rows[$id]=['id'=>$id,'name'=>$customer?trim($customer->first_name.' '.$customer->last_name):'Unresolved customer #'.$id,
                        'bookings'=>0,'sale'=>'0.00','recovery'=>'0.00','transferred_credit'=>'0.00','outstanding'=>'0.00','excess'=>'0.00','incomplete'=>0,'identity_complete'=>(bool)$customer,'details'=>[]];
                }
                $row=&$rows[$id];$sale=bcadd((string)$booking->total_price,'0',2);
                $row['bookings']++;$row['sale']=bcadd($row['sale'],$sale,2);
                $detail=['id'=>$booking->id,'plot_id'=>$booking->plot_id,'date'=>$booking->booking_date,'sale'=>$sale,'recovery'=>null,'transferred_credit'=>null,'outstanding'=>null,'excess'=>null,'issue'=>null];
                try{
                    $receipts=app(BookingRecoveryReport::class)->currentReceipts($booking);
                    $paid='0.00';
                    foreach($receipts as $receipt){
                        if(isset($seen[$receipt->id]))throw new \DomainException('DUPLICATE_RECEIPT_ATTRIBUTION');
                        $paid=bcadd($paid,(string)\App\Services\Finance\FinancialAmountColumns::credit($receipt,true),2);
                    }
                    foreach($receipts as $receipt)$seen[$receipt->id]=true;
                    $transferred=app(BookingRecoveryReport::class)->transferredCredit($booking);
                    $net=bcsub(bcsub($sale,$paid,2),$transferred,2);
                    $due=bccomp($net,'0',2)>0?$net:'0.00';
                    $excess=bccomp($net,'0',2)<0?bcsub('0',$net,2):'0.00';
                    foreach(['recovery'=>$paid,'transferred_credit'=>$transferred,'outstanding'=>$due,'excess'=>$excess] as $key=>$value){
                        $row[$key]=bcadd($row[$key],$value,2);$detail[$key]=$value;
                    }
                }catch(\DomainException $e){$row['incomplete']++;$detail['issue']=$e->getMessage();}
                $row['details'][]=$detail;
                unset($row);
            }
            return array_values($rows);
        },3);
    }
}
