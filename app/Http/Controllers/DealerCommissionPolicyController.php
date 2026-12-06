<?php
namespace App\Http\Controllers;
use App\Models\Project;
use App\Services\Booking\DealerCommissionPolicy;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
final class DealerCommissionPolicyController extends Controller
{
    private function project(Request $request):Project
    {
        $id=(int)getSelectedTown();$actor=$request->user();
        abort_unless($actor&&$id>0&&($actor->hasRole('superadmin')||(int)$actor->project_id===$id),403);
        return Project::whereKey($id)->where('is_active',1)->firstOrFail();
    }
    public function index(Request $request,DealerCommissionPolicy $policy)
    {
        $project=$this->project($request);
        $state=$policy->read($project->id);
        return view('admin.booking.commission-policy',['title'=>'Dealer Commission Policy','project'=>$project,'state'=>$state,'version'=>$policy::version($state)]);
    }
    public function update(Request $request,DealerCommissionPolicy $policy)
    {
        $project=$this->project($request);
        $data=$request->validate(['threshold'=>'required|numeric|gt:0|max:100|decimal:0,4','reason'=>'required|string|max:1000','expected_version'=>'required|string|size:64']);
        try{$state=$policy->change($project->id,(string)$data['threshold'],$data['reason'],$request->user()->id,$data['expected_version']);}
        catch(\DomainException $e){throw ValidationException::withMessages(['threshold'=>'Enter a percentage greater than zero and no greater than 100, with at most four decimal places.']);}
        return response()->json(['message'=>'Commission policy saved.','state'=>$state,'version'=>$policy::version($state)]);
    }
}
