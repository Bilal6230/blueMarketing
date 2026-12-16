<?php
namespace App\Http\Controllers;

use App\Support\Crm\ManagementQuestions;
use Illuminate\Http\Request;

final class CrmManagementController extends Controller
{
    public function index(Request $request,ManagementQuestions $service)
    {
        $actor=$request->user();$project=(int)getSelectedTown();
        abort_unless(ManagementQuestions::allowed($actor,$project),403);
        if($request->expectsJson())return response()->json(['notes'=>$service->notes($actor,$project)])->header('Cache-Control','private, no-store');
        return response()->view('admin.crm.management',['title'=>'Management Q&A & Accountability','canManage'=>ManagementQuestions::manages($actor,$project),'canTarget'=>ManagementQuestions::canTarget($actor,$project),'options'=>$service->options($actor,$project)])->header('Cache-Control','private, no-store');
    }
    public function answer(Request $request,ManagementQuestions $service)
    {
        return response()->json($service->answer($request->user(),(int)getSelectedTown(),$request->all()))->header('Cache-Control','private, no-store');
    }
    public function target(Request $request,ManagementQuestions $service)
    {
        $service->saveTarget($request->user(),(int)getSelectedTown(),$request->all());
        return response()->json(['success'=>true,'message'=>'Activity target saved.']);
    }
    public function note(Request $request,ManagementQuestions $service)
    {
        $service->note($request->user(),(int)getSelectedTown(),$request->all());
        return response()->json(['success'=>true,'message'=>'Internal note saved.']);
    }
}
