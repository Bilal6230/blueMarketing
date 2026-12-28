<?php
namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\BookingProposal;
use App\Models\Project;
use App\Models\Plot;
use App\Models\Lead;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

final class ProposalConversion
{
    public static function allowed($actor): bool
    {
        return config('booking.lifecycle_enabled',false) && $actor
            && $actor->can('read booking proposal') && $actor->can('convert booking proposal')
            && $actor->can('read booking') && $actor->can('create booking');
    }

    public function convert(int $project,int $id,array $input,$actor): Booking
    {
        abort_unless(config('booking.lifecycle_enabled',false),404);
        abort_unless(self::allowed($actor) && $project>0
            && ($actor->hasRole('superadmin') || (int)$actor->project_id===$project),403);
        $data=Validator::make($input,[
            'expected_version'=>'required|string|size:64',
            'reason'=>'required|string|max:1000',
        ])->validate();
        return DB::transaction(function()use($project,$id,$data,$actor){
            Project::whereKey($project)->where('is_active',1)->lockForUpdate()->firstOrFail();
            $proposal=BookingProposal::where('project_id',$project)->lockForUpdate()->findOrFail($id);
            abort_unless(hash_equals(ProposalWriter::version($proposal),$data['expected_version']),409,'Proposal changed. Reopen details.');
            abort_unless(ProposalLifecycle::status($proposal)==='accepted' && !$proposal->converted_booking_id,409,'Only a valid, unconverted accepted proposal may be converted.');
            $root=$proposal->root_id??$proposal->id;
            $versions=BookingProposal::where('project_id',$project)->where(fn($q)=>$q->where('id',$root)->orWhere('root_id',$root))->orderByDesc('revision')->lockForUpdate()->get();
            abort_unless((int)$versions->first()->id===$id && !$versions->contains(fn($v)=>$v->converted_booking_id!==null),409,'Proposal family has changed or has already been converted.');
            $plot=Plot::where('project_id',$project)->lockForUpdate()->findOrFail($proposal->plot_id);
            abort_if(!$plot->is_active,409,'Plot is inactive. Select an active plot for a new proposal.');
            abort_if($plot->sold,409,'Plot is already sold. Conversion cannot proceed.');
            abort_if($plot->holdPlots()->exists(),409,'Plot is currently held. Conversion cannot proceed until the existing hold is legitimately released.');
            $buyer=Lead::where('project_id',$project)->where('is_active',1)->lockForUpdate()->findOrFail($proposal->customer_id);
            \App\Support\Crm\LeadRecordAccess::requireProposal($actor,$buyer);
            $snapshot=$proposal->snapshot;
            $p=$snapshot['pricing']??[];
            $inventory=$snapshot['plot']??[];
            $plan=$snapshot['payment_schedule']??null;
            abort_unless(isset($inventory['size'],$inventory['unit'],$inventory['type'],$inventory['name'],$inventory['is_corner'])
                && (string)$inventory['name']===(string)$plot->name
                && (int)$inventory['type']===(int)$plot->type
                && (string)$inventory['unit']===(string)$plot->unit
                && (bool)$inventory['is_corner']===(bool)$plot->is_corner
                && (!array_key_exists('facing_id',$inventory) || (string)$inventory['facing_id']===(string)$plot->facing_id)
                && (!array_key_exists('road_id',$inventory) || (string)$inventory['road_id']===(string)$plot->road_id)
                && bccomp((string)$inventory['size'],(string)$plot->size,4)===0,409,'Plot definition changed. Revise the proposal before conversion.');
            abort_unless(isset($p['plot_rate'],$p['discount'],$p['total_price'],$p['park_charge'],$p['corner_charge'])
                && is_array($plan) && isset($snapshot['buyer']['name']),409,'Proposal snapshot is incomplete.');
            $other=(string)($snapshot['other_charges']??'0');
            $park=(bool)($snapshot['charge_flags']['is_park']??false);
            $corner=(bool)($snapshot['charge_flags']['is_corner']??false);
            $calc=app(BookingPriceCalculator::class)->calculate((string)$plot->size,(string)$p['plot_rate'],
                $park,(string)$p['park_charge'],$corner,(string)$p['corner_charge'],(string)$p['discount'],$other);
            abort_unless(bccomp($calc->totalPrice,(string)$proposal->total_price,2)===0
                && bccomp($calc->totalPrice,(string)$p['total_price'],2)===0
                && bccomp($calc->parkCharge,(string)$p['park_charge'],2)===0 && bccomp($calc->cornerCharge,(string)$p['corner_charge'],2)===0,409,'Proposal pricing requires review.');
            // Exceptions require current converter authority; never silently balance a plan.
            IntegratedPaymentSchedule::reconcile($plan,$calc->totalPrice,$actor);
            $booking=Booking::create([
                'project_id'=>$project,'customer_id'=>$buyer->id,'plot_id'=>$plot->id,'plot_type'=>$plot->type,
                'plot_size'=>$plot->size,'plot_rate'=>$p['plot_rate'],'is_corner'=>(int)$corner,'is_park'=>(int)$park,
                'park_facing'=>$p['park_charge'],'carner_price'=>$p['corner_charge'],'dicount_value'=>$p['discount'],
                'total_price'=>$calc->totalPrice,'booking_date'=>now()->toDateString(),
                'status'=>'active','cancel_status'=>'0','user_id'=>$actor->id,
            ]);
            // Preserve accepted buyer identity/contact; missing legacy snapshot fields are not invented.
            $booking->buyer_snapshot=array_replace(array_fill_keys(['buyer_name','father_name','cnic','mobile','phone','address','email','whatsapp'],null),[
                'buyer_name'=>$snapshot['buyer']['name'],'phone'=>$snapshot['buyer']['phone']??null,'mobile'=>$snapshot['buyer']['mobile']??null,
                'father_name'=>$snapshot['buyer']['father_name']??null,'cnic'=>$snapshot['buyer']['cnic']??null,
                'address'=>$snapshot['buyer']['address']??null,'email'=>$snapshot['buyer']['email']??null,'whatsapp'=>$snapshot['buyer']['whatsapp']??null,
            ]);
            $booking->agreement_details=[
                'sales_employee'=>$snapshot['sales_employee']??null,
                'source_proposal'=>['id'=>$proposal->id,'number'=>$proposal->number(),'revision'=>$proposal->revision],
                'other_charges'=>['amount'=>$other,'reason'=>$snapshot['other_charges_reason']??null],
                'pricing_discount'=>array_replace($snapshot['discount']??[],['amount'=>$calc->discount,'gross'=>$calc->grossAmount,
                    'effective_rate'=>bcdiv(bcadd(bcdiv($calc->totalPrice,(string)$plot->size,4),'0.005',4),'1',2)]),
                'print_plot_location'=>array_intersect_key($inventory,array_flip(['block','sector'])),
                'sale_rate_source'=>'accepted_proposal','sale_rate_unit'=>(string)$plot->unit,
            ];
            if(array_key_exists('facing_charge_name',$snapshot)){
                $booking->agreement_details=array_replace($booking->agreement_details,['facing_charge_name'=>$snapshot['facing_charge_name']]);
            }
            $booking->save();
            app(IntegratedPaymentSchedule::class)->create($booking,$plan);
            app(DraftLifecycle::class)->reserve($booking,$plot,(int)$actor->id);
            $proposal->status='converted';
            $proposal->converted_booking_id=$booking->id;
            $proposal->save();
            $eventId=DB::table('booking_proposal_events')->insertGetId([
                'project_id'=>$project,'proposal_id'=>$proposal->id,'actor_id'=>$actor->id,
                'action'=>'convert','old_status'=>'accepted','new_status'=>'converted',
                'reason'=>trim($data['reason']),'created_at'=>now(),
            ]);
            app(\App\Services\Communication\ErpApprovalNotifications::class)->recorded('proposal',$project,(int)$eventId);
            return $booking;
        },3);
    }
}
