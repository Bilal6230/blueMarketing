<?php
namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\BookingDetail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class IntegratedPaymentSchedule
{
    public static function reconcile(array $input,string $total): array
    {
        $data=Validator::make($input,[
            'advance'=>'required|numeric|min:0|decimal:0,2|max:99999999.99',
            'start_date'=>'required|date_format:Y-m-d',
            'frequency'=>'required|in:1,3,6,12',
            'regular'=>'nullable|array|max:240',
            'additional'=>'nullable|array|max:240',
            'regular.*.date'=>'required|date_format:Y-m-d',
            'regular.*.amount'=>'required|numeric|gt:0|decimal:0,2|max:99999999.99',
            'additional.*.date'=>'required|date_format:Y-m-d',
            'additional.*.amount'=>'required|numeric|gt:0|decimal:0,2|max:99999999.99',
            'additional.*.name'=>'required|string|max:100',
            'additional.*.details'=>'nullable|string|max:1000',
        ])->validate();
        $sum=bcadd((string)$data['advance'],'0',2);
        $regular=array_values($data['regular']??[]);
        $additional=array_values($data['additional']??[]);
        foreach(array_merge($regular,$additional) as $row){
            if($row['date']<$data['start_date'])throw ValidationException::withMessages(['payment_schedule'=>'Payment dates cannot precede the plan start date.']);
            $sum=bcadd($sum,(string)$row['amount'],2);
        }
        if(bccomp($sum,$total,2)!==0)throw ValidationException::withMessages(['payment_schedule'=>'Scheduled amount must equal the final sale value. Difference: '.bcsub($total,$sum,2)]);
        return $data;
    }

    public function create(Booking $booking,array $input): void
    {
        if(DB::transactionLevel()<1)throw new \LogicException('Schedule must be saved inside the booking transaction.');
        $data=self::reconcile($input,(string)$booking->total_price);
        if(BookingDetail::where('booking_id',$booking->id)->exists())throw ValidationException::withMessages(['payment_schedule'=>'Existing schedules must use the authorized amendment workflow.']);
        $details=$booking->agreement_details??[];
        $details['payment_plan']=$data;
        $booking->agreement_details=$details;
        $booking->save();
        $write=function(string $name,string $date,$amount)use($booking){
            BookingDetail::create(['booking_id'=>$booking->id,'installment_details'=>$name,'due_date'=>$date,'amount'=>$amount]);
        };
        if(bccomp((string)$data['advance'],'0',2)>0)$write('Advance',$data['start_date'],$data['advance']);
        foreach(array_values($data['regular']??[]) as $i=>$row)$write('Installment '.($i+1),$row['date'],$row['amount']);
        foreach($data['additional']??[] as $row)$write($row['name'],$row['date'],$row['amount']);
    }
}
