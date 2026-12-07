<?php
namespace App\Http\Controllers;

use App\Services\Dashboard\BookingDealerMetrics;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class BookingDealerDashboardController extends Controller
{
    public function index(Request $request, BookingDealerMetrics $metrics)
    {
        $project=(int)getSelectedTown();
        $user=$request->user();
        abort_unless($project>0&&$user&&($user->hasRole('superadmin')||(int)$user->project_id===$project),403);
        $record=DB::table('projects')->where('id',$project)->where('is_active',1)->whereNull('deleted_at')->first();
        abort_unless($record,404);
        if($request->ajax()){
            return response()->json($metrics->report($project))->header('Cache-Control','private, no-store');
        }
        return response()->view('admin.booking.financial-dashboard',['project'=>$record,'title'=>'Booking & Dealer Financial Dashboard'])->header('Cache-Control','private, no-store');
    }
}
