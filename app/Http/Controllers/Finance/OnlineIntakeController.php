<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\ProjectHeadSubhead;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class OnlineIntakeController extends Controller
{
    private function project(): int
    {
        $project=(int)getSelectedTown();
        abort_unless($project>0 && DB::table('projects')->where('id',$project)->exists(),403);
        return $project;
    }

    private function ready(): void
    {
        abort_unless(Schema::hasTable('finance_online_intakes'),409,
            'Online transaction migration has not been applied on this database.');
    }

    public function index()
    {
        $this->ready();
        $project=$this->project();
        $mappings=ProjectHeadSubhead::availableForPosting()
            ->with(['headAccounting:id,name','subheadAccounting:id,name'])
            ->where('project_id',$project)
            ->orderBy('head_accounting_id')->orderBy('subhead_accounting_id')->get()
            ->map(fn($entry)=>[
                'id'=>(int)$entry->id,
                'head_id'=>(int)$entry->head_accounting_id,
                'head_name'=>(string)($entry->headAccounting?->name ?? ''),
                'child_id'=>(int)$entry->subhead_accounting_id,
                'child_name'=>(string)($entry->subheadAccounting?->name ?? ''),
            ]);
        $heads=$mappings->unique('head_id')->values();
        $receivingBanks=app(\App\Services\Finance\OnlineReceivingBank::class)->options($project);
        return view('admin.finance.online.intake',compact('mappings','heads','receivingBanks'));
    }

    public function data(Request $request)
    {
        $this->ready();
        $project=$this->project();
        $input=$request->validate([
            'from'=>['nullable','date_format:Y-m-d'],
            'to'=>['nullable','date_format:Y-m-d','after_or_equal:from'],
            'type'=>['nullable',Rule::in(['receipt','payment'])],
            'status'=>['nullable',Rule::in(['pending','confirmed','rejected','withdrawn'])],
            'sort_column'=>['nullable',Rule::in(['transaction_date','reference','type','sending_bank','receiving_bank','sender_name','purpose','amount','status','voucher_status'])],
            'sort_direction'=>['nullable',Rule::in(['asc','desc'])],
            'link_status'=>['nullable',Rule::in(['linked','unlinked'])],
            'account_mapping_id'=>['nullable','integer',Rule::exists('project_head_subheads','id')->where('project_id',$project)],
            'search'=>['nullable','string','max:150'],
            'column_transaction_date'=>['nullable','date_format:Y-m-d'],
            'column_choices' => ['nullable', 'array:type,status,voucher_status'],
            'column_choices.type' => ['nullable', 'string', 'max:200', 'regex:/^(?:none|(?:receipt|payment)(?:,(?:receipt|payment))*)$/D'],
            'column_choices.status' => ['nullable', 'string', 'max:200', 'regex:/^(?:none|(?:pending|confirmed|rejected|withdrawn)(?:,(?:pending|confirmed|rejected|withdrawn))*)$/D'],
            'column_choices.voucher_status' => ['nullable', 'string', 'max:200', 'regex:/^(?:none|(?:pending|partial|completed|not_ready)(?:,(?:pending|partial|completed|not_ready))*)$/D'],
            'column_date_from'=>['nullable','date_format:Y-m-d'],
            'column_date_to'=>['nullable','date_format:Y-m-d'],
            'column_reference'=>['nullable','string','max:120'],
            'column_type'=>['nullable',Rule::in(['receipt','payment'])],
            'column_sending_bank'=>['nullable','string','max:150'],
            'column_receiving_bank'=>['nullable','string','max:150'],
            'column_party'=>['nullable','string','max:150'],
            'column_purpose'=>['nullable','string','max:150'],
            'column_amount'=>['nullable','numeric','decimal:0,2','min:0'],
            'column_status'=>['nullable',Rule::in(['pending','confirmed','rejected','withdrawn'])],
            'column_voucher_status'=>['nullable',Rule::in(['pending','partial','completed'])],
            'per_page'=>['nullable','integer','in:10,25,50,100'],
            'page'=>['nullable','integer','min:1'],
        ]);
        $query=DB::table('finance_online_intakes')->where('project_id',$project);
        if(!empty($input['from']))$query->whereDate('transaction_date','>=',$input['from']);
        if(!empty($input['to']))$query->whereDate('transaction_date','<=',$input['to']);
        if(!empty($input['type']))$query->where('type',$input['type']);
        if(!empty($input['status']))$query->where('status',$input['status']);
        if(!empty($input['account_mapping_id']))$query->where('account_mapping_id',(int)$input['account_mapping_id']);
        if(!empty($input['search'])){
            $search='%'.$input['search'].'%';
            $query->where(function($q)use($search){
                $q->where('reference','like',$search)
                  ->orWhere('sending_bank','like',$search)
                  ->orWhere('receiving_bank','like',$search)
                  ->orWhere('sender_name','like',$search)
                  ->orWhere('receiver_name','like',$search)
                  ->orWhere('purpose','like',$search);
            });
        }
        // Column filters must apply in SQL before pagination (not only to visible rows).
        if(!empty($input['column_date_from']))$query->whereDate('transaction_date','>=',$input['column_date_from']);
        if(!empty($input['column_date_to']))$query->whereDate('transaction_date','<=',$input['column_date_to']);
        if(!empty($input['column_transaction_date'])) {
            $query->whereDate('transaction_date',$input['column_transaction_date']);
        }
        foreach(['reference','sending_bank','receiving_bank','purpose'] as $column) {
            $key='column_'.$column;
            if(isset($input[$key]) && $input[$key]!=='') {
                $query->where($column,'like','%'.$input[$key].'%');
            }
        }
        if(!empty($input['column_type'])) $query->where('type',$input['column_type']);
        if(!empty($input['column_status'])) $query->where('status',$input['column_status']);
        if(isset($input['column_amount']) && $input['column_amount']!=='') {
            $query->where('amount',$input['column_amount']);
        }
        if(!empty($input['column_party'])) {
            $party='%'.$input['column_party'].'%';
            $query->where(function($q)use($party){
                $q->where('sender_name','like',$party)
                  ->orWhere('receiver_name','like',$party);
            });
        }
        // Source linkage includes historical released/voided allocations for audit traceability.
        $linksReady=Schema::hasTable('finance_bank_voucher_allocations');
        if(!empty($input['link_status'])){
            if(!$linksReady && $input['link_status']==='linked'){
                $query->whereRaw('1 = 0');
            }elseif($linksReady){
                $method=$input['link_status']==='linked'?'whereExists':'whereNotExists';
                $query->{$method}(function($sub)use($project){
                    $sub->selectRaw('1')->from('finance_bank_voucher_allocations as a')
                        ->where('a.project_id',$project)->where('a.source_method','online')
                        ->whereColumn('a.source_id','finance_online_intakes.id');
                });
            }
        }
        if (!empty($input['column_voucher_status'])) {
            app(\App\Services\Finance\BankSourceVoucherCompletion::class)->filterByStatus(
                $query, $project, 'online', $input['column_voucher_status'],
                'status', 'amount', 'id'
            );
        }
        // Shared heading checkbox filters apply to the entire authorized result before KPIs and pagination.
        foreach (['type' => 'type', 'status' => 'status'] as $field => $column) {
            $selection = $input['column_choices'][$field] ?? null;
            if ($selection === 'none') {
                $query->whereRaw('1 = 0');
            } elseif ($selection) {
                $query->whereIn($column, explode(',', $selection));
            }
        }
        $selection = $input['column_choices']['voucher_status'] ?? null;
        if ($selection === 'none') {
            $query->whereRaw('1 = 0');
        } elseif ($selection) {
            $completion = app(\App\Services\Finance\BankSourceVoucherCompletion::class);
            $base = clone $query;
            $query->where(function ($group) use ($selection, $completion, $base, $project) {
                foreach (array_unique(explode(',', $selection)) as $status) {
                    $matching = clone $base;
                    if ($status === 'not_ready') {
                        $matching->where('status', '<>', 'confirmed');
                    } else {
                        $completion->filterByStatus($matching, $project, 'online', $status, 'status', 'amount', 'id');
                    }
                    $group->orWhereIn('id', $matching->select('id'));
                }
            });
        }
        // Phase 09.2: aggregate the complete filtered selected-project result before pagination.
        // This is a read-only source summary; it must never imply accounting was posted.
        $summaryRows=(clone $query)->select('status','type')
            ->selectRaw('COUNT(*) as record_count, COALESCE(SUM(amount),0) as total_amount')
            ->groupBy('status','type')->get();
        $summary=['count'=>0,'amount'=>0,'confirmed_count'=>0,'confirmed_amount'=>0,
            'pending_count'=>0,'pending_amount'=>0,'receipt_count'=>0,'receipt_amount'=>0,
            'payment_count'=>0,'payment_amount'=>0];
        foreach($summaryRows as $item){
            $count=(int)$item->record_count;
            $amount=(float)$item->total_amount;
            $summary['count']+=$count;
            $summary['amount']+=$amount;
            if($item->status==='confirmed'){
                $summary['confirmed_count']+=$count;
                $summary['confirmed_amount']+=$amount;
            }elseif($item->status==='pending'){
                $summary['pending_count']+=$count;
                $summary['pending_amount']+=$amount;
            }
            if($item->type==='receipt'){
                $summary['receipt_count']+=$count;
                $summary['receipt_amount']+=$amount;
            }elseif($item->type==='payment'){
                $summary['payment_count']+=$count;
                $summary['payment_amount']+=$amount;
            }
        }
        // Voucher completion is independent from the bank confirmation status.
        $voucherCompletion = app(\App\Services\Finance\BankSourceVoucherCompletion::class);
        $summary = array_merge($summary, $voucherCompletion->incompleteSummary(
            $query, $project, 'online', 'status', 'amount', 'id'
        ));
        $sort=$input['sort_column']??'id';
        $direction=$input['sort_direction']??'desc';
        if ($sort === 'voucher_status') {
            $voucherCompletion->orderByStatus($query, $project, 'online', $direction, 'status', 'amount', 'finance_online_intakes.id');
        } else {
            $query->orderBy($sort, $direction);
        }
        if($sort!=='id')$query->orderByDesc('id');
        $page=$query->paginate((int)($input['per_page']??25),[
            'id','reference','transaction_date','amount','type','sending_bank','receiving_bank',
            'sender_name','receiver_name','purpose','status','account_mapping_id','proof_path'
        ],'page',(int)($input['page']??1));
        $linkedCounts=collect();
        if($linksReady && $page->count()){
            $ids=collect($page->items())->pluck('id')->map(fn($id)=>(int)$id)->all();
            $linkedCounts=DB::table('finance_bank_voucher_allocations')
                ->where('project_id',$project)->where('source_method','online')
                ->whereIn('source_id',$ids)->select('source_id')
                ->selectRaw('COUNT(*) as allocations_count')
                ->groupBy('source_id')->pluck('allocations_count','source_id');
        }
        $pendingCorrections=collect();
        if (Schema::hasTable('finance_bank_correction_requests') && $page->count()) {
            $pendingCorrections=DB::table('finance_bank_correction_requests')
                ->where('project_id',$project)->where('source_method','online')
                ->where('status','pending')->whereIn('source_id',collect($page->items())->pluck('id'))
                ->pluck('id','source_id');
        }
        $voucherStatuses = $voucherCompletion->forRows($project, 'online', $page->items());
        $rows=collect($page->items())->map(function($row)use($linkedCounts,$pendingCorrections,$voucherStatuses){
            $row->voucher_status = $voucherStatuses[$row->id] ?? 'not_ready';
            $row->correction_pending=$pendingCorrections->has($row->id);
            $row->correction_request_id=$pendingCorrections->get($row->id);
            $row->linked_voucher_count=(int)($linkedCounts->get($row->id)??0);
            $row->has_proof=(bool)$row->proof_path;
            $row->proof_url=$row->has_proof
                ? route('finance.online.proof',['id'=>$row->id]) : null;
            unset($row->proof_path);
            return $row;
        })->all();
        return response()->json([
            'summary'=>$summary,
            'data'=>$rows,'total'=>$page->total(),
            'current_page'=>$page->currentPage(),'last_page'=>$page->lastPage(),
            'per_page'=>$page->perPage(),'from'=>$page->firstItem(),'to'=>$page->lastItem(),
        ])->header('Cache-Control','private, no-store');
    }

    public function store(Request $request)
    {
        $this->ready();
        $project=$this->project();
        $data=$request->validate([
            'reference'=>['required','string','max:120','regex:/^[A-Za-z0-9][A-Za-z0-9._\/-]*$/D'],
            'transaction_date'=>['required','date_format:Y-m-d'],
            'amount'=>['required','numeric','decimal:0,2','gt:0','max:9999999999999.99'],
            'type'=>['required',Rule::in(['receipt','payment'])],
            'sending_bank'=>['required','string','max:150'],
            'sending_account'=>['required','string','max:150'],
            'receiving_bank_profile_id'=>['required_if:type,receipt','nullable','integer','min:1'],
            'receiving_bank'=>['required_if:type,payment','nullable','string','max:150'],
            'receiving_account'=>['required_if:type,payment','nullable','string','max:150'],
            'sender_name'=>['required','string','max:150'],
            'receiver_name'=>['required','string','max:150'],
            'head_accounting_id'=>['required','integer'],
            'subhead_accounting_id'=>['required','integer'],
            'purpose'=>['required','string','max:500'],
            'proof'=>['nullable','file','mimes:pdf,jpg,jpeg,png','max:5120'],
        ],['receiving_bank_profile_id.required_if'=>'Select an active receiving bank from this project. Configure Cash and Bank Accounts in Settings if no bank appears.']);
        $mapping=ProjectHeadSubhead::availableForPosting()
            ->where('project_id',$project)
            ->where('head_accounting_id',(int)$data['head_accounting_id'])
            ->where('subhead_accounting_id',(int)$data['subhead_accounting_id'])->first();
        if(!$mapping){
            throw ValidationException::withMessages([
                'subhead_accounting_id'=>'Select an active Head / Child Account for this project.'
            ]);
        }
        $reference=trim($data['reference']);
        $referenceKey=mb_strtoupper($reference,'UTF-8');
        if(DB::table('finance_online_intakes')->where('project_id',$project)
            ->where('reference_key',$referenceKey)->exists()){
            throw ValidationException::withMessages([
                'reference'=>'Transaction reference already exists for this project.'
            ]);
        }
        $path=null;
        try {
            if($request->hasFile('proof')) {
                $path=$request->file('proof')->store('finance/online-intakes/'.$project.'/proofs','local');
            }
            // Unique project/reference_key DB index is authoritative under concurrent requests.
            $id=DB::transaction(function()use($project,$data,$mapping,$reference,$referenceKey,$request,$path){
            DB::table('projects')->where('id',$project)->lockForUpdate()->firstOrFail();
            $data=app(\App\Services\Finance\OnlineReceivingBank::class)->canonical($project,$data,true,true);
            return DB::table('finance_online_intakes')->insertGetId([
                'project_id'=>$project,'reference'=>$reference,'reference_key'=>$referenceKey,
                'transaction_date'=>$data['transaction_date'],'amount'=>$data['amount'],
                'type'=>$data['type'],'sending_bank'=>trim($data['sending_bank']),
                'sending_account'=>trim($data['sending_account']),
                'receiving_bank'=>trim($data['receiving_bank']),
                'receiving_account'=>trim($data['receiving_account']),
                'sender_name'=>trim($data['sender_name']),'receiver_name'=>trim($data['receiver_name']),
                'account_mapping_id'=>$mapping->id,'purpose'=>trim($data['purpose']),
                'proof_path'=>$path,
                'status'=>'pending','created_by'=>(int)$request->user()->id,
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            },3);
        } catch (QueryException $exception) {
            if($path)Storage::disk('local')->delete($path);
            if(in_array((string)$exception->getCode(),['23000','23505'],true)){
                throw ValidationException::withMessages([
                    'reference'=>'Duplicate transaction reference; please check the register.'
                ]);
            }
            throw $exception;
        } catch (\Throwable $exception) {
            if($path)Storage::disk('local')->delete($path);
            throw $exception;
        }
        return response()->json([
            'status'=>'success',
            'message'=>'Online transaction recorded as Pending. No bank voucher or ledger entry was posted.',
            'data'=>['id'=>$id,'reference'=>$reference,'status'=>'pending'],
        ],201);
    }

    public function confirm(Request $request, int $id)
    {
        $this->ready();
        abort_unless($request->user()?->can('finance online confirm'),403);
        abort_unless(Schema::hasTable('finance_online_confirmation_events'),409,
            'Online confirmation history migration has not been applied.');
        $project=$this->project();
        $data=$request->validate([
            'statement_verified'=>['required','accepted'],
            'statement_reference'=>['required','string','max:150'],
            'verification_date'=>['required','date_format:Y-m-d'],
            'remarks'=>['nullable','string','max:2000'],
        ]);
        $reference=trim($data['statement_reference']);
        if($reference==='') {
            throw ValidationException::withMessages(['statement_reference'=>'Bank statement reference is required.']);
        }

        $result=DB::transaction(function()use($request,$project,$id,$data,$reference){
            $record=DB::table('finance_online_intakes')
                ->where('project_id',$project)->where('id',$id)->lockForUpdate()->first();
            abort_unless($record,404);
            if (Schema::hasTable('finance_bank_correction_requests') &&
                DB::table('finance_bank_correction_requests')
                    ->where('project_id',$project)->where('source_method','online')
                    ->where('source_id',$id)->where('status','pending')->exists()) {
                throw ValidationException::withMessages(['status'=>
                    'Replacement correction is awaiting approval. Decide it before confirming this transaction.']);
            }

            if($record->status!=='pending'){
                throw ValidationException::withMessages(['status'=>'Only Pending online transactions can be confirmed.']);
            }
            if($record->type==='receipt' && \App\Services\Finance\OnlineReceivingBank::identity($record->receiving_account??null)){
                $bank=app(\App\Services\Finance\OnlineReceivingBank::class)->canonical($project,[
                    'type'=>'receipt','receiving_bank'=>$record->receiving_bank,'receiving_account'=>$record->receiving_account,
                ],false,true);
                if($bank['receiving_bank']!==$record->receiving_bank)
                    throw ValidationException::withMessages(['receiving_bank_profile_id'=>'Receiving bank identity changed. Review the transaction and reselect the project bank before confirming.']);
            }
            if($data['verification_date']<$record->transaction_date){
                throw ValidationException::withMessages([
                    'verification_date'=>'Verification date cannot be before the transaction date.'
                ]);
            }

            // The confirmed amount, bank names, type and account all come from the locked
            // source record, never from submitted form fields.
            DB::table('finance_online_confirmation_events')->insert([
                'project_id'=>$project,'online_intake_id'=>$id,
                'from_status'=>'pending','to_status'=>'confirmed',
                'verification_date'=>$data['verification_date'],
                'statement_reference'=>$reference,
                'remarks'=>$data['remarks']??null,
                'original_amount'=>$record->amount,
                'transaction_type'=>$record->type,
                'actor_id'=>(int)$request->user()->id,
                'confirmed_at'=>now(),'created_at'=>now(),'updated_at'=>now(),
            ]);
            $changed=DB::table('finance_online_intakes')
                ->where('project_id',$project)->where('id',$id)->where('status','pending')
                ->update(['status'=>'confirmed','updated_at'=>now()]);
            if($changed!==1){
                throw ValidationException::withMessages(['status'=>'Transaction has already been processed.']);
            }
            return ['id'=>(int)$record->id,'reference'=>$record->reference,
                'status'=>'confirmed','amount'=>$record->amount,'type'=>$record->type];
        },3);

        return response()->json([
            'status'=>'success',
            'message'=>'Bank statement verification recorded. Online transaction Confirmed; no accounting voucher was posted.',
            'data'=>$result,
        ])->header('Cache-Control','private, no-store');
    }

    public function reject(Request $request, int $id)
    {
        $this->ready();
        abort_unless($request->user()?->can('finance online reject'), 403);
        abort_unless(Schema::hasTable('finance_online_confirmation_events'),409);
        $project=$this->project();
        $data=$request->validate(['reason'=>['required','string','min:3','max:500']]);
        $reason=trim($data['reason']);
        if (mb_strlen($reason)<3) throw ValidationException::withMessages(['reason'=>'A rejection reason is required.']);
        DB::transaction(function() use($request,$project,$id,$reason) {
            $source=DB::table('finance_online_intakes')->where('project_id',$project)
                ->where('id',$id)->lockForUpdate()->first();
            abort_unless($source,404);
            if ($source->status!=='pending') throw ValidationException::withMessages(['status'=>'Only Pending online transactions can be rejected.']);
            if (Schema::hasTable('finance_bank_correction_requests') && DB::table('finance_bank_correction_requests')
                ->where('project_id',$project)->where('source_method','online')->where('source_id',$id)
                ->where('status','pending')->exists()) {
                throw ValidationException::withMessages(['status'=>'Decide the pending correction before rejecting.']);
            }
            foreach (['finance_online_voucher_claims'=>'online_intake_id','finance_bank_voucher_allocations'=>'source_id'] as $table=>$column) {
                if (Schema::hasTable($table) && DB::table($table)->where('project_id',$project)->where($column,$id)
                    ->when($table==='finance_bank_voucher_allocations',fn($q)=>$q->where('source_method','online'))->exists()) {
                    throw ValidationException::withMessages(['status'=>'A linked voucher requires review before rejection.']);
                }
            }
            DB::table('finance_online_confirmation_events')->insert([
                'project_id'=>$project,'online_intake_id'=>$id,'from_status'=>'pending','to_status'=>'rejected',
                'verification_date'=>now()->toDateString(),'statement_reference'=>'Not applicable (rejected before verification)',
                'remarks'=>$reason,'original_amount'=>$source->amount,'transaction_type'=>$source->type,
                'actor_id'=>(int)$request->user()->id,'confirmed_at'=>now(),'created_at'=>now(),'updated_at'=>now(),
            ]);
            $changed=DB::table('finance_online_intakes')->where('project_id',$project)->where('id',$id)
                ->where('status','pending')->update(['status'=>'rejected','updated_at'=>now()]);
            abort_unless($changed===1,409,'Online status changed.');
        },3);
        return response()->json(['status'=>'success','message'=>'Online transaction rejected. Original record and reason retained; no voucher was posted.']);
    }

    public function eligible(Request $request)
    {
        $this->ready();
        abort_unless(Schema::hasTable('finance_online_confirmation_events')
            && Schema::hasTable('finance_online_voucher_claims'),409,
            'Online eligibility migration has not been applied.');
        $project=$this->project();
        $input=$request->validate([
            'type'=>['nullable',Rule::in(['receipt','payment'])],
            'search'=>['nullable','string','max:120'],
            'per_page'=>['nullable','integer','in:10,25,50'],
            'page'=>['nullable','integer','min:1'],
        ]);
        $query=DB::table('finance_online_intakes as i')
            ->where('i.project_id',$project)
            ->where('i.status','confirmed')
            ->whereExists(function($q)use($project){
                $q->selectRaw('1')->from('finance_online_confirmation_events as e')
                    ->whereColumn('e.online_intake_id','i.id')
                    ->where('e.project_id',$project)
                    ->where('e.from_status','pending')
                    ->where('e.to_status','confirmed')
                    ->whereColumn('e.original_amount','i.amount')
                    ->whereColumn('e.transaction_type','i.type');
            })
            ->whereNotExists(function($q)use($project){
                $q->selectRaw('1')->from('finance_online_voucher_claims as l')
                    ->whereColumn('l.online_intake_id','i.id')
                    ->where('l.project_id',$project);
            });
        if(!empty($input['type'])) $query->where('i.type',$input['type']);
        if(!empty($input['search'])) {
            $query->where('i.reference','like','%'.$input['search'].'%');
        }
        $page=$query->orderByDesc('i.id')->paginate((int)($input['per_page']??25),[
            'i.id','i.project_id','i.reference','i.transaction_date','i.type',
            'i.amount','i.sending_bank','i.sending_account','i.receiving_bank',
            'i.receiving_account','i.sender_name','i.receiver_name','i.account_mapping_id',
            'i.purpose','i.status',
        ],'page',(int)($input['page']??1));
        return response()->json([
            'data'=>$page->items(),
            'total'=>$page->total(),
            'current_page'=>$page->currentPage(),
            'last_page'=>$page->lastPage(),
            'per_page'=>$page->perPage(),
            'message'=>'Read-only verified sources. No bank voucher is created from this endpoint.',
        ])->header('Cache-Control','private, no-store');
    }

    public function history(int $id)
    {
        $this->ready();
        $project=$this->project();
        abort_unless(Schema::hasTable('finance_online_confirmation_events'),409,
            'Online confirmation history migration has not been applied.');
        $record=DB::table('finance_online_intakes')
            ->where('project_id',$project)->where('id',$id)
            ->first(['id','reference','amount','type','status','transaction_date','created_by','created_at']);
        abort_unless($record,404);
        $eligibleForFutureVoucher=false;
        $eligibilityReason=match($record->status) {
            'pending'=>'Pending bank verification.',
            'rejected'=>'Source rejected before bank verification.',
            'withdrawn'=>'Source withdrawn; it cannot be used.',
            default=>'Confirmation evidence or voucher-claim migration unavailable.',
        };
        if ($record->status==='confirmed' && Schema::hasTable('finance_online_voucher_claims')) {
            $linked=DB::table('finance_online_voucher_claims')
                ->where('project_id',$project)->where('online_intake_id',$id)->exists();
            $evidence=DB::table('finance_online_confirmation_events')
                ->where('project_id',$project)->where('online_intake_id',$id)
                ->where('from_status','pending')->where('to_status','confirmed')
                ->where('original_amount',$record->amount)->where('transaction_type',$record->type)->exists();
            $completion=app(\App\Services\Finance\BankSourceVoucherCompletion::class)->forRows($project,'online',[$record])[$id]??'not_ready';
            $eligibleForFutureVoucher=$evidence && !$linked && $completion!=='completed';
            $eligibilityReason=match(true) {
                $completion==='completed'=>'All verified funds have been allocated; no balance is available.',
                $linked=>'Source already linked to a voucher; it cannot be reused.',
                !$evidence=>'Confirmed bank-verification evidence is missing.',
                $completion==='partial'=>'Verified source is partially allocated; only its remaining verified balance is available.',
                default=>'Verified source is available for a future bank voucher.',
            };
        }
        $events=DB::table('finance_online_confirmation_events as e')
            ->leftJoin('users as u','u.id','=','e.actor_id')
            ->where('e.project_id',$project)->where('e.online_intake_id',$id)
            ->orderBy('e.id')
            ->get(['e.id','e.from_status','e.to_status','e.verification_date',
                'e.statement_reference','e.remarks','e.original_amount',
                'e.transaction_type','e.actor_id','e.confirmed_at','u.name as actor_name']);
        return response()->json([
            'transaction'=>$record,'events'=>$events,
            'linked_vouchers'=>app(\App\Services\Finance\BankSourceLinkedVoucherHistory::class)
                ->forSource($project,'online',$id),
            'cascade_impact'=>app(\App\Services\Finance\BankManagementCascadePlanner::class)
                ->inspect($project,'online',$id),
            'eligibility'=>[
                'eligible'=>$eligibleForFutureVoucher,
                'reason'=>$eligibilityReason,
                'voucher_posted_by_this_module'=>false,
            ]
        ])
            ->header('Cache-Control','private, no-store');
    }

    public function proof(int $id)
    {
        $this->ready();
        $project=$this->project();
        $record=DB::table('finance_online_intakes')->where('project_id',$project)->where('id',$id)
            ->first(['proof_path']);
        abort_unless($record&&$record->proof_path,404);
        abort_unless(Storage::disk('local')->exists($record->proof_path),404);
        return Storage::disk('local')->download($record->proof_path);
    }
}
