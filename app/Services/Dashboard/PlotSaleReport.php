<?php
namespace App\Services\Dashboard;

use App\Models\{Booking,Plot};
use App\Services\Booking\BookingRecoveryReport;
use Illuminate\Support\Facades\DB;

final class PlotSaleReport
{
    public function report(int $project):array
    {
        return DB::transaction(function()use($project){
            DB::table('projects')->where('id',$project)->where('is_active',1)->lockForUpdate()->firstOrFail();
            $rows=[];$seen=[];
            foreach(Plot::query()->where('project_id',$project)->withExists('holdPlots')->orderBy('id')->get() as $plot){
                $rows[$plot->id]=$this->row((int)$plot->id,$plot->name,(int)$plot->type,(string)$plot->size,
                    !$plot->is_active?'Inactive':($plot->sold?'Sold':($plot->hold_plots_exists?'Held':'Available')));
            }
            $query=Booking::query()->where('project_id',$project)->where('status','active')
                ->where('cancel_status','0')->whereNull('cancel_posted_at');
            foreach($query->lazyById(100) as $booking){
                $id=(int)$booking->plot_id;
                if(!isset($rows[$id]))$rows[$id]=$this->row($id,'Unresolved plot #'.$id,0,'','Unresolved');
                $row=&$rows[$id];$row['bookings']++;
                $sale=bcadd((string)$booking->total_price,'0',2);
                $row['sale']=bcadd($row['sale'],$sale,2);
                $customer=DB::table('leads')->where('project_id',$project)->where('id',$booking->customer_id)->first(['first_name','last_name']);
                $detail=['id'=>$booking->id,'number'=>$booking->final_booking_number?:'#'.$booking->id,
                    'customer'=>$customer?trim($customer->first_name.' '.$customer->last_name):'Unresolved customer',
                    'date'=>$booking->booking_date,'sale'=>$sale,'recovery'=>null,'transferred_credit'=>null,'outstanding'=>null,'excess'=>null,'issue'=>null];
                if(!$customer)$row['issues'][]='Unresolved customer for booking #'.$booking->id;
                try{
                    $paid='0.00';$receipts=app(BookingRecoveryReport::class)->currentReceipts($booking);
                    foreach($receipts as $receipt){
                        if(isset($seen[$receipt->id]))throw new \DomainException('DUPLICATE_RECEIPT_ATTRIBUTION');
                        $paid=bcadd($paid,(string)\App\Services\Finance\FinancialAmountColumns::credit($receipt,true),2);
                    }
                    foreach($receipts as $receipt)$seen[$receipt->id]=true;
                    $transferred=app(BookingRecoveryReport::class)->transferredCredit($booking);
                    $net=bcsub(bcsub($sale,$paid,2),$transferred,2);
                    foreach(['recovery'=>$paid,'transferred_credit'=>$transferred,'outstanding'=>bccomp($net,'0',2)>0?$net:'0.00','excess'=>bccomp($net,'0',2)<0?bcsub('0',$net,2):'0.00'] as $key=>$amount){
                        $row[$key]=bcadd($row[$key],$amount,2);$detail[$key]=$amount;
                    }
                }catch(\DomainException $e){$detail['issue']=$e->getMessage();$row['issues'][]='Booking #'.$booking->id.': '.$e->getMessage();}
                $row['details'][]=$detail;unset($row);
            }
            foreach($rows as &$row){
                if($row['status']==='Unresolved'||$row['bookings']>1||($row['status']==='Sold'&&$row['bookings']===0)||($row['bookings']>0&&$row['status']!=='Sold'))
                    $row['issues'][]='Inventory and finalized sale custody require review.';
            }
            unset($row);
            return array_values($rows);
        },3);
    }

    private function row(int $id,string $name,int $type,string $size,string $status):array
    {
        return ['id'=>$id,'name'=>$name,'type'=>match($type){1=>'Residential',2=>'Commercial',default=>'Other'},
            'size'=>$size,'status'=>$status,'bookings'=>0,'sale'=>'0.00','recovery'=>'0.00','transferred_credit'=>'0.00','outstanding'=>'0.00','excess'=>'0.00','issues'=>[],'details'=>[]];
    }
}
