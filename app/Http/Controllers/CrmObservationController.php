<?php
namespace App\Http\Controllers;

use App\Models\PendingUpdate;
use App\Models\User;
use App\Support\Crm\ManagerObservation;
use App\Support\Crm\LeadCatalog;
use App\Services\Communication\LeadApprovalNotifications;
use Illuminate\Http\Request;

final class CrmObservationController extends Controller
{
    private function project(Request $r,bool $mobile=false): int
    {
        $actor=$r->user();$project=$mobile?(int)$actor->project_id:(int)getSelectedTown();
        abort_unless(ManagerObservation::eligible($actor,$project),403);
        return $project;
    }
    private function listing(Request $r,int $project)
    {
        $actor=$r->user();$admin=$actor->hasRole('superadmin');
        $staff=User::where('project_id',$project)->where('status_id',1)->whereNull('deleted_at')->orderBy('name')->get(['id','name','department']);
        $rows=PendingUpdate::where('table_name',ManagerObservation::TYPE)->where('record_id',$project)
            ->when(!$admin,fn($q)=>$q->where('new_values->employee_id',(int)$actor->id))->latest('id')->paginate(25)
            ->through(fn($row)=>['id'=>$row->id,'employee_id'=>$row->new_values['employee_id'],'employees'=>$row->new_values['employees'],
                'departments'=>$row->new_values['departments'],'businesses'=>$row->new_values['businesses'],'reason'=>$row->new_values['reason'],
                'status'=>$row->status==='approved'?'Active':'Revoked','granted_by'=>$row->submitted_by,
                'revoked_by'=>$row->new_values['revoked_by']??null,'revoke_reason'=>$row->new_values['revoke_reason']??null,
                'may_revoke'=>$admin&&$row->status==='approved']);
        return response()->json(['rows'=>$rows,'may_manage'=>$admin,'employees'=>$admin?$staff:[],
            'departments'=>$admin?$staff->pluck('department')->filter()->unique()->values():[],
            'businesses'=>$admin?array_filter(app(LeadCatalog::class)->all()['business_type'],fn($b)=>$b['active']):[]]);
    }
    public function index(Request $r){return $this->listing($r,$this->project($r));}
    public function store(Request $r){$row=app(ManagerObservation::class)->grant($r->user(),$this->project($r),$r->all());return response()->json(['success'=>true,'id'=>$row->id,'message'=>'Observation access granted.']);}
    public function destroy(Request $r,int $id){app(ManagerObservation::class)->revoke($r->user(),$this->project($r),$id,$r->all());return response()->json(['success'=>true,'message'=>'Observation access revoked.']);}
    public function mobileIndex(Request $r){return $this->listing($r,$this->project($r,true));}
    public function mobileStore(Request $r){$row=app(ManagerObservation::class)->grant($r->user(),$this->project($r,true),$r->all());return response()->json(['success'=>true,'id'=>$row->id]);}
    public function mobileDestroy(Request $r,int $id){app(ManagerObservation::class)->revoke($r->user(),$this->project($r,true),$id,$r->all());return response()->json(['success'=>true]);}
}
