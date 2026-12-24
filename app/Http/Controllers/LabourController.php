<?php

namespace App\Http\Controllers;

use App\Services\Finance\FinancialAmountColumns;

use Carbon\Carbon;
use App\Models\Site;
use App\Models\Labour;
use App\Models\LabourProjectAssignment;
use Illuminate\Validation\ValidationException;
use App\Models\Ledger;
use Illuminate\Http\Request;
use App\Models\HeadAccounting;
use App\Models\LabourAttendance;
use App\Models\SubheadAccounting;
use App\Models\ProjectHeadSubhead;
use App\Http\Controllers\Controller;
use App\Models\CustomerLedger;
use App\Models\JournalVoucher;
use App\Models\JournalVoucherDetail;
use App\Models\LabourLedger;
use App\Models\Contractor;
use App\Models\Project;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

use function Symfony\Component\String\b;

class LabourController extends Controller
{
    private static ?bool $journalVoucherHasSiteIdColumn = null;

    public function index(Request $request)
    {
        $selectedProjectId = (int) getSelectedTown();
        $x['selectedSiteId'] = null;
        $x['title'] = 'Labour';
        $x['labours'] = $this->projectLabours($selectedProjectId)->get();
        $x['count'] = $x['labours']->count();
        $x['sites'] = Site::where('project_id', $selectedProjectId)->get();
        $x['contractors'] = Schema::hasTable('contractors')
            ? Contractor::where('project_id', $selectedProjectId)->where('is_active', true)->orderBy('name')->get()
            : collect();
        $x['sitecount'] = Site::where('project_id', $selectedProjectId)->count();
        $data_list = ProjectHeadSubhead::availableForPosting()->select('project_id', 'head_accounting_id')
            ->distinct()
            ->with('headAccounting')
            ->where(['project_id' => $selectedProjectId])
            ->get();

        $start = now()->copy()->startOfWeek(Carbon::FRIDAY);

        // End of week should be Thursday (6 days after Friday)
        $end = $start->copy()->addDays(6);

        // Generate 7 days Friday → Thursday
        $days = [];
        $day = $start->copy();

        while ($day <= $end) {
            $days[] = $day->format('Y-m-d');
            $day->addDay();
        }
        $x['attendance_labours'] = auth()->user()?->can('read attendance')
            ? $this->attendanceLabours($selectedProjectId, $days)->get()
            : collect();


        $x['headaccounts'] = $data_list;
        $x['siteVouchers'] = $this->getSiteVoucherList(null, $selectedProjectId, $start->format('Y-m-d'), $end->format('Y-m-d'))['vouchers'];
        $x['siteVouchersNotCreated'] = $this->getSiteVoucherList(null, $selectedProjectId, $start->format('Y-m-d'), $end->format('Y-m-d'))['vouchersNotCreated'];

        return view('admin.labours.index', $x);
    }
    function formatDates(array $dates): string
    {
        return collect($dates)
            ->map(fn($d) => Carbon::parse($d)->format('d M'))
            ->implode(', ');
    }

    public function labourHistory($id)
    {
        $selectedProjectId = (int) getSelectedTown();
        $x['title'] = 'Labour History';
        $x['labour'] = $labour = Labour::query()->forProject($selectedProjectId)->with([
            'attendances' => fn($q) => $q->where('status', 'present')->orderBy('date'),
            'labourLedgers' => fn($q) => $q
                ->when(Schema::hasColumn('labour_ledgers','is_active'),
                    fn($query)=>$query->where('is_active',1))
                ->when(Schema::hasColumn('labour_ledgers','deleted_at'),
                    fn($query)=>$query->whereNull('deleted_at'))
        ])->findOrFail($id);

        $labourAttendances = $labour->attendances;

        // payments grouped by date
        $paymentsByDate = $labour->labourLedgers
            ->groupBy(fn($item) => substr((string)$item->date,0,10))
            ->map(fn($items) => $items->sum('amount'));

        $x['paymentsByDate'] = $paymentsByDate;
        $sourceIds=$labour->labourLedgers->pluck('customer_ledger_id')
            ->filter()->unique()->values()->all();
        $x['labourPaymentSources']=count($sourceIds)
            ? DB::table('customer_ledger')->where('project_id',$selectedProjectId)
                ->whereIn('id',$sourceIds)->where('transaction_type','CP')
                ->where('is_active',1)->orderByDesc('id')
                ->get(['id','date','reference','description',...array_values(FinancialAmountColumns::columns('customer_ledger',false))])
                ->map(fn($row)=>(object)array_merge((array)$row,['debit'=>FinancialAmountColumns::debit($row,false)]))
            : collect();

        $x['summary'] = [
            'total_days'   => $labourAttendances->count(),
            'total_hours'  => $labourAttendances->sum('hours'),
            'total_amount' => $labourAttendances->sum('amount'),
            'unpaid'       => $labourAttendances->sum('amount') - $labour->labourLedgers->sum('amount'),
        ];

        return view('admin.labours.history', $x);
    }

    private const LABOUR_Head_Acount_ID = 372;
    private const LABOUR_Sub_Acount_ID = 301;
    private const LedgerType = 'CP';

    private function authorizePaymentChange(string $action): void
    {
        $user=auth()->user();
        abort_unless((int)getSelectedTown()>0
            &&$user &&($user->hasRole('superadmin')
                ||$user->hasRole('super-admin')||$user->can('direct-update')
                ||$user->can('finance cp '.$action)),403);
    }

    public function paymentDetails(int $source)
    {
        $this->authorizePaymentChange('edit');
        try {
            $data=app(\App\Services\Finance\LabourPaymentEditor::class)
                ->details((int)getSelectedTown(),$source);
        }catch(\DomainException $e){
            return response()->json(['status'=>'error','message'=>$e->getMessage()],409);
        }
        return response()->json(['status'=>'success','data'=>$data]);
    }

    public function updatePayment(Request $request,int $source)
    {
        $this->authorizePaymentChange('edit');
        $data=$request->validate([
            'date'=>['required','date_format:Y-m-d'],
            'reference'=>['required','string','max:200'],
            'description'=>['nullable','string','max:2000'],
            'members'=>['required','array','min:1','max:100'],
            'members.*.detail_id'=>['nullable','integer','distinct','min:1'],
            'members.*.labour_id'=>['required','integer','min:1','distinct'],
            'members.*.amount'=>['required','regex:/^(0|[1-9][0-9]{0,11})(?:\\.[0-9]{1,2})?$/D'],
        ]);
        try {
            app(\App\Services\Finance\LabourPaymentEditor::class)->update(
                (int)getSelectedTown(),$source,$data['date'],$data['reference'],
                $data['description']??'',$data['members']);
        }catch(\DomainException $e){
            return response()->json(['status'=>'error','message'=>$e->getMessage()],409);
        }
        return response()->json(['status'=>'success',
            'message'=>'Labour CP corrected; original voucher and member relationships retained.',
            'source_id'=>$source]);
    }

    public function deletePayment(int $source)
    {
        $this->authorizePaymentChange('delete');
        try {
            app(\App\Services\Finance\LabourPaymentEditor::class)->delete(
                (int)getSelectedTown(),$source);
        }catch(\DomainException $e){
            return response()->json(['status'=>'error','message'=>$e->getMessage()],409);
        }
        return response()->json(['status'=>'success',
            'message'=>'Labour payment removed from active ledger. Historical members retained.',
            'source_id'=>$source]);
    }

