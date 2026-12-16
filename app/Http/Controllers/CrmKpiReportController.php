<?php
namespace App\Http\Controllers;

use App\Support\Crm\{KpiReports,LeadCatalog};
use App\Models\User;
use App\Services\Communication\LeadApprovalNotifications;
use Illuminate\Http\Request;

final class CrmKpiReportController extends Controller
{
    public function target(Request $request)
    {
        $actor=$request->user();$project=(int)getSelectedTown();
        abort_unless($actor->can('read lead')&&$actor->can('update setting')&&LeadApprovalNotifications::mayApprove($actor,$project),403);
        $d=$request->validate(['employee'=>'required|integer|min:1','from'=>'required|date_format:Y-m-d','to'=>'required|date_format:Y-m-d|after_or_equal:from','target'=>'required|integer|min:1|max:99999999']);
        abort_unless(\Carbon\CarbonImmutable::parse($d['from'])->diffInDays(\Carbon\CarbonImmutable::parse($d['to']))<=366,422);
        \Illuminate\Support\Facades\DB::transaction(function()use($actor,$project,$d){
            $db=\Illuminate\Support\Facades\DB::class;
            $db::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            abort_unless($actor->can('update setting')&&LeadApprovalNotifications::mayApprove($actor,$project),403);
            $employee=User::where('project_id',$project)->where('status_id',1)->findOrFail($d['employee']);
            abort_unless($employee->can('read lead'),422);
            $key='crm.kpi.activity_target.'.$project.'.'.$employee->id.'.'.$d['from'].'.'.$d['to'];
            $old=$db::table('settings')->where('key',$key)->lockForUpdate()->first();
            abort_if($old&&($old->type!=='crm_kpi_target'||$old->deleted_at!==null),409);
            $values=['name'=>'CRM activity target','value'=>(string)$d['target'],'type'=>'crm_kpi_target','category'=>'information','updated_at'=>now()];
            if($old)$db::table('settings')->where('id',$old->id)->update($values);
            else $db::table('settings')->insert($values+['key'=>$key,'created_at'=>now()]);
            app(\App\Services\Communication\NotificationRealtime::class)->campaignChanged($project);
        },3);
        return response()->json(['success'=>true,'message'=>'Activity target saved.']);
    }

    public function index(Request $request,KpiReports $reports)
    {
        $project=(int)getSelectedTown();$actor=$request->user();
        abort_unless($actor->can('read lead')&&LeadApprovalNotifications::projectAccess($actor,$project),403);
        if($request->expectsJson())return response()->json($reports->data($actor,$project,$request->all()))->header('Cache-Control','private, no-store');
        $employees=User::where('project_id',$project)->where('status_id',1)->when(!LeadApprovalNotifications::mayApprove($actor,$project),fn($q)=>$q->whereKey($actor->id))->orderBy('name')->get(['id','name']);
        return view('admin.crm.kpi_reports',['title'=>'CRM KPI Reports','catalog'=>app(LeadCatalog::class)->all(),'employees'=>$employees,'canTarget'=>$actor->can('update setting')&&LeadApprovalNotifications::mayApprove($actor,$project)]);
    }
}
