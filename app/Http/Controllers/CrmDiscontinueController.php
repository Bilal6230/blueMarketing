<?php
namespace App\Http\Controllers;
use App\Models\Lead;
use App\Models\PendingUpdate;
use App\Support\Crm\LeadDiscontinue;
use App\Services\Communication\LeadApprovalNotifications;
use Illuminate\Http\Request;

final class CrmDiscontinueController extends Controller
{
    private function project(Request $request,bool $mobile=false): int
    {
        $project=$mobile?(int)$request->user()->project_id:(int)getSelectedTown();
        abort_unless(LeadApprovalNotifications::projectAccess($request->user(),$project),403);
        return $project;
    }
    public function index(Request $request)
    {
        $project=$this->project($request);$actor=$request->user();
        abort_unless($actor->can('read lead'),403);
        $manager=LeadDiscontinue::manager($actor,$project);
        return response()->json(PendingUpdate::where('table_name',LeadDiscontinue::TYPE)
            ->where('new_values->project_id',$project)->when(!$manager,fn($q)=>$q->where('submitted_by',$actor->id))
            ->latest('id')->paginate(50)->through(function($row)use($project,$manager,$actor){
                $lead=Lead::where('project_id',$project)->find($row->record_id);
                return ['id'=>$row->id,'lead_id'=>$row->record_id,'status'=>$row->status,'reason'=>$row->new_values['reason'],
                    'remarks'=>$row->new_values['remarks'],'requester'=>$row->submitted_by,'approver'=>$row->approved_by,
                    'decision_reason'=>$row->new_values['decision_reason']??null,'reopen_reason'=>$row->new_values['reopen_reason']??null,
                    'may_reopen'=>$manager&&$lead&&(int)$lead->is_active===0&&$row->status==='approved'&&empty($row->new_values['reopened_by'])
                        && ($actor->hasRole('superadmin') || !in_array(\App\Support\Crm\LeadRecordAccess::level($actor,$lead),['observer','follow_up','conversation','proposal'],true))];
            }));
    }
    public function reopen(Request $request,int $id)
    {
        app(LeadDiscontinue::class)->reopen($request->user(),$this->project($request),$id,$request->all());
        return response()->json(['success'=>true,'message'=>'Lead reopened.']);
    }
    public function mobileStore(Request $request)
    {
        $ids=app(LeadDiscontinue::class)->submit($request->user(),$this->project($request,true),$request->all());
        return response()->json(['success'=>true,'ids'=>$ids]);
    }
    public function mobileDecide(Request $request,int $id,string $decision)
    {
        app(LeadDiscontinue::class)->decide($request->user(),$this->project($request,true),$id,$decision,$request->all());
        return response()->json(['success'=>true]);
    }
    public function mobileReopen(Request $request,int $id)
    {
        app(LeadDiscontinue::class)->reopen($request->user(),$this->project($request,true),$id,$request->all());
        return response()->json(['success'=>true]);
    }
}
