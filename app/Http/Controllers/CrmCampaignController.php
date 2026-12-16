<?php
namespace App\Http\Controllers;
use App\Support\Crm\{Campaigns,LeadCatalog};
use App\Models\User;
use Illuminate\Http\Request;
final class CrmCampaignController extends Controller {
 public function index(Request $request,Campaigns $service){
  $project=(int)getSelectedTown();$actor=$request->user();$service->authorize($actor,$project);
  if($request->expectsJson())return response()->json($service->data($actor,$project))->header('Cache-Control','private, no-store');
  return view('admin.crm.campaigns',['title'=>'Campaigns & Segmentation','canManage'=>$service->manage($actor,$project),'catalog'=>app(LeadCatalog::class)->all(),'employees'=>User::where('project_id',$project)->where('status_id',1)->whereNull('deleted_at')->orderBy('name')->get(['id','name'])]);
 }
 public function store(Request $request,Campaigns $service){
  $service->save($request->user(),(int)getSelectedTown(),$request->all());
  return response()->json(['success'=>true,'message'=>'Configuration saved.']);
 }
}
