<?php

namespace App\Http\Controllers;

use App\Support\Crm\OperationalReports;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CrmOperationalReportController extends Controller
{
    public function index(Request $request,OperationalReports $reports)
    {
        $project=(int)getSelectedTown();
        $actor=$request->user();
        try {
            $filters=$request->all();
            // Unknown report slugs are safe navigation mistakes, not invalid data filters.
            if(!$request->expectsJson()&&isset($filters['report'])&&(!is_string($filters['report'])||!array_key_exists($filters['report'],OperationalReports::REPORTS))){
                unset($filters['report']);
            }
            $data=$reports->data($actor,$project,$filters);
        } catch (\Illuminate\Validation\ValidationException $e) {
            if ($request->expectsJson()) throw $e;
            // Never redirect a GET report validation failure to an unrelated asset/referrer.
            abort(422,collect($e->errors())->flatten()->first()??'Invalid report filters.');
        }
        if($request->expectsJson()) return response()->json($data)->header('Cache-Control','private, no-store');
        $record=DB::table('projects')->where('id',$project)->where('is_active',1)->whereNull('deleted_at')->firstOrFail();
        return response()->view('admin.crm.operational_reports',$data+[
            'project'=>$record,'reports'=>OperationalReports::REPORTS,'metrics'=>OperationalReports::METRICS,
            'title'=>OperationalReports::REPORTS[$data['report']],
        ])->header('Cache-Control','private, no-store');
    }

    public function referral(Request $request,OperationalReports $reports)
    {
        $reports->saveReferral($request->user(),(int)getSelectedTown(),$request->all());
        return response()->json(['success'=>true,'message'=>'Dealer referral recorded.'])->header('Cache-Control','private, no-store');
    }

    public function target(Request $request,OperationalReports $reports)
    {
        $reports->saveTarget($request->user(),(int)getSelectedTown(),$request->all());
        return response()->json(['success'=>true,'message'=>'Employee target saved.'])->header('Cache-Control','private, no-store');
    }
}
