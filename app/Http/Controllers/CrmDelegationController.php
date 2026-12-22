<?php
namespace App\Http\Controllers;

use App\Models\PendingUpdate;
use App\Support\Crm\LeadDelegation;
use App\Services\Communication\LeadApprovalNotifications;
use Illuminate\Http\Request;

final class CrmDelegationController extends Controller
{
    private function project(Request $request,bool $mobile=false): int
    {
        $actor=$request->user();
        $project=$mobile?(int)$actor->project_id:(int)getSelectedTown();
        abort_unless($actor && $actor->can('read lead')
            && LeadApprovalNotifications::projectAccess($actor,$project),403);
        return $project;
    }

    private function listing(Request $request,int $project)
    {
        $actor=$request->user();
        return PendingUpdate::where('table_name',LeadDelegation::TYPE)->where('new_values->project_id',$project)
            ->when(!$actor->hasRole('superadmin'),fn($query)=>$query
                ->where(fn($q)=>$q->where('submitted_by',$actor->id)->orWhere('new_values->employee_id',(int)$actor->id)))
            ->orderByDesc('id')->paginate(50)->through(fn($row)=>[
                'id'=>$row->id,'lead_id'=>$row->record_id,'employee_id'=>$row->new_values['employee_id'],
                'from_employee'=>$row->submitted_by,'level'=>$row->new_values['level'],
                'starts_at'=>$row->new_values['starts_at'],'ends_at'=>$row->new_values['ends_at'],
                'status'=>$row->status==='rejected'?'revoked':($row->new_values['ends_at']<=now()->format('Y-m-d H:i:s')?'expired':
                    ($row->new_values['starts_at']>now()->format('Y-m-d H:i:s')?'scheduled':'active')),
                'may_revoke'=>(int)$row->submitted_by===(int)$actor->id && $row->status==='approved',
            ]);
    }

    public function index(Request $request)
    {
        return response()->json($this->listing($request,$this->project($request)));
    }
    public function store(Request $request)
    {
        return response()->json(['success'=>true,'ids'=>app(LeadDelegation::class)->grant($request->user(),$this->project($request),$request->all()),'message'=>'Delegation recorded.']);
    }
    public function destroy(Request $request,int $id)
    {
        app(LeadDelegation::class)->revoke($request->user(),$this->project($request),$id);
        return response()->json(['success'=>true,'message'=>'Delegation revoked.']);
    }
    public function mobileIndex(Request $request)
    {
        return response()->json($this->listing($request,$this->project($request,true)));
    }
    public function mobileStore(Request $request)
    {
        return response()->json(['success'=>true,'ids'=>app(LeadDelegation::class)->grant($request->user(),$this->project($request,true),$request->all())]);
    }
    public function mobileDestroy(Request $request,int $id)
    {
        app(LeadDelegation::class)->revoke($request->user(),$this->project($request,true),$id);
        return response()->json(['success'=>true]);
    }
}
