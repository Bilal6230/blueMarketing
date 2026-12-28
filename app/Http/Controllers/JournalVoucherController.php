<?php

namespace App\Http\Controllers;

use App\Models\JournalVoucher;
use App\Models\JournalVoucherDetail;
use App\Models\Ledger;
use App\Models\Project;
use App\Models\ProjectHeadSubhead;
use App\Models\User;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;

class JournalVoucherController extends Controller
{
    public function index(Request $request)
    {
        $power = Auth::user()->roles[0]->name;
        $x['title'] = 'General Journal Voucher';
        $x['role'] = Role::get();
        $x['users'] = User::get();
        $x['power'] = $power;
        $x['type'] = 'JV';
        $x['class'] = 'Journal voucher';
        $x['bg_voucher'] = 'info-cash-in';

        // Get selected town's project_id
        $selectedProjectId = getSelectedTown();

        // Build base query for vouchers
        $baseQuery = JournalVoucher::latest()
            ->where('project_id', $selectedProjectId)
            ->where(function ($query) {
                $query->where('type', 'JV')
                    ->orWhereNull('type');
            });
        $query = clone $baseQuery;

        // Apply filters if they exist
        $voucherNumberFilter = trim((string) $request->input('filter_voucher_number', ''));
        if ($voucherNumberFilter !== '') {
            $normalizedVoucherNumber = preg_replace('/^[A-Z]+-/i', '', $voucherNumberFilter);
            $normalizedVoucherNumber = ltrim($normalizedVoucherNumber, '0');
            $normalizedVoucherNumber = $normalizedVoucherNumber === '' ? '0' : $normalizedVoucherNumber;

            $query->where(function ($q) use ($voucherNumberFilter, $normalizedVoucherNumber) {
                $q->where('voucher_number', 'like', '%' . $voucherNumberFilter . '%')
                    ->orWhere('voucher_number', 'like', '%' . $normalizedVoucherNumber . '%');
            });
        }

        $minAmount = $request->input('filter_amount_min');
        $maxAmount = $request->input('filter_amount_max');

        if ($minAmount !== null && $minAmount !== '') {
            $query->where('total_debit', '>=', (float) $minAmount);
        }

        if ($maxAmount !== null && $maxAmount !== '') {
            $query->where('total_debit', '<=', (float) $maxAmount);
        }


        if ($request->has('filter_reference') && $request->filter_reference) {
            $query->where('reference', 'like', '%' . $request->filter_reference . '%');
        }

        $filterDate = $this->normalizeFilterDate($request->input('filter_date'));
        if ($filterDate !== null) {
            $query->whereDate('date', '=', $filterDate);
        }

        $searchValue = trim((string) $request->input('search.value', ''));
        if ($searchValue !== '') {
            $normalizedSearchValue = preg_replace('/^[A-Z]+-/i', '', $searchValue);
            $normalizedSearchValue = ltrim($normalizedSearchValue, '0');
            $normalizedSearchValue = $normalizedSearchValue === '' ? '0' : $normalizedSearchValue;

            $query->where(function ($q) use ($searchValue, $normalizedSearchValue) {
                $q->where('voucher_number', 'like', '%' . $searchValue . '%')
                    ->orWhere('voucher_number', 'like', '%' . $normalizedSearchValue . '%')
                    ->orWhere('reference', 'like', '%' . $searchValue . '%')
                    ->orWhere('description', 'like', '%' . $searchValue . '%')
                    ->orWhere('date', 'like', '%' . $searchValue . '%')
                    ->orWhere('total_debit', 'like', '%' . $searchValue . '%');
            });
        }

        $this->applyLiveExcelFilters($query,$request,'JV',(int)$selectedProjectId);

        // Excel-style per-column menus share the same scoped SQL query.
        // Never fetch only the first visible DataTables page for filter choices.
        if ($request->ajax()) {
            $allowedExcelColumns=['id','voucher_number','reference','date','description','total_debit'];
            $excelColumn=(string)$request->input('excel_facet','');
            if ($excelColumn==='approval_status') {
                return response()->json(['options'=>['Pending','Approved','Rejected','Posted'],
                    'more_options'=>false]);
            }
            if ($excelColumn==='voucher_number') {
                $numbers=$this->excelVoucherNumbers($query,(int)$selectedProjectId,'JV');
                $values=collect(array_values($numbers))->unique()->sort(SORT_NATURAL|SORT_FLAG_CASE)->values();
                return response()->json(['options'=>$values->take(500)->all(),
                    'more_options'=>$values->count()>500]);
            }
            if (in_array($excelColumn,$allowedExcelColumns,true)) {
                $options=(clone $query)->reorder()->select($excelColumn)->distinct()
                    ->orderBy($excelColumn)->limit(501)->pluck($excelColumn)
                    ->map(fn($value)=>(string)$value)->all();
                return response()->json(['options'=>array_slice($options,0,500),
                    'more_options'=>count($options)>500]);
            }
            $excluded=(array)$request->input('excel_excluded',[]);
            foreach($excluded as $field=>$values) {
                if($field==='approval_status' && is_array($values)) {
                    $statuses=array_unique(array_map('strtolower',array_map('strval',$values)));
                    if(count($statuses)>4 || array_diff($statuses,['pending','approved','rejected','posted']))
                        abort(422,'Invalid excluded statuses.');
                    if(\Illuminate\Support\Facades\Schema::hasTable('daily_voucher_approvals')) {
                        if(in_array('posted',$statuses,true)){
                            $query->whereExists(function($sub)use($selectedProjectId) {
                                $sub->selectRaw('1')->from('daily_voucher_approvals as a')
                                    ->whereColumn('a.source_id','journal_vouchers.id')
                                    ->where('a.project_id',$selectedProjectId)->where('a.source_table','journal_vouchers');
                            });
                        }
                        $others=array_diff($statuses,['posted']);
                        if($others){
                            $query->whereNotExists(function($sub)use($selectedProjectId,$others){
                                $sub->selectRaw('1')->from('daily_voucher_approvals as a')
                                    ->whereColumn('a.source_id','journal_vouchers.id')
                                    ->where('a.project_id',$selectedProjectId)
                                    ->where('a.source_table','journal_vouchers')->whereIn('a.status',$others);
                            });
                        }
                    }elseif(in_array('posted',$statuses,true))$query->whereRaw('1=0');
                    continue;
                }
                if(!in_array($field,$allowedExcelColumns,true)||!is_array($values)||
                    count($values)>250)abort(422,'Invalid excluded values.');
                foreach($values as $v)if(!is_scalar($v)||mb_strlen((string)$v)>255)
                    abort(422,'Invalid excluded value.');
                if($values && $field==='voucher_number'){
                    $numbers=$this->excelVoucherNumbers($query,(int)$selectedProjectId,'JV');
                    $ids=array_keys(array_filter($numbers,
                        fn($display)=>in_array($display,array_map('strval',$values),true)));
                    $query->whereNotIn('journal_vouchers.id',$ids);
                }elseif($values)$this->applyExcelValueFilter($query,$field,$values,false);
            }
            $selected=(array)$request->input('excel_values',[]);
            foreach($selected as $field=>$values) {
                if($field==='approval_status' && is_array($values)) {
                    $statuses=array_unique(array_map('strtolower',array_map('strval',$values)));
                    if(!$statuses || count($statuses)>4 ||
                        array_diff($statuses,['pending','approved','rejected','posted']))
                        abort(422,'Invalid approval status filter.');
                    if(\Illuminate\Support\Facades\Schema::hasTable('daily_voucher_approvals')) {
                        $query->where(function($scope)use($selectedProjectId,$statuses) {
                            if(in_array('posted',$statuses,true)) {
                                $scope->whereNotExists(function($sub)use($selectedProjectId){
                                    $sub->selectRaw('1')->from('daily_voucher_approvals as a')
                                        ->whereColumn('a.source_id','journal_vouchers.id')
                                        ->where('a.project_id',$selectedProjectId)
                                        ->where('a.source_table','journal_vouchers');
                                });
                            }
                            $other=array_diff($statuses,['posted']);
                            if($other) {
                                $scope->orWhereExists(function($sub)use($selectedProjectId,$other){
                                    $sub->selectRaw('1')->from('daily_voucher_approvals as a')
                                        ->whereColumn('a.source_id','journal_vouchers.id')
                                        ->where('a.project_id',$selectedProjectId)
                                        ->where('a.source_table','journal_vouchers')
                                        ->whereIn('a.status',$other);
                                });
                            }
                        });
                    } elseif(!in_array('posted',$statuses,true)) {
                        $query->whereRaw('1=0');
                    }
                    continue;
                }
                if(!in_array($field,$allowedExcelColumns,true) || !is_array($values) ||
                    !$values || count($values)>250) abort(422,'Invalid column selections.');
                foreach($values as $value) {
                    if(!is_scalar($value) || mb_strlen((string)$value)>255)
                        abort(422,'Invalid filter value.');
                }
                if($field==='voucher_number'){
                    $numbers=$this->excelVoucherNumbers($query,(int)$selectedProjectId,'JV');
                    $ids=array_keys(array_filter($numbers,
                        fn($display)=>in_array($display,array_map('strval',$values),true)));
                    $query->whereIn('journal_vouchers.id',$ids);
                }else $this->applyExcelValueFilter($query,$field,$values,true);
            }
        }
        // Column filters are applied in SQL before paging (not just the first page).
        if ($request->ajax()) {
            $columnTerms = (array) $request->input('columns', []);
            foreach ([0=>'id',1=>'voucher_number',2=>'reference',3=>'date',4=>'description',5=>'total_debit'] as $index=>$column) {
                $needle=trim((string) data_get($columnTerms,$index.'.search.value',''));
                if ($needle==='') continue;
                $needle=mb_substr($needle,0,120);
                if($index===0 && ctype_digit($needle)) $query->where('id',(int)$needle);
                elseif($index===3) $query->whereDate('date',$needle);
                elseif($index===5 && is_numeric($needle)) $query->where('total_debit',(float)$needle);
                else $query->where($column,'like','%'.addcslashes($needle,'%_\\').'%');
            }
            $approvalTerm=strtolower(trim((string)data_get($columnTerms,'6.search.value','')));
            if (in_array($approvalTerm,['pending','approved','rejected'],true) && \Illuminate\Support\Facades\Schema::hasTable('daily_voucher_approvals')) {
                $query->whereExists(function($sub)use($selectedProjectId,$approvalTerm){
                    $sub->selectRaw('1')->from('daily_voucher_approvals as approval')
                        ->whereColumn('approval.source_id','journal_vouchers.id')
                        ->where('approval.project_id',(int)$selectedProjectId)
                        ->where('approval.source_table','journal_vouchers')
                        ->where('approval.status',$approvalTerm);
                });
            } elseif($approvalTerm==='posted' && \Illuminate\Support\Facades\Schema::hasTable('daily_voucher_approvals')) {
                $query->whereNotExists(function($sub)use($selectedProjectId){
                    $sub->selectRaw('1')->from('daily_voucher_approvals as approval')
                        ->whereColumn('approval.source_id','journal_vouchers.id')
                        ->where('approval.project_id',(int)$selectedProjectId)
                        ->where('approval.source_table','journal_vouchers');
                });
            }
            if ($request->boolean('excel_status_empty')) {
                $query->whereRaw('1 = 0');
            }
            // Pagination parameters
            $start = max(0, (int) $request->input('start', 0));
            $length = min(100, max(1, (int) $request->input('length', 10)));

            $recordsTotal = (clone $baseQuery)->count();
            $recordsFiltered = (clone $query)->count();
            $orderable=[0=>'id',1=>'voucher_number',2=>'reference',
                3=>'date',4=>'description',5=>'total_debit'];
            $requested=(int)$request->input('order.0.column',0);
            $direction=$request->input('order.0.dir')==='asc'?'asc':'desc';
            $query->reorder()->orderBy($orderable[$requested]??'id',$direction)
                ->orderBy('id','desc');
            $vouchers = $query->skip($start)->take($length)->get();
            $displayNumbers = \Illuminate\Support\Facades\Schema::hasTable('project_voucher_display_numbers')
                ? DB::table('project_voucher_display_numbers')->where('project_id', (int) getSelectedTown())
                    ->where('source_kind', 'journal_voucher')->whereIn('source_id', $vouchers->pluck('id'))
                    ->pluck('display_number', 'source_id')
                : collect();

            $approvalStatuses = app(\App\Services\Finance\VoucherApprovalStatusReader::class)->forSources((int)$selectedProjectId,'journal_vouchers',$vouchers->pluck('id'));
            $salaryJournals=\App\Services\Finance\PayrollSalaryJournal::linkedJournalIds((int)$selectedProjectId,$vouchers->pluck('id')->all());
            $data = $vouchers->map(function ($voucher) use ($displayNumbers,$approvalStatuses,$salaryJournals) {
                $approval=$approvalStatuses[$voucher->id]??null;
                $status=$approval['status']??'posted';
                return [
                    'id' => $voucher->id,
                    'voucher_number' => $displayNumbers[$voucher->id] ?? ('JV-' . get_jv_number($voucher->voucher_number)),
                    'reference' => $voucher->reference,
                    'date' => $voucher->date,
                    'description' => $voucher->description,
                    'total_debit' => $voucher->total_debit,
                    'approval_status' => ucfirst($status),
                    'approval_approver' => $approval['approver']??null,
                    'approval_reason' => $approval['reason']??null,
                    'actions' => view('admin.reports.vouchers.actions', [
                        'voucher'=>$voucher,'approvalTracked'=>$approval !== null,'payrollLocked'=>in_array((int)$voucher->id,$salaryJournals,true),
                        'canResubmit'=>$approval !== null && $approval['status']==='rejected'
                            && (\App\Services\Finance\VoucherApproverAccess::isSuperAdmin(auth()->user())
                                || (int)$voucher->created_by===(int)auth()->id()),
                    ])->render() // Render actions view
                ];
            });

            // Return JSON data
            return response()->json([
                'draw' => $request->input('draw', 1),
                'recordsTotal' => $recordsTotal,
                'recordsFiltered' => $recordsFiltered,
                'data' => $data
            ]);
        }

        // For non-AJAX requests, return the view
        $x['vouchers'] = $query->get(); // Fetch all vouchers initially

        return view('admin.reports.vouchers.index', $x);
    }
    public function salesIndex(Request $request)
    {
        $power = Auth::user()->roles[0]->name;
        $x['title'] = 'General Sales Voucher';
        $x['role'] = Role::get();
        $x['users'] = User::get();
        $x['power'] = $power;
        $x['type'] = 'SV';
        $x['class'] = 'Sales voucher';
        $x['bg_voucher'] = 'info-cash-in';

        // Get selected town's project_id
        $selectedProjectId = getSelectedTown();

        // Build base query for vouchers
        $baseQuery = JournalVoucher::query()
            ->where('project_id', $selectedProjectId)
            ->where('type', 'SV');
        $query = clone $baseQuery;

        // Apply filters if they exist
        $voucherNumberFilter = trim((string) $request->input('filter_voucher_number', ''));
        if ($voucherNumberFilter !== '') {
            $normalizedVoucherNumber = $this->normalizeVoucherNumberInput($voucherNumberFilter, 'SV');

            $query->where(function ($q) use ($voucherNumberFilter, $normalizedVoucherNumber) {
                if ($normalizedVoucherNumber !== null) {
                    $q->where('voucher_number', (int) $normalizedVoucherNumber);
                } else {
                    $q->where('voucher_number', 'like', '%' . $voucherNumberFilter . '%');
                }
            });
        }

        $minAmount = $request->input('filter_amount_min');
        $maxAmount = $request->input('filter_amount_max');

        if ($minAmount !== null && $minAmount !== '') {
            $query->where('total_debit', '>=', (float) $minAmount);
        }

        if ($maxAmount !== null && $maxAmount !== '') {
            $query->where('total_debit', '<=', (float) $maxAmount);
        }


        if ($request->has('filter_reference') && $request->filter_reference) {
            $query->where('reference', 'like', '%' . $request->filter_reference . '%');
        }

        $filterDate = $this->normalizeFilterDate($request->input('filter_date'));
        if ($filterDate !== null) {
            $query->whereDate('date', '=', $filterDate);
        }

        $searchValue = trim((string) $request->input('search.value', ''));
        if ($searchValue !== '') {
            $normalizedSearchValue = $this->normalizeVoucherNumberInput($searchValue, 'SV');

            $query->where(function ($q) use ($searchValue, $normalizedSearchValue) {
                $q->where('voucher_number', 'like', '%' . $searchValue . '%')
                    ->orWhere('reference', 'like', '%' . $searchValue . '%')
                    ->orWhere('description', 'like', '%' . $searchValue . '%')
                    ->orWhere('date', 'like', '%' . $searchValue . '%')
                    ->orWhere('total_debit', 'like', '%' . $searchValue . '%')
                    ->orWhere('total_credit', 'like', '%' . $searchValue . '%');

                if ($normalizedSearchValue !== null) {
                    $q->orWhere('voucher_number', (int) $normalizedSearchValue);
                }
            });
        }

        // Shared JV/SV listing uses the same Excel-style column controls.
        if ($request->ajax()) {
            $allowed=['id','voucher_number','reference','date','description','total_debit'];
            $facet=(string)$request->input('excel_facet','');
            if($facet==='approval_status'){
                return response()->json(['options'=>['Pending','Approved','Rejected','Posted'],
                    'more_options'=>false]);
            }
            if($facet==='voucher_number'){
                $numbers=$this->excelVoucherNumbers($query,(int)$selectedProjectId,'SV');
                $values=collect(array_values($numbers))->unique()->sort(SORT_NATURAL|SORT_FLAG_CASE)->values();
                return response()->json(['options'=>$values->take(500)->all(),
                    'more_options'=>$values->count()>500]);
            }
            if(in_array($facet,$allowed,true)){
                $options=(clone $query)->reorder()->select($facet)->distinct()
                    ->orderBy($facet)->limit(501)->pluck($facet)
                    ->map(fn($v)=>(string)$v)->all();
                return response()->json(['options'=>array_slice($options,0,500),
                    'more_options'=>count($options)>500]);
            }
            foreach(['excel_values'=>true,'excel_excluded'=>false] as $param=>$include){
                foreach((array)$request->input($param,[]) as $field=>$values){
                    if($field==='approval_status'&&is_array($values)){
                        $statuses=array_unique(array_map('strtolower',array_map('strval',$values)));
                        if(!$statuses||count($statuses)>4||
                            array_diff($statuses,['pending','approved','rejected','posted'])){
                            abort(422,'Invalid Sales Voucher approval status filter.');
                        }
                        $this->applySalesApprovalStatusFilter($query,$statuses,
                            (int)$selectedProjectId,$include);
                        continue;
                    }
                    if(!in_array($field,$allowed,true)||!is_array($values)||
                        !$values||count($values)>100)abort(422,'Invalid sales voucher filter.');
                    foreach($values as $v)if(!is_scalar($v)||mb_strlen((string)$v)>255)
                        abort(422,'Invalid sales voucher filter value.');
                    if($field==='voucher_number'){
                        $numbers=$this->excelVoucherNumbers($query,(int)$selectedProjectId,'SV');
                        $ids=array_keys(array_filter($numbers,
                            fn($display)=>in_array($display,array_map('strval',$values),true)));
                        $include?$query->whereIn('journal_vouchers.id',$ids)
                            :$query->whereNotIn('journal_vouchers.id',$ids);
                    }else{
                        $this->applyExcelValueFilter($query,$field,$values,$include);
                    }
                }
            }
        }
        $this->applyLiveExcelFilters($query,$request,'SV',(int)$selectedProjectId);
        if ($request->ajax()) {
            $id = trim((string) $request->input('columns.0.search.value', ''));
            if ($id !== '') {
                ctype_digit($id) ? $query->where('id', $id) : $query->whereRaw('1 = 0');
            }
            if ($request->boolean('excel_status_empty')) {
                $query->whereRaw('1 = 0');
            }
            // Pagination parameters
            $start = max(0, (int) $request->input('start', 0));
            $length = min(100, max(1, (int) $request->input('length', 10)));

            $recordsTotal = (clone $baseQuery)->count();
            $recordsFiltered = (clone $query)->count();

            $orderableColumns = [
                0 => 'id',
                1 => 'voucher_number',
                2 => 'reference',
                3 => 'date',
                4 => 'description',
                5 => 'total_debit',
            ];
            $orderColumnIndex = (int) $request->input('order.0.column', 0);
            $orderDirection = strtolower((string) $request->input('order.0.dir', 'desc')) === 'asc' ? 'asc' : 'desc';
            $orderColumn = $orderableColumns[$orderColumnIndex] ?? 'id';

            $query->orderBy($orderColumn, $orderDirection);
            $vouchers = $query->skip($start)->take($length)->get();
            $displayNumbers = \Illuminate\Support\Facades\Schema::hasTable('project_voucher_display_numbers')
                ? DB::table('project_voucher_display_numbers')
                    ->where('project_id', (int) getSelectedTown())->where('source_kind', 'journal_voucher')
                    ->whereIn('source_id', $vouchers->pluck('id'))->pluck('display_number', 'source_id')
                : collect();

            // Approval status is project/source scoped. Untracked SVs are Posted.
            $approvalStatuses=app(\App\Services\Finance\VoucherApprovalStatusReader::class)
                ->forSources((int)$selectedProjectId,'journal_vouchers',$vouchers->pluck('id'));
            $data = $vouchers->map(function ($voucher) use ($displayNumbers,$approvalStatuses) {
                $approval=$approvalStatuses[$voucher->id]??null;
                return [
                    'id' => $voucher->id,
                    'voucher_number' => $displayNumbers[$voucher->id] ?? ('SV-' . (int) $voucher->voucher_number),
                    'reference' => $voucher->reference,
                    'date' => $voucher->date,
                    'description' => $voucher->description,
                    'total_debit' => $voucher->total_debit,
                    'approval_status' => ucfirst($approval['status']??'posted'),
                    'approval_approver' => $approval['approver']??null,
                    'approval_reason' => $approval['reason']??null,
                    'actions' => view('admin.reports.vouchers.actions',[
                        'voucher'=>$voucher,'approvalTracked'=>$approval!==null,
                        'canResubmit'=>false,
                    ])->render()
                ];
            });

            // Return JSON data
            return response()->json([
                'draw' => $request->input('draw', 1),
                'recordsTotal' => $recordsTotal,
                'recordsFiltered' => $recordsFiltered,
                'data' => $data
            ]);
        }

        // For non-AJAX requests, return the view
        $x['vouchers'] = $query->orderByDesc('id')->get(); // Fetch all vouchers initially

        return view('admin.reports.vouchers.index', $x);
    }