    public function labourPayment(Request $request)
    {
        // Labour payments use the same debit-voucher action permission.
        abort_unless(auth()->user()?->can('finance dr create')
            || auth()->user()?->can('finance cp create')
            || \App\Services\Finance\VoucherApproverAccess::isSuperAdmin(auth()->user()),403);
        if (\App\Services\Finance\FinanceWorkflowAccess::selected()) {
            abort_if(app(\App\Services\Finance\DailyVoucherApprovalWorkflow::class)->policy((int)getSelectedTown(),'DR'),409,
                'Use the standard labour payment workflow while DR approval is enabled.');
            $projectId = (int) getSelectedTown();
            \App\Services\Finance\FinanceWorkflowAccess::authorize($projectId);
            $data = $request->validate([
                'request_key' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{16,128}$/D'],
                'date' => ['required', 'date_format:Y-m-d'], 'week' => ['required', 'regex:/^[0-9]{4}-W(0[1-9]|[1-4][0-9]|5[0-3])$/D'],
                'labours' => ['required', 'array', 'min:1', 'max:100'],
                'labours.*.id' => ['required', 'integer', 'min:1', 'distinct'],
                'labours.*.amount' => ['required', 'regex:/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D'],
                'contractor_id' => ['nullable', 'integer', 'min:1'],
                'posting_lines' => ['required', 'array', 'min:2', 'max:100'],
                'posting_lines.*.account_id' => ['required', 'integer', 'min:1'],
                'posting_lines.*.debit' => ['required', 'regex:/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D'],
                'posting_lines.*.credit' => ['required', 'regex:/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D'],
            ]);
            try {
                $result = (new \App\Services\Finance\OriginalPayrollWorkflow())->pay(
                    $projectId, $data['request_key'], $data['date'], $data['week'], $data['labours'], $data['posting_lines'], (int) Auth::id(),
                    isset($data['contractor_id']) ? (int) $data['contractor_id'] : null
                );
            } catch (\DomainException $e) { abort(409, 'Labour payment could not be posted.'); }
            return response()->json(['success' => true, 'data' => $result]);
        }
        $request->validate([
            'labours' => 'required|array|min:1',
            'labours.*.id' => 'required|integer|min:1|distinct',
            'labours.*.amount' => 'required|numeric|gt:0|decimal:0,2|max:9999999999.99',
            'week' => 'required',
            'contractor_id' => 'nullable|integer|min:1',
        ]);
        $selectedProjectId = (int) getSelectedTown();
        abort_unless(Schema::hasColumn('labour_ledgers','customer_ledger_id') && Schema::hasColumn('labour_ledgers','is_active') && Schema::hasColumn('labour_ledgers','deleted_at'),409,
            'Apply the labour payment source relationship migration first.');
        $contractor = null;
        $customerSubheadId = self::LABOUR_Sub_Acount_ID;
        if ($request->filled('contractor_id')) {
            $contractor = Contractor::where('project_id', $selectedProjectId)->where('is_active', true)->findOrFail($request->integer('contractor_id'));
            $contractorAccount = ProjectHeadSubhead::availableForPosting()->where('project_id', $selectedProjectId)
                ->whereKey($contractor->project_head_subhead_id)->firstOrFail();
            $customerSubheadId = (int) $contractorAccount->subhead_accounting_id;
        }
        $labourIds = collect($request->labours)->pluck('id')->map(fn ($id) => (int) $id)->unique()->values();
        abort_unless(
            $selectedProjectId > 0
                && Labour::query()->forProject($selectedProjectId)->whereIn('id', $labourIds)->count() === $labourIds->count(),
            422,
            'One or more selected labour records do not exist.'
        );

        try {
            $selected_project_id = getSelectedTown();
            $head_sub_head = $contractor ? (int) $contractor->project_head_subhead_id : app(\App\Services\Finance\FinancialAccountMapping::class)->resolve((int) $selected_project_id, 'labour.payable');
            if (!$head_sub_head) {
                $project = Project::find($selected_project_id);
                return response()->json([
                    'success' => false,
                    'message' => 'Labour head/subhead account is not configured for the selected project : ' . $project->project . '. Please contact admin.',
                ], 500);
            }
            return DB::transaction(function () use ($request, $head_sub_head, $selectedProjectId, $contractor, $customerSubheadId) {

                DB::table('projects')->where('id',$selectedProjectId)->where('is_active',1)->lockForUpdate()->firstOrFail();
                $postingAccountId = (int) $head_sub_head;
                $ledgerCustomerId = (int) $customerSubheadId;
                if ($contractor) {
                    $lockedContractor = Contractor::where('project_id', $selectedProjectId)->where('is_active', true)
                        ->lockForUpdate()->findOrFail($contractor->id);
                    $lockedAccount = ProjectHeadSubhead::availableForPosting()->where('project_id', $selectedProjectId)
                        ->whereKey($lockedContractor->project_head_subhead_id)->lockForUpdate()->firstOrFail();
                    $postingAccountId = (int) $lockedAccount->id;
                    $ledgerCustomerId = (int) $lockedAccount->subhead_accounting_id;
                }

                $labours = $request->labours;
                [$year, $weekNo] = explode('-W', $request->week);

                $ledgerLines = [];
                $labourLedgerRowIds=[];
                $totalCents = 0;

                /** ------------------------
                 *  Create Labour Ledgers
                 * ------------------------ */
                foreach ($labours as $labour) {

                    $amount = \App\Services\Finance\OriginalCustomerWorkflow::money($labour['amount']);
                    $dates = $this->formatDates($labour['attendanceDates'] ?? []);
                    $days = count($labour['attendanceDates'] ?? []);

                    $labourRow=LabourLedger::create([
                        'project_id' => $selectedProjectId,
                        'labour_id' => $labour['id'],
                        'contractor_id' => $contractor?->id,
                        'amount' => $amount,
                        'date' => now()->toDateString(),
                        'details' => json_encode($labour, JSON_UNESCAPED_UNICODE),
                    ]);
                    $labourLedgerRowIds[]=(int)$labourRow->id;

                    $ledgerLines[] =
                        "{$labour['name']} - {$days} day(s) ";

                    $totalCents += (int) str_replace('.','',$amount);
                }

                /** ------------------------
                 *  Ledger Narration
                 * ------------------------ */
                $totalAmount = intdiv($totalCents,100).'.'.str_pad((string)($totalCents%100),2,'0',STR_PAD_LEFT);
                // The existing money writer/approval integrity guard accepts up to ten integer digits.
                \App\Services\Finance\OriginalCustomerWorkflow::money($totalAmount);
                $start = Carbon::parse($request->start_date)->format('d M Y');
                $end   = Carbon::parse($request->end_date)->format('d M Y');
                $ledgerDetail =
                    "Labour payment ({$start} - {$end}):\n"
                    . "• " . implode("\n• ", $ledgerLines)
                    . "\nTotal Paid: {$totalAmount}";

                /** ------------------------
                 *  Voucher Number
                 * ------------------------ */

                /** ------------------------
                 *  Customer Ledger
                 * ------------------------ */
                $customerLedger = CustomerLedger::create([
                    'transaction_type' => self::LedgerType,
                    'type_id' => get_new_typeID(self::LedgerType), // generate new type_id based on CP type
                    'reference' => $request->reference,
                    'project_id' => $selectedProjectId,
                    'customer_id' => $ledgerCustomerId,
                    'contractor_id' => $contractor?->id,
                    ...FinancialAmountColumns::customerAmounts('CP',$totalAmount,0),
                    'description' => $ledgerDetail,
                    'date' => now()->toDateString(),
                    'payment_type' => 1,
                    'is_active' => 1,
                    'is_approve' => 0,
                ]);
                app(\App\Services\Finance\ProjectVoucherDisplayIdentity::class)->assign(
                    (int) $selectedProjectId, 'customer_ledger', (int) $customerLedger->id, 'DR', now()->toDateString()
                );
                $linked=DB::table('labour_ledgers')->where('project_id',$selectedProjectId)
                    ->whereIn('id',$labourLedgerRowIds)->whereNull('customer_ledger_id')
                    ->update(['customer_ledger_id'=>(int)$customerLedger->id,'updated_at'=>now()]);
                if($linked!==count($labourLedgerRowIds)){
                    throw new \DomainException('Labour payment source FK ownership could not be verified.');
                }

                /** ------------------------
                 *  General Ledger
                 * ------------------------ */
                $voucherNumber = getVocuherNumber(self::LedgerType);
                Ledger::create([
                    'customer_ledger_id' => $customerLedger->id,
                    'voucher_number' => $voucherNumber,
                    'type' => self::LedgerType,
                    'type_id' => app(\App\Services\Finance\ProjectVoucherAllocator::class)
                        ->nextLedgerId((int) $selectedProjectId, 'CP'),
                    'project_head_subheads_id' => $postingAccountId,
                    'reference' => $request->reference,
                    ...FinancialAmountColumns::amounts('ledgers',true,0,$totalAmount),
                    'detail' => $ledgerDetail,
                    'date' => now()->toDateString(),
                    'create_by' => auth()->id(),
                    'update_by' => auth()->id(),
                    'status' => 0,
                    'is_active' => 1,
                ]);

                // Retain the legacy CP accounting source and Labour History
                // relationships, but use the actual DR display/approval family.
                $approvalPending = app(\App\Services\Finance\DailyVoucherApprovalWorkflow::class)
                    ->submitIfRequired((int)$selectedProjectId,'DR','customer_ledger',(int)$customerLedger->id,(int)auth()->id());
                if ($approvalPending) {
                    DB::table('customer_ledger')->where('project_id',$selectedProjectId)
                        ->where('id',$customerLedger->id)->update(['is_active'=>0,'is_approve'=>0]);
                    DB::table('ledgers')->where('customer_ledger_id',$customerLedger->id)
                        ->where('project_head_subheads_id',$postingAccountId)->update(['is_active'=>0]);
                    DB::table('labour_ledgers')->where('project_id',$selectedProjectId)
                        ->where('customer_ledger_id',$customerLedger->id)->whereIn('id',$labourLedgerRowIds)
                        ->update(['is_active'=>0]);
                    if (DB::table('labour_ledgers')->where('project_id',$selectedProjectId)
                        ->where('customer_ledger_id',$customerLedger->id)->whereIn('id',$labourLedgerRowIds)
                        ->where('is_active',0)->whereNull('deleted_at')->count() !== count($labourLedgerRowIds)) {
                        throw new \DomainException('Labour pending approval membership could not be verified.');
                    }
                }

                /** ------------------------
                 *  Rebuild Report View
                 * ------------------------ */
                $x = $this->buildPersonWiseReport($request);
                $view = '';
                $view .= view('admin.labours.person-wise-report', $x)->render();
                return response()->json([
                    'success' => true,
                    'approval_pending' => $approvalPending,
                    'message' => $approvalPending ? 'Labour voucher submitted for DR approval. No payment posted yet.' : 'Labour voucher posted successfully.',
                    'view' => $view,
                ]);
            });
        } catch (\Throwable $e) {

            Log::error('labourPayment failed', [
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Something went wrong while processing labour payment.',
            ], 500);
        }
    }
    private function buildPersonWiseReport(Request $request)
    {
        $startOfWeek = Carbon::parse($request->start_date);

        // End of week should be Thursday (6 days after Friday)
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $days[] = $startOfWeek->copy()->addDays($i)->format('Y-m-d');
        }

