<?php
namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\BookingDetail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class IntegratedPaymentSchedule
{
    public static function reconcile(array $input,string $total, $actor=null): array
    {
        $data=Validator::make($input,[
            'exception_reason'=>'nullable|string|max:1000',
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
        if(bccomp($sum,$total,2)!==0){
            if(!$actor || !$actor->can('approve booking schedule exception') || trim($data['exception_reason']??'')==='')
                throw ValidationException::withMessages(['payment_schedule'=>'Scheduled amount must equal the final sale value. Difference: '.bcsub($total,$sum,2)]);
            $data['exception']=['reason'=>trim($data['exception_reason']),'approved_by'=>$actor->id,'difference'=>bcsub($total,$sum,2),'approved_at'=>now()->toDateTimeString()];
        }else unset($data['exception_reason']);
        return $data;
    }

    public static function editorPlan(Booking $booking,$rows): array
    {
        $plan=$booking->agreement_details['payment_plan']??null;
        if(is_array($plan))return $plan;
        // Legacy row names and dates are preserved; do not guess which
        // historical advances or custom payments were regular installments.
        $start=\Carbon\Carbon::parse($booking->booking_date)->toDateString();
        $additional=[];
        foreach($rows as $row){
            $date=\Carbon\Carbon::parse($row->due_date)->toDateString();
            $start=min($start,$date);
            $additional[]=['name'=>$row->installment_details,'date'=>$date,'amount'=>(string)$row->amount,'details'=>''];
        }
        return ['advance'=>'0','start_date'=>$start,'frequency'=>1,'regular'=>[],'additional'=>$additional];
    }
    public static function version(Booking $booking): string
    {
        return hash('sha256',json_encode([$booking->agreement_details['payment_plan']??null,
            BookingDetail::where('booking_id',$booking->id)->orderBy('id')->get(['id','installment_details','amount','due_date'])->toArray()],JSON_THROW_ON_ERROR));
    }
    public static function assertNoPaymentActivity(Booking $booking): void
    {
        if(\App\Models\BookingVoucher::where('booking_id',$booking->id)->where('voucher_series','PPR')->exists()
            ||\App\Models\CustomerLedger::where('project_id',$booking->project_id)->where('plot_id',$booking->plot_id)->where('transaction_type','PPR')->exists())
            throw new \DomainException('SCHEDULE_PAYMENT_ACTIVITY');
    }
    public function replace(Booking $booking,array $input,string $expectedVersion,?int $actor,string $reason): void
    {
        if(DB::transactionLevel()<1)throw new \LogicException('Schedule requires booking transaction.');
        if($booking->status!=='active'||(string)$booking->cancel_status!=='0')throw new \DomainException('BOOKING_NOT_ACTIVE');
        self::assertNoPaymentActivity($booking);
        if(!hash_equals(self::version($booking),$expectedVersion))throw new \DomainException('STALE_BOOKING');
        if(trim($reason)==='')throw new \DomainException('AMENDMENT_REASON_REQUIRED');
        self::reconcile($input,(string)$booking->total_price,auth()->user());
        $before=BookingDetail::where('booking_id',$booking->id)->lockForUpdate()->get()->toArray();
        $oldPlan=$booking->agreement_details['payment_plan']??null;
        BookingDetail::where('booking_id',$booking->id)->delete();
        $this->create($booking,$input);
        \App\Models\BookingEditAudit::create([
            'booking_id'=>$booking->id,'project_id'=>$booking->project_id,'user_id'=>$actor,
            'operation'=>'payment_schedule_amendment','reason'=>$reason,
            'old_values'=>['payment_plan'=>$oldPlan,'rows'=>$before],
            'new_values'=>['payment_plan'=>$booking->agreement_details['payment_plan'],'rows'=>BookingDetail::where('booking_id',$booking->id)->get()->toArray()],
            'old_total'=>$booking->total_price,'new_total'=>$booking->total_price,'delta'=>'0.00'
        ]);
    }
    public function create(Booking $booking,array $input): void
    {
        if(DB::transactionLevel()<1)throw new \LogicException('Schedule must be saved inside the booking transaction.');
        $data=self::reconcile($input,(string)$booking->total_price,auth()->user());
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
