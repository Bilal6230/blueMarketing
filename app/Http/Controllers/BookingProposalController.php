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

    public function index(Request $request)
    {
        $project=$this->project($request);
        $proposals=BookingProposal::where('project_id',$project)->orderByDesc('id')->get();
        return response()->view('admin.booking.proposals',['proposals'=>$proposals,'title'=>'Booking Proposals'])
            ->header('Cache-Control','private, no-store');
    }

    public function show(Request $request,int $id)
    {
        $proposal=BookingProposal::where('project_id',$this->project($request))->findOrFail($id);
        return response()->view('admin.booking.partials.proposal-detail',['proposal'=>$proposal])
            ->header('Cache-Control','private, no-store');
    }
    public function editor(Request $request,?int $id=null)
    {
        $project=$this->project($request);
        abort_unless($request->user()->can($id===null?'create booking proposal':'update booking proposal'),403);
        $proposal=$id===null?null:BookingProposal::where('project_id',$project)->findOrFail($id);
        abort_if($proposal && ($proposal->status!=='draft'||$proposal->converted_booking_id),409);
        $town=Project::findOrFail($project);
        $buyers=\App\Models\Lead::where('project_id',$project)->where('is_active',1)->orderBy('first_name')->get(['id','first_name','last_name','phone_number','mobile_number']);
        $plots=\App\Models\Plot::where('project_id',$project)->where('is_active',1)->withExists('holdPlots')->orderBy('name')->get();
        return response()->view('admin.booking.partials.proposal-editor',compact('proposal','town','buyers','plots'))->header('Cache-Control','private, no-store');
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
}
