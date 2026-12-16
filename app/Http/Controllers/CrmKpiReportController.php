<?php
namespace App\Http\Controllers;

use App\Support\Crm\{KpiReports,LeadCatalog};
use App\Models\User;
use App\Services\Communication\LeadApprovalNotifications;
use Illuminate\Http\Request;

final class CrmKpiReportController extends Controller
{
    public function index(Request $request,KpiReports $reports)
    {
        $project=(int)getSelectedTown();$actor=$request->user();
        abort_unless($actor->can('read lead')&&LeadApprovalNotifications::projectAccess($actor,$project),403);
        if($request->expectsJson())return response()->json($reports->data($actor,$project,$request->all()))->header('Cache-Control','private, no-store');
        $employees=User::where('project_id',$project)->where('status_id',1)->when(!LeadApprovalNotifications::mayApprove($actor,$project),fn($q)=>$q->whereKey($actor->id))->orderBy('name')->get(['id','name']);
        return view('admin.crm.kpi_reports',['title'=>'CRM KPI Reports','catalog'=>app(LeadCatalog::class)->all(),'employees'=>$employees]);
    }
}
