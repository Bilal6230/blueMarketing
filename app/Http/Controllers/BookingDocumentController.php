<?php
namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingProposal;
use App\Models\Project;
use App\Services\Booking\ProposalLifecycle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class BookingDocumentController extends Controller
{
    private function project(Request $request): Project
    {
        $id=(int)getSelectedTown();$actor=$request->user();
        abort_unless($actor && $id>0 && ($actor->hasRole('superadmin') || (int)$actor->project_id===$id),403);
        return Project::whereKey($id)->where('is_active',1)->firstOrFail();
    }

    private function authorizeKind(Request $request,string $kind):void
    {
        abort_unless(in_array($kind,['proposal','draft','final'],true),404);
        $actor=$request->user();
        abort_unless($actor && $actor->can($kind==='proposal'?'read booking proposal':'read booking')
            && $actor->can($kind==='proposal'?'print booking proposal':'print booking'),403);
        if($kind==='draft')abort_unless(config('booking.lifecycle_enabled',false),404);
    }

    private function settings(int $project):array
    {
        $row=DB::table('booking_print_settings')->where('project_id',$project)->first();
        return ['mode'=>$row?->mode??'full','offset_x'=>(float)($row?->offset_x??0),'offset_y'=>(float)($row?->offset_y??0)];
    }

    public function settingsForm(Request $request)
    {
        $project=$this->project($request);
        abort_unless($request->user()->can('manage booking print settings'),403);
        return response()->view('admin.booking.documents.settings',['project'=>$project,'settings'=>$this->settings($project->id)])
            ->header('Cache-Control','private, no-store');
    }

    public function updateSettings(Request $request)
    {
        $project=$this->project($request);
        abort_unless($request->user()->can('manage booking print settings'),403);
        $data=$request->validate(['mode'=>'required|in:full,data','offset_x'=>'required|numeric|between:-15,15|decimal:0,2','offset_y'=>'required|numeric|between:-15,15|decimal:0,2']);
        DB::transaction(function()use($project,$data,$request){
            Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            DB::table('booking_print_settings')->upsert([['project_id'=>$project->id]+$data+['updated_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]],['project_id'],['mode','offset_x','offset_y','updated_by','updated_at']);
        });
        return response()->json(['message'=>'Print settings saved.']);
    }

    private function source(int $project,string $kind,int $id):array
    {
        if($kind==='proposal'){
            $p=BookingProposal::where('project_id',$project)->lockForUpdate()->findOrFail($id);
            $s=$p->snapshot;$plan=$s['payment_schedule']??[];$rows=[];
            if(bccomp((string)($plan['advance']??0),'0',2)>0)$rows[]=['name'=>'Planned advance','date'=>$plan['start_date']??null,'amount'=>$plan['advance']];
            foreach($plan['regular']??[] as $i=>$r)$rows[]=['name'=>'Installment '.($i+1),'date'=>$r['date'],'amount'=>$r['amount']];
            foreach($plan['additional']??[] as $r)$rows[]=['name'=>$r['name'],'date'=>$r['date'],'amount'=>$r['amount'],'details'=>$r['details']??null];
            return ['number'=>$p->number(),'status'=>ProposalLifecycle::status($p),'date'=>$p->created_at?->toDateString(),
                'valid_until'=>$p->valid_until?->toDateString(),'buyer'=>$s['buyer']??[],'plot'=>$s['plot']??[],
                'pricing'=>array_intersect_key($s['pricing']??[],array_flip(['plot_rate','base_amount','park_charge','corner_charge','discount','total_price'])),
                'other_charges'=>$s['other_charges']??0,'total'=>$p->total_price,'rows'=>$rows,'agreement'=>[]];
        }
        $b=Booking::lifecycleQuery()->where('project_id',$project)->lockForUpdate()->findOrFail($id);
        $draft=!in_array($b->lifecycle_status,[null,'approved'],true);
        abort_unless(($kind==='draft')===$draft,404);
        $plot=$b->plot()->where('project_id',$project)->first();
        $details=$b->agreement_details??[];
        $buyer=$b->buyer_snapshot??[];
        $rows=$b->bookingDetails()->orderBy('id')->lockForUpdate()->get(['installment_details','due_date','amount'])->map(fn($r)=>[
            'name'=>$r->installment_details,'date'=>(string)$r->due_date,'amount'=>(string)$r->amount])->all();
        return ['number'=>$draft?$b->draft_number:($b->final_booking_number??('Legacy #'.$b->id)),
            'status'=>(string)$b->cancel_status==='1'?'cancelled':($b->lifecycle_status??$b->status),
            'date'=>substr((string)$b->booking_date,0,10),'buyer'=>$buyer,
            'plot'=>['name'=>$plot?->name,'size'=>$b->plot_size,'type'=>$b->plot_type,'unit'=>$plot?->unit],
            'pricing'=>['plot_rate'=>$b->plot_rate,'park_charge'=>$b->park_facing,'corner_charge'=>$b->carner_price,'discount'=>$b->dicount_value],
            'other_charges'=>$details['other_charges']['amount']??0,'total'=>$b->total_price,'rows'=>$rows,
            'agreement'=>array_intersect_key($details,array_flip(['reference','token_date','remarks','declaration','representative_name','representative_father','representative_cnic','representative_mobile','representative_address','witness1_name','witness1_cnic','witness2_name','witness2_cnic'])),
            'legacy_buyer_missing'=>!$buyer];
    }

    public function preview(Request $request,string $kind,int $id)
    {
        $this->authorizeKind($request,$kind);$project=$this->project($request);
        $data=DB::transaction(function()use($project,$kind,$id){
            Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            return $this->source($project->id,$kind,$id);
        });
        $history=DB::table('booking_document_snapshots')->where('project_id',$project->id)->where('kind',$kind)->where('source_id',$id)->orderByDesc('revision')->get(['id','revision','created_at']);
        return response()->view('admin.booking.documents.preview',['project'=>$project,'kind'=>$kind,'id'=>$id,'data'=>$data,'history'=>$history,'settings'=>$this->settings($project->id)])
            ->header('Cache-Control','private, no-store');
    }

    public function issue(Request $request,string $kind,int $id)
    {
        $this->authorizeKind($request,$kind);$project=$this->project($request);
        $data=$request->validate(['mode'=>'required|in:full,data','copy'=>'required|in:customer,office','expected_version'=>'required|string|size:64']);
        $snapshot=DB::transaction(function()use($project,$kind,$id,$data,$request){
            $project=Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $source=$this->source($project->id,$kind,$id);
            abort_unless(hash_equals(self::version($source),$data['expected_version']),409,'Document changed. Reopen the preview.');
            $settings=$this->settings($project->id);
            $mode=$kind==='final' && !in_array($source['status'],['cancelled','inactive'],true)?$data['mode']:'full';
            $payload=['template'=>1,'kind'=>$kind,'project'=>$project->project,'mode'=>$mode,'copy'=>$data['copy'],
                'offset_x'=>$mode==='data'?$settings['offset_x']:0,'offset_y'=>$mode==='data'?$settings['offset_y']:0,'data'=>$source];
            $fingerprint=self::version($payload);
            $query=fn()=>DB::table('booking_document_snapshots')->where('project_id',$project->id)->where('kind',$kind)->where('source_id',$id);
            if($old=$query()->where('fingerprint',$fingerprint)->first())return $old->id;
            return DB::table('booking_document_snapshots')->insertGetId(['project_id'=>$project->id,'kind'=>$kind,'source_id'=>$id,
                'revision'=>1+(int)$query()->max('revision'),'fingerprint'=>$fingerprint,'payload'=>json_encode($payload,JSON_THROW_ON_ERROR),
                'created_by'=>$request->user()->id,'created_at'=>now()]);
        },3);
        return response()->json(['url'=>route('booking.documents.show',$snapshot)]);
    }

    public static function version(array $data):string
    {
        $normalize=function(array $value)use(&$normalize):array{
            if(!array_is_list($value))ksort($value);
            foreach($value as &$item)if(is_array($item))$item=$normalize($item);
            return $value;
        };
        return hash('sha256',json_encode($normalize($data),JSON_THROW_ON_ERROR));
    }

    public function show(Request $request,int $snapshot)
    {
        $project=$this->project($request);
        $row=DB::table('booking_document_snapshots')->where('project_id',$project->id)->where('id',$snapshot)->first();
        abort_unless($row,404);$this->authorizeKind($request,$row->kind);
        $payload=json_decode($row->payload,true,512,JSON_THROW_ON_ERROR);
        abort_unless(hash_equals($row->fingerprint,self::version($payload)),409,'Document integrity check failed.');
        return response()->view('admin.booking.documents.print',['payload'=>$payload,'revision'=>$row->revision,'issuedAt'=>$row->created_at])
            ->header('Cache-Control','private, no-store');
    }
}