    private function applySalesApprovalStatusFilter($query,array $statuses,int $projectId,bool $include): void
    {
        $scope=function($q)use($statuses,$projectId){
            if(in_array('posted',$statuses,true)){
                $q->orWhereNotExists(function($sub)use($projectId){
                    $sub->selectRaw('1')->from('daily_voucher_approvals as a')
                        ->whereColumn('a.source_id','journal_vouchers.id')
                        ->where('a.project_id',$projectId)
                        ->where('a.voucher_type','SV')
                        ->where('a.source_table','journal_vouchers');
                });
            }
            foreach(array_diff($statuses,['posted']) as $status){
                $q->orWhereExists(function($sub)use($projectId,$status){
                    $sub->selectRaw('1')->from('daily_voucher_approvals as a')
                        ->whereColumn('a.source_id','journal_vouchers.id')
                        ->where('a.project_id',$projectId)
                        ->where('a.voucher_type','SV')
                        ->where('a.source_table','journal_vouchers')
                        ->where('a.status',$status);
                });
            }
        };
        if(!\Illuminate\Support\Facades\Schema::hasTable('daily_voucher_approvals')){
            if($include&&!in_array('posted',$statuses,true))$query->whereRaw('1=0');
            if(!$include&&in_array('posted',$statuses,true))$query->whereRaw('1=0');
            return;
        }
        $include?$query->where($scope):$query->whereNot($scope);
    }

