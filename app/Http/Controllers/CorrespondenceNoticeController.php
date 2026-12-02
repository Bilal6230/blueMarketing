<?php
namespace App\Http\Controllers;

use App\Services\Correspondence\NoticeAudience;
use App\Services\Correspondence\NoticeFinancialAudience;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class CorrespondenceNoticeController extends Controller
{
    private function project():int
    {
        abort_unless(app()->environment('local','testing'),404);
        $id=(int)getSelectedTown();
        abort_unless($id>0&&Project::query()->whereKey($id)->where('is_active',1)->exists(),403);
        abort_unless(auth()->user()&&(auth()->user()->hasRole('superadmin')||(int)auth()->user()->project_id===$id),403);
        return $id;
    }
    public function page()
    {
        $this->project();
        return view('admin.correspondence.notices');
    }
    private function filters(Request $request):array
    {
        $filters=$request->validate([
            'booking_id'=>'nullable|integer|min:1','plot_no'=>'nullable|string|max:100',
            'customer_name'=>'nullable|string|max:150','phone'=>'nullable|string|max:50',
            'plot_size'=>'nullable|string|max:30','from'=>'nullable|date_format:Y-m-d',
            'to'=>'nullable|date_format:Y-m-d','sort'=>['nullable',Rule::in(array_merge(array_keys(NoticeAudience::SORTS),NoticeFinancialAudience::FIELDS))],
            'direction'=>'nullable|in:asc,desc','page'=>'nullable|integer|min:1',
            'per_page'=>'nullable|integer|in:10,25,50,100',
            'min_overdue_days'=>'nullable|integer|min:1|max:36500',
            'mode'=>'nullable|in:all,upcoming,general',
            'upcoming_days'=>'nullable|integer|min:1|max:365',
            'block_name'=>'nullable|string|max:100',
            'evidence_status'=>'nullable|in:Verified,Review required',
            'due_from'=>'nullable|date_format:Y-m-d','due_to'=>'nullable|date_format:Y-m-d',
            ...array_fill_keys(NoticeFinancialAudience::MONEY,'nullable|regex:/^[0-9]{1,12}(\\.[0-9]{1,2})?$/D'),
        ]);
        if(!empty($filters['from'])&&!empty($filters['to'])&&$filters['from']>$filters['to'])
            throw \Illuminate\Validation\ValidationException::withMessages(['to'=>'End date must not precede start date.']);
        if(!empty($filters['due_from'])&&!empty($filters['due_to'])&&$filters['due_from']>$filters['due_to'])
            throw \Illuminate\Validation\ValidationException::withMessages(['due_to'=>'Invalid due date range.']);
        if(($filters['mode']??'all')==='general'){
            foreach(array_merge(NoticeFinancialAudience::MONEY,['min_overdue_days','evidence_status','due_from','due_to']) as $key)if(isset($filters[$key]))throw \Illuminate\Validation\ValidationException::withMessages([$key=>'Financial filters are not applicable to general circulars.']);
        }
        return $filters;
    }
    public function selection(Request $request)
    {
        $project=$this->project();
        $filters=$this->filters($request);
        $input=$request->validate(['booking_ids'=>'required|array|min:1|max:2000','booking_ids.*'=>'required|integer|min:1|distinct']);
        $all=(new NoticeFinancialAudience)->read($project,$filters,now()->toDateString());
        $selected=\App\Services\Correspondence\NoticeRecipientSelection::validate($all,$input['booking_ids'],$filters['mode']??'all');
        return response()->json(['booking_ids'=>array_column($selected,'booking_id'),'count'=>count($selected)])->header('Cache-Control','private, no-store');
    }
    public function variables(Request $request)
    {
        $project=$this->project();$filters=$this->filters($request);
        $input=$request->validate(['booking_ids'=>'required|array|size:1','booking_ids.*'=>'required|integer|min:1','deadline'=>'nullable|date_format:Y-m-d|after_or_equal:today']);
        $today=now()->toDateString();$mode=$filters['mode']??'all';
        $all=(new NoticeFinancialAudience)->read($project,$filters,$today);
        $row=\App\Services\Correspondence\NoticeRecipientSelection::validate($all,$input['booking_ids'],$mode)[0];
        if($mode==='general'){
            $financial=(new NoticeFinancialAudience)->read($project,['booking_id'=>$row['booking_id']],$today);
            if(isset($financial[0]))$row=$financial[0];
        }
        $values=(new \App\Services\Correspondence\NoticeVariables)->read($project,$row,$mode,$today,$input['deadline']??null);
        // Report-only comparison: never pass these values to issuance or verified selection.
        $comparison=null;
        if($row['evidence_status']!=='Verified'){
            $booking=\Illuminate\Support\Facades\DB::table('bookings')->where('project_id',$project)->where('id',$row['booking_id'])->first();
            $ledger=\Illuminate\Support\Facades\DB::table('customer_ledger')->where('project_id',$project)->where('customer_id',$booking->customer_id)->where('plot_id',$booking->plot_id)->where('transaction_type','PPR')->where('is_active',1)->whereDate('date','<=',$today);
            $paid=bcsub((string)(clone $ledger)->sum('amount_out'),(string)(clone $ledger)->sum('amount_in'),2);
            $schedule=\Illuminate\Support\Facades\DB::table('booking_details')->where('booking_id',$booking->id)->whereNull('deleted_at');
            $due=(string)(clone $schedule)->whereDate('due_date','<=',$today)->sum('amount');
            $next=(clone $schedule)->whereDate('due_date','>',$today)->orderBy('due_date')->value('due_date');
            $fmt=fn($v)=>number_format((float)$v,2,'.',',');
            $comparison=['Total_Amount'=>$fmt($booking->total_price),'Paid_Amount'=>$fmt($paid),'Short_Amount'=>$fmt(max(0,(float)bcsub($due,$paid,2))),'Due_Date'=>$input['deadline']??($next?substr((string)$next,0,10):null)];
        }
        return response()->json(['report_only'=>$comparison,'values'=>$values,'evidence_status'=>$row['evidence_status'],'evidence_reason'=>$row['evidence_reason']??null,'missing'=>array_keys(array_filter($values,fn($v)=>$v===null))])->header('Cache-Control','private, no-store');
    }
    public function compose(Request $request)
    {
        $project=$this->project();$filters=$this->filters($request);
        $v=$request->validate(['booking_ids'=>'required|array|min:1|max:150','booking_ids.*'=>'required|integer|min:1|distinct','body_html'=>'required|string|max:250000','subject'=>'required|string|max:250','deadline'=>'nullable|date_format:Y-m-d|after_or_equal:today','request_key'=>'required|uuid','issue'=>'required|boolean']);
        $mode=$filters['mode']??'all';$today=now()->toDateString();
        try{
            $body=\App\Services\Correspondence\TemplateContent::sanitize($v['body_html']);
            \App\Services\Correspondence\TemplateContent::validateTags($body);
            if(trim(strip_tags($body))==='')throw new \InvalidArgumentException('Empty notice.');
        }catch(\InvalidArgumentException $e){throw \Illuminate\Validation\ValidationException::withMessages(['body_html'=>$e->getMessage()]);}
        $hash=hash('sha256',json_encode([$project,$mode,$v['booking_ids'],$body,$v['subject'],$v['deadline']??null],JSON_THROW_ON_ERROR));
        return \Illuminate\Support\Facades\DB::transaction(function()use($project,$filters,$v,$mode,$today,$body,$hash){
            $db=\Illuminate\Support\Facades\DB::class;
            if($v['issue'])$db::table('projects')->orderBy('id')->lockForUpdate()->firstOrFail();
            $ids=array_map('intval',$v['booking_ids']);
            $keys=array_map(fn($id)=>hash('sha256',$v['request_key'].':'.$id),$ids);
            if($v['issue']){
                $existing=$db::table('correspondence_letters')->where('project_id',$project)->whereIn('notice_request_key',$keys)->get();
                if($existing->isNotEmpty()){
                    abort_unless($existing->count()===count($ids)&&$existing->every(fn($r)=> (json_decode($r->notice_data,true)['request_hash']??null)===$hash),409,'Request key conflict.');
                    return response()->json(['records'=>$existing->map(fn($r)=>['id'=>$r->id,'serial'=>$r->serial,'booking_id'=>$r->notice_booking_id,'html'=>$r->body_html])->values(),'replayed'=>true])->header('Cache-Control','private, no-store');
                }
            }
            $rows=\App\Services\Correspondence\NoticeRecipientSelection::validate((new NoticeFinancialAudience)->read($project,$filters,$today),$ids,$mode);
            $docs=[];$year=(int)substr($today,0,4);
            $seq=$v['issue']?(int)$db::table('correspondence_letters')->where('serial_year',$year)->max('serial_sequence'):0;
            foreach($rows as $i=>$row){
                if($mode==='general'){
                    $financial=(new NoticeFinancialAudience)->read($project,['booking_id'=>$row['booking_id']],$today);
                    if(isset($financial[0]))$row=$financial[0];
                }
                $values=(new \App\Services\Correspondence\NoticeVariables)->read($project,$row,$mode,$today,$v['deadline']??null);
                $serial=$v['issue']?'NTC-'.substr(\App\Services\Correspondence\LetterRules::serial($year,++$seq),4):'PREVIEW — NOT ISSUED';
                $values['Notice_No']=$serial;
                $html=\App\Services\Correspondence\NoticeVariables::render($body,$values,!$v['issue']);
                $docs[]=['row'=>$row,'values'=>$values,'serial'=>$serial,'html'=>$html,'sequence'=>$seq];
            }
            if(!$v['issue'])return response()->json(['documents'=>array_map(fn($d)=>['booking_id'=>$d['row']['booking_id'],'html'=>$d['html']],$docs)])->header('Cache-Control','private, no-store');
            $records=[];
            foreach($docs as $i=>$d){
                $values=$d['values'];$row=$d['row'];
                $id=$db::table('correspondence_letters')->insertGetId([
                    'project_id'=>$project,'notice_booking_id'=>$row['booking_id'],'notice_request_key'=>$keys[$i],
                    'notice_data'=>json_encode(['request_hash'=>$hash,'mode'=>$mode,'variables'=>$values,'financial'=>$row],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
                    'category'=>$mode==='general'?'General Circular':'Payment Notice','recipient'=>$values['Customer_Name'],'contact'=>$values['Phone_No'],'address'=>$values['Address'],'subject'=>$v['subject'],'issue_date'=>$today,'body_html'=>$d['html'],
                    'layout'=>json_encode(['size'=>'a4','top'=>25,'right'=>20,'bottom'=>25,'left'=>20,'font'=>12,'line'=>1.6,'serial'=>true,'date'=>true,'qr'=>false],JSON_THROW_ON_ERROR),
                    'serial'=>$d['serial'],'serial_year'=>$year,'serial_sequence'=>$d['sequence'],'status'=>'Generated',
                    'events'=>json_encode([['action'=>'Generated','user_id'=>auth()->id(),'created_at'=>now()->toDateTimeString()]],JSON_THROW_ON_ERROR),
                    'created_by'=>auth()->id(),'updated_by'=>auth()->id(),'created_at'=>now(),'updated_at'=>now()
                ]);
                $records[]=['id'=>$id,'serial'=>$d['serial'],'booking_id'=>$row['booking_id'],'html'=>$d['html']];
            }
            return response()->json(['records'=>$records,'replayed'=>false],201)->header('Cache-Control','private, no-store');
        });
    }
    public function register()
    {
        $this->project();return view('admin.correspondence.notice-register');
    }
    public function plotHistory(int $plot)
    {
        $project=$this->project();
        \App\Services\Correspondence\NoticeDispatch::plotQuery($project,$plot);
        $plotName=\Illuminate\Support\Facades\DB::table('plots')->where('project_id',$project)->where('id',$plot)->value('name');
        return view('admin.correspondence.notice-register',['historyPlot'=>$plot,'historyPlotName'=>$plotName]);
    }
    public function records(Request $request)
    {
        $project=$this->project();
        $v=$request->validate(['plot_id'=>'nullable|integer|min:1']);
        abort_unless(auth()->user()->can(isset($v['plot_id'])?'correspondence notice history':'correspondence notice view'),403);
        $q=isset($v['plot_id'])?\App\Services\Correspondence\NoticeDispatch::plotQuery($project,(int)$v['plot_id']):\App\Services\Correspondence\NoticeDispatch::query($project);
        return response()->json($q->orderByDesc('id')->paginate(100,['id','serial','notice_booking_id','recipient','subject','category','issue_date','status','courier','tracking','notice_data','snapshot'])->through(function($row){
            $data=json_decode($row->notice_data,true,512,JSON_THROW_ON_ERROR);
            $row->plot_no=$data['variables']['Plot_No']??null;
            foreach(['Total_Amount','Paid_Amount','Short_Amount','Due_Date','Total_Fine'] as $tag)$row->{$tag}=$data['variables'][$tag]??null;
            unset($row->notice_data);return $row;
        }))->header('Cache-Control','private, no-store');
    }
    public function record(int $id)
    {
        $row=\App\Services\Correspondence\NoticeDispatch::query($this->project())->where('id',$id)->first();abort_unless($row,404);
        $row->events=json_decode($row->events??'[]',true,512,JSON_THROW_ON_ERROR);
        $row->notice_data=json_decode($row->notice_data,true,512,JSON_THROW_ON_ERROR);
        $row->layout=json_decode($row->layout,true,512,JSON_THROW_ON_ERROR);
        $row->body_html=\App\Services\Correspondence\TemplateContent::sanitize($row->body_html);
        unset($row->notice_request_key,$row->verification_hash);
        return response()->json($row)->header('Cache-Control','private, no-store');
    }
    public function updateDispatchStatus(Request $request,int $id)
    {
        $project=$this->project();
        $v=$request->validate(['status'=>'required|in:Printed,Dispatched,Delivered','method'=>'nullable|in:Hand,Courier','courier'=>'nullable|string|max:100','tracking'=>'nullable|string|max:100','note'=>'nullable|string|max:500']);
        \App\Services\Correspondence\NoticeDispatch::change($project,$id,$v,(int)auth()->id());
        return response()->json(['ok'=>true]);
    }
    public function recordPdf(int $id,string $snapshot)
    {
        $project=$this->project();
        $row=\App\Services\Correspondence\NoticeDispatch::query($project)->where('id',$id)->first();abort_unless($row,404);
        $events=json_decode($row->events??'[]',true,512,JSON_THROW_ON_ERROR);
        abort_unless(collect($events)->contains(fn($event)=>($event['action']??null)==='PDF created'&&($event['details']['snapshot']??null)===$snapshot),404);
        try{$pdf=\App\Services\Correspondence\PrintSnapshot::read($project,$snapshot);}catch(\Throwable $e){report($e);abort(404,'Saved PDF unavailable.');}
        return response($pdf,200,['Content-Type'=>'application/pdf','Content-Disposition'=>'inline; filename="notice.pdf"','Cache-Control'=>'private, no-store']);
    }
    public function printBatch(Request $request,\App\Services\Correspondence\PdfRenderer $renderer)
    {
        $project=$this->project();
        $v=$request->validate(['ids'=>'required|array|min:1|max:150','ids.*'=>'required|integer|min:1|distinct','layout'=>'required|array','preview'=>'required|boolean']);
        try{
            $layout=\App\Services\Correspondence\PrintLayout::normalize($v['layout']);
            $rows=\App\Services\Correspondence\NoticePrintBatch::rows($project,$v['ids']);
            $html=\App\Services\Correspondence\PrintLayout::html($layout,\App\Services\Correspondence\NoticePrintBatch::documents($project,$rows,$layout));
            if($v['preview'])return response()->json(['html'=>$html])->header('Cache-Control','private, no-store');
            $pdf=$renderer->render($html);
            $snapshot=\App\Services\Correspondence\PrintSnapshot::save($project,$pdf,$layout,$html);
            try{\App\Services\Correspondence\NoticeDispatch::attachPdf($project,$v['ids'],$snapshot,$layout,(int)auth()->id());}
            catch(\Throwable $e){
                // Preserve snapshots if transaction outcome is uncertain.
                try{if(!\App\Services\Correspondence\NoticeDispatch::query($project)->whereIn('id',$v['ids'])->where('events','like','%'.$snapshot.'%')->exists())\App\Services\Correspondence\PrintSnapshot::discard($project,$snapshot);}catch(\Throwable $cleanup){report($cleanup);}
                throw $e;
            }
            return response()->json(['url'=>route('correspondence.notices.recordPdf',['id'=>$v['ids'][0],'snapshot'=>$snapshot]),'snapshot'=>$snapshot,'count'=>count($rows)])->header('Cache-Control','private, no-store');
        }catch(\InvalidArgumentException $e){
            throw \Illuminate\Validation\ValidationException::withMessages(['layout'=>$e->getMessage()]);
        }catch(\RuntimeException $e){
            report($e);
            return response()->json(['message'=>'Notice PDF rendering or storage failed. Generated notices are unchanged; retry after checking the renderer log.'],503);
        }
    }
    public function audience(Request $request,NoticeAudience $audience)
    {
        $project=$this->project();$filters=$this->filters($request);
        $today=now()->toDateString();
        $all=(new NoticeFinancialAudience)->read($project,$filters,$today);
        $page=(int)($filters['page']??1);$per=(int)($filters['per_page']??25);
        $rows=new LengthAwarePaginator(array_slice($all,($page-1)*$per,$per),count($all),$per,$page);
        $result=$rows->toArray()+['selectable_ids'=>\App\Services\Correspondence\NoticeRecipientSelection::ids($all,$filters['mode']??'all'),'as_of'=>$today,'blocks'=>array_values(array_unique(\App\Services\Correspondence\NoticeBlockMap::read($project))),'upcoming_days'=>(int)($filters['upcoming_days']??7)];
        return response()->json($result)->header('Cache-Control','private, no-store');
    }
}
