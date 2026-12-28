<?php
namespace App\Http\Controllers;

use App\Models\BookingProposal;
use App\Models\Project;
use Illuminate\Http\Request;

final class BookingProposalController extends Controller
{
    private function project(Request $request): int
    {
        $user=$request->user();
        $project=(int)getSelectedTown();
        abort_unless($user && $user->can('read booking proposal') && $project>0
            && ($user->hasRole('superadmin') || (int)$user->project_id===$project),403);
        abort_unless(Project::whereKey($project)->where('is_active',1)->exists(),403);
        return $project;
    }

    // CRM actors must have proposal access to the individual lead. Booking-only
    // staff retain the existing project-scoped ERP permission.
    public static function mayReadCustomer($actor, ?\App\Models\Lead $lead): bool
    {
        return $actor && $lead && (!$actor->can('read lead')
            || \App\Support\Crm\LeadRecordAccess::allows($actor,$lead,'proposal'));
    }

    public static function requireCustomer($actor,int $project,int $customer): void
    {
        if (!$actor->can('read lead')) return;
        abort_unless(self::mayReadCustomer($actor,\App\Models\Lead::where('project_id',$project)->find($customer)),403);
    }

    public function index(Request $request)
    {
        $project=$this->project($request);
        $query=BookingProposal::where('project_id',$project);
        $input=$request->validate(['customer'=>'nullable|integer|min:1']);
        if (!empty($input['customer'])) {
            self::requireCustomer($request->user(),$project,(int)$input['customer']);
            $query->where('customer_id',$input['customer']);
        }
        if ($request->routeIs('booking.proposals.index')) {
            return redirect()->route('booking.workspace',['tab'=>'proposal'] + array_filter($input));
        }
        $proposals=$query->orderByDesc('id')->get();
        if ($request->user()->can('read lead')) {
            $buyers=\App\Models\Lead::where('project_id',$project)->whereIn('id',$proposals->pluck('customer_id')->unique())->get()->keyBy('id');
            $proposals=$proposals->filter(fn($p)=>self::mayReadCustomer($request->user(),$buyers->get($p->customer_id)))->values();
        }
        return response()->view('admin.booking.proposals',['proposals'=>$proposals,'title'=>'Booking Proposals'])
            ->header('Cache-Control','private, no-store');
    }

    public function show(Request $request,int $id)
    {
        $proposal=BookingProposal::where('project_id',$this->project($request))->findOrFail($id);
        self::requireCustomer($request->user(),(int)$proposal->project_id,(int)$proposal->customer_id);
        $root=$proposal->root_id??$proposal->id;
        $history=BookingProposal::where('project_id',$proposal->project_id)->where(fn($q)=>$q->where('id',$root)->orWhere('root_id',$root))->where('customer_id',$proposal->customer_id)->orderBy('revision')->get();
        $events=\Illuminate\Support\Facades\DB::table('booking_proposal_events')->where('project_id',$proposal->project_id)->whereIn('proposal_id',$history->pluck('id'))->orderBy('id')->get();
        $actions=(int)$history->last()->id===(int)$proposal->id?\App\Services\Booking\ProposalLifecycle::actions($proposal,$request->user()):[];
        $plot=\App\Models\Plot::where('project_id',$proposal->project_id)->withExists('holdPlots')->find($proposal->plot_id);
        $plotStatus=match(true){
            !$plot=>'Unavailable',
            !$plot->is_active=>'Inactive',
            (bool)$plot->sold=>'Sold',
            (bool)$plot->hold_plots_exists=>'Held',
            default=>'Available',
        };
        return response()->view('admin.booking.partials.proposal-detail',compact('proposal','history','events','actions','plotStatus'))
            ->header('Cache-Control','private, no-store');
    }
    public function editor(Request $request,?int $id=null)
    {
        $project=$this->project($request);
        abort_unless($request->user()->can($id===null?'create booking proposal':'update booking proposal'),403);
        $proposal=$id===null?null:BookingProposal::where('project_id',$project)->findOrFail($id);
        if ($proposal) self::requireCustomer($request->user(),$project,(int)$proposal->customer_id);
        abort_if($proposal && ($proposal->status!=='draft'||$proposal->converted_booking_id),409);
        $town=Project::findOrFail($project);
        $input=$request->validate(['customer'=>'nullable|integer|min:1']);
        $customer=(int)($proposal?->customer_id??$input['customer']??0);
        if ($customer) self::requireCustomer($request->user(),$project,$customer);
        $buyers=\App\Models\Lead::where('project_id',$project)->where('is_active',1)->whereKey($customer)->get(['id','first_name','last_name','phone_number','mobile_number']);
        $plots=\App\Models\Plot::where('project_id',$project)->where('is_active',1)->where('sold',0)->whereDoesntHave('holdPlots')->whereKey($proposal?->plot_id??0)->withExists('holdPlots')->get();
        $chargeRates=\App\Services\Booking\ProjectPropertyChargeRates::resolve($project,now()->toDateString());
        $facingNames=\App\Services\Booking\InventoryBookingPricing::facingNames($plots);
        $salesEmployees=\App\Services\Booking\SalesAttribution::options($request->user(),$project);
        return response()->view('admin.booking.partials.proposal-editor',compact('proposal','town','buyers','plots','chargeRates','facingNames','salesEmployees'))->header('Cache-Control','private, no-store');
    }

