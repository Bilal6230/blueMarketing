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
        $actorNames=\App\Models\User::withTrashed()->whereIn('id',collect($state['history'])->pluck('actor_id')->filter()->unique())->pluck('name','id');
        if($request->expectsJson())return response()->json(['state'=>$state,'actorNames'=>$actorNames,'version'=>$policy::version($state)])->header('Cache-Control','private, no-store');
        return view('admin.booking.commission-policy',['title'=>'Dealer Commission Policy','project'=>$project,'state'=>$state,'actorNames'=>$actorNames,'version'=>$policy::version($state)]);
    }
    public function update(Request $request,DealerCommissionPolicy $policy)
    {
        $project=$this->project($request);
        $data=$request->validate(['threshold'=>'required|numeric|gt:0|max:100|decimal:0,4','reason'=>'required|string|max:1000','expected_version'=>'required|string|size:64','source_revision'=>'nullable|integer|min:1']);
        try{$state=$policy->change($project->id,(string)$data['threshold'],$data['reason'],$request->user()->id,$data['expected_version'],isset($data['source_revision'])?(int)$data['source_revision']:null);}
        catch(\DomainException $e){throw ValidationException::withMessages(['threshold'=>'Enter a percentage greater than zero and no greater than 100, with at most four decimal places.']);}
        return response()->json(['message'=>'Commission policy saved.','state'=>$state,'version'=>$policy::version($state)]);
    }
    public function destroy(Request $request,DealerCommissionPolicy $policy,int $revision)
    {
        $project=$this->project($request);
        $data=$request->validate(['reason'=>'required|string|max:1000','expected_version'=>'required|string|size:64']);
        $state=$policy->deactivate($project->id,$revision,$data['reason'],$request->user()->id,$data['expected_version']);
        return response()->json(['message'=>'Current policy deactivated. Historical revisions retained.','state'=>$state,'version'=>$policy::version($state)]);
    }
}
