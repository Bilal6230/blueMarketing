<?php
namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\BookingProposal;
use App\Models\Project;
use App\Services\Booking\ProposalLifecycle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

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
        $row=json_decode((string)DB::table('projects')->where('id',$project)->value('booking_print_settings'),true)??[];
        return ['mode'=>$row['mode']??'full','offset_x'=>(float)($row['offset_x']??0),'offset_y'=>(float)($row['offset_y']??0),'papers'=>$row['papers']??[],'proposal_heading'=>(bool)($row['proposal_heading']??false),'agreement_heading'=>(bool)($row['agreement_heading']??true)];
    }

    private function papers(array $settings):array
    {
        return ['a4'=>['name'=>'A4','width'=>210,'height'=>297],
            'a5'=>['name'=>'A5','width'=>148,'height'=>210],
            'legal'=>['name'=>'Legal','width'=>215.9,'height'=>355.6],
            'folio'=>['name'=>'Folio (8.5 × 13 in)','width'=>215.9,'height'=>330.2]]+($settings['papers']??[]);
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
        $data=$request->validate(['mode'=>'required|in:full,data','offset_x'=>'required|numeric|between:-15,15|decimal:0,2','offset_y'=>'required|numeric|between:-15,15|decimal:0,2',
            'proposal_heading'=>'sometimes|boolean','agreement_heading'=>'sometimes|boolean','paper_name'=>'nullable|string|max:60','paper_width'=>'required_with:paper_name|nullable|numeric|between:100,400|decimal:0,2','paper_height'=>'required_with:paper_name|nullable|numeric|between:140,600|decimal:0,2']);
        DB::transaction(function()use($project,$data,$request){
            Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $current=$this->settings($project->id);
            $papers=$current['papers'];
            if(!empty($data['paper_name'])){
                $name=trim($data['paper_name']);
                $key='custom-'.hash('sha256',strtolower($name));
                abort_if(!isset($papers[$key])&&count($papers)>=30,422,'Maximum 30 custom paper sizes.');
                $papers[$key]=['name'=>$name,'width'=>(float)$data['paper_width'],'height'=>(float)$data['paper_height']];
            }
            $values=array_intersect_key($data,array_flip(['mode','offset_x','offset_y']))+['papers'=>$papers,'proposal_heading'=>(bool)($data['proposal_heading']??$current['proposal_heading']),'agreement_heading'=>(bool)($data['agreement_heading']??$current['agreement_heading'])];
            DB::table('projects')->where('id',$project->id)->update(['booking_print_settings'=>json_encode($values+['updated_by'=>$request->user()->id,'updated_at'=>now()->toDateTimeString()],JSON_THROW_ON_ERROR)]);
        });
        return response()->json(['message'=>'Print settings saved.']);
    }

    private function plotLocation($plot,int $project):array
    {
        if(!$plot)return [];
        $block=$plot->block_id && Schema::hasTable('blocks')?DB::table('blocks')->where('project_id',$project)->where('id',$plot->block_id)->value('name'):null;
        $sector=$plot->sector_id && Schema::hasTable('zones')?DB::table('zones')->where('id',$plot->sector_id)->value('zone_name'):null;
        return ['block'=>$block,'sector'=>$sector];
    }

    private function source(int $project,string $kind,int $id,$actor):array
    {
        if($kind==='proposal'){
            $p=BookingProposal::where('project_id',$project)->lockForUpdate()->findOrFail($id);
            BookingProposalController::requireCustomer($actor,$project,(int)$p->customer_id);
            $s=$p->snapshot;$plan=$s['payment_schedule']??[];$rows=[];
            if(bccomp((string)($plan['advance']??0),'0',2)>0)$rows[]=['name'=>'Planned advance','date'=>$plan['start_date']??null,'amount'=>$plan['advance']];
            foreach($plan['regular']??[] as $i=>$r)$rows[]=['name'=>'Installment '.($i+1),'date'=>$r['date'],'amount'=>$r['amount']];
            foreach($plan['additional']??[] as $r)$rows[]=['name'=>$r['name'],'date'=>$r['date'],'amount'=>$r['amount'],'details'=>$r['details']??null];
            return ['customer_id'=>(int)$p->customer_id,'number'=>$p->number(),'status'=>ProposalLifecycle::status($p),'date'=>$p->created_at?->toDateString(),
                'valid_until'=>$p->valid_until?->toDateString(),'buyer'=>$s['buyer']??[],'plot'=>($s['plot']??[])+$this->plotLocation(\App\Models\Plot::where('project_id',$project)->find($p->plot_id),$project),
                'pricing'=>array_intersect_key($s['pricing']??[],array_flip(['plot_rate','base_amount','park_charge','corner_charge','discount','total_price'])),
                'other_charges'=>$s['other_charges']??0,'total'=>$p->total_price,'rows'=>$rows,'agreement'=>[],
                'plan'=>$plan,'proposal_terms'=>$s['proposal_terms']??'','facing_charge_name'=>$s['facing_charge_name']??null];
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
            'status'=>(string)$b->cancel_status==='1'?'cancelled':($b->status==='inactive'?'inactive':($b->lifecycle_status??$b->status)),
            'date'=>substr((string)$b->booking_date,0,10),'buyer'=>$buyer,
            'plot'=>['name'=>$plot?->name,'size'=>$b->plot_size,'type'=>$b->plot_type,'unit'=>$details['sale_rate_unit']??$plot?->unit]+($details['print_plot_location']??$this->plotLocation($plot,$project)),
            'pricing'=>['plot_rate'=>$b->plot_rate,'park_charge'=>$b->park_facing,'corner_charge'=>$b->carner_price,'discount'=>$b->dicount_value],
            'other_charges'=>$details['other_charges']['amount']??0,'total'=>$b->total_price,'rows'=>$rows,
            'agreement'=>array_intersect_key($details,array_flip(['reference','token_date','remarks','declaration','representative_name','representative_father','representative_cnic','representative_mobile','representative_address','witness1_name','witness1_cnic','witness2_name','witness2_cnic'])),
            'plan'=>$details['payment_plan']??null,'facing_charge_name'=>$details['facing_charge_name']??null,
            'received_by'=>!empty($details['received_by'])?DB::table('users')->where('project_id',$project)->where('id',$details['received_by'])->value('name'):null,
            'dealer_names'=>Schema::hasTable('booking_dealer_agreements')?DB::table('booking_dealer_agreements')->where('booking_id',$b->id)->pluck('dealer_name')->all():[],
            'legacy_buyer_missing'=>!$buyer];
    }

    private function printRecords(int $project,string $kind,?int $id=null)
    {
        $proposal=$kind==='proposal';
        $q=DB::table($proposal?'booking_proposal_events':'booking_edit_audits')->where('project_id',$project)
            ->where($proposal?'action':'operation',$proposal?'print_document':'print_'.$kind);
        if($id!==null)$q->where($proposal?'proposal_id':'booking_id',$id);
        return $q;
    }

    private function recordPayload(object $row,string $kind):array
    {
        return json_decode($kind==='proposal'?$row->print_payload:$row->new_values,true,512,JSON_THROW_ON_ERROR);
    }

    public function preview(Request $request,string $kind,int $id)
    {
        $this->authorizeKind($request,$kind);$project=$this->project($request);
        $data=DB::transaction(function()use($project,$kind,$id,$request){
            Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            return $this->source($project->id,$kind,$id,$request->user());
        });
        $history=$this->printRecords($project->id,$kind,$id)->orderByDesc('id')->get()->map(function($row)use($kind){
            $record=$this->recordPayload($row,$kind);
            return (object)['id'=>$row->id,'revision'=>$record['revision'],'created_at'=>$row->created_at,'mode'=>$record['payload']['mode'],'copy'=>$record['payload']['copy']];
        });
        return response()->view('admin.booking.documents.preview',['project'=>$project,'kind'=>$kind,'id'=>$id,'data'=>$data,'history'=>$history,'settings'=>$this->settings($project->id),'papers'=>$this->papers($this->settings($project->id))])
            ->header('Cache-Control','private, no-store');
    }

    public function issue(Request $request,string $kind,int $id)
    {
        $this->authorizeKind($request,$kind);$project=$this->project($request);
        $data=$request->validate(['mode'=>'required|in:full,data','copy'=>'required|in:customer,office','expected_version'=>'required|string|size:64','paper'=>'nullable|string|max:80']);
        $snapshot=DB::transaction(function()use($project,$kind,$id,$data,$request){
            $project=Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $source=$this->source($project->id,$kind,$id,$request->user());
            abort_unless(hash_equals(self::version($source),$data['expected_version']),409,'Document changed. Reopen the preview.');
            $settings=$this->settings($project->id);
            $mode=$kind==='final' && !in_array($source['status'],['cancelled','inactive'],true)?$data['mode']:'full';
            $papers=$this->papers($settings);
            $paper=$papers[$data['paper']??($mode==='data'?'folio':($kind==='proposal'?'a5':'legal'))]??null;
            abort_unless($paper,422,'Select an available paper size.');
            $payload=['template'=>3,'heading'=>$kind==='proposal'?$settings['proposal_heading']:$settings['agreement_heading'],'paper'=>$paper,'project_address'=>$project->address,'kind'=>$kind,'project'=>$project->project,'mode'=>$mode,'copy'=>$data['copy'],
                'offset_x'=>$mode==='data'||$kind==='proposal'?$settings['offset_x']:0,'offset_y'=>$mode==='data'||$kind==='proposal'?$settings['offset_y']:0,'data'=>$source];
            $fingerprint=self::version($payload);
            $revision=0;
            foreach($this->printRecords($project->id,$kind,$id)->orderBy('id')->cursor() as $row){
                $record=$this->recordPayload($row,$kind);
                if(hash_equals($record['fingerprint'],$fingerprint))return $row->id;
                $revision=max($revision,(int)$record['revision']);
            }
            $record=json_encode(['revision'=>$revision+1,'fingerprint'=>$fingerprint,'payload'=>$payload],JSON_THROW_ON_ERROR);
            if($kind==='proposal'){
                $status=BookingProposal::where('project_id',$project->id)->whereKey($id)->value('status');
                return DB::table('booking_proposal_events')->insertGetId(['project_id'=>$project->id,'proposal_id'=>$id,'actor_id'=>$request->user()->id,
                    'action'=>'print_document','old_status'=>$status,'new_status'=>$status,'reason'=>'Print snapshot generated',
                    'print_payload'=>$record,'created_at'=>now()]);
            }
            return DB::table('booking_edit_audits')->insertGetId(['project_id'=>$project->id,'booking_id'=>$id,'user_id'=>$request->user()->id,
                'operation'=>'print_'.$kind,'reason'=>'Print snapshot generated','old_values'=>'[]','new_values'=>$record,
                'created_at'=>now(),'updated_at'=>now()]);
        },3);
        return response()->json(['url'=>route('booking.documents.show',[$kind,$snapshot])]);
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

    public function show(Request $request,string $kind,int $snapshot)
    {
        $project=$this->project($request);
        $this->authorizeKind($request,$kind);
        $row=$this->printRecords($project->id,$kind)->where('id',$snapshot)->first();
        abort_unless($row,404);
        if ($kind==='proposal') {
            $proposal=BookingProposal::where('project_id',$project->id)->findOrFail($row->proposal_id);
            BookingProposalController::requireCustomer($request->user(),(int)$project->id,(int)$proposal->customer_id);
        }
        $record=$this->recordPayload($row,$kind);$payload=$record['payload'];
        abort_unless($payload['kind']===$kind && hash_equals($record['fingerprint'],self::version($payload)),409,'Document integrity check failed.');
        // Legacy prints did not bind the customer identity. Keep them available
        // to booking-only staff, but require an identity-bound snapshot for CRM access.
        if ($kind==='proposal' && $request->user()->can('read lead')) {
            abort_unless((int)($payload['data']['customer_id']??0)===(int)$proposal->customer_id,403,'Generate a customer-bound print snapshot.');
        }
        return response()->view(match($payload['template']??1){3=>$payload['mode']==='data'?'admin.booking.documents.print':'admin.booking.documents.print-v3',2=>'admin.booking.documents.print-v2',default=>'admin.booking.documents.print'},['payload'=>$payload,'revision'=>$record['revision'],'issuedAt'=>$row->created_at,'previewUrl'=>route('booking.documents.preview',[$kind,$kind==='proposal'?$row->proposal_id:$row->booking_id])])
            ->header('Cache-Control','private, no-store');
    }
}
