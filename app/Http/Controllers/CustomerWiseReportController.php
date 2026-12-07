<?php
namespace App\Http\Controllers;

use App\Services\Dashboard\CustomerWiseReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class CustomerWiseReportController extends Controller
{
    public function index(Request $request,CustomerWiseReport $report)
    {
        $project=(int)getSelectedTown();
        $user=$request->user();
        abort_unless($project>0&&$user&&($user->hasRole('superadmin')||(int)$user->project_id===$project),403);
        $record=DB::table('projects')->where('id',$project)->where('is_active',1)->whereNull('deleted_at')->first();
        abort_unless($record,404);
        return response()->view('admin.booking.customer-wise-report',['project'=>$record,'rows'=>$report->report($project)])
            ->header('Cache-Control','private, no-store');
    }
}
