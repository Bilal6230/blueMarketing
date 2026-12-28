<?php
namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\BookingEditAudit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

final class DealerAgreementRevision
{
    public const INITIAL='dealer_agreement_initial_create';
    public const REQUEST='dealer_agreement_revision_request';
    public const APPROVE='dealer_agreement_revision_approve';
    public const REJECT='dealer_agreement_revision_reject';

    public function context(int $project,int $agreementId,bool $lock=false):array
    {
        $agreement=DB::table('booking_dealer_agreements as a')->join('bookings as b','b.id','=','a.booking_id')
            ->where('a.id',$agreementId)->where('b.project_id',$project)->whereNull('b.deleted_at')
            ->select('a.*')->when($lock,fn($q)=>$q->lockForUpdate())->first();
        abort_unless($agreement,404);
        $booking=Booking::lifecycleQuery()->where('project_id',$project)->when($lock,fn($q)=>$q->lockForUpdate())->findOrFail($agreement->booking_id);
        return [$agreement,$booking];
    }
    public function history(int $project,int $booking,int $agreement):array
    {
        $events=BookingEditAudit::where('project_id',$project)->where('booking_id',$booking)
            ->whereIn('operation',[self::REQUEST,self::APPROVE,self::REJECT])->orderBy('id')->get();
        $requests=[];
        foreach($events as $event){
            $data=$event->new_values;
            if((int)($data['agreement_id']??0)!==$agreement)continue;
            if($event->operation===self::REQUEST)$requests[$event->id]=['request'=>$event,'decision'=>null];
            elseif(isset($requests[$data['request_id']??0]))$requests[$data['request_id']]['decision']=$event;
        }
        return array_values($requests);
    }
    public function initialHistory(int $project,int $booking,int $agreement):array
    {
        return BookingEditAudit::where('project_id',$project)->where('booking_id',$booking)
            ->where('operation',self::INITIAL)->orderBy('id')->get()
            ->filter(fn($event)=>(int)($event->new_values['agreement_id']??0)===$agreement)->values()->all();
    }

    /** Record actual approved initial terms once. Never fabricate past revision events. */
    public function recordApprovedInitial(Booking $booking,int $actor):void
    {
        if(!\Illuminate\Support\Facades\Schema::hasTable('booking_dealer_agreements'))return;
        foreach(DB::table('booking_dealer_agreements')->where('booking_id',$booking->id)->get() as $agreement){
            if($this->initialHistory((int)$booking->project_id,(int)$booking->id,(int)$agreement->id))continue;
            BookingEditAudit::create(['booking_id'=>$booking->id,'project_id'=>$booking->project_id,'user_id'=>$actor,
                'operation'=>self::INITIAL,'reason'=>'Initial terms confirmed with booking approval',
                'new_values'=>['agreement_id'=>$agreement->id,'terms'=>(array)$agreement],
                'old_total'=>$booking->total_price,'new_total'=>$booking->total_price,'delta'=>'0.00']);
        }
    }

    public function version(object $agreement,Booking $booking):string
    {
        $values=(array)$agreement;ksort($values);
        return hash('sha256',json_encode([$values,(string)$booking->total_price,(string)$booking->dicount_value,$booking->lifecycle_status,$booking->status,(string)$booking->cancel_status],JSON_THROW_ON_ERROR));
    }
    private function eligible(Booking $booking):void
    {
        abort_unless($booking->lifecycle_status==='approved'&&$booking->status==='active'&&(string)$booking->cancel_status==='0'&&!$booking->cancel_posted_at,409,'Only active approved bookings can be revised.');
    }
    private function lockProject(int $project):void
    {
        abort_unless(DB::table('projects')->where('id',$project)->where('is_active',1)->lockForUpdate()->first(),404);
    }
    /** An approved booking with no agreement can receive its initial terms,
     * but this must not manufacture a payment, change a historical policy, or
     * bypass the guarded revision workflow for any existing agreement.
     */
    public function initialBooking(int $project,int $bookingId,bool $lock=false):Booking
    {
        $booking=Booking::lifecycleQuery()->where('project_id',$project)
            ->when($lock,fn($q)=>$q->lockForUpdate())->findOrFail($bookingId);
        $this->eligible($booking);
        abort_if(DB::table('booking_dealer_agreements')->where('booking_id',$bookingId)->exists(),409,
            'This booking already has an agreement. Use the revision workflow.');
        return $booking;
    }

    public function initialVersion(Booking $booking): string
    {
        return hash('sha256',json_encode([
            $booking->id,$booking->project_id,$booking->updated_at?->toISOString(),
            $booking->customer_id,$booking->broker_id,(string)$booking->total_price,
            (string)$booking->dicount_value,$booking->agreement_details,
        ],JSON_THROW_ON_ERROR));
    }

