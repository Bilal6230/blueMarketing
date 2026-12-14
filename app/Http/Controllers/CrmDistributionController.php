<?php
namespace App\Http\Controllers;

use App\Models\PendingUpdate;
use App\Models\User;
use App\Support\Crm\LeadDistribution;
use App\Support\Crm\CaptureSettings;
use Illuminate\Http\Request;

final class CrmDistributionController extends Controller
{
    private function project(Request $r): int
    {
        $project=(int)getSelectedTown();
        LeadDistribution::authorize($r->user(),$project);
        return $project;
    }
    public function index(Request $r)
    {
        $project=$this->project($r);
        $rules=PendingUpdate::where('table_name',LeadDistribution::RULE)->where('record_id',$project)->latest('id')->paginate(25,'*','rules_page')
            ->through(fn($row)=>['id'=>$row->id,'status'=>$row->status,'rule'=>$row->new_values['input'],'created_at'=>$row->created_at->toDateTimeString()]);
        $history=PendingUpdate::where('table_name',LeadDistribution::HISTORY)->where('record_id',$project)->latest('id')->paginate(25,'*','history_page')
            ->through(fn($row)=>['id'=>$row->id,'created_at'=>$row->created_at->toDateTimeString()]+$row->new_values);
        $employees=User::where('project_id',$project)->where('status_id',1)->whereNull('deleted_at')->orderBy('name')->get()
            ->filter(fn($user)=>LeadDistribution::eligible($user,$project))->map(fn($user)=>['id'=>$user->id,'name'=>$user->name,'department'=>$user->department])->values();
        $connectors=[];
        foreach(CaptureSettings::all() as $key=>$c)if((int)$c['project_id']===$project)$connectors[]=$key;
        $totals=[];
        foreach(PendingUpdate::where('table_name',LeadDistribution::HISTORY)->where('record_id',$project)->cursor() as $row){
            $v=$row->new_values;$rule=(string)($v['rule_id']??'fallback');$owner=(string)$v['owner_id'];
            $totals[$rule][$owner]=($totals[$rule][$owner]??0)+1;
        }
        return response()->json(['rules'=>$rules,'history'=>$history,'employees'=>$employees,'connectors'=>$connectors,'business_types'=>array_filter(app(\App\Support\Crm\LeadCatalog::class)->all()['business_type'],fn($option)=>$option['active']),'totals'=>$totals])->header('Cache-Control','no-store');
    }
    public function store(Request $r)
    {
        $row=app(LeadDistribution::class)->save($r->user(),$this->project($r),$r->all());
        return response()->json(['success'=>true,'id'=>$row->id,'message'=>'Distribution rule saved.']);
    }
    public function destroy(Request $r,int $id)
    {
        app(LeadDistribution::class)->revoke($r->user(),$this->project($r),$id);
        return response()->json(['success'=>true,'message'=>'Distribution rule revoked.']);
    }
}
