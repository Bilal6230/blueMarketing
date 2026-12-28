<?php
namespace App\Http\Controllers;
use App\Services\Booking\DealerAgreementRevision as Revision;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class DealerAgreementRevisionController extends Controller
{
    private function project(Request $r):int
    {
        $p=(int)getSelectedTown();$u=$r->user();
        abort_unless($u&&$u->can('read dealer agreement revision')&&$p>0&&($u->hasRole('superadmin')||(int)$u->project_id===$p),403);
        abort_unless(DB::table('projects')->where('id',$p)->where('is_active',1)->exists(),403);
        return $p;
    }
    public function index(Request $r)
    {
        $p=$this->project($r);
        $rows=DB::table('booking_dealer_agreements as a')->join('bookings as b','b.id','=','a.booking_id')
            ->leftJoin('plots as pl','pl.id','=','b.plot_id')->where('b.project_id',$p)->whereNull('b.deleted_at')
            ->where('b.lifecycle_status','approved')->when($r->filled('agreement'),fn($q)=>$q->where('a.id',(int)$r->query('agreement')))->select('a.*','b.final_booking_number','pl.name as plot_name','b.status as booking_status','b.cancel_status')->orderByDesc('a.id')->get();
        $missing=collect();
        if(!$r->filled('agreement') && $r->user()->can('approve dealer agreement revision')){
            $missing=DB::table('bookings as b')->leftJoin('plots as pl','pl.id','=','b.plot_id')
                ->leftJoin('subhead_accountings as broker','broker.id','=','b.broker_id')
                ->where('b.project_id',$p)->whereNull('b.deleted_at')->where('b.lifecycle_status','approved')
                ->where('b.status','active')->where('b.cancel_status','0')->whereNull('b.cancel_posted_at')
                ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('booking_dealer_agreements as a')->whereColumn('a.booking_id','b.id'))
                ->when($r->filled('booking'),fn($q)=>$q->where('b.id',(int)$r->query('booking')))
                ->select('b.id','b.final_booking_number','pl.name as plot_name','broker.name as dealer_name')
                ->orderByDesc('b.id')->get();
        }
        return response()->view('admin.booking.dealer-agreement-revisions',['rows'=>$rows,'missing'=>$missing,'title'=>'Dealer Agreement Revisions'])->header('Cache-Control','private, no-store');
    }
    public function initial(Request $r,Revision $service,int $booking)
    {
        $p=$this->project($r);abort_unless($r->user()->can('approve dealer agreement revision'),403);
        $booking=$service->initialBooking($p,$booking);
        $dealers=$service->initialDealers($booking)->get(['id','name']);
        $employees=DB::table('users')->where('project_id',$p)->whereNull('deleted_at')->orderBy('name')->get(['id','name']);
        $version=$service->initialVersion($booking);
        return response()->view('admin.booking.partials.dealer-agreement-initial',compact('booking','dealers','employees','version'))->header('Cache-Control','private, no-store');
    }
    public function createInitial(Request $r,Revision $service,int $booking)
    {
        $p=$this->project($r);abort_unless($r->user()->can('approve dealer agreement revision'),403);
        $id=$service->createInitial($p,$booking,$r->all(),(int)$r->user()->id);
        return response()->json(['message'=>'Initial dealer agreement authorized.','id'=>$id,'reload'=>true],201);
    }
    public function show(Request $r,Revision $service,int $id)
    {
        $p=$this->project($r);[$agreement,$booking]=$service->context($p,$id);
        $history=$service->history($p,$booking->id,$id);
        $version=$service->version($agreement,$booking);
        $initial=$service->initialHistory($p,(int)$booking->id,$id);
        $ids=collect($initial)->pluck('user_id')->merge(collect($history)->map(fn($row)=>$row['request']->user_id))->merge(collect($history)->map(fn($row)=>$row['decision']?->user_id))->filter()->unique();
        $actors=DB::table('users')->whereIn('id',$ids)->pluck('name','id');
        return response()->view('admin.booking.partials.dealer-agreement-revision',compact('agreement','booking','history','version','initial','actors'))->header('Cache-Control','private, no-store');
    }
    public function store(Request $r,Revision $service,int $id)
    {
        $p=$this->project($r);abort_unless($r->user()->can('request dealer agreement revision'),403);
        $r->validate(['attachment'=>'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240']);
        $path=null;
        try{
            if($r->hasFile('attachment')){
                $path=$r->file('attachment')->store('dealer-agreement-revisions/'.$p,'local');
                if(!$path)throw new \RuntimeException('Unable to store attachment.');
            }
            $event=$service->request($p,$id,$r->except('attachment'),$r->user()->id,$path);
        }catch(\Throwable $e){if($path)Storage::disk('local')->delete($path);throw $e;}
        return response()->json(['message'=>'Revision submitted for approval.','id'=>$event->id],201);
    }
    public function decide(Request $r,Revision $service,int $id,int $revision)
    {
        $p=$this->project($r);abort_unless($r->user()->can('approve dealer agreement revision'),403);
        $data=$r->validate(['action'=>'required|in:approve,reject','reason'=>'required|string|max:2000']);
        try{$service->decide($p,$id,$revision,$data['action'],$data['reason'],$r->user()->id);}
        catch(\DomainException $e){return response()->json(['message'=>'Commission reconciliation required: '.$e->getMessage()],409);}
        return response()->json(['message'=>'Revision decision saved.']);
    }
    public function attachment(Request $r,Revision $service,int $id,int $revision)
    {
        $p=$this->project($r);[$agreement,$booking]=$service->context($p,$id);
        $entry=collect($service->history($p,$booking->id,$id))->first(fn($e)=>(int)$e['request']->id===$revision);
        $path=$entry['request']->new_values['attachment']??null;
        abort_unless($path&&str_starts_with($path,'dealer-agreement-revisions/'.$p.'/')&&Storage::disk('local')->exists($path),404);
        return Storage::disk('local')->download($path);
    }
}