    public function initialDealers(Booking $booking)
    {
        $accounts=\App\Models\ProjectHeadSubhead::availableForPosting()->where('project_id',$booking->project_id);
        if($booking->broker_id!==null)$accounts->where('subhead_accounting_id',$booking->broker_id);
        return DB::table('dealers')->where('project_id',$booking->project_id)->where('is_active',1)
            ->whereIn('project_head_subhead_id',$accounts->select('id'))->orderBy('name');
    }

    public function createInitial(int $project,int $bookingId,array $input,int $actor):int
    {
        $data=Validator::make($input,[
            'dealer_id'=>'required|integer|min:1','decided_by'=>'required|integer|min:1',
            'commission_type'=>'required|in:fixed,percentage','basis'=>'required|in:fixed,before_discount,after_discount',
            'amount'=>'nullable|required_if:commission_type,fixed|numeric|min:0|max:999999999999.99|decimal:0,2',
            'percentage'=>'nullable|required_if:commission_type,percentage|numeric|gt:0|max:100|decimal:0,4',
            'reason'=>'required|string|max:2000','expected_version'=>'required|string|size:64',
        ])->validate();
        abort_if(trim($data['reason'])==='',422,'Reason is required.');
        return DB::transaction(function()use($project,$bookingId,$data,$actor){
            $this->lockProject($project);
            $booking=$this->initialBooking($project,$bookingId,true);
            abort_unless(hash_equals($this->initialVersion($booking),$data['expected_version']),409,'Booking changed. Reopen the agreement form.');
            // Only a policy frozen at booking approval may determine eligibility.
            // Do not apply the current policy retroactively to historical sales.
            abort_if(empty($booking->agreement_details['dealer_commission_policy']['threshold']),409,
                'This booking has no frozen dealer commission policy. Authorized policy reconciliation is required.');
            $dealer=$this->initialDealers($booking)->where('id',$data['dealer_id'])->lockForUpdate()->first();
            if(!$dealer)throw ValidationException::withMessages(['dealer_id'=>'Select the active booked dealer from this project.']);
            if(!DB::table('users')->where('id',$data['decided_by'])->where('project_id',$project)->whereNull('deleted_at')->exists())
                throw ValidationException::withMessages(['decided_by'=>'Select an employee from this project.']);
            $amount=BookingAgreementFields::commissionAmount($data,(string)$booking->total_price,(string)$booking->dicount_value);
            abort_if(bccomp($amount,'0',2)<=0||bccomp($amount,'999999999999.99',2)>0,422,'Agreed commission amount must be positive and within the supported range.');
            $terms=['booking_id'=>$bookingId,'dealer_id'=>$dealer->id,'dealer_name'=>$dealer->name,
                'commission_type'=>$data['commission_type'],'basis'=>$data['basis'],
                'percentage'=>$data['commission_type']==='percentage'?bcadd((string)$data['percentage'],'0',4):null,
                'agreed_amount'=>$amount,'decided_by'=>$data['decided_by'],'remarks'=>trim($data['reason'])];
            $id=DB::table('booking_dealer_agreements')->insertGetId($terms+['created_at'=>now(),'updated_at'=>now()]);
            BookingEditAudit::create(['booking_id'=>$bookingId,'project_id'=>$project,'user_id'=>$actor,
                'operation'=>self::INITIAL,'reason'=>trim($data['reason']),
                'new_values'=>['agreement_id'=>$id,'terms'=>$terms],'old_total'=>$booking->total_price,
                'new_total'=>$booking->total_price,'delta'=>'0.00']);
            app(DealerCrmActivity::class)->record($project,(int)$dealer->id,'agreement-initial:'.$id,
                'Booking #'.$bookingId.' initial agreement #'.$id.' authorized; commission PKR '.$amount.'.',$actor);
            return $id;
        },3);
    }

