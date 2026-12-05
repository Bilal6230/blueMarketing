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
}