    private function applyLiveExcelFilters($query, Request $request,string $voucherType,int $projectId): void
    {
        $live=$request->validate([
            'excel_date_from'=>['nullable','date_format:Y-m-d'],
            'excel_date_to'=>['nullable','date_format:Y-m-d','after_or_equal:excel_date_from'],
            'excel_text'=>['nullable','array','max:5'],
            'excel_text.*'=>['nullable','string','max:100'],
        ]);
        if(!empty($live['excel_date_from']))$query->whereDate('date','>=',$live['excel_date_from']);
        if(!empty($live['excel_date_to']))$query->whereDate('date','<=',$live['excel_date_to']);
        foreach(($live['excel_text']??[]) as $column=>$value){
            if(!in_array($column,['voucher_number','reference','description','total_debit'],true))
                abort(422,'Unsupported column search.');
            $text=trim((string)$value);
            if($text==='')continue;
            if($column==='total_debit')$text=str_replace([',',' '],'',$text);
            if($column==='voucher_number'){
                $numbers=$this->excelVoucherNumbers($query,$projectId,$voucherType);
                $ids=array_keys(array_filter($numbers,
                    fn($display)=>stripos((string)$display,$text)!==false));
                $query->whereIn('journal_vouchers.id',$ids);
                continue;
            }
            $needle='%'.addcslashes($text,'%_\\').'%';
            $query->where($column,'like',$needle);
        }
    }