    public function request(int $project,int $agreementId,array $input,int $actor,?string $attachment=null):BookingEditAudit
    {
        $data=Validator::make($input,[
            'commission_type'=>'required|in:fixed,percentage','basis'=>'required|in:fixed,before_discount,after_discount',
            'amount'=>'nullable|required_if:commission_type,fixed|numeric|min:0|max:999999999999.99|decimal:0,2',
            'percentage'=>'nullable|required_if:commission_type,percentage|numeric|min:0|max:100|decimal:0,4',
            'reason'=>'required|string|max:2000','expected_version'=>'required|string|size:64',
        ])->validate();
        abort_if(trim($data['reason'])==='',422,'Reason is required.');
        return DB::transaction(function()use($project,$agreementId,$data,$actor,$attachment){
            $this->lockProject($project);
            [$agreement,$booking]=$this->context($project,$agreementId,true);
            $this->eligible($booking);
            abort_unless(hash_equals($this->version($agreement,$booking),$data['expected_version']),409,'Agreement changed. Reopen the revision form.');
            foreach($this->history($project,$booking->id,$agreementId) as $entry)abort_if(!$entry['decision'],409,'A revision is already pending.');
            $amount=BookingAgreementFields::commissionAmount($data,(string)$booking->total_price,(string)$booking->dicount_value);
            abort_if(bccomp($amount,'999999999999.99',2)>0,422,'Commission amount exceeds supported range.');
            $percentage=$data['commission_type']==='percentage'?bcadd((string)$data['percentage'],'0',4):null;
            $next=['commission_type'=>$data['commission_type'],'basis'=>$data['basis'],'percentage'=>$percentage,'agreed_amount'=>$amount];
            if($agreement->commission_type===$next['commission_type']&&$agreement->basis===$next['basis']&&($agreement->percentage===null?null:bcadd((string)$agreement->percentage,'0',4))===$percentage&&bccomp((string)$agreement->agreed_amount,$amount,2)===0)
                throw ValidationException::withMessages(['amount'=>'No agreement terms changed.']);
            $audit=BookingEditAudit::create(['booking_id'=>$booking->id,'project_id'=>$project,'user_id'=>$actor,'operation'=>self::REQUEST,'reason'=>trim($data['reason']),
                'old_values'=>(array)$agreement,'new_values'=>['agreement_id'=>$agreementId,'terms'=>$next,'version'=>$data['expected_version'],'attachment'=>$attachment]]);
            app(\App\Services\Booking\DealerCrmActivity::class)->record($project,(int)$agreement->dealer_id,'agreement-revision:'.$audit->id,'Booking #'.$booking->id.' agreement #'.$agreementId.' revision requested.',$actor);
            app(\App\Services\Communication\ErpApprovalNotifications::class)->recorded('dealer',$project,(int)$audit->id);
            return $audit;
        },3);
    }
    public function decide(int $project,int $agreementId,int $requestId,string $action,string $reason,int $actor):void
    {
        abort_unless(in_array($action,['approve','reject'],true)&&trim($reason)!==''&&mb_strlen($reason)<=2000,422);
        DB::transaction(function()use($project,$agreementId,$requestId,$action,$reason,$actor){
            $this->lockProject($project);
            [$agreement,$booking]=$this->context($project,$agreementId,true);
            $entry=collect($this->history($project,$booking->id,$agreementId))->first(fn($e)=>(int)$e['request']->id===$requestId);
            abort_unless($entry&&!$entry['decision'],409,'Revision is no longer pending.');
            $request=$entry['request'];$data=$request->new_values;
            if($action==='approve'){
                abort_if((int)$request->user_id===$actor,403,'Another authorized administrator must approve this revision.');
                $this->eligible($booking);
                abort_unless(hash_equals($this->version($agreement,$booking),$data['version']),409,'Agreement or sale changed. Reject and submit a fresh revision.');
                $commit=app(DealerCommissionAttribution::class)->resolve($project,$agreement);
                abort_if(count($commit['unattributed_detail_ids'])>0,409,'Unattributed commission requires reconciliation.');
                abort_if(bccomp($data['terms']['agreed_amount'],bcadd($commit['approved'],$commit['pending'],2),2)<0,409,'Revised commission is below existing commitments.');
                DB::table('booking_dealer_agreements')->where('id',$agreementId)->update($data['terms']+['updated_at'=>now()]);
            }
            $audit=BookingEditAudit::create(['booking_id'=>$booking->id,'project_id'=>$project,'user_id'=>$actor,'operation'=>$action==='approve'?self::APPROVE:self::REJECT,'reason'=>trim($reason),'old_values'=>(array)$agreement,'new_values'=>['agreement_id'=>$agreementId,'request_id'=>$requestId,'terms'=>$data['terms']]]);
            app(\App\Services\Booking\DealerCrmActivity::class)->record($project,(int)$agreement->dealer_id,'agreement-revision:'.$audit->id,'Booking #'.$booking->id.' agreement #'.$agreementId.' revision '.$action.'; proposed commission PKR '.$data['terms']['agreed_amount'].'.',$actor);
            app(\App\Services\Communication\ErpApprovalNotifications::class)->recorded('dealer',$project,(int)$audit->id);
        },3);
    }
}