    public function options(Request $request)
    {
        $project=$this->project($request);
        abort_unless($request->user()->canAny(['create booking proposal','update booking proposal']),403);
        $data=$request->validate(['kind'=>'required|in:customer,plot','q'=>'nullable|string|max:100']);
        $q=trim($data['q']??'');
        if($data['kind']==='customer'){
            $rows=\App\Models\Lead::where('project_id',$project)->where('is_active',1)
                ->when($q!=='',fn($b)=>$b->where(fn($x)=>$x->where('first_name','like','%'.$q.'%')->orWhere('last_name','like','%'.$q.'%')->orWhere('mobile_number','like','%'.$q.'%')->orWhere('phone_number','like','%'.$q.'%')))
                ->orderBy('first_name')->orderBy('id')->limit(40)->get();
            if ($request->user()->can('read lead')) $rows=$rows->filter(fn($lead)=>self::mayReadCustomer($request->user(),$lead))->values();
            return response()->json($rows->map(fn($b)=>['value'=>(string)$b->id,'text'=>trim($b->first_name.' '.$b->last_name).' — '.($b->mobile_number??$b->phone_number)]))->header('Cache-Control','private, no-store');
        }
        $town=Project::findOrFail($project);
        $rows=\App\Models\Plot::where('project_id',$project)->where('is_active',1)->where('sold',0)->whereDoesntHave('holdPlots')
            ->when($q!=='',fn($b)=>$b->where('name','like','%'.$q.'%'))
            ->orderBy('name')->limit(40)->get();
        $facingNames=\App\Services\Booking\InventoryBookingPricing::facingNames($rows);
        return response()->json($rows->map(fn($p)=>[
            'value'=>(string)$p->id,'text'=>$p->name.' — '.((int)$p->type===1?'Residential':'Commercial') .' ('.$p->size.')',
            'size'=>(string)$p->size,'unit'=>(string)$p->unit,'rate'=>\App\Services\Booking\InventoryBookingPricing::defaultRate($p,$town->booking_sale_rates),
            'corner'=>(bool)$p->is_corner,'park'=>\App\Services\Booking\InventoryBookingPricing::facingChargeName($p,$facingNames)!==null,
            'facing_name'=>\App\Services\Booking\InventoryBookingPricing::facingChargeName($p,$facingNames),
            'unavailable'=>'0',
        ]))->header('Cache-Control','private, no-store');
    }

    public function store(Request $request)
    {
        $proposal=app(\App\Services\Booking\ProposalWriter::class)->create($this->project($request),$request->all(),$request->user());
        return response()->json(['message'=>'Proposal saved.','number'=>$proposal->number()],201);
    }

    public function update(Request $request,int $id)
    {
        $proposal=app(\App\Services\Booking\ProposalWriter::class)->update($this->project($request),$id,$request->all(),$request->user());
        return response()->json(['message'=>'Proposal updated.','number'=>$proposal->number()]);
    }
    public function transition(Request $request,int $id)
    {
        $proposal=app(\App\Services\Booking\ProposalLifecycle::class)->transition($this->project($request),$id,$request->all(),$request->user());
        return response()->json(['message'=>'Proposal status updated.','number'=>$proposal->number()]);
    }
    public function convert(Request $request,int $id)
    {
        $booking=app(\App\Services\Booking\ProposalConversion::class)->convert($this->project($request),$id,$request->all(),$request->user());
        return response()->json(['message'=>'Draft booking created: '.$booking->draft_number,'draft_number'=>$booking->draft_number],201);
    }
}
