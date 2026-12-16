<?php
namespace App\Http\Controllers;

use App\Support\Crm\{Automation,LeadCatalog};
use Illuminate\Http\Request;

final class CrmAutomationController extends Controller
{
    public function index(Request $request,Automation $service)
    {
        $project=(int)getSelectedTown();
        abort_unless(Automation::manages($request->user(),$project),403);
        if($request->expectsJson())return response()->json($service->listing($request->user(),$project))->header('Cache-Control','private, no-store');
        return view('admin.crm.automation',['title'=>'CRM Automation','catalog'=>app(LeadCatalog::class)->all()]);
    }
    public function store(Request $request,Automation $service)
    {
        $service->save($request->user(),(int)getSelectedTown(),$request->all());
        return response()->json(['success'=>true,'message'=>'Automation rule saved.']);
    }
    public function preview(Request $request,Automation $service)
    {
        return response()->json($service->preview($request->user(),(int)getSelectedTown(),$request->all()));
    }
}
