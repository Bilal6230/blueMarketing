<?php
namespace App\Http\Controllers;

use App\Services\Finance\FinancialAmountColumns;

use App\Services\Correspondence\NoticeAudience;
use App\Services\Correspondence\NoticeRequest;
use App\Services\Correspondence\NoticeFinancialAudience;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Models\Project;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class CorrespondenceNoticeController extends Controller
{
    private function project():int
    {
        abort_unless(config('correspondence.enabled'),404);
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
    public function cancellation(int $booking,Request $request,\App\Services\Correspondence\CancellationNotice $service)
    {
        $project=$this->project();$v=$request->validate(['language'=>'nullable|in:en,ur']);
        $language=$v['language']??'en';$row=$service->booking($project,$booking);
        return view('admin.correspondence.cancellation-notice',['booking'=>$row,'language'=>$language,'html'=>$service->html($row,$language,'PREVIEW — NOT ISSUED')]);
    }
    public function generateCancellation(int $booking,Request $request,\App\Services\Correspondence\CancellationNotice $service)
    {
        $project=$this->project();$v=$request->validate(['language'=>'required|in:en,ur','confirmed'=>'accepted']);
        $id=$service->generate($project,$booking,$v['language'],(int)auth()->id());
        return response()->json(['id'=>$id],201);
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
            $paid=bcsub((string)(clone $ledger)->sum(FinancialAmountColumns::columns('customer_ledger',true)['credit']),(string)(clone $ledger)->sum(FinancialAmountColumns::columns('customer_ledger',true)['debit']),2);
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
        $v=$request->validate(['booking_ids'=>'required|array|min:1|max:150','booking_ids.*'=>'required|integer|min:1|distinct','body_html'=>'required|string|max:250000','category'=>'sometimes|required|string|max:50','subject'=>'required|string|max:250','deadline'=>'nullable|date_format:Y-m-d|after_or_equal:today','request_key'=>'required|uuid','issue'=>'required|boolean']);
        $mode=$filters['mode']??'all';$today=now()->toDateString();
        $category=NoticeRequest::category($mode,$v['category']??null);
        try{
            $body=\App\Services\Correspondence\TemplateContent::sanitize($v['body_html']);
            \App\Services\Correspondence\TemplateContent::validateTags($body);
            if(trim(strip_tags($body))==='')throw new \InvalidArgumentException('Empty notice.');
        }catch(\InvalidArgumentException $e){throw \Illuminate\Validation\ValidationException::withMessages(['body_html'=>$e->getMessage()]);}
        $hash=NoticeRequest::payloadHash($project,$mode,$v['booking_ids'],$body,$v['subject'],$v['deadline']??null,$category);
        return \Illuminate\Support\Facades\DB::transaction(function()use($project,$filters,$v,$mode,$today,$body,$hash,$category){
            $db=\Illuminate\Support\Facades\DB::class;
            if($v['issue'])NoticeRequest::lockSequence();
            $ids=array_map('intval',$v['booking_ids']);
            $keys=NoticeRequest::keys($v['request_key'],$ids);
            if($v['issue']){
                $existing=NoticeRequest::replay($project,$v['request_key'],$ids,$hash);
                if($existing!==null)return response()->json(['records'=>$existing,'replayed'=>true])->header('Cache-Control','private, no-store');
            }
            $rows=\App\Services\Correspondence\NoticeRecipientSelection::validate((new NoticeFinancialAudience)->read($project,$filters+['selected_booking_ids'=>$ids],$today),$ids,$mode);
            $docs=[];$bytes=0;$year=(int)substr($today,0,4);
            $generalFinancial=$mode==='general'?collect((new NoticeFinancialAudience)->read($project,['selected_booking_ids'=>$ids],$today))->keyBy('booking_id'):collect();
            $seq=$v['issue']?NoticeRequest::lastSequence($year):0;
            foreach($rows as $i=>$row){
                if($mode==='general'){
                    $row=$generalFinancial->get($row['booking_id'],$row);
                }
                $recipient=(new \App\Services\Correspondence\NoticeVariables)->readRecipient($project,$row,$mode,$today,$v['deadline']??null,(bool)$v['issue']);
                $values=$recipient['values'];
                $serial=$v['issue']?'NTC-'.substr(\App\Services\Correspondence\LetterRules::serial($year,++$seq),4):'PREVIEW — NOT ISSUED';
                $values['Notice_No']=$serial;
                $html=\App\Services\Correspondence\NoticeVariables::render($body,$values,!$v['issue']);
                $bytes+=strlen($html);
                if($bytes>10000000)throw \Illuminate\Validation\ValidationException::withMessages(['booking_ids'=>'Batch content exceeds 10 MB. Select fewer recipients.']);
                $docs[]=['row'=>$row,'values'=>$values,'serial'=>$serial,'html'=>$html,'sequence'=>$seq,'customer_id'=>$recipient['customer_id'],'recipient_email'=>$recipient['email']??null];
            }
            if(!$v['issue'])return response()->json(['documents'=>array_map(fn($d)=>['booking_id'=>$d['row']['booking_id'],'html'=>$d['html']],$docs)])->header('Cache-Control','private, no-store');
            $records=[];
            foreach($docs as $i=>$d){
                $values=$d['values'];$row=$d['row'];
                $id=$db::table('correspondence_letters')->insertGetId([
                    'project_id'=>$project,'notice_booking_id'=>$row['booking_id'],'notice_request_key'=>$keys[$i],
                    'notice_data'=>json_encode(['request_uuid'=>$v['request_key'],'request_hash'=>$hash,'recipient_email'=>$d['recipient_email'],'mode'=>$mode,'variables'=>$values,'financial'=>$row,'recipient_identity'=>['customer_id'=>$d['customer_id'],'booking_id'=>(int)$row['booking_id'],'plot_id'=>(int)$row['plot_id']]],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),
                    'category'=>$category,'recipient'=>$values['Customer_Name'],'contact'=>$values['Phone_No'],'address'=>$values['Address'],'subject'=>$v['subject'],'issue_date'=>$today,'body_html'=>$d['html'],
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
        return response()->json(\App\Services\Correspondence\RegisterPage::read($q,$request,true))->header('Cache-Control','private, no-store');
    }
    public function record(int $id)
    {
        $row=\App\Services\Correspondence\NoticeDispatch::query($this->project())->where('id',$id)->first();abort_unless($row,404);
        $row->events=\App\Services\Correspondence\RegisterMetadata::publicEvents(json_decode($row->events??'[]',true,512,JSON_THROW_ON_ERROR));
        $row->notice_data=json_decode($row->notice_data,true,512,JSON_THROW_ON_ERROR);
        $row->layout=json_decode($row->layout,true,512,JSON_THROW_ON_ERROR);
        $row->body_html=\App\Services\Correspondence\TemplateContent::sanitize($row->body_html);
        unset($row->notice_request_key,$row->verification_hash,$row->notice_data['request_uuid'],$row->notice_data['request_hash']);
        return response()->json($row)->header('Cache-Control','private, no-store');
    }
    public function updateDispatchStatus(Request $request,int $id)
    {
        $project=$this->project();
        $v=$request->validate(['status'=>'required|in:Printed,Dispatched,Delivered','method'=>'nullable|in:Hand,Courier','courier'=>'nullable|string|max:100','tracking'=>'nullable|string|max:100','note'=>'nullable|string|max:500','delivery_date'=>'required_if:status,Delivered|nullable|date_format:Y-m-d|before_or_equal:today','proof'=>'nullable|array|max:3','proof.*.name'=>'required|string|max:250','proof.*.content'=>'required|string|max:2796204']);
        \App\Services\Correspondence\NoticeDispatch::change($project,$id,$v,(int)auth()->id());
        return response()->json(['ok'=>true]);
    }
    public function electronicReview(int $id,\App\Services\Correspondence\NoticeElectronicDelivery $service)
    {
        return response()->json($service->review($this->project(),$id))->header('Cache-Control','private, no-store');
    }
    public function electronicSend(Request $request,int $id,\App\Services\Correspondence\NoticeElectronicDelivery $service)
    {
        $v=$request->validate(['channel'=>'required|in:email,sms','expected_recipient'=>'required|string|max:254','confirmed'=>'accepted']);
        return response()->json($service->send($this->project(),$id,$v['channel'],$v['expected_recipient'],(int)auth()->id()))->header('Cache-Control','private, no-store');
    }
    public function attachment(int $id,string $attachment)
    {
        $row=\App\Services\Correspondence\NoticeDispatch::query($this->project())->where('id',$id)->first();
        abort_unless($row,404);
        return \App\Services\Correspondence\RegisterMetadata::download($row,$attachment);
    }
    private function whatsappProject(): int
    {
        $project = $this->project();
        abort_unless(\App\Services\Communication\WhatsAppAccess::allows(auth()->user(), $project,
            'correspondence notice dispatch', 'correspondence notice print'), 403,
            'WhatsApp requires active project access and dispatch and print permissions.');
        return $project;
    }

    private function whatsappResponse(callable $action)
    {
        try {
            return $action();
        } catch (\DomainException $e) {
            $messages = [
                'WHATSAPP_NOTICE_NOT_ISSUED' => 'Notice has no verified historical recipient identity.',
                'WHATSAPP_MANUAL_NOT_ELIGIBLE' => 'WhatsApp is disabled, consent is missing or the recipient is no longer eligible.',
                'WHATSAPP_SNAPSHOT_UNAVAILABLE' => 'Create a valid individual private PDF first.',
                'WHATSAPP_MANUAL_NOT_PREPARED' => 'Notice is already opened or confirmed. Do not resend.',
                'WHATSAPP_MANUAL_NOT_OPENED' => 'Open the prepared notice first.',
                'WHATSAPP_CONSENT_EVIDENCE_CONFLICT' => 'This evidence reference was already used for a different decision.',
                'WHATSAPP_CONSENT_PHONE_MISMATCH' => 'The current customer phone differs from the issued notice.',
            ];
            return response()->json(['message' => $messages[$e->getMessage()] ?? 'WhatsApp action is not eligible. Review the notice and consent.'], 409)
                ->header('Cache-Control', 'private, no-store');
        }
    }

    public function whatsappState(int $id)
    {
        $project = $this->whatsappProject();
        $notice = \App\Services\Correspondence\NoticeDispatch::query($project)->where('id', $id)->first();
        abort_unless($notice, 404);
        if (! \Illuminate\Support\Facades\Schema::hasTable('whatsapp_outbox')
            || ! \Illuminate\Support\Facades\Schema::hasTable('whatsapp_consent_events')) {
            return response()->json(['message' => 'WhatsApp database setup is incomplete. Ask an administrator to check the outbox and consent migrations.'], 503)
                ->header('Cache-Control', 'private, no-store');
        }
        $row = \Illuminate\Support\Facades\DB::table('whatsapp_outbox')->where('project_id', $project)
            ->where('source_type', 'correspondence_notice')->where('source_id', $id)->first();
        $meta = $row ? \App\Services\Communication\WhatsAppOutbox::metadata($row) : [];
        return response()->json([
            'status' => $row->status ?? null,
            'own_open' => ($meta['manual_opened_by'] ?? null) === (int) auth()->id(),
            'has_identity' => app(\App\Services\Communication\WhatsAppService::class)->noticeIdentity($notice) !== null,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function whatsappPrepare(Request $request)
    {
        $project = $this->whatsappProject();
        $v = $request->validate(['ids' => 'required|array|min:1|max:150', 'ids.*' => 'required|integer|min:1|distinct']);
        return $this->whatsappResponse(function () use ($project, $v) {
            $result = app(\App\Services\Communication\WhatsAppNoticeBatch::class)->prepare($project,
                array_map('intval', $v['ids']), (int) auth()->id());
            return response()->json(['count' => count($result)])->header('Cache-Control', 'private, no-store');
        });
    }

    private function whatsappIntent(int $project, int $notice): int
    {
        $id = \Illuminate\Support\Facades\DB::table('whatsapp_outbox')->where('project_id', $project)
            ->where('source_type', 'correspondence_notice')->where('source_id', $notice)->value('id');
        abort_unless($id, 404);
        return (int) $id;
    }

    public function whatsappOpen(int $id)
    {
        $project = $this->whatsappProject();
        return $this->whatsappResponse(fn () => response()->json(['url' =>
            app(\App\Services\Communication\WhatsAppManualDispatch::class)->open($project,
                $this->whatsappIntent($project, $id), (int) auth()->id())])->header('Cache-Control', 'private, no-store'));
    }

    public function whatsappPdf(int $id)
    {
        $project = $this->whatsappProject();
        return $this->whatsappResponse(fn () => response(
            app(\App\Services\Communication\WhatsAppManualDispatch::class)->pdf($project,
                $this->whatsappIntent($project, $id), (int) auth()->id()), 200,
            ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="notice.pdf"',
                'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']));
    }

    public function whatsappConfirm(Request $request, int $id)
    {
        $project = $this->whatsappProject();
        $request->validate(['attested' => 'required|accepted']);
        return $this->whatsappResponse(function () use ($project, $id) {
            app(\App\Services\Communication\WhatsAppManualDispatch::class)->confirmSent($project,
                $this->whatsappIntent($project, $id), (int) auth()->id(), true);
            return response()->json(['ok' => true])->header('Cache-Control', 'private, no-store');
        });
    }

    public function whatsappConsent(Request $request, int $id)
    {
        $project = $this->whatsappProject();
        abort_unless(auth()->user()->can('update lead'), 403);
        $v = $request->validate(['decision' => 'required|in:opt_in,opt_out',
            'evidence' => 'required|string|max:120|regex:/^[A-Za-z0-9][A-Za-z0-9_.:-]{0,119}$/D',
            'attested' => 'required|accepted']);
        return $this->whatsappResponse(function () use ($project, $id, $v) {
            \Illuminate\Support\Facades\DB::transaction(function () use ($project, $id, $v) {
                $db = \Illuminate\Support\Facades\DB::class;
                $active = $db::table('projects')->where('id', $project)->where('is_active', 1)->whereNull('deleted_at')->lockForUpdate()->first();
                abort_unless($active, 403);
                $notice = \App\Services\Correspondence\NoticeDispatch::query($project)->where('id', $id)->lockForUpdate()->first();
                abort_unless($notice, 404);
                $service = app(\App\Services\Communication\WhatsAppService::class);
                $identity = $service->noticeIdentity($notice);
                if ($identity === null) throw new \DomainException('WHATSAPP_NOTICE_NOT_ISSUED');
                $optIn = $v['decision'] === 'opt_in';
                if ($optIn) {
                    $booking = $db::table('bookings')->where('project_id', $project)->where('id', $identity['booking_id'])
                        ->where('customer_id', $identity['customer_id'])->where('plot_id', $identity['plot_id'])
                        ->where('status', 'active')->where('cancel_status', '0')->whereNull('deleted_at')
                        ->where(fn ($q) => $q->whereNull('lifecycle_status')->orWhere('lifecycle_status', 'approved'))
                        ->lockForUpdate()->first();
                    if (! $booking) throw new \DomainException('WHATSAPP_MANUAL_NOT_ELIGIBLE');
                }
                // Operator attests to independently verified evidence; never infer consent from a phone or notice.
                $service->recordConsent($project, $identity['customer_id'], (int) auth()->id(), $optIn,
                    $v['evidence'], $optIn ? (string) $notice->contact : null);
            }, 3);
            return response()->json(['ok' => true])->header('Cache-Control', 'private, no-store');
        });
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
