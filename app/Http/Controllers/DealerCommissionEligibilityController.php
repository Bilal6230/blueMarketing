<?php
namespace App\Http\Controllers;

use App\Services\Booking\DealerCommissionEligibility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use DomainException;

final class DealerCommissionEligibilityController extends Controller
{
    private function project(Request $r):int
    {
        $p=(int)getSelectedTown();$u=$r->user();
        abort_unless($u&&$u->can('read dealer commission eligibility')&&$p>0&&($u->hasRole('superadmin')||(int)$u->project_id===$p),403);
        abort_unless(DB::table('projects')->where('id',$p)->where('is_active',1)->exists(),403);
        return $p;
    }
    private function agreements(int $project)
    {
        return DB::table('booking_dealer_agreements as a')->join('bookings as b','b.id','=','a.booking_id')
            ->leftJoin('plots as pl','pl.id','=','b.plot_id')
            ->where('b.project_id',$project)->whereNull('b.deleted_at')->where('b.lifecycle_status','approved')
            ->select('a.id','a.booking_id','a.dealer_name','a.agreed_amount','b.final_booking_number','pl.name as plot_name','b.cancel_status','b.cancel_posted_at');
    }
    private function evidence(DealerCommissionEligibility $service,int $project,int $id):array
    {
        try{
            $data=$service->estimate($project,$id);
            $data['state']=!$data['authorization_ready']?'Reconciliation required':(bccomp($data['excess'],'0',2)>0?'Excess':(bccomp($data['available'],'0',2)>0?'Available':'No capacity'));
            return $data;
        }catch(DomainException $e){
            return ['state'=>$e->getMessage()==='BOOKING_NOT_ELIGIBLE'?'Not eligible':'Reconciliation required','blocker'=>\App\Services\Booking\DealerCommissionReservation::message($e->getMessage()),'authorization_ready'=>false];
        }catch(\Illuminate\Database\Eloquent\ModelNotFoundException $e){
            return ['state'=>'Reconciliation required','blocker'=>'BOOKING_UNAVAILABLE','authorization_ready'=>false];
        }
    }
    public function index(Request $r,DealerCommissionEligibility $service)
    {
        $p=$this->project($r);
        $rows=$this->agreements($p)->orderByDesc('a.id')->get()->map(function($row)use($service,$p){
            $row->evidence=$this->evidence($service,$p,(int)$row->id);
            if((string)$row->cancel_status==='1'||$row->cancel_posted_at)$row->evidence['state']='Cancelled';
            return $row;
        });
        return response()->view('admin.booking.dealer-commission-eligibility',['rows'=>$rows,'title'=>'Dealer Commission Eligibility'])->header('Cache-Control','private, no-store');
    }
    public function show(Request $r,DealerCommissionEligibility $service,int $id)
    {
        $p=$this->project($r);$row=$this->agreements($p)->where('a.id',$id)->first();abort_unless($row,404);
        $evidence=$this->evidence($service,$p,$id);
        if((string)$row->cancel_status==='1'||$row->cancel_posted_at)$evidence['state']='Cancelled';
        return response()->view('admin.booking.partials.dealer-commission-eligibility',compact('row','evidence'))->header('Cache-Control','private, no-store');
    }
}