    private function applyExcelValueFilter($query,string $column,array $values,bool $include): void
    {
        $strings=array_map('strval',$values);
        $hasBlank=in_array('',$strings,true);
        $nonBlank=array_values(array_filter($strings,fn($v)=>$v!==''));
        if($include){
            $query->where(function($scope)use($column,$hasBlank,$nonBlank){
                if($nonBlank)$scope->whereIn($column,$nonBlank);
                if($hasBlank)$scope->orWhereNull($column)->orWhere($column,'');
            });
        }else{
            $query->where(function($scope)use($column,$hasBlank,$nonBlank){
                if($nonBlank)$scope->whereNotIn($column,$nonBlank);
                if($hasBlank){
                    $scope->whereNotNull($column)->where($column,'<>','');
                }else $scope->orWhereNull($column);
            });
        }
    }

    /**
     * Use user-visible voucher numbers, not raw DB sequence fragments, in
     * Excel facets. Query remains project/type scoped and bounded.
     */
    private function excelVoucherNumbers($query, int $projectId, string $type): array
    {
        $sources=(clone $query)->reorder()->limit(5001)
            ->get(['id','voucher_number']);
        if($sources->count()>5000)
            abort(422,'Narrow the date range before filtering voucher numbers.');
        $stored=\Illuminate\Support\Facades\Schema::hasTable('project_voucher_display_numbers')
            ? DB::table('project_voucher_display_numbers')->where('project_id',$projectId)
                ->where('source_kind','journal_voucher')
                ->whereIn('source_id',$sources->pluck('id'))
                ->pluck('display_number','source_id')
            : collect();
        return $sources->mapWithKeys(function($row)use($type,$stored){
            $default=$type==='JV'
                ? 'JV-'.get_jv_number($row->voucher_number)
                : 'SV-'.(int)$row->voucher_number;
            return [(int)$row->id=>(string)($stored[$row->id]??$default)];
        })->all();
    }

    private function normalizeVoucherNumberInput(string $value, string $prefix): ?string
    {
        $normalized = strtoupper(trim($value));
        $normalized = preg_replace('/^' . preg_quote(strtoupper($prefix), '/') . '\s*-\s*/', '', $normalized);
        $normalized = ltrim($normalized, '0');

        if ($normalized === '') {
            $normalized = '0';
        }

        return ctype_digit($normalized) ? $normalized : null;
    }

    private function normalizeFilterDate(?string $value): ?string
    {
        $value = trim((string) $value);

        if ($value === '') {
            return null;
        }

        foreach (['Y-m-d', 'm/d/Y', 'd/m/Y'] as $format) {
            try {
                $date = Carbon::createFromFormat($format, $value);
                if ($date !== false) {
                    return $date->format('Y-m-d');
                }
            } catch (\Throwable $e) {
            }
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable $e) {
            return null;
        }
    }


    public function create()
    {
        $isSales=request()->routeIs('sales.voucher.create');
        if($isSales){
            abort_unless(auth()->user()?->can('finance sv create'),403);
        }
        $power = Auth::user()->roles[0]->name;
        $x['title'] = $isSales ? 'Create General Sales Voucher' : 'Create General Journal Voucher';
        $x['role'] = Role::get();
        $x['users'] = User::get();
        $x['power'] = $power;
        $x['type'] = $isSales ? 'SV' : 'JV';
        $x['class'] = $isSales ? 'Sales voucher' : 'Journal voucher';
        $x['bg_voucher'] = 'info-cash-in';

        // Get selected town's project_id
        $selectedProjectId = getSelectedTown();


        $projects = Project::where('id', $selectedProjectId)->get();
        $x['projects'] = $projects;

        $data_list = ProjectHeadSubhead::availableForPosting()->select('project_id', 'head_accounting_id')
            ->distinct()
            ->with('headAccounting')
            ->where(['project_id' => $selectedProjectId])
            ->get();

        // dd($data_list[0]->headAccounting->name);

        $x['accounts'] = $data_list;


        // Existing production databases may not have the reviewed finance metadata
        // migration. Only issue a durable retry key when both tables are present.
        $x['financeRetryReady'] = \App\Services\Finance\FinanceWorkflowAccess::enabled()
            || app(\App\Services\Finance\FinancePostingSchemaGate::class)->isReady();
        $x['financeRetryKey'] = $x['financeRetryReady']
            ? old('idempotency_key', (string) \Illuminate\Support\Str::uuid())
            : null;

        // Fail fast on the same finance policy used by the posting writer:
        // a pilot with mandatory approval cannot post directly.
        $x['journalPilotApprovalBlocked'] =
            \App\Services\Finance\FinanceWorkflowAccess::selected()
            && (bool) app(\App\Services\Finance\DailyVoucherApprovalWorkflow::class)
                ->policy((int) $selectedProjectId, 'JV');

        $x['previewVoucherNumber'] = app(\App\Services\Finance\ProjectVoucherAllocator::class)->preview((int)$selectedProjectId, $isSales ? 'SV' : 'JV');

        $x['restoredSubAccounts'] = ProjectHeadSubhead::with('subheadAccounting')
            ->where('project_id', $selectedProjectId)
            ->whereIn('id', (array) old('sub_accounts', []))->get()->keyBy('id');

        return view('admin.reports.vouchers.journal_voucher', $x);
    }

