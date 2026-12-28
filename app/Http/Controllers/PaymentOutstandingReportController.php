<?php
namespace App\Http\Controllers;

use App\Services\Dashboard\PaymentOutstandingReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PaymentOutstandingReportController extends Controller
{
    public function index(Request $request,PaymentOutstandingReport $report)
    {
        $project=(int)getSelectedTown();
        $user=$request->user();
        abort_unless($project>0&&$user&&($user->hasRole('superadmin')||(int)$user->project_id===$project),403);
        $record=DB::table('projects')->where('id',$project)->where('is_active',1)->whereNull('deleted_at')->first();
        abort_unless($record,404);
        return response()->view('admin.booking.payment-outstanding-report',['project'=>$record,'rows'=>$report->report($project),'customers'=>$report->customers($project)])
            ->header('Cache-Control','private, no-store');
    }
}
