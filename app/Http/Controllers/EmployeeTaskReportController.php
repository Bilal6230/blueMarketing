<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\Tasks\EmployeeTaskReport;
use App\Support\Crm\TaskClock;
use App\Support\Crm\TaskTeamAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class EmployeeTaskReportController extends Controller
{
    public function index(Request $request, EmployeeTaskReport $reports, string $report='performance')
    {
        abort_unless(array_key_exists($report, EmployeeTaskReport::TITLES),404);
        $projectId=(int)getSelectedTown();
        abort_unless(TaskTeamAccess::projectAllowed($request->user(),$projectId),403);
        $now=TaskClock::now();
        $input=$request->validate([
            'from'=>['nullable','date_format:Y-m-d'], 'to'=>['nullable','date_format:Y-m-d','after_or_equal:from'],
            'employee'=>['nullable','integer','min:1'], 'monitor'=>['nullable','integer','min:1'],
            'priority'=>['nullable',Rule::in(['low','medium','high','urgent'])],
            'status'=>['nullable',Rule::in(['new','pending','in_progress','completed','rework','cancelled','overdue'])],
            'period'=>['nullable',Rule::in(['day','week','month'])],
            'group_by'=>['nullable',Rule::in(['task','employee'])],
        ]);
        $input['from']=$input['from']??($report==='daily'?$now->toDateString():$now->startOfMonth()->toDateString());
        $input['to']=$input['to']??$now->toDateString();
        $span=CarbonImmutable::parse($input['from'])->diffInDays(CarbonImmutable::parse($input['to']),false);
        if($span<0||$span>366)throw \Illuminate\Validation\ValidationException::withMessages(['to'=>'Select a date range of no more than 367 days.']);
        $scope=$reports->generate($request->user(),$projectId,$report,$input,$now);
        $project=Project::findOrFail($projectId);
        $title=EmployeeTaskReport::TITLES[$report];
        return view('admin.employee-task-reports.index',$scope+compact('title','project','report','input','now')+['reports'=>EmployeeTaskReport::TITLES]);
    }
}