    public function store(Request $request)
    {
        // The form leaves the unused side of each line blank. Normalize only
        // submitted blank cells; missing rows and invalid amounts still fail validation.
        foreach (['debit', 'credit'] as $field) {
            $amounts = $request->input($field);
            if (is_array($amounts)) {
                $request->merge([$field => array_map(
                    fn ($amount) => $amount === null || (is_string($amount) && trim($amount) === '') ? '0' : $amount,
                    $amounts
                )]);
            }
        }

        $validated = $request->validate([
            'idempotency_key' => ['sometimes', 'required', 'string', 'regex:/^[A-Za-z0-9_-]{16,128}$/D'],
            'voucher_number' => 'required|string',
            'reference' => 'nullable|string',
            'date' => 'required|date',
            'description' => 'required|string',
            'accounts' => 'required|array|min:2',
            'accounts.*' => 'required|integer',
            'sub_accounts' => 'required|array|min:2',
            'sub_accounts.*' => 'required|integer',
            'line_description' => 'nullable|array',
            'line_description.*' => 'nullable|string',
            'debit' => 'required|array|min:2',
            'debit.*' => ['required', 'regex:/^\d{1,9}(?:\.\d{1,2})?$/'],
            'credit' => 'required|array|min:2',
            'credit.*' => ['required', 'regex:/^\d{1,9}(?:\.\d{1,2})?$/'],
        ]);

        $count = count($validated['accounts']);
        foreach (['sub_accounts', 'debit', 'credit'] as $field) {
            if (count($validated[$field]) !== $count ||
                array_keys($validated[$field]) !== array_keys($validated['accounts'])) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    $field => 'Voucher line arrays must have identical row keys and lengths.',
                ]);
            }
        }
        if (isset($validated['line_description']) &&
            array_diff(array_keys($validated['line_description']), array_keys($validated['accounts']))) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'line_description' => 'Descriptions must belong to existing voucher rows.',
            ]);
        }

        $selectedProjectId = getSelectedTown();
        if (!$selectedProjectId) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'project' => 'Select a project before posting a journal voucher.',
            ]);
        }

        $subAccountIds = array_values(array_unique(array_map('intval', $validated['sub_accounts'])));
        $ownedAccounts = ProjectHeadSubhead::availableForPosting()->where('project_id', $selectedProjectId)
            ->whereIn('id', $subAccountIds)->get(['id', 'head_accounting_id']);
        if ($ownedAccounts->count() !== count($subAccountIds)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'sub_accounts' => 'Every voucher account must belong to the selected project.',
            ]);
        }
        $headIds = $ownedAccounts->pluck('head_accounting_id', 'id');
        $totalDebitCents = 0;
        $totalCreditCents = 0;
        foreach ($validated['accounts'] as $index => $headId) {
            $subId = $validated['sub_accounts'][$index];
            if ((string) $headIds->get($subId) !== (string) $headId) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'accounts' => 'Head and subaccount pairing does not match.',
                ]);
            }

            // Fixed-point addition avoids floating point equality errors.
            $debitParts = explode('.', (string) $validated['debit'][$index]);
            $creditParts = explode('.', (string) $validated['credit'][$index]);
            $debitCents = ((int) $debitParts[0] * 100) + (int) str_pad($debitParts[1] ?? '', 2, '0');
            $creditCents = ((int) $creditParts[0] * 100) + (int) str_pad($creditParts[1] ?? '', 2, '0');
            if (($debitCents === 0 && $creditCents === 0) ||
                ($debitCents > 0 && $creditCents > 0)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'debit' => 'Each row must have either debit or credit, but not both or neither.',
                ]);
            }
            $totalDebitCents += $debitCents;
            $totalCreditCents += $creditCents;
        }
        if ($totalDebitCents <= 0 || $totalDebitCents !== $totalCreditCents) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'debit' => 'Total debit and credit must be equal and greater than zero.',
            ]);
        }

        // Sales vouchers are their own journal source family, not a JV alias.
        // Reuse the validated balanced lines but allocate SV identity and
        // persist exact typed detail -> posting links in one transaction.
        if($request->routeIs('sales.voucher.store')){
            abort_unless(auth()->user()?->can('finance sv create'),403);
            \App\Services\Finance\FinanceWorkflowAccess::authorize((int)$selectedProjectId);
            $key=$request->input('idempotency_key');
            if(!is_string($key)||!preg_match('/^[A-Za-z0-9_-]{16,128}$/D',$key)){
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'idempotency_key'=>'A durable Save request key is required.',
                ]);
            }
            $approvalRequired=(bool)app(\App\Services\Finance\DailyVoucherApprovalWorkflow::class)
                ->policy((int)$selectedProjectId,'SV');
            try{
                $workflow=app(\App\Services\Finance\OriginalJournalWorkflow::class);
                $id=$approvalRequired
                    ? $workflow->createPendingSales((int)$selectedProjectId,$key,$validated,(int)Auth::id())
                    : $workflow->createAndPost((int)$selectedProjectId,$key,$validated,(int)Auth::id(),'SV');
            }catch(\DomainException $e){
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'voucher'=>$e->getMessage(),
                ]);
            }
            return $this->voucherWriteResponse($request,
                $approvalRequired
                    ? 'Sales voucher saved — Pending Approval. No posting until approved.'
                    : 'Sales voucher posted successfully.',
                route('sales.voucher.index'));
        }

        if (\App\Services\Finance\FinanceWorkflowAccess::selected()) {
            \App\Services\Finance\FinanceWorkflowAccess::authorize((int) $selectedProjectId);
            abort_unless(!app(\App\Services\Finance\DailyVoucherApprovalWorkflow::class)->policy((int) $selectedProjectId, 'JV'), 409,
                'This voucher has an approval policy; posting through the isolated pilot is disabled.');
            $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
            try {
                (new \App\Services\Finance\OriginalJournalWorkflow())->createAndPost(
                    (int) $selectedProjectId, (string) $request->input('idempotency_key', ''),
                    $validated, (int) Auth::id()
                );
            } catch (\DomainException $e) {
                abort(409, 'Journal posting rejected to protect accounting history.');
            }
            return $this->voucherWriteResponse($request, 'Journal voucher posted successfully.');
        }

        // Guard the REAL posting path, not only an audit CLI: table presence
        // without required columns and unique constraints is not safe.
        $metadataReady = app(\App\Services\Finance\FinancePostingSchemaGate::class)->mode() === 'typed';
        $requestKey = $request->input('idempotency_key');
        // Typed posting must always reserve a durable request identity.
        // Never silently downgrade a metadata-ready install to an unkeyed write.
        if ($metadataReady && $requestKey === null) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'idempotency_key' => 'A unique request key is required for typed financial posting.',
            ]);
        }
        if ($requestKey !== null && (!$metadataReady || !is_string($requestKey)
            || !preg_match('/^[A-Za-z0-9_-]{16,128}$/D', $requestKey))) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'idempotency_key' => 'Valid request key requires the approved finance metadata schema.',
            ]);
        }

        $post = function () use ($validated, $selectedProjectId, $totalDebitCents, $totalCreditCents, $metadataReady) {
            // Serialize numbering within this project's row (on databases supporting FOR UPDATE).
            Project::whereKey($selectedProjectId)->lockForUpdate()->firstOrFail();
            $nextVoucherNumber = app(\App\Services\Finance\ProjectVoucherAllocator::class)
                ->nextJournal((int) $selectedProjectId);
            $journalVoucher = JournalVoucher::create([
                'voucher_number' => $nextVoucherNumber,
                'type' => 'JV',
                'reference' => $validated['reference'] ?? null,
                'date' => $validated['date'],
                'description' => $validated['description'],
                'total_debit' => intdiv($totalDebitCents, 100) . '.' . str_pad((string) ($totalDebitCents % 100), 2, '0', STR_PAD_LEFT),
                'total_credit' => intdiv($totalCreditCents, 100) . '.' . str_pad((string) ($totalCreditCents % 100), 2, '0', STR_PAD_LEFT),
                'created_by' => auth()->id(),
                'project_id' => $selectedProjectId,
            ]);
            app(\App\Services\Finance\ProjectVoucherDisplayIdentity::class)->assign(
                (int) $selectedProjectId, 'journal_voucher', (int) $journalVoucher->id,
                'JV', (string) $validated['date']
            );

            foreach ($validated['accounts'] as $index => $accountId) {
                // Preserve exact validated decimal digits; do not round-trip through float.
                $debitParts = explode('.', (string) $validated['debit'][$index]);
                $creditParts = explode('.', (string) $validated['credit'][$index]);
                $debit = $debitParts[0] . '.' . str_pad($debitParts[1] ?? '', 2, '0');
                $credit = $creditParts[0] . '.' . str_pad($creditParts[1] ?? '', 2, '0');
                $journalDetail = JournalVoucherDetail::create([
                    'journal_voucher_id' => $journalVoucher->id,
                    'account_id' => $validated['sub_accounts'][$index],
                    'debit' => $debit,
                    'credit' => $credit,
                    'description' => $validated['line_description'][$index] ?? '',
                    'created_by' => auth()->id(),
                ]);
                $ledgerAttributes = [
                    'voucher_number' => $journalVoucher->voucher_number,
                    'type' => 'JV',
                    'type_id' => $journalVoucher->id,
                    'project_head_subheads_id' => $validated['sub_accounts'][$index],
                    'reference' => $validated['reference'] ?? null,
                    ...\App\Services\Finance\TypedLedgerStorage::amounts($debit, $credit),
                    'detail' => $validated['line_description'][$index] ?? '',
                    'create_by' => auth()->id(),
                    'is_active' => true,
                    'status' => '0',
                    'date' => $validated['date'],
                ];
                if (\Illuminate\Support\Facades\Schema::hasColumn('ledgers', 'journal_voucher_detail_id')) {
                    $ledgerAttributes['journal_voucher_detail_id'] = $journalDetail->id;
                }
                $ledger = Ledger::create($ledgerAttributes);
                if ($metadataReady) {
                    app(\App\Services\Finance\LedgerSourceAttributionWriter::class)
                        ->recordNewPosting((int) $ledger->id, (int) $selectedProjectId,
                            'journal_voucher', (int) $journalVoucher->id);
                }
            }
            app(\App\Services\Finance\DailyVoucherApprovalWorkflow::class)
                ->submitIfRequired((int) $selectedProjectId, 'JV', 'journal_vouchers', (int) $journalVoucher->id, (int) auth()->id());
            if (app(\App\Services\Finance\DailyVoucherApprovalWorkflow::class)->policy((int) $selectedProjectId, 'JV')) {
                DB::table('ledgers')->where('type', 'JV')->where('type_id', $journalVoucher->id)
                    ->whereIn('project_head_subheads_id', DB::table('project_head_subheads')->select('id')->where('project_id', $selectedProjectId))
                    ->update(['is_active' => 0]);
            }
            return (int) $journalVoucher->id;
        };

        $savedVoucherId = null;
        if ($requestKey !== null) {
            // A retry must match metadata AND amounts, not just the debit total.
            $canonical = [
                'reference' => $validated['reference'] ?? null,
                'date' => $validated['date'],
                'description' => $validated['description'],
                'lines' => [],
            ];
            foreach ($validated['accounts'] as $index => $headId) {
                $d = explode('.', (string) $validated['debit'][$index]);
                $c = explode('.', (string) $validated['credit'][$index]);
                $canonical['lines'][] = [
                    (int) $headId, (int) $validated['sub_accounts'][$index],
                    (int) $d[0] * 100 + (int) str_pad($d[1] ?? '', 2, '0'),
                    (int) $c[0] * 100 + (int) str_pad($c[1] ?? '', 2, '0'),
                    $validated['line_description'][$index] ?? '',
                ];
            }
            $hash = hash('sha256', json_encode($canonical, JSON_THROW_ON_ERROR));
            try {
                $posting = app(\App\Services\Finance\DurableFinancialRequest::class)->execute(
                    'journal_voucher', (int) $selectedProjectId, $requestKey, $hash, $post
                );
                $savedVoucherId = (int) $posting['voucher_id'];
                if ($posting['replayed']) {
                    app(\App\Services\Finance\JournalVoucherReplayIntegrity::class)
                        ->assertIntact((int) $selectedProjectId, (int) $posting['voucher_id']);
                }
            } catch (\DomainException $e) {
                // The durable writer has rolled back. A conflicting financial
                // request is not a server failure and must never be retried as new.
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json(['status'=>'error','message'=>'Journal request conflicts with existing financial history.'],409);
                }
                return back()->withInput()->withErrors(['voucher'=>'Journal request conflicts with existing financial history.']);
            }
        } else {
            $savedVoucherId = (int) DB::transaction($post);
        }

        // Older finance installs may not have the optional approvals schema.
        // submitIfRequired() already returns false when no approval policy
        // table exists; the success response must not query a missing table.
        $hasPendingApproval=\Illuminate\Support\Facades\Schema::hasTable('daily_voucher_approvals')
            && \App\Models\DailyVoucherApproval::query()
                ->where('project_id',(int)$selectedProjectId)->where('source_table','journal_vouchers')
                ->where('source_id',$savedVoucherId)
                ->where('status','pending')->exists();
        return $this->voucherWriteResponse($request,
            $hasPendingApproval?'Journal Voucher saved — Pending Approval. Ledger posting is inactive until approval.':'Journal Voucher created successfully.');
    }

    // public function edit($id)
    // {
    //     $voucher = JournalVoucher::with('details')->where('project_id', getSelectedTown())->findOrFail($id);
    //     $x['voucher'] = $voucher;
    //     $power = Auth::user()->roles[0]->name;
    //     $x['title']     = 'Edit General Journal Voucher';
    //     $x['role']      = Role::get();
    //     $x['users']      = User::get();
    //     $x['power']     = $power;
    //     $x['type']      =   'JV';

    //     // Get selected town's project_id
    //     $selectedProjectId = getSelectedTown();

    //     $projects = Project::where('id', $selectedProjectId )->get();
    //     $x['projects'] = $projects;

    //     $Accounts = ProjectHeadSubhead::select('project_id','head_accounting_id')
    //                     ->distinct()
    //                     ->with('headAccounting')
    //                     ->where(['project_id' => $selectedProjectId])
    //                     ->get();

    //     $x['accounts'] = $Accounts;

    //     return view('admin.reports.vouchers.edit_journal_voucher', $x );


    // }

    /** Only an exact typed JV posting link can select the typed reversal path. */
    private function isMergedPostedJournal(int $projectId, int $sourceId): bool
    {
        if (!\App\Services\Finance\FinanceWorkflowAccess::mergedWriterAllowed()
            || !\Illuminate\Support\Facades\Schema::hasTable('finance_posting_journal_sources')) {
            return false;
        }
        return DB::table('finance_posting_journal_sources as typed')
            ->join('journal_vouchers as voucher', 'voucher.id', '=', 'typed.journal_voucher_id')
            ->join('finance_posting_batches as batch', 'batch.id', '=', 'typed.posting_batch_id')
            ->where('typed.journal_voucher_id', $sourceId)
            ->where('voucher.project_id', $projectId)
            ->where('batch.project_id', $projectId)
            ->whereIn('voucher.type', ['JV','SV'])
            ->exists();
    }

    public function destroy($id)
    {
        $projectId = (int) getSelectedTown();
        abort_if($projectId < 1, 403, 'Select a project.');
        abort_if(\App\Services\Finance\PayrollSalaryJournal::linkedJournalIds($projectId,[(int)$id]),409,'Approved salary-sheet journals cannot be independently changed.');
        // Pending SV has no financial posting to reverse. Withdrawal must close
        // the approval request and archive its source in the same transaction.
        $pendingSales=DB::table('journal_vouchers')->where('id',(int)$id)
            ->where('project_id',$projectId)->where('type','SV')
            ->whereNull('deleted_at')->where('status','pending')->exists()
            &&DB::table('daily_voucher_approvals')
                ->where('project_id',$projectId)->where('voucher_type','SV')
                ->where('source_table','journal_vouchers')->where('source_id',(int)$id)
                ->where('status','pending')->exists();
        if($pendingSales){
            try{
                app(\App\Services\Finance\PendingSalesVoucherEditor::class)
                    ->withdraw($projectId,(int)$id,(int)Auth::id());
            }catch(\DomainException $e){
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'voucher'=>$e->getMessage(),
                ]);
            }
            return $this->voucherWriteResponse(
                request(),'Pending Sales Voucher withdrawn; no financial posting was created.',
                route('sales.voucher.index'));
        }

        if (request()->boolean('reverse')) {
            $seriesModule=\App\Support\Finance\FinanceActionPermission::journalModule((int)$id);
            abort_unless(auth()->user()?->can('finance '.$seriesModule.' reverse'),403);
        }
        if ($this->isMergedPostedJournal($projectId,(int)$id)
            && !request()->boolean('reverse')) {
            \App\Services\Finance\FinanceWorkflowAccess::authorize($projectId);
            try {
                app(\App\Services\Finance\PostedVoucherArchiver::class)
                    ->archive($projectId,'journal',(int)$id);
            }catch(\DomainException $e){
                if(request()->expectsJson()||request()->ajax()){
                    return response()->json(['status'=>'error','message'=>$e->getMessage()],409);
                }
                return back()->withErrors(['voucher'=>$e->getMessage()]);
            }
        } elseif (\App\Services\Finance\FinanceWorkflowAccess::selected()
            || $this->isMergedPostedJournal($projectId,(int)$id)) {
            \App\Services\Finance\FinanceWorkflowAccess::authorize($projectId);
            $data = request()->validate([
                'request_key' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_-]{16,128}$/D'],
                'effective_date' => ['nullable', 'date_format:Y-m-d'],
                'reason' => ['nullable', 'string', 'max:200'],
            ]);
            $data['request_key'] = $data['request_key'] ?? (string) \Illuminate\Support\Str::uuid();
            $data['effective_date'] = $data['effective_date'] ?? now()->toDateString();
            $data['reason'] = trim((string) ($data['reason'] ?? 'Operator void'));
            abort_if($data['reason'] === '', 422, 'A reversal reason is required.');
            try {
                (new \App\Services\Finance\VoucherLifecycleService())->reverse(
                    $projectId, 'journal', (int) $id, $data['request_key'],
                    $data['effective_date'], $data['reason'], (int) Auth::id()
                );
            } catch (\DomainException $exception) {
                abort(409, 'Journal reversal rejected to protect accounting history.');
            }
        } else {
            $data = request()->validate([
                'effective_date' => ['nullable', 'date_format:Y-m-d'],
                'reason' => ['nullable', 'string', 'max:200'],
            ]);
            DB::transaction(function () use ($id, $projectId, $data): void {
                $voucher = JournalVoucher::whereKey((int) $id)->where('project_id', $projectId)
                    ->where(fn ($q) => $q->whereIn('type',['JV','SV'])->orWhereNull('type'))
                    ->lockForUpdate()->firstOrFail();
                app(\App\Services\Finance\VoucherApprovalMutationGuard::class)
                    ->assertLegacyMutationAllowed($projectId, 'journal_vouchers', (int) $voucher->id);
                // All source-linked ledger legs are retired by exact voucher identity.
                app(\App\Services\Finance\LinkedVoucherLedgerRetirement::class)
                    ->retire($projectId, $voucher->type==='SV'?'SV':'JV', (int)$voucher->id);
                JournalVoucherDetail::where('journal_voucher_id', $voucher->id)->get()->each->delete();
                $voucher->delete();
            });
        }
        return $this->voucherWriteResponse(
            request(),
            'Journal voucher deactivated; source and ledger history preserved.'
        );
    }

    public function edit($id)
    {
        $voucher = JournalVoucher::with('details')->where('project_id', getSelectedTown())->findOrFail($id);
        abort_if(\App\Services\Finance\PayrollSalaryJournal::linkedJournalIds((int)getSelectedTown(),[(int)$id]),409,'Approved salary-sheet journals cannot be edited. Use Print or the salary sheet.');
        $posted=$this->isMergedPostedJournal((int)getSelectedTown(),(int)$voucher->id);
        if($posted){
            $batchIds=DB::table('finance_posting_journal_sources')
                ->where('journal_voucher_id',(int)$voucher->id)->pluck('posting_batch_id');
            abort_if(DB::table('finance_posting_batches')
                ->whereIn('reversal_of_batch_id',$batchIds)->exists(),409,
                'A reversed voucher cannot be corrected again.');
        }
        $voucherType = ($voucher->type === 'SV') ? 'SV' : 'JV';
        $x = $this->getCommonData(
            $voucherType === 'SV' ? 'Sales Voucher Details' : 'Edit Journal Voucher',
            $voucherType
        );
        $x['voucher'] = $voucher;
        $x['isRevision']=$isRevision=request()->boolean('resubmit');
        if($isRevision){
            abort_if(\App\Services\Finance\FinanceWorkflowAccess::selected(),409,'Rejected JV revision is unavailable in V2 mode.');
            $approval=\App\Models\DailyVoucherApproval::query()
                ->where('project_id',(int)getSelectedTown())->where('voucher_type','JV')
                ->where('source_table','journal_vouchers')->where('source_id',(int)$voucher->id)
                ->where('status','rejected')->firstOrFail();
            abort_unless(\App\Services\Finance\VoucherApproverAccess::isSuperAdmin(auth()->user())
                || (int)$voucher->created_by===(int)auth()->id(),403);
            $x['rejectionReason']=$approval->rejection_reason;
        }else{
            if(!$posted)app(\App\Services\Finance\VoucherApprovalMutationGuard::class)
                ->assertLegacyMutationAllowed((int) getSelectedTown(), 'journal_vouchers', (int) $voucher->id);
            // A V2 edit form must not open if updateUnposted() will reject it.
            // The V2 draft writer deliberately forbids changes after posting
            // or legacy ledger attribution. Evaluate the same immutable-source
            // conditions *before* rendering an editable modal.
            if (\App\Services\Finance\FinanceWorkflowAccess::selected()) {
                \App\Services\Finance\FinanceWorkflowAccess::authorize((int) getSelectedTown());
                $sourceId=(int) $voucher->id;
                $posted=\Illuminate\Support\Facades\Schema::hasTable('finance_posting_journal_sources')
                    && DB::table('finance_posting_journal_sources')
                        ->where('journal_voucher_id',$sourceId)->exists();
                $attributed=\Illuminate\Support\Facades\Schema::hasTable('ledgers')
                    && DB::table('ledgers')->where(function($query) use($sourceId) {
                        $query->where(function($legacy)use($sourceId) {
                            $legacy->where('type','JV')->where('type_id',$sourceId);
                        });
                        if(\Illuminate\Support\Facades\Schema::hasColumn('ledgers','journal_voucher_detail_id')){
                            $query->orWhereIn('journal_voucher_detail_id',
                                DB::table('journal_voucher_details')->select('id')
                                    ->where('journal_voucher_id',$sourceId));
                        }
                    })->exists();
                abort_if($posted || $attributed || $voucher->deleted_at !== null,409,
                    'This Journal Voucher is already posted or linked to ledger entries. Direct editing is not permitted; use the authorized reversal/correction workflow.');
            }
        }

        // Get selected town's project_id
        $x['selectedProjectId'] = $selectedProjectId = getSelectedTown();

        // Fetch projects and accounts
        $x['projects'] = Project::where('id', $selectedProjectId)->get();
        $x['accounts'] = ProjectHeadSubhead::availableForPosting()->select('project_id', 'head_accounting_id')
            ->distinct()
            ->with('headAccounting')
            ->where('project_id', $selectedProjectId)
            ->get();

        return view('admin.reports.vouchers.edit_journal_voucher', $x);
    }

    public function update(Request $request, $id)
    {
        abort_if(\App\Services\Finance\PayrollSalaryJournal::linkedJournalIds((int)getSelectedTown(),[(int)$id]),409,'Approved salary-sheet journals cannot be independently changed.');
        // New editor rows have one empty amount input. Normalize it to zero
        // before validation, exactly as Journal Create does.
        foreach (['debit','credit'] as $side) {
            $amounts=$request->input($side);
            if (is_array($amounts)) {
                $request->merge([$side=>array_map(
                    fn($value)=>$value===null||(is_string($value)&&trim($value)==='')
                        ? '0' : $value,$amounts
                )]);
            }
        }
        $data = $request->validate([
            'detail_ids' => ['required','array','min:2','max:100'],
            'detail_ids.*' => ['nullable','integer','min:1','distinct'],
            'date' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:2000'],
            'accounts' => ['required', 'array', 'min:2', 'max:100'],
            'accounts.*' => ['required', 'integer', 'min:1'],
            'sub_accounts' => ['required', 'array', 'min:2', 'max:100'],
            'sub_accounts.*' => ['required', 'integer', 'min:1'],
            'debit' => ['required', 'array', 'min:2', 'max:100'],
            'debit.*' => ['required', 'regex:/^(0|[1-9][0-9]{0,9})(?:\\.[0-9]{1,2})?$/D'],
            'credit' => ['required', 'array', 'min:2', 'max:100'],
            'credit.*' => ['required', 'regex:/^(0|[1-9][0-9]{0,9})(?:\\.[0-9]{1,2})?$/D'],
            'line_description' => ['sometimes', 'array'],
            'line_description.*' => ['nullable', 'string', 'max:1000'],
        ]);
        $keys = array_keys($data['accounts']);
        foreach (['detail_ids','sub_accounts', 'debit', 'credit'] as $field) {
            if (array_keys($data[$field]) !== $keys) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    $field => 'Journal line arrays must share identical keys.',
                ]);
            }
        }
        $projectId = (int) getSelectedTown();
        abort_if($projectId < 1, 403, 'Select a project.');
        $accounts = ProjectHeadSubhead::availableForPosting()->where('project_id', $projectId)
            ->whereIn('id', $data['sub_accounts'])
            ->get(['id', 'head_accounting_id'])->keyBy('id');
        $lines = []; $totalDebitCents = 0; $totalCreditCents = 0;
        foreach ($keys as $index) {
            $sub = (int) $data['sub_accounts'][$index];
            if (!$accounts->has($sub)
                || (int) $accounts->get($sub)->head_accounting_id !== (int) $data['accounts'][$index]) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'sub_accounts' => 'Journal account/head mismatch or foreign project.',
                ]);
            }
            $debitCents = $this->moneyToCents((string) $data['debit'][$index]);
            $creditCents = $this->moneyToCents((string) $data['credit'][$index]);
            if (($debitCents === 0) === ($creditCents === 0)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'debit' => 'Each journal row must contain either debit or credit, but not both.',
                ]);
            }
            $totalDebitCents += $debitCents; $totalCreditCents += $creditCents;
            $lines[] = [
                'detail_id' => $data['detail_ids'][$index] ?? null,
                'account_id' => $sub,
                'debit' => $this->centsToMoney($debitCents),
                'credit' => $this->centsToMoney($creditCents),
                'description' => $data['line_description'][$index] ?? '',
            ];
        }
        if ($totalDebitCents <= 0 || $totalDebitCents !== $totalCreditCents) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'debit' => 'Total debit and credit must be equal and greater than zero.',
            ]);
        }

        if ($request->routeIs('journal.voucher.resubmit')) {
            abort_if(\App\Services\Finance\FinanceWorkflowAccess::selected(),409,'Rejected JV revision is unavailable in V2 mode.');
            $reason=$request->validate(['revision_reason'=>['required','string','min:3','max:500']])['revision_reason'];
            $revisionLines=[];
            foreach($keys as $i){
                $revisionLines[]=[
                    'account_id'=>(int)$data['sub_accounts'][$i],
                    'debit_cents'=>$this->moneyToCents((string)$data['debit'][$i]),
                    'credit_cents'=>$this->moneyToCents((string)$data['credit'][$i]),
                    'description'=>(string)($data['line_description'][$i]??''),
                ];
            }
            try{
                app(\App\Services\Finance\RejectedJournalVoucherResubmission::class)
                    ->resubmit($projectId,(int)$id,(int)Auth::id(),$data,$revisionLines,$reason);
            }catch(\DomainException $exception){
                abort(409,$exception->getMessage());
            }
            return $this->voucherWriteResponse($request, 'Rejected JV revised and resubmitted for approval. Ledger remains inactive.');
        }


        // Pending SV edits replace only unposted source details and retain the
        // pending approval. Never fall through to legacy active-ledger editing.
        $pendingSales=DB::table('journal_vouchers')->where('id',(int)$id)
            ->where('project_id',$projectId)->where('type','SV')
            ->whereNull('deleted_at')->where('status','pending')->exists()
            &&DB::table('daily_voucher_approvals')
                ->where('project_id',$projectId)->where('voucher_type','SV')
                ->where('source_table','journal_vouchers')->where('source_id',(int)$id)
                ->where('status','pending')->exists();
        if($pendingSales){
            try{
                app(\App\Services\Finance\PendingSalesVoucherEditor::class)->update(
                    $projectId,(int)$id,(int)Auth::id(),$data,$lines
                );
            }catch(\DomainException $e){
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'voucher'=>$e->getMessage(),
                ]);
            }
            return $this->voucherWriteResponse($request,
                'Pending Sales Voucher updated; approval remains required.',
                route('sales.voucher.index'));
        }
        if ($this->isMergedPostedJournal($projectId,(int)$id)) {
            \App\Services\Finance\FinanceWorkflowAccess::authorize($projectId);
            try {
                app(\App\Services\Finance\JournalApprovedVoucherEditor::class)->update(
                    $projectId,(int)$id,$data['date'],$lines,
                    array_intersect_key($data,array_flip(['reference','description'])),
                    (int)Auth::id()
                );
            }catch(\DomainException $e){
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'voucher'=>$e->getMessage(),
                ]);
            }
        } elseif (\App\Services\Finance\FinanceWorkflowAccess::selected()) {
            \App\Services\Finance\FinanceWorkflowAccess::authorize($projectId);
            try {
                (new \App\Services\Finance\JournalDraftWorkflow())
                    ->updateUnposted($projectId, (int) $id, $data['date'], $lines);
            } catch (\DomainException $exception) {
                abort(409, 'Unposted journal draft has conflicting linked accounting records.');
            }
        } else {
            DB::transaction(function () use ($id, $projectId, $data, $lines, $totalDebitCents, $totalCreditCents): void {
                $voucher = JournalVoucher::whereKey((int) $id)->where('project_id', $projectId)
                    ->where(function ($query) { $query->whereIn('type',['JV','SV'])->orWhereNull('type'); })
                    ->lockForUpdate()->firstOrFail();
                app(\App\Services\Finance\VoucherApprovalMutationGuard::class)
                    ->assertLegacyMutationAllowed($projectId, 'journal_vouchers', (int) $voucher->id);
                $oldDetails = JournalVoucherDetail::where('journal_voucher_id', $voucher->id)
                    ->lockForUpdate()->get();
                // Differential identity-first edit. All existing details must
                // have exactly one FK-linked active ledger leg; never infer
                // ownership using type_id alone or row position.
                $existing=$oldDetails->keyBy('id');
                $sameSubmittedIds=$oldDetails->sortBy('id')->pluck('id')->map(fn($v)=>(int)$v)
                    ->values()->all()===array_map(fn($row)=>(int)($row['detail_id']??0),$lines);
                if($sameSubmittedIds && app(\App\Services\Finance\VoucherUnchangedUpdateDetector::class)
                    ->same($voucher,$oldDetails,$data,$lines)){
                    return; // A true no-change Save preserves all source and ledger IDs.
                }
                $submitted=[];
                foreach($lines as $line){
                    $detailId=(int)($line['detail_id']??0);
                    if(!$detailId)continue;
                    if(isset($submitted[$detailId])||!$existing->has($detailId)){
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'detail_ids'=>'Journal detail ID is duplicated or belongs to another voucher.',
                        ]);
                    }
                    $submitted[$detailId]=true;
                }
                // Previously corrected rows remain as inactive history.
                // Validate only currently active ledger legs against the
                // currently active voucher details, not historical rows.
                $sourceSeries=$voucher->type==='SV'?'SV':'JV';
                $linked=DB::table('ledgers')->where('type',$sourceSeries)
                    ->where('type_id',$voucher->id)->where('is_active',1)
                    ->lockForUpdate()->get();
                $byDetail=$linked->groupBy('journal_voucher_detail_id');
                if($linked->count()!==$oldDetails->count()){
                    throw new \DomainException('Journal ledger/detail cardinality mismatch.');
                }
                foreach($oldDetails as $detail){
                    $legs=$byDetail->get($detail->id,collect());
                    if($legs->count()!==1||(int)$legs[0]->is_active!==1
                        ||(int)$legs[0]->project_head_subheads_id!==(int)$detail->account_id
                        ||number_format((float)\App\Services\Finance\TypedLedgerStorage::debit($legs[0]),2,'.','')!==number_format((float)$detail->debit,2,'.','')
                        ||number_format((float)\App\Services\Finance\TypedLedgerStorage::credit($legs[0]),2,'.','')!==number_format((float)$detail->credit,2,'.','')){
                        throw new \DomainException('Journal detail-to-ledger FK or amount mismatch.');
                    }
                }
                $headerChanged=(string)$voucher->date!==(string)$data['date']
                    ||(string)($voucher->reference??'')!==(string)($data['reference']??'')
                    ||(string)($voucher->description??'')!==(string)($data['description']??'');
                $typed=app(\App\Services\Finance\FinancePostingSchemaGate::class)->mode()==='typed';
                foreach($oldDetails as $detail){
                    if(isset($submitted[$detail->id]))continue;
                    DB::table('ledgers')->where('id',$byDetail[$detail->id][0]->id)
                        ->where('is_active',1)->update(['is_active'=>0,'updated_at'=>now()]);
                    $detail->delete();
                }
                $voucher->update([
                    'reference'=>$data['reference']??null,'description'=>$data['description'],
                    'date'=>$data['date'],'total_debit'=>$this->centsToMoney($totalDebitCents),
                    'total_credit'=>$this->centsToMoney($totalCreditCents),'updated_by'=>Auth::id(),
                ]);
                foreach($lines as $line){
                    $priorId=(int)($line['detail_id']??0);
                    $prior=$priorId?$existing->get($priorId):null;
                    if($prior&&!$headerChanged
                        &&(int)$prior->account_id===(int)$line['account_id']
                        &&number_format((float)$prior->debit,2,'.','')===$line['debit']
                        &&number_format((float)$prior->credit,2,'.','')===$line['credit']
                        &&(string)($prior->description??'')===(string)($line['description']??'')){
                        continue;
                    }
                    if($prior){
                        DB::table('ledgers')->where('id',$byDetail[$prior->id][0]->id)
                            ->where('is_active',1)->update(['is_active'=>0,'updated_at'=>now()]);
                        $prior->delete();
                    }
                    $detail=JournalVoucherDetail::create([
                        'journal_voucher_id'=>$voucher->id,'account_id'=>$line['account_id'],
                        'debit'=>$line['debit'],'credit'=>$line['credit'],
                        'description'=>$line['description'],'created_by'=>Auth::id(),
                    ]);
                    $ledger=Ledger::create([
                        'voucher_number'=>$voucher->voucher_number,'type'=>$sourceSeries,
                        'type_id'=>$voucher->id,'journal_voucher_detail_id'=>$detail->id,
                        'project_head_subheads_id'=>$line['account_id'],
                        'reference'=>$data['reference']??null,
                        ...\App\Services\Finance\TypedLedgerStorage::amounts($line['debit'], $line['credit']),
                        'detail'=>$line['description'],'create_by'=>Auth::id(),
                        'is_active'=>1,'status'=>'0','date'=>$data['date'],
                    ]);
                    if($typed)app(\App\Services\Finance\LedgerSourceAttributionWriter::class)
                        ->recordNewPosting((int)$ledger->id,$projectId,'journal_voucher',(int)$voucher->id);
                }
            });
        }
        $series=DB::table('journal_vouchers')->where('project_id',$projectId)
            ->where('id',(int)$id)->value('type');
        return $this->voucherWriteResponse($request,
            $series==='SV'
                ? 'Sales Voucher corrected successfully; previous posting history was preserved.'
                : 'Journal voucher corrected successfully; previous posting history was preserved.',
            $series==='SV' ? route('sales.voucher.index')
                : route('journal.voucher.edit', ['id' => $id]));
    }

    /**
     * One response contract for modal AJAX saves, preserving the original
     * redirect behavior for ordinary browser form submissions.
     */
    private function voucherWriteResponse(Request $request, string $message, ?string $redirect = null)
    {
        $redirect ??= route('journal.voucher.index');
        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'status' => 'success',
                'message' => $message,
                'redirect' => $redirect,
            ]);
        }
        return redirect()->to($redirect)->with('success', $message);
    }

    private function moneyToCents(string $value): int
    {
        [$whole, $decimal] = array_pad(explode('.', $value, 2), 2, '');
        return ((int) $whole * 100) + (int) str_pad($decimal, 2, '0');
    }

    private function centsToMoney(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }


    public function print($id)
    {
        $voucher = JournalVoucher::with('details.account.headAccounting', 'details.account.subheadAccounting')->where('project_id', getSelectedTown())->findOrFail($id);
        $voucherDisplayNumber = app(\App\Services\Finance\ProjectVoucherDisplayIdentity::class)
            ->lookup((int) getSelectedTown(), 'journal_voucher', (int) $voucher->id)
            ?: (($voucher->type ?: 'JV') === 'SV'
                ? 'SV-' . (int) $voucher->voucher_number
                : 'JV-' . get_jv_number($voucher->voucher_number));
        return view('admin.reports.vouchers.print_journal_voucher', compact('voucher', 'voucherDisplayNumber'));
    }

    private function getCommonData($title, $type = 'JV')
    {
        $power = Auth::user()->roles[0]->name;
        return [
            'title' => $title,
            'role' => Role::get(),
            'users' => User::get(),
            'power' => $power,
            'type' => $type,
            'class' => 'Journal voucher',
            'bg_voucher' => 'info-cash-in',
        ];
    }




}
