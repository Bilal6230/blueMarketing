<?php
namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\Lead;
use App\Models\BookingEditAudit;
use App\Models\Work;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class BookingAgreementFields
{
    public static function snapshot(?Lead $lead): array
    {
        return ['buyer_name'=>trim(($lead?->first_name??'').' '.($lead?->last_name??'')),
            'father_name'=>$lead?->father_name,'cnic'=>$lead?->nic_number,
            'mobile'=>$lead?->mobile_number,'phone'=>$lead?->phone_number,
            'address'=>$lead?->home_address?:$lead?->office_address,
            'email'=>$lead?->email,'whatsapp'=>$lead?->whatsapp];
    }
    public function capture(Booking $booking, Lead $lead, array $input, $actor, bool $creating): void
    {
        if(DB::transactionLevel()<1)throw new \LogicException('Agreement requires booking transaction.');
        $data=Validator::make($input,[
            'buyer_edit'=>'nullable|boolean','crm_sync'=>'nullable|boolean',
            'buyer_version'=>'nullable|string|max:64',
            'buyer'=>'nullable|array:buyer_name,father_name,cnic,mobile,phone,address,email,whatsapp',
            'buyer.buyer_name'=>'nullable|string|max:255','buyer.father_name'=>'nullable|string|max:255',
            'buyer.cnic'=>'nullable|string|max:25','buyer.mobile'=>'nullable|string|max:40','buyer.phone'=>'nullable|string|max:40',
            'buyer.address'=>'nullable|string|max:5000','buyer.email'=>'nullable|email|max:255','buyer.whatsapp'=>'nullable|string|max:40',
            'agreement'=>'nullable|array:sales_employee_id,reference,token_date,received_by,remarks,declaration,representative_name,representative_father,representative_cnic,representative_mobile,representative_address,witness1_name,witness1_cnic,witness2_name,witness2_cnic',
            'agreement.reference'=>'nullable|string|max:100','agreement.token_date'=>'nullable|date',
            'agreement.received_by'=>'nullable|integer','agreement.sales_employee_id'=>'nullable|integer|min:1','agreement.remarks'=>'nullable|string|max:5000',
            'agreement.declaration'=>'nullable|boolean',
            'agreement.representative_name'=>'nullable|string|max:255','agreement.representative_father'=>'nullable|string|max:255',
            'agreement.representative_cnic'=>'nullable|string|max:25','agreement.representative_mobile'=>'nullable|string|max:40',
            'agreement.representative_address'=>'nullable|string|max:5000',
            'agreement.witness1_name'=>'nullable|string|max:255','agreement.witness1_cnic'=>'nullable|string|max:25',
            'agreement.witness2_name'=>'nullable|string|max:255','agreement.witness2_cnic'=>'nullable|string|max:25',
            'dealers'=>'nullable|array|max:20','dealers.*'=>'array:dealer_id,commission_type,basis,percentage,amount,remarks,decided_by',
            'dealers.*.dealer_id'=>'required|integer|distinct','dealers.*.commission_type'=>'required|in:percentage,fixed',
            'dealers.*.basis'=>'required|in:before_discount,after_discount,fixed',
            'dealers.*.percentage'=>'nullable|numeric|min:0|max:100|decimal:0,4',
            'dealers.*.amount'=>'nullable|numeric|min:0|max:999999999999.99|decimal:0,2',
            'dealers.*.remarks'=>'nullable|string|max:2000','dealers.*.decided_by'=>'required|integer',
        ])->validate();
        $old=$booking->buyer_snapshot;
        $current=self::snapshot($lead);
        $next=$old??$current;
        $edited=!empty($data['buyer_edit']);
        $sync=!empty($data['crm_sync']);
        if($sync&&!$edited)throw ValidationException::withMessages(['crm_sync'=>'Enable buyer editing first.']);
        if($edited){
            abort_unless($actor->can('update booking buyer'),403);
            $next=array_replace($next,$data['buyer']??[]);
            if(trim((string)$next['buyer_name'])==='')throw ValidationException::withMessages(['buyer.buyer_name'=>'Buyer name is required.']);
        }
        $crmBefore=null;
        if($sync){
            abort_unless($actor->can('update booking crm')&&$actor->can('update lead'),403);
            if(($data['buyer_version']??'')!==self::version($lead))throw ValidationException::withMessages(['buyer'=>'CRM details changed. Reopen and review before synchronizing.']);
            $crmBefore=$current;
            // Serialize competing booking-originated profile updates within the selected project.
            foreach(['mobile'=>'mobile_number','phone'=>'phone_number','cnic'=>'nic_number','email'=>'email'] as $key=>$column){
                $value=trim((string)($next[$key]??''));
                if($value!=='' && $value!==($current[$key]??null)){
                    $q=Lead::query()->where('id','<>',$lead->id);
                    if(in_array($key,['phone','mobile'],true))$q->where(fn($x)=>$x->where('phone_number',$value)->orWhere('mobile_number',$value));
                    else $q->where($column,$value);
                    if($q->exists())throw ValidationException::withMessages(['buyer.'.$key=>'This value is already used by another CRM customer.']);
                }
            }
            if($next['buyer_name']!==$current['buyer_name']){
                $parts=preg_split('/\s+/',trim($next['buyer_name']),2);
                $lead->first_name=$parts[0];$lead->last_name=$parts[1]??null;
            }
            foreach(['father_name'=>'father_name','cnic'=>'nic_number','mobile'=>'mobile_number','phone'=>'phone_number','address'=>'home_address','email'=>'email','whatsapp'=>'whatsapp'] as $key=>$column){
                if(($next[$key]??null)!==($current[$key]??null))$lead->{$column}=$next[$key]??null;
            }
            $lead->save();
        }
        $oldDetails=$booking->agreement_details;
        $details=$oldDetails;
        if(array_key_exists('agreement',$data)&&$data['agreement']!==null){
            abort_unless($actor->can('update booking agreement'),403);
            $agreement=$data['agreement'];
            if(array_key_exists('sales_employee_id',$agreement)){
                $agreement['sales_employee']=SalesAttribution::resolve($actor,(int)$booking->project_id,$agreement['sales_employee_id'],$oldDetails['sales_employee']??null);
                unset($agreement['sales_employee_id']);
            }
            $details=array_replace($oldDetails??[],$agreement);
            if(!empty($details['received_by']))$this->employee((int)$details['received_by'],(int)$booking->project_id);
            $rep=array_filter(array_intersect_key($details,array_flip(['representative_name','representative_father','representative_cnic','representative_mobile','representative_address'])));
            if($rep&&empty($details['representative_name']))throw ValidationException::withMessages(['agreement.representative_name'=>'Enter the representative name.']);
        }
        if($creating||$edited)$booking->buyer_snapshot=$next;
        $booking->agreement_details=$details;
        if($booking->isDirty())$booking->save();
        $replaceDraftDealers=!$creating && !empty($input['replace_dealers']) && in_array($booking->lifecycle_status,['draft','returned'],true);
        if($replaceDraftDealers){
            abort_unless($actor->can('update booking agreement'),403);
            // Only unposted drafts may replace proposed agreements. The caller
            // retains complete before/after agreement snapshots in the audit.
            DB::table('booking_dealer_agreements')->where('booking_id',$booking->id)->delete();
        }
        if(($creating||$replaceDraftDealers)&&!empty($data['dealers'])){
            abort_unless($actor->can('update booking agreement'),403);
            foreach($data['dealers'] as $row){
                $dealer=DB::table('dealers')->where('id',$row['dealer_id'])->where('project_id',$booking->project_id)->where('is_active',1)->lockForUpdate()->first();
                if(!$dealer)throw ValidationException::withMessages(['dealers'=>'Select active dealers from the selected project.']);
                $this->employee((int)$row['decided_by'],(int)$booking->project_id);
                $amount=self::commissionAmount($row,(string)$booking->total_price,(string)$booking->dicount_value);
                DB::table('booking_dealer_agreements')->insert(['booking_id'=>$booking->id,'dealer_id'=>$dealer->id,'dealer_name'=>$dealer->name,
                    'commission_type'=>$row['commission_type'],'basis'=>$row['basis'],
                    'percentage'=>$row['commission_type']==='percentage'?$row['percentage']:null,'agreed_amount'=>$amount,
                    'remarks'=>$row['remarks']??null,'decided_by'=>$row['decided_by'],'created_at'=>now(),'updated_at'=>now()]);
            }
        }elseif(!$creating&&array_key_exists('dealers',$data)&&!empty($data['dealers'])){
            throw ValidationException::withMessages(['dealers'=>'Existing agreements require the authorized revision workflow.']);
        }
        if($edited||$sync||$oldDetails!==$details){
            BookingEditAudit::create(['booking_id'=>$booking->id,'project_id'=>$booking->project_id,'user_id'=>$actor->id,
                'operation'=>'agreement_details_update','old_values'=>['buyer'=>$old,'agreement'=>$oldDetails,'crm'=>$crmBefore],
                'new_values'=>['buyer'=>$booking->buyer_snapshot,'agreement'=>$details,'crm'=>$sync?self::snapshot($lead):null],
                'old_total'=>$booking->total_price,'new_total'=>$booking->total_price,'delta'=>'0.00']);
            if($edited||$sync)Work::create(['lead_id'=>$lead->id,'user_id'=>$actor->id,'comment'=>'Booking #'.$booking->id.' buyer details updated'.($sync?' and synchronized with CRM.': ' (booking only).')]);
        }
    }
    public static function version(Lead $lead): string
    {
        return hash('sha256',json_encode(self::snapshot($lead),JSON_THROW_ON_ERROR));
    }
    private function employee(int $id,int $project): void
    {
        if(!DB::table('users')->where('id',$id)->where('project_id',$project)->whereNull('deleted_at')->exists())
            throw ValidationException::withMessages(['agreement'=>'Select an employee from this project.']);
    }
    public static function commissionAmount(array $row,string $total,string $discount): string
    {
        if($row['commission_type']==='fixed'&&$row['basis']==='fixed'&&isset($row['amount']))return bcadd((string)$row['amount'],'0',2);
        if($row['commission_type']!=='percentage'||!in_array($row['basis'],['before_discount','after_discount'],true)||!isset($row['percentage']))
            throw ValidationException::withMessages(['dealers'=>'Select a valid commission type, basis and value.']);
        $base=$row['basis']==='before_discount'?bcadd($total,$discount,2):$total;
        return bcadd(bcdiv(bcmul($base,(string)$row['percentage'],6),'100',4),'0.005',2);
    }
}
