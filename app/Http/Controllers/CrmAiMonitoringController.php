<?php
namespace App\Http\Controllers;

use App\Support\Crm\AiMonitoring;
use Illuminate\Http\Request;

final class CrmAiMonitoringController extends Controller
{
    public function index(Request $request,AiMonitoring $monitor)
    {
        $actor=$request->user();$project=(int)getSelectedTown();
        abort_unless(AiMonitoring::allowed($actor,$project),403);
        if($request->expectsJson())return response()->json($monitor->listing($actor,$project,$request->all()))->header('Cache-Control','private, no-store');
        return view('admin.crm.ai_monitoring',['title'=>'AI Monitoring','canManage'=>AiMonitoring::manages($actor,$project)]);
    }
    public function store(Request $request,AiMonitoring $monitor)
    {
        $monitor->save($request->user(),(int)getSelectedTown(),$request->all());
        return response()->json(['success'=>true,'message'=>'Monitoring settings saved.']);
    }
}