        $x['personWiseReports'] = $personWiseReports = Labour::query()->forProject((int) getSelectedTown())->select(
            'labours.id',
            'labours.name',
            'labours.father_name',
            'labours.cnic',
            'labours.advance',
            'labours.daily_wage',
            'labours.phone as mobile',
            'labours.role as designation'
        );

        if ($request->search) {
            $search = $request->search;

            $personWiseReports->where(function ($q) use ($search) {
                // If search contains any digit, search in phone or cnic
                if (preg_match('/\d/', $search)) {
                    $q->where('phone', 'like', "%{$search}%")
                        ->orWhere('cnic', 'like', "%{$search}%");
                } else {
                    // Otherwise search in name
                    $q->where('name', 'like', "%{$search}%");
                }
            });
        }

        $x['personWiseReports'] = $personWiseReports = $personWiseReports
            ->with([
                'attendances' => function ($query) use ($request, $days) {
                    $query->whereIn('date', $days)
                        ->where('status', 'present')
                        ->where('project_id', getSelectedTown());
                },
                'tAttendances',
                'labourLedgers' => fn($q) => $q
                    ->when(Schema::hasColumn('labour_ledgers','is_active'),
                        fn($query)=>$query->where('is_active',1))
                    ->when(Schema::hasColumn('labour_ledgers','deleted_at'),
                        fn($query)=>$query->whereNull('deleted_at')),
            ])
            ->whereHas('attendances', function ($query) use ($request, $days) {
                $query->whereIn('date', $days)
                    ->where('status', 'present')
                    ->where('project_id', getSelectedTown());
            })
            ->get()
            ->map(function ($labour) {
                $attendanceIds = $labour->attendances->pluck('id')->toArray();
                $attendanceDates = $labour->attendances->pluck('date')->toArray();
                $totalHours = $labour->attendances->sum('hours');
                $totalOT = $labour->attendances->sum('ot_hours');
                $attendanceCount = $labour->attendances->count();
                $ratings = $attendanceCount > 0
                    ? $labour->attendances->sum('ratings') / $attendanceCount
                    : 0;

                $currentRate = $labour->daily_wage ?? 0;
                $days = $totalHours / 8;
                $amount = $labour->attendances->sum('amount');
                $totalAmount = $labour->tAttendances->sum('amount');
                $paidAmount = $labour->labourLedgers->sum('amount');
                $remaningAmount = $totalAmount - $paidAmount;

                return [
                    'id' => $labour->id,
                    'name' => $labour->name,
                    'father_name' => $labour->father_name,
                    'cnic' => $labour->cnic,
                    'mobile' => $labour->mobile,
                    'designation' => $labour->designation,
                    'rate' => number_format($currentRate, 0),
                    'days' => number_format($days, 0),
                    'overtime' => number_format($totalOT, 0),
                    'amount' => number_format($amount, 0),
                    'remaningAmount' => number_format($remaningAmount, 0),
                    'remaningAmounts' => $remaningAmount,
                    'advance' => $labour->advance,
                    'amount_raw' => $amount,
                    'ratings' => number_format($ratings, 1),
                    'attendance_ids' => json_encode($attendanceIds, JSON_UNESCAPED_UNICODE), // ✅ real attendance IDs
                    'attendance_dates' => json_encode($attendanceDates, JSON_UNESCAPED_UNICODE), // ✅ real attendance IDs
                    'paid_status' => optional($labour->attendances->first())->paid_status
                ];
            });
        $x['total_amount'] = $personWiseReports->sum('amount_raw');
        $x['total_remaningAmount'] = $personWiseReports->sum('remaningAmounts');
        // Render table partial
        return $x;
    }



    public function create()
    {
        return view('labours.create');
    }

    private function projectLabours(int $projectId)
    {
        return Labour::query()->forProject($projectId)
            ->with(['projectAssignments' => fn ($q) => $q->where('project_id', $projectId)->with('site')]);
    }

    private function attendanceLabours(int $projectId, array $days, ?int $siteId = null)
    {
        $query = $this->projectLabours($projectId)
            ->where(function ($scope) use ($projectId, $days) {
                $scope->where('status', 'active')->orWhereHas('attendances',
                    fn ($q) => $q->where('project_id', $projectId)->whereIn('date', $days));
            })
            ->with(['attendances' => fn ($q) => $q->where('project_id', $projectId)->whereIn('date', $days)
                ->when($siteId !== null, fn ($q) => $q->where('site_id', $siteId))->with('site')]);
        if ($siteId !== null) {
            $query->where(function ($scope) use ($projectId, $days, $siteId) {
                $scope->whereHas('projectAssignments', fn ($q) => $q->where('project_id', $projectId)->where('site_id', $siteId))
                    ->orWhereHas('attendances', fn ($q) => $q->where('project_id', $projectId)->whereIn('date', $days)->where('site_id', $siteId));
            });
        }
        return $query;
    }

    private function validateAssignmentSite(int $projectId, int $siteId): void
    {
        $site = Site::where('project_id', $projectId)->whereKey($siteId);
        if (Schema::hasColumn('sites', 'is_active')) $site->where('is_active', true);
        if (!$site->exists()) {
            throw ValidationException::withMessages(['site_id' => 'Select an active site in the selected project.']);
        }
    }

    public function store(Request $request)
    {
        $selectedProjectId = (int) getSelectedTown();
        abort_unless($selectedProjectId > 0, 422, 'Select a project before adding labour.');
        abort_unless(Schema::hasTable('labour_project_assignments'), 409, 'Install the labour project assignment migration first.');
        $existing = $request->boolean('assign_existing');
        $validated = $request->validate([
            'assign_existing' => 'nullable|boolean',
            'name' => 'required|string|max:255',
            'father_name' => 'required|string|max:255',
            'cnic' => $existing ? 'required|string|max:20' : 'required|string|max:20|unique:labours,cnic',
            'phone' => $existing ? 'nullable|string|max:20' : 'nullable|string|max:20|unique:labours,phone',
            'role' => 'nullable|string|max:20',
            'daily_wage' => $existing ? 'nullable|numeric|min:0' : 'required|numeric|min:0',
            'site_id' => 'required|integer|min:1',
        ]);
        $siteId = (int) $validated['site_id'];
        DB::transaction(function () use ($selectedProjectId, $siteId, $validated, $existing) {
            DB::table('projects')->where('id', $selectedProjectId)->lockForUpdate()->firstOrFail();
            $this->validateAssignmentSite($selectedProjectId, $siteId);
            if ($existing) {
                // Operators identify the worker from known details. Never expose
                // another project's global worker directory or change identity here.
                $labour = Labour::query()->where('cnic', $validated['cnic'])->lockForUpdate()->first();
                if (!$labour || strcasecmp(trim($labour->name), trim($validated['name'])) !== 0
                    || strcasecmp(trim((string) $labour->father_name), trim($validated['father_name'])) !== 0) {
                    throw ValidationException::withMessages(['cnic' => 'No matching worker identity. Check CNIC, name and father name.']);
                }
            } else {
                $labour = Labour::create(collect($validated)->except(['site_id', 'assign_existing'])->all()
                    + ['join_date' => now()->toDateString()]);
            }
            if (LabourProjectAssignment::where('project_id', $selectedProjectId)->where('labour_id', $labour->id)->exists()) {
                throw ValidationException::withMessages(['site_id' => 'This worker is already assigned to the selected project. Edit the worker to change the site.']);
            }
            LabourProjectAssignment::create(['project_id' => $selectedProjectId, 'labour_id' => $labour->id, 'site_id' => $siteId]);
        });
        $labours = $this->projectLabours($selectedProjectId)->get();
        return response()->json([
            'success' => 'Labour assigned successfully.',
            'view' => view('admin.labours.labour', compact('labours'))->render(),
        ]);
    }
    public function siteStore(Request $request)
    {
        $selectedProjectId = (int) getSelectedTown();
        abort_unless($selectedProjectId > 0, 422, 'Select a project before saving a site.');
        $validated = $request->validate([
            'site_id' => ['nullable', 'integer', 'min:1'],
            'site_name' => ['required', 'string', 'max:255'],
            'site_address' => ['required', 'string', 'max:255'],
            'accounts_id' => ['required', 'integer', 'exists:head_accountings,id'],
            'subaccounts_id' => ['required', 'integer', 'exists:subhead_accountings,id'],
            'is_active' => ['nullable', 'boolean'],
            'status_reason' => ['nullable', 'string', 'max:500'],
        ]);
        $mapping = ProjectHeadSubhead::availableForPosting()
            ->where('project_id', $selectedProjectId)
            ->where('head_accounting_id', $validated['accounts_id'])
            ->where('subhead_accounting_id', $validated['subaccounts_id'])
            ->first();
        if (!$mapping) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'subaccounts_id' => 'Select an active account mapping in the selected project.',
            ]);
        }

        DB::transaction(function () use ($validated, $selectedProjectId, $mapping) {
            $oldStatus = 1;
            if (!empty($validated['site_id'])) {
                $site = Site::where('project_id', $selectedProjectId)->lockForUpdate()->findOrFail($validated['site_id']);
                $oldStatus = (int) ($site->is_active ?? 1);
            } else {
                $site = new Site();
                $site->project_id = $selectedProjectId;
            }
            $newStatus = empty($validated['site_id'])
                ? 1
                : (array_key_exists('is_active', $validated) ? (int) $validated['is_active'] : $oldStatus);
            if (Schema::hasColumn('sites', 'is_active')) {
                $site->is_active = $newStatus;
            }
            $site->site_name = $validated['site_name'];
            $site->site_address = $validated['site_address'];
            $site->head_accounting_id = $validated['accounts_id'];
            // Respect the installed FK target (legacy schemas used the master ID).
            $pivotForeignKey = collect(Schema::getForeignKeys('sites'))->contains(fn ($fk) =>
                $fk['columns'] === ['subhead_accounting_id'] && $fk['foreign_table'] === 'project_head_subheads');
            $site->subhead_accounting_id = $pivotForeignKey ? $mapping->id : $validated['subaccounts_id'];
            if (Schema::hasColumn('sites', 'project_head_subhead_id')) {
                $site->project_head_subhead_id = $mapping->id;
            }
            $needsCode = Schema::hasColumn('sites', 'site_code') && empty($site->site_code);
            if ($needsCode) {
                $site->site_code = app(\App\Services\Numbering\ProjectDocumentSequence::class)->next($selectedProjectId, 'site');
            }
            $site->save();
             if ($oldStatus !== $newStatus) {
                abort_unless(Schema::hasTable('account_definition_status_audits'), 409, 'Install the account status audit migration before changing a site status.');
                app(\App\Services\Finance\AccountDefinitionStatusAudit::class)->record(
                    'site', (int) $site->id, $oldStatus, $newStatus,
                    (string) ($validated['status_reason'] ?? ''), Auth::id()
                );
            }
        });
        $sites = Site::where('project_id', $selectedProjectId)->orderBy('site_name')->get();
        $view = '';
        $view .= view('admin.labours.sites', compact('sites'))->render();

        return response()->json([
            'success' => 'Site saved successfully.',
            'view' => $view
        ]);
    }
    public function attendanceStore(Request $request)
    {
        $selectedProjectId = (int) getSelectedTown();
        abort_unless($selectedProjectId > 0, 422, 'Select a project before saving attendance.');
        $validated = $request->validate([
            'labour_id' => 'required|exists:labours,id',
            'site_id' => 'nullable|exists:sites,id',
            'date' => 'required|date',
            'status' => 'required|in:present,absent,leave,holiday,not-marked',
            'hours' => 'nullable|numeric|min:0',
            'ot_hours' => 'nullable|numeric|min:0',
            'rate' => 'nullable|numeric|min:0',
            'ratings' => 'nullable',
        ]);

        $labour = $this->projectLabours($selectedProjectId)->findOrFail($validated['labour_id']);
        if (empty($validated['site_id'])) $validated['site_id'] = $labour->assignedSite($selectedProjectId);
        if (empty($validated['site_id']) && $validated['status'] === 'present') {
            throw ValidationException::withMessages(['site_id' => 'Select an active site for attendance.']);
        }
        if (!empty($validated['site_id'])) {
            $siteQuery = Site::where('project_id', $selectedProjectId);
            if (Schema::hasColumn('sites', 'is_active')) {
                $siteQuery->where('is_active', true);
            }
            $siteQuery->findOrFail($validated['site_id']);
        }

        // Auto-calculate amount if not provided
        if (empty($validated['amount']) && isset($validated['rate'])) {
            $hours = $validated['hours'] ?? 0;
            $ot = $validated['ot_hours'] ?? 0;
            $rate = $validated['rate'];
            $oneHourRate = $rate / 8;
            $validated['amount'] = ($hours + $ot) * $oneHourRate;
        }

        $validated['marked_by'] = auth()->id();
        $validated['project_id'] = $selectedProjectId;
        $attendance = DB::transaction(function () use ($validated, $selectedProjectId) {
            $query = LabourAttendance::where('project_id', $selectedProjectId)
                ->where('labour_id', $validated['labour_id'])
                ->whereDate('date', $validated['date']);
            if (empty($validated['site_id'])) {
                $query->whereNull('site_id');
            } else {
                $query->where('site_id', $validated['site_id']);
            }
            $attendance = $query->lockForUpdate()->first() ?? new LabourAttendance();
            $attendance->fill($validated);
            $attendance->save();
            return $attendance;
        });
        $attendance['name'] = $labour->name;
        $attendance['role'] = $labour->role;

        return response()->json([
            'success' => true,
            'data' => $attendance,
            'message' => 'Attendance saved successfully',
        ]);
    }



    public function update(Request $request, Labour $labour)
    {
        $selectedProjectId = (int) getSelectedTown();
        Labour::query()->forProject($selectedProjectId)->findOrFail($labour->id);
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'father_name' => 'required|string|max:255',
            'cnic' => 'required|string|max:20|unique:labours,cnic,' . $labour->id,
            'phone' => 'nullable|string|max:20|unique:labours,phone,' . $labour->id,
            'role' => 'nullable|string|max:20',
            'daily_wage' => 'required|numeric|min:0',
            'site_id' => 'required|integer|min:1',
        ]);
        DB::transaction(function () use ($selectedProjectId, $labour, $validated) {
            $this->validateAssignmentSite($selectedProjectId, (int) $validated['site_id']);
            $assignment = LabourProjectAssignment::where('project_id', $selectedProjectId)
                ->where('labour_id', $labour->id)->lockForUpdate()->firstOrFail();
            $labour = Labour::query()->whereKey($labour->id)->lockForUpdate()->firstOrFail();
            $labour->fill(collect($validated)->except('site_id')->all());
            if ($labour->isDirty() && $labour->projectAssignments()->count() > 1
                && !auth()->user()?->hasAnyRole(['superadmin','super-admin'])) {
                throw ValidationException::withMessages(['name' => 'Worker identity is shared across assigned projects. Only an administrator may change shared identity details.']);
            }
            $labour->save();
            $assignment->update(['site_id' => $validated['site_id']]);
        });
        $labours = $this->projectLabours($selectedProjectId)->get();
        $view = '';
        $view .= view('admin.labours.labour', compact('labours'))->render();

        return response()->json([
            'success' => 'Labour added successfully.',
            'view' => $view
        ]);
        // return redirect()->route('labours.index')->with('success', 'Labour updated successfully.');
    }
    public function updateStatus($id)
    {
        $labour = Labour::query()->forProject((int) getSelectedTown())->findOrFail($id);
        abort_if($labour->projectAssignments()->count() > 1, 409, 'This worker is assigned to multiple projects; global status changes require review.');
        $labour->status = $labour->status === 'active' ? 'inactive' : 'active';
        $labour->save();

        return redirect()->route('labours.index')->with('success', 'Status updated successfully!');
    }


    public function destroy(Labour $labour)
    {
        Labour::query()->forProject((int) getSelectedTown())->findOrFail($labour->id);
        abort_if($labour->projectAssignments()->count() > 1, 409, 'This worker is assigned to multiple projects; global deletion is not allowed.');
        $labour->delete();

        return redirect()->route('labours.index')->with('success', 'Labour deleted successfully.');
    }

    public function attendanceReport(Request $request)
    {
        $request->validate(
            [
                'week' => 'required',
                'site_id' => 'required|integer|exists:sites,id',
            ],
            [
                'week.required' => 'Please select a week before generating the report.',
                'site_id.required' => 'Please select a site to continue.',
                'site_id.integer' => 'Invalid site selected.',
                'site_id.exists' => 'The selected site does not exist.',
            ]
        );
        $x = $this->buildSiteWiseReport($request);
        // Render table partial
        $view = view('admin.labours.site-report', $x)->render();

        return response()->json([
            'success' => true,
            'start_date' => $request->start_date,
            'end_date' => $request->end_date,
            'site_id' => $request->site_id,
            'attendanceIds' => $x['attendanceIds'], // ✅ perfect output here
            'total_amount' => number_format($x['total_amount'], 2),
            'reports' => json_encode(self::siteVoucherDetailPayload($x['reports']), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'view' => $view
        ]);
    }

    /**
     * Keep human-readable grouping in the rendered report, not in the
     * numeric voucher detail fields consumed by createVoucher().
     */
    private static function siteVoucherDetailPayload(iterable $reports): array
    {
        $payload = [];
        foreach ($reports as $report) {
            foreach (['rate', 'days', 'overtime', 'amount'] as $field) {
                $report[$field] = str_replace(',', '', (string) $report[$field]);
            }
            $payload[] = $report;
        }
        return $payload;
    }

    public function printSiteReport(Request $request)
    {
        $request->validate(
            [
                'week' => 'required',
                'site_id' => 'required|integer|exists:sites,id',
            ],
            [
                'week.required' => 'Please select a week before generating the report.',
                'site_id.required' => 'Please select a site to continue.',
                'site_id.integer' => 'Invalid site selected.',
                'site_id.exists' => 'The selected site does not exist.',
            ]
        );
        $x = $this->buildSiteWiseReport($request);
        $x['start'] = $request->start_date;
        $x['end'] = $request->end_date;
        $x['site_name'] = Site::where('project_id', (int) getSelectedTown())->find($request->site_id)?->site_name;
        // Render table partial
        return view('admin.labours.print-site-report', $x);
    }
    private function buildSiteWiseReport($request)
    {
        $selectedProjectId = getSelectedTown();
        $startOfWeek = Carbon::parse($request->start_date);

        // End of week should be Thursday (6 days after Friday)
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $days[] = $startOfWeek->copy()->addDays($i)->format('Y-m-d');
        }

        $reports = Labour::query()->forProject((int) getSelectedTown())
            ->select('labours.id', 'labours.name', 'labours.father_name', 'labours.cnic', 'labours.phone as mobile', 'labours.role as designation')
            ->with([
                'attendances' => function ($query) use ($request, $days, $selectedProjectId) {
                    $query->whereIn('date', $days)
                        ->where('project_id', $selectedProjectId)
                        ->where('site_id', $request->site_id)
                        ->where('status', 'present');
                    if ($request->id == 'voucherBtnSiteRun') {
                        $query->where('voucher_status', 'notcreated');
                    }
                }
            ])
            ->whereHas('attendances', function ($query) use ($request, $days) {
                $query->whereIn('date', $days)
                    ->where('project_id', getSelectedTown())
                    ->where('site_id', $request->site_id)
                    ->where('status', 'present');
                if ($request->id == 'voucherBtnSiteRun') {
                    $query->where('voucher_status', 'notcreated');
                }
            })
            ->get()
            ->map(function ($labour) {

                // ✅ Collect attendance IDs for this labour
                $attendanceIds = $labour->attendances->pluck('id')->toArray();

                $totalHours = $labour->attendances->sum('hours');
                $totalOT = $labour->attendances->sum('ot_hours');

                $rate = optional($labour->attendances->first())->rate
                    ?? $labour->daily_wage
                    ?? 0;

                $days = $totalHours / 8;
                $amount = ($days * $rate) + ($totalOT * ($rate / 8));

                return [
                    'id' => $labour->id,
                    'name' => $labour->name,
                    'father_name' => $labour->father_name,
                    'cnic' => $labour->cnic,
                    'mobile' => $labour->mobile,
                    'designation' => $labour->designation,
                    'rate' => number_format($rate, 0),
                    'days' => number_format($days, 0),
                    'overtime' => number_format($totalOT, 0),
                    'amount' => number_format($amount, 0),
                    'amount_raw' => $amount,   // used for grand total
                    'attendance_ids' => $attendanceIds, // ✅ real attendance IDs
                ];
            });

        // ✅ Grand Total
        $x['total_amount'] = $reports->sum('amount_raw');

        // Remove helper amount_raw from final report
        $x['reports'] = $reports->map(function ($r) {
            unset($r['amount_raw']);
            return $r;
        });

        // Collect ALL attendance IDs for voucher, flatten & unique
        $x['attendanceIds'] = $reports
            ->pluck('attendance_ids')
            ->flatten()
            ->unique()
            ->values()
            ->toArray();

        return $x;
    }
    public function personAttendanceReport(Request $request)
    {
        $request->validate([
            'week' => 'required|date',
        ]);

        $x = $this->buildPersonWiseReport($request);
        $view = '';
        $view .= view('admin.labours.person-wise-report', $x)->render();
        return response()->json([
            'success' => true,
            'x' => $x,
            'view' => $view
        ]);
    }
    public function printPersonReport(Request $request)
    {
        $request->validate([
            'week' => 'required|date',
            'report_filter_applied' => 'nullable|boolean',
            'report_labour_ids' => 'sometimes|array',
            'report_labour_ids.*' => 'required|integer|min:1|distinct',
        ]);
        $x = $this->buildPersonWiseReport($request);
        // The browser supplies order/selection only. All displayed values and
        // totals still come from the existing authorized, project/week report.
        if ($request->boolean('report_filter_applied')) {
            $authorizedRows = $x['personWiseReports']->keyBy('id');
            $x['personWiseReports'] = collect($request->input('report_labour_ids', []))
                ->map(fn ($id) => $authorizedRows->get((int) $id))->filter()->values();
            $x['total_amount'] = $x['personWiseReports']->sum('amount_raw');
            $x['total_remaningAmount'] = $x['personWiseReports']->sum('remaningAmounts');
        }
        $x['start'] = $request->start_date;
        $x['end'] = $request->end_date;
        $x['request'] = $request->except(['_token', 'week', 'start_date', 'end_date', 'report_filter_applied', 'report_labour_ids']);
        return view('admin.labours.print-person-wise-report', $x);
    }


    public function checkValidate(Request $request)
    {
        // dd($request->all());
        $query = Labour::query()->forProject((int) getSelectedTown());
        if (!$request->filled('cnic') && !$request->filled('phone')) return response()->json(['exists' => false]);
        if ($request->has('name') && $request->name)
            $query->where('name', $request->name);
        if ($request->has('cnic') && $request->cnic)
            $query->where('cnic', $request->cnic);
        if ($request->has('phone') && $request->phone)
            $query->where('phone', $request->phone);
        $exist = $query->exists();
        return response()->json(['exists' => $exist]);
    }

    public function loadAttendanceWeek(Request $request)
    {
        $x = $this->loadAttendance($request);
        $view = '';
        $view .= view('admin.labours.attn-board', $x)->render();

        return response()->json([
            'success' => true,
            'view' => $view
        ]);

        return [$startOfWeek, $endOfWeek, $days];
    }
    public function printAttendanceReport(Request $request)
    {
        $x = $this->loadAttendance($request);
        $x['start'] = $request->start_date;
        $x['end'] = $request->end_date;
        $x['site_name'] = Site::where('project_id', (int) getSelectedTown())->find($request->site_id)?->site_name;
        return view('admin.labours.print-attn-board', $x);
    }

    public function siteVouchers(Request $request)
    {
        $selectedProjectId = getSelectedTown();
        $siteId = $request->site_id;
        $start_date = $request->start_date;
        $end_date = $request->end_date;

        // if (empty($siteId)) {
        //     $view = view('admin.labours.site-vouchers', [
        //         'siteVouchers' => collect(),
        //         'selectedSite' => null,
        //     ])->render();

        //     return response()->json([
        //         'success' => true,
        //         'view' => $view,
        //     ]);
        // }

        $selectedSite = Site::where('project_id', $selectedProjectId)->find($siteId);


        // if (!$selectedSite) {
        //     return response()->json([
        //         'success' => false,
        //         'message' => 'Invalid site selected.',
        //     ], 422);
        // }

        $view = view('admin.labours.site-vouchers', [
            'siteVouchers' => $this->getSiteVoucherList($selectedSite, $selectedProjectId, $start_date, $end_date)['vouchers'],
            'siteVouchersNotCreated' => $this->getSiteVoucherList($selectedSite, $selectedProjectId, $start_date, $end_date)['vouchersNotCreated'],
            'selectedSite' => $selectedSite,
        ])->render();

        return response()->json([
            'success' => true,
            'view' => $view,
        ]);
    }

    public function createVoucher(Request $request)
    {
        if (\App\Services\Finance\FinanceWorkflowAccess::selected()) {
            $projectId = (int) getSelectedTown();
            \App\Services\Finance\FinanceWorkflowAccess::authorize($projectId);
            $data = $request->validate([
                'request_key' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{16,128}$/D'],
                'date' => ['required', 'date_format:Y-m-d'], 'site_id' => ['required', 'integer', 'min:1'],
                'contractor_id' => ['nullable', 'integer', 'min:1'],
                'start_date' => ['required', 'date_format:Y-m-d'], 'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date'],
                'attendance_ids' => ['required', 'string', 'regex:/^[1-9][0-9]*(?:,[1-9][0-9]*)*$/D'],
                'amount' => ['required', 'regex:/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D'],
                'posting_lines' => ['required', 'array', 'min:2', 'max:100'],
                'posting_lines.*.account_id' => ['required', 'integer', 'min:1'],
                'posting_lines.*.debit' => ['required', 'regex:/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D'],
                'posting_lines.*.credit' => ['required', 'regex:/^[0-9]{1,10}(?:\.[0-9]{1,2})?$/D'],
            ]);
            $ids = array_map('intval', explode(',', $data['attendance_ids']));
            abort_unless(count($ids) <= 1000 && count(array_unique($ids)) === count($ids), 422, 'Attendance IDs must be unique.');
            try {
                $journal = (new \App\Services\Finance\OriginalAttendanceWorkflow())->post($projectId, $data, $ids, (int) Auth::id());
            } catch (\DomainException $e) { abort(409, 'Attendance voucher could not be posted.'); }
            return response()->json(['success' => true, 'voucher_id' => $journal, 'toLedgerData' => null, 'fromLedgerData' => null]);
        }
        $traceId = (string) Str::uuid();
        $log = Log::channel('labour');
        $authUserId = auth()->id();
        $siteId = $request->site_id;
        $selectedProjectId = getSelectedTown();
        $contractorId = $request->input('contractor_id');
        $amountRaw = str_replace(',', '', (string) $request->amount);
        $amount = is_numeric($amountRaw) ? (string) $amountRaw : null;
        // Attendance IDs are financial source identities, not a free-form
        // comma-separated list. Reject duplicates, invalid IDs and empties.
        $rawAttendanceIds = explode(',', (string) $request->attendance_ids);
        $ids = array_values(array_filter(array_map('trim', $rawAttendanceIds), fn ($id) => $id !== ''));
        if (!$ids || count($ids) !== count($rawAttendanceIds) ||
            count(array_unique($ids)) !== count($ids) ||
            collect($ids)->contains(fn ($id) => !ctype_digit($id) || (int) $id <= 0)) {
            return response()->json([
                'success' => false,
                'error_key' => 'invalid_attendance_ids',
                'message' => 'Select a valid unique set of attendance records.',
            ], 422);
        }

        $log->info('labour.createVoucher.start', [
            'trace_id' => $traceId,
            'auth_user_id' => $authUserId,
            'site_id' => $siteId,
            'selectedProjectId' => $selectedProjectId,
            'amount' => $amount,
            'attendance_ids_count' => count($ids),
        ]);

        try {
            if (empty($siteId)) {
                $errorKey = 'invalid_site';
                $log->warning('labour.createVoucher.warn', [
                    'trace_id' => $traceId,
                    'auth_user_id' => $authUserId,
                    'site_id' => $siteId,
                    'selectedProjectId' => $selectedProjectId,
                    'error_key' => $errorKey,
                ]);
                return response()->json([
                    'success' => false,
                    'error_key' => $errorKey,
                    'message' => 'Invalid site selected.',
                    'trace_id' => $traceId,
                ], 422);
            }

            // Money must be canonical positive decimal input; PHP is_numeric()
            // also accepts scientific notation and values beyond DECIMAL range.
            if (!preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', $amountRaw) ||
                (float) $amountRaw <= 0) {
                $errorKey = 'invalid_amount';
                $log->warning('labour.createVoucher.warn', [
                    'trace_id' => $traceId,
                    'auth_user_id' => $authUserId,
                    'site_id' => $siteId,
                    'selectedProjectId' => $selectedProjectId,
                    'error_key' => $errorKey,
                ]);
                return response()->json([
                    'success' => false,
                    'error_key' => $errorKey,
                    'message' => 'Invalid amount.',
                    'trace_id' => $traceId,
                ], 422);
            }

            if (empty($selectedProjectId)) {
                $errorKey = 'invalid_project';
                $log->warning('labour.createVoucher.warn', [
                    'trace_id' => $traceId,
                    'auth_user_id' => $authUserId,
                    'site_id' => $siteId,
                    'selectedProjectId' => $selectedProjectId,
                    'error_key' => $errorKey,
                ]);
                return response()->json([
                    'success' => false,
                    'error_key' => $errorKey,
                    'message' => 'Invalid project selection.',
                    'trace_id' => $traceId,
                ], 422);
            }

            $contractor = null;
            if ($contractorId !== null && $contractorId !== '') {
                $contractor = Contractor::where('project_id', $selectedProjectId)
                    ->where('is_active', true)->find($contractorId);
                if (!$contractor) {
                    return response()->json(['success' => false, 'error_key' => 'invalid_contractor', 'message' => 'Select an active contractor from this project.'], 422);
                }
            }

            $labours = json_decode((string) $request->detail, true);
            if (!is_array($labours) || !array_is_list($labours) || !$labours ||
                collect($labours)->contains(fn ($labour) =>
                    !is_array($labour) ||
                    !isset($labour['name'], $labour['days'], $labour['rate']) ||
                    !is_string($labour['name']) || trim($labour['name']) === '' ||
                    !is_numeric($labour['days']) || !is_numeric($labour['rate'])
                )) {
                return response()->json([
                    'success' => false,
                    'error_key' => 'invalid_labour_detail',
                    'message' => 'Labour voucher detail must contain valid labour entries.',
                ], 422);
            }
            $log->info('labour.createVoucher.input_parsing_done', [
                'trace_id' => $traceId,
                'auth_user_id' => $authUserId,
                'site_id' => $siteId,
                'selectedProjectId' => $selectedProjectId,
                'amount' => (string) $amountRaw,
                'attendance_ids_count' => count($ids),
            ]);

            $site = Site::where('project_id', $selectedProjectId)->find($siteId);
            if (!$site || (int) $site->project_id !== (int) $selectedProjectId
                || (Schema::hasColumn('sites', 'is_active') && !(bool) $site->is_active)) {
                $errorKey = 'invalid_site';
                $log->warning('labour.createVoucher.warn', [
                    'trace_id' => $traceId,
                    'auth_user_id' => $authUserId,
                    'site_id' => $siteId,
                    'selectedProjectId' => $selectedProjectId,
                    'error_key' => $errorKey,
                ]);
                return response()->json([
                    'success' => false,
                    'error_key' => $errorKey,
                    'message' => 'Invalid site selected.',
                    'trace_id' => $traceId,
                ], 422);
            }
            $log->info('labour.createVoucher.site_loaded', [
                'trace_id' => $traceId,
                'auth_user_id' => $authUserId,
                'site_id' => $siteId,
                'selectedProjectId' => $selectedProjectId,
            ]);

            $project_head_subheads_id = null;

            $labourNames = collect($labours)->map(function ($labour) {
                return $labour['name']
                    . ' (' . $labour['days'] . ' days'
                    . ', wage: ' . $labour['rate'] . ')';
            })->implode(', ');
            // Reject invalid or reversed business periods before any voucher write.
            // Carbon::parse() accepts relative dates and silently normalizes some
            // malformed values, which is unsuitable for a financial source.
            $startDate = (string) $request->input('start_date', '');
            $endDate = (string) $request->input('end_date', '');
            $startParsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $startDate);
            $endParsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $endDate);
            if (!$startParsed || !$endParsed ||
                $startParsed->format('Y-m-d') !== $startDate ||
                $endParsed->format('Y-m-d') !== $endDate ||
                $startParsed > $endParsed) {
                return response()->json([
                    'success' => false,
                    'error_key' => 'invalid_labour_period',
                    'message' => 'Select a valid labour date range.',
                ], 422);
            }
            $start = $startParsed->format('d M Y');
            $end = $endParsed->format('d M Y');

            $site = Site::where('project_id', $selectedProjectId)->find($request->site_id);
            $siteName = $site?->site_name ?? 'Unknown Site';
            $voucherDescription = "Labour payment for Site: {$siteName}" . ($contractor ? " | Contractor: {$contractor->name}" : '');
            $labourAccountDesc = ($contractor ? "Contractor payable: {$contractor->name} | " : '') . "Labour payable for {$labourNames} ({$start} - {$end})";
            $siteAccountDesc = "Labour expense charged to Site: {$siteName}";

            // Voucher number is allocated only after the project lock below.
            $voucherNumber = null;
            $log->info('labour.createVoucher.voucher_number_computed', [
                'trace_id' => $traceId,
                'auth_user_id' => $authUserId,
                'site_id' => $siteId,
                'selectedProjectId' => $selectedProjectId,
                'voucher_number' => 'pending_project_lock',
                'amount' => (string) $amountRaw,
            ]);

            // Keep Labour JV header and both ledger legs on one voucher
            // number. Independent allocators could previously disagree.
            $journalVoucherData = [
                'voucher_number' => $voucherNumber,
                'type' => 'JV',
                'reference' => null,
                'date' => Carbon::now()->format('Y-m-d'),
                'description' => $voucherDescription,
                'total_debit' => $amountRaw,
                'total_credit' => $amountRaw,
                'created_by' => $authUserId,
                'project_id' => $selectedProjectId,
            ];

            if ($contractor && Schema::hasColumn('journal_vouchers', 'contractor_id')) {
                $journalVoucherData['contractor_id'] = $contractor->id;
            }

            if ($this->journalVoucherHasSiteIdColumn()) {
                $journalVoucherData['site_id'] = $siteId;
            }

            // Header, details, ledger legs and attendance state must commit together.
            DB::beginTransaction();

            // Serialize first-time labour vouchers in this project, including when
            // there is no existing JV ledger row to lock. Voucher allocation must
            // occur inside this same transaction, after acquiring the project lock.
            if (!DB::table('projects')->where('id', $selectedProjectId)->lockForUpdate()->exists()) {
                throw new \DomainException('LABOUR_JV_PROJECT_NOT_FOUND');
            }

            $voucherNumber = app(\App\Services\Finance\ProjectVoucherAllocator::class)
                ->nextJournal((int) $selectedProjectId);
            $journalVoucherData['voucher_number'] = $voucherNumber;
            // Lock and validate every attendance before financial creation.
            // This prevents foreign-project/site or already-vouchered rows
            // being reassigned to a different voucher.
            $attendanceRows = LabourAttendance::query()
                ->whereIn('id', $ids)
                ->where('project_id', $selectedProjectId)
                ->where('site_id', $siteId)
                ->lockForUpdate()
                ->get();
            if ($attendanceRows->count() !== count($ids) ||
                $attendanceRows->contains(fn ($row) =>
                    (string) $row->voucher_status === 'created' ||
                    (string) $row->status !== 'present' ||
                    (string) $row->date < $startDate ||
                    (string) $row->date > $endDate
                )) {
                throw new \DomainException('LABOUR_ATTENDANCE_FINANCIAL_SOURCE_CONFLICT');
            }

            // Attendance is the authoritative source of the payable amount.
            // Never allow a forged client total to create balanced but incorrect
            // journal legs. Compare integer minor units, not binary floats.
            $toCents = static function ($value): ?int {
                $value = (string) $value;
                if (!preg_match('/^(\\d{1,12})(?:\\.(\\d{1,2}))?$/D', $value, $match)) {
                    return null;
                }
                $whole = (int) $match[1];
                if ($whole > intdiv(PHP_INT_MAX, 100)) {
                    return null;
                }
                return $whole * 100 + (int) str_pad($match[2] ?? '', 2, '0');
            };
            $expectedCents = $toCents($amountRaw);
            $actualCents = 0;
            foreach ($attendanceRows as $attendance) {
                $cents = $toCents($attendance->amount);
                if ($cents === null || $cents <= 0 || $actualCents > PHP_INT_MAX - $cents) {
                    throw new \DomainException('LABOUR_ATTENDANCE_AMOUNT_CONFLICT');
                }
                $actualCents += $cents;
            }
            if ($expectedCents === null || $actualCents !== $expectedCents) {
                throw new \DomainException('LABOUR_ATTENDANCE_AMOUNT_CONFLICT');
            }

            // Site.subhead_accounting_id is a definition ID, while both JV
            // details and ledger legs require the project_head_subheads row ID.
            // Resolve legacy sites only when their project/head/subhead tuple
            // identifies exactly one active project mapping.
            $lockedSite = Site::where('project_id', $selectedProjectId)->lockForUpdate()->findOrFail($siteId);
            if (Schema::hasColumn('sites', 'is_active') && !$lockedSite->is_active) {
                throw new \DomainException('LABOUR_SITE_ACCOUNT_MAPPING_CONFLICT');
            }
            $siteAccountQuery = ProjectHeadSubhead::availableForPosting()
                ->where('project_id', $selectedProjectId);
            if (Schema::hasColumn('sites', 'project_head_subhead_id') && $lockedSite->project_head_subhead_id) {
                $siteAccountQuery->whereKey((int) $lockedSite->project_head_subhead_id);
            } else {
                $siteAccountQuery->where('head_accounting_id', (int) $lockedSite->head_accounting_id)
                    ->where('subhead_accounting_id', (int) $lockedSite->subhead_accounting_id);
            }
            $siteAccounts = $siteAccountQuery->lockForUpdate()->limit(2)->get();
            if ($siteAccounts->count() !== 1) {
                throw new \DomainException('LABOUR_SITE_ACCOUNT_MAPPING_CONFLICT');
            }
            $project_head_subheads_id = (int) $siteAccounts->first()->id;
            if (Schema::hasColumn('sites', 'project_head_subhead_id') && !$lockedSite->project_head_subhead_id) {
                $lockedSite->project_head_subhead_id = $project_head_subheads_id;
                $lockedSite->save();
            }

            $journalVoucher = JournalVoucher::create($journalVoucherData);
            app(\App\Services\Finance\ProjectVoucherDisplayIdentity::class)->assign(
                (int) $selectedProjectId, 'journal_voucher', (int) $journalVoucher->id,
                'JV', substr((string) $journalVoucher->date, 0, 10)
            );
            $voucherNumber = $journalVoucher->voucher_number;
            $voucherDate = $journalVoucher->date;
            $log->info('labour.createVoucher.journal_voucher_created', [
                'trace_id' => $traceId,
                'auth_user_id' => $authUserId,
                'site_id' => $siteId,
                'selectedProjectId' => $selectedProjectId,
                'journal_voucher_id' => $journalVoucher->id,
            ]);

            try {
                $headSubheadId = $contractor
                    ? (int) $contractor->project_head_subhead_id
                    : app(\App\Services\Finance\FinancialAccountMapping::class)->resolve((int) $selectedProjectId, 'labour.payable');
            } catch (\Throwable $th) {
                $errorKey = 'missing_labour_subhead';
                $log->warning('labour.createVoucher.warn', [
                    'trace_id' => $traceId,
                    'auth_user_id' => $authUserId,
                    'site_id' => $siteId,
                    'selectedProjectId' => $selectedProjectId,
                    'error_key' => $errorKey,
                ]);
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'error_key' => $errorKey,
                    'message' => 'Labour subhead is not configured.',
                    'trace_id' => $traceId,
                ], 422);
            }
            if (empty($headSubheadId)) {
                $errorKey = 'missing_labour_subhead';
                $log->warning('labour.createVoucher.warn', [
                    'trace_id' => $traceId,
                    'auth_user_id' => $authUserId,
                    'site_id' => $siteId,
                    'selectedProjectId' => $selectedProjectId,
                    'error_key' => $errorKey,
                ]);
                DB::rollBack();
                return response()->json([
                    'success' => false,
                    'error_key' => $errorKey,
                    'message' => 'Labour subhead is not configured.',
                    'trace_id' => $traceId,
                ], 422);
            }
            $log->info('labour.createVoucher.head_subhead_resolved', [
                'trace_id' => $traceId,
                'auth_user_id' => $authUserId,
                'site_id' => $siteId,
                'selectedProjectId' => $selectedProjectId,
            ]);

            // Both JV legs must be active accounts owned by the same
            // project as the voucher. Never post cross-project or same-account
            // self-cancelling labour journals.
            $postingAccounts = [$headSubheadId, $project_head_subheads_id];
            if ((int) $headSubheadId === (int) $project_head_subheads_id ||
                \App\Models\ProjectHeadSubhead::availableForPosting()
                    ->where('project_id', $selectedProjectId)
                    ->whereIn('id', $postingAccounts)
                    ->distinct()
                    ->count('id') !== 2) {
                throw new \DomainException('LABOUR_JV_ACCOUNT_PROJECT_OR_BALANCE_CONFLICT');
            }

            JournalVoucherDetail::create([
                'journal_voucher_id' => $journalVoucher->id,
                'account_id' => $headSubheadId,
                'debit' => $amountRaw,
                'credit' => 0,
                'description' => $labourAccountDesc,
            ]);
            $log->info('labour.createVoucher.first_voucher_detail_created', [
                'trace_id' => $traceId,
                'auth_user_id' => $authUserId,
                'site_id' => $siteId,
                'selectedProjectId' => $selectedProjectId,
                'journal_voucher_id' => $journalVoucher->id,
            ]);

            $toLedgerData = Ledger::create([
                'type' => 'JV',
                'voucher_number' => $voucherNumber,
                'type_id' => $journalVoucher->id,
                'project_head_subheads_id' => $headSubheadId,
                'reference' => null,
                ...FinancialAmountColumns::amounts('ledgers',true,$amountRaw,0),
                'detail' => $labourAccountDesc,
                'create_by' => $authUserId,
                'is_active' => true,
                'status' => '0',
                'date' => $voucherDate,
            ]);
            $log->info('labour.createVoucher.to_ledger_created', [
                'trace_id' => $traceId,
                'auth_user_id' => $authUserId,
                'site_id' => $siteId,
                'selectedProjectId' => $selectedProjectId,
                'ledger_id' => $toLedgerData->id,
                'voucher_number' => $voucherNumber,
            ]);

            JournalVoucherDetail::create([
                'journal_voucher_id' => $journalVoucher->id,
                'account_id' => $project_head_subheads_id,
                'debit' => 0,
                'credit' => $amountRaw,
                'description' => $labourAccountDesc,
            ]);
            $log->info('labour.createVoucher.second_voucher_detail_created', [
                'trace_id' => $traceId,
                'auth_user_id' => $authUserId,
                'site_id' => $siteId,
                'selectedProjectId' => $selectedProjectId,
                'journal_voucher_id' => $journalVoucher->id,
            ]);

            $fromLedgerData = Ledger::create([
                'type' => 'JV',
                'voucher_number' => $voucherNumber,
                'type_id' => $journalVoucher->id,
                'project_head_subheads_id' => $project_head_subheads_id,
                'reference' => null,
                ...FinancialAmountColumns::amounts('ledgers',true,0,$amountRaw),
                'detail' => $labourAccountDesc,
                'create_by' => $authUserId,
                'is_active' => true,
                'status' => '0',
                'date' => $voucherDate,
            ]);
            $log->info('labour.createVoucher.from_ledger_created', [
                'trace_id' => $traceId,
                'auth_user_id' => $authUserId,
                'site_id' => $siteId,
                'selectedProjectId' => $selectedProjectId,
                'ledger_id' => $fromLedgerData->id,
                'voucher_number' => $voucherNumber,
            ]);

            LabourAttendance::whereIn('id', $ids)
                ->where('project_id', $selectedProjectId)
                ->where('site_id', $siteId)
                ->update(['voucher_status' => 'created']);
            $log->info('labour.createVoucher.attendance_updated', [
                'trace_id' => $traceId,
                'auth_user_id' => $authUserId,
                'site_id' => $siteId,
                'selectedProjectId' => $selectedProjectId,
                'attendance_ids_count' => count($ids),
            ]);

            DB::commit();

            $log->info('labour.createVoucher.success', [
                'trace_id' => $traceId,
                'auth_user_id' => $authUserId,
                'site_id' => $siteId,
                'selectedProjectId' => $selectedProjectId,
                'journal_voucher_id' => $journalVoucher->id,
                'to_ledger_id' => $toLedgerData->id,
                'from_ledger_id' => $fromLedgerData->id,
                'voucher_number' => $voucherNumber,
                'amount' => (string) $amountRaw,
                'attendance_ids_count' => count($ids),
            ]);

            return response()->json([
                'success' => true,
                'toLedgerData' => $toLedgerData,
                'fromLedgerData' => $fromLedgerData,
                'voucher_id' => $journalVoucher->id,
                'trace_id' => $traceId,
            ]);
        } catch (\Throwable $e) {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            // Source conflicts are expected validation failures, not a server
            // exception. Keep the internal source identity out of the response.
            if ($e instanceof \DomainException && in_array($e->getMessage(), [
                'LABOUR_ATTENDANCE_FINANCIAL_SOURCE_CONFLICT',
                'LABOUR_ATTENDANCE_AMOUNT_CONFLICT',
                'LABOUR_JV_ACCOUNT_PROJECT_OR_BALANCE_CONFLICT',
                'LABOUR_JV_PROJECT_NOT_FOUND',
                'LABOUR_SITE_ACCOUNT_MAPPING_CONFLICT',
            ], true)) {
                return response()->json([
                    'success' => false,
                    'error_key' => 'labour_financial_source_conflict',
                    'message' => 'Selected attendance cannot be posted as this voucher.',
                ], 422);
            }
            $errorKey = 'labour_voucher_failed';
            $log->error('labour.createVoucher.error', [
                'trace_id' => $traceId,
                'auth_user_id' => $authUserId,
                'site_id' => $siteId,
                'selectedProjectId' => $selectedProjectId,
                'amount' => $amount,
                'attendance_ids_count' => count($ids),
                'error_key' => $errorKey,
                'exception_class' => get_class($e),
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            return response()->json([
                'success' => false,
                'error_key' => $errorKey,
                'message' => 'Unable to create voucher. Please try again or contact support.',
                'trace_id' => $traceId,
            ], 500);
        }
    }

    private function getSiteVoucherList(Site $site = null, int $selectedProjectId, string $startDate, string $endDate)
    {
        $sitename = $site->site_name ?? 'All Sites';
        $siteVoucherDescription = "Labour payment for Site: {$sitename}";

        /*
    |--------------------------------------------------------------------------
    | Attendance Query
    |--------------------------------------------------------------------------
    */

        $attendanceQuery = LabourAttendance::query()
            ->with('site:id,site_name')
            ->where('project_id', $selectedProjectId)
            ->whereBetween('date', [$startDate, $endDate])
            ->where('voucher_status', '!=', 'created')
            ->where('status', 'present');

        if ($site) {

            // Return collection for single site too
            $attendances = $attendanceQuery
                ->where('site_id', $site->id)
                ->selectRaw('site_id, SUM(amount) as total_amount')
                ->groupBy('site_id')
                ->get();
        } else {

            // All sites grouped totals
            $attendances = $attendanceQuery
                ->selectRaw('site_id, SUM(amount) as total_amount')
                ->groupBy('site_id')
                ->orderBy('site_id')
                ->get();
        }

        /*
    |--------------------------------------------------------------------------
    | Journal Voucher Query
    |--------------------------------------------------------------------------
    */

        $query = JournalVoucher::query()
            ->with(
                $this->journalVoucherHasSiteIdColumn()
                    ? ['site', 'creator']
                    : ['creator']
            )
            ->where('project_id', $selectedProjectId)
            ->whereBetween('date', [$startDate, $endDate]);

        if (!$site) {
            $query->where(function ($labourQuery) {
                $labourQuery->where('description', 'LIKE', 'Labour payment for Site:%')
                    ->orWhere('description', 'LIKE', 'Labour attendance for %');
            });
        }

        if ($site) {

            if ($this->journalVoucherHasSiteIdColumn()) {

                $query->where(function ($voucherQuery) use ($site, $siteVoucherDescription) {

                    $voucherQuery->where('site_id', $site->id)

                        ->orWhere(function ($legacyQuery) use ($site, $siteVoucherDescription) {

                            $legacyQuery->whereNull('site_id')
                                ->where('description', $siteVoucherDescription);

                            if (!empty($site->project_head_subhead_id) || !empty($site->subhead_accounting_id)) {

                                $legacyQuery->whereHas('details', function ($detailQuery) use ($site) {

                                    $detailQuery->whereIn('account_id', array_values(array_unique(array_filter([
                                        $site->project_head_subhead_id ?? null,
                                        $site->subhead_accounting_id ?? null,
                                    ], fn ($id) => $id !== null))))
                                        ->where('credit', '>', 0);
                                });
                            }
                        });
                });
            } else {

                $query->where('description', 'LIKE', 'Labour payment for Site:%');

                if (!empty($site->project_head_subhead_id) || !empty($site->subhead_accounting_id)) {

                    $query->whereHas('details', function ($detailQuery) use ($site) {

                        $detailQuery->whereIn('account_id', array_values(array_unique(array_filter([
                            $site->project_head_subhead_id ?? null,
                            $site->subhead_accounting_id ?? null,
                        ], fn ($id) => $id !== null))))
                            ->where('credit', '>', 0);
                    });
                }
            }
        }
        return [
            'vouchers' => $query->latest('date')->latest('id')->get(),
            'vouchersNotCreated' => $attendances,
        ];
    }

    private function journalVoucherHasSiteIdColumn(): bool
    {
        if (self::$journalVoucherHasSiteIdColumn === null) {
            self::$journalVoucherHasSiteIdColumn = Schema::hasColumn('journal_vouchers', 'site_id');
        }

        return self::$journalVoucherHasSiteIdColumn;
    }

    public function updateRate(Request $request)
    {
        $selectedProjectId = (int) getSelectedTown();
        $request->validate([
            'labour_id'        => 'required|exists:labours,id',
            'daily_wage'       => 'required|numeric|min:0',
            'apply_from_date'  => 'required|date',
        ]);

        try {

            DB::transaction(function () use ($request, $selectedProjectId) {

                $labourId  = $request->labour_id;
                $newRate   = $request->daily_wage;
                $labour = Labour::query()->forProject($selectedProjectId)->lockForUpdate()->findOrFail($labourId);
                if ($labour->projectAssignments()->count() > 1 && !auth()->user()?->hasAnyRole(['superadmin','super-admin'])) {
                    throw new \DomainException('Worker rate belongs to a shared identity. Contact an administrator before changing it.');
                }

                $applyFrom = Carbon::parse($request->apply_from_date)->startOfDay();
                $today     = Carbon::today()->endOfDay();

                $headSubheadId = app(\App\Services\Finance\FinancialAccountMapping::class)->resolve((int) $selectedProjectId, 'labour.payable');

                /**
                 * ❌ Block if Journal Voucher already exists
                 */
                $exists = JournalVoucherDetail::where('account_id', $headSubheadId)
                    ->whereHas('journalVoucher', function ($q) use ($applyFrom) {
                        $q->whereDate('date', '>=', $applyFrom);
                    })
                    ->exists();

                if ($exists) {
                    throw new \Exception(
                        'Cannot update rate. Journal voucher already created for this date or later.'
                    );
                }

                /**
                 * ✅ Update Attendance
                 */
                LabourAttendance::where('project_id', $selectedProjectId)
                    ->where('labour_id', $labourId)
                    ->where('status', 'present')
                    ->whereBetween('date', [
                        $applyFrom->toDateString(),
                        $today->toDateString()
                    ])
                    ->chunkById(100, function ($records) use ($newRate) {

                        foreach ($records as $att) {

                            $hourlyRate = $newRate / 8;

                            $normalHours = min($att->hours, 8);
                            $otHours     = $att->ot_hours;

                            $normalAmount = $normalHours * $hourlyRate;
                            $otAmount     = $otHours * $hourlyRate;

                            $att->update([
                                'rate'   => $newRate,
                                'amount' => round($normalAmount + $otAmount, 2),
                            ]);
                        }
                    });

                /**
                 * ✅ Update Master Rate
                 */
                $labour->update(['daily_wage' => $newRate]);
            });
            return response()->json([
                'success' => true,
                'message' => 'Labour rate updated from selected date to today'
            ], 200);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage()
            ], 500);
        }
    }

    private function loadAttendance($request)
    {
        $request->validate(['week' => 'required|regex:/^[0-9]{4}-W[0-9]{2}$/D',
            'start_date' => 'required|date_format:Y-m-d', 'site_id' => 'nullable|integer|min:1', 'search' => 'nullable|string|max:255']);
        $x['selectedSiteId'] = $request->site_id;
        $startOfWeek = Carbon::parse($request->start_date)->startOfWeek(Carbon::FRIDAY);
        $days = [];
        for ($i = 0; $i < 7; $i++) {
            $days[] = $startOfWeek->copy()->addDays($i)->format('Y-m-d');
        }
        // LABOUR FILTER
        $selectedProjectId = (int) getSelectedTown();
        $siteId = $request->filled('site_id') ? (int) $request->site_id : null;
        if ($siteId !== null) Site::where('project_id', $selectedProjectId)->findOrFail($siteId);
        $query = $this->attendanceLabours($selectedProjectId, $days, $siteId);
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                if (preg_match('/\d/', $search)) {
                    $q->where('phone', 'like', "%{$search}%")->orWhere('cnic', 'like', "%{$search}%");
                } else {
                    $q->where('name', 'like', "%{$search}%");
                }
            });
        }

        $x['attendance_labours'] = $query->get();
        $x['week'] = $startOfWeek->toDateString();
        return $x;
    }
}
