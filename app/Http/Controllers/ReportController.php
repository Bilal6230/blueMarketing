<?php

namespace App\Http\Controllers;

use App\Services\Finance\FinancialAmountColumns;

use App\Models\CustomerLedger;
use App\Models\Lead;
use App\Models\Ledger;
use App\Models\User;
use App\Models\Work;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use App\Models\Role;
use RealRashid\SweetAlert\Facades\Alert;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Auth;
use App\Repository\Lead\LeadRepository as lead_repo;
use App\Models\Project;
use App\Models\ProjectHeadSubhead;
use App\Models\SubheadAccounting;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $validated = $request->validate([
            'filter' => ['nullable', 'string', Rule::in(['all', 'schedule', 'today'])],
            'user' => ['nullable', 'integer', 'min:1'],
        ]);

        $actor=$request->user()??Auth::user();
        $project=(int)getSelectedTown();
        abort_unless($actor && $actor->can('read lead') && \App\Services\Communication\LeadApprovalNotifications::projectAccess($actor,$project),403);
        $admin=$actor->hasRole('superadmin');
        $filter=$validated['filter']??'all';
        $userID=isset($validated['user'])?(int)$validated['user']:($admin?null:(int)$actor->id);
        if($userID!==null){
            abort_unless($admin||(int)$actor->id===$userID,403);
            abort_unless(User::whereKey($userID)->where('project_id',$project)->where('status_id',1)->exists()||($admin&&$userID===(int)$actor->id),404);
        }
        $query=\App\Models\Lead::query()->where('project_id',$project)->where('is_active',1)->whereNull('deleted_at');
        if (!$admin || $userID!==null) $query->crmAccessible($userID);
        if($filter==='schedule')$query->where('follow_up','<',now())->whereIn('follow_status',\App\Services\Crm\FollowUpStatus::OPEN);
        elseif($filter==='today')$query->whereDate('created_at',now('Asia/Karachi')->toDateString());
        $x['title']='CRM Leads Report';
        $x['data']=$query->with(['project:id,project','users:id,name'])->get()->each(fn($lead)=>$lead->project_name=$lead->project?->project??'No Project');
        $x['role']=Role::get();
        $x['users']=User::where('project_id',$project)->where('status_id',1)->when(!$admin,fn($q)=>$q->whereKey($actor->id))->get();
        $x['power']=$admin?'superadmin':($actor->roles->first()?->name??'user');
        $x['filter']=['type'=>$filter,'user'=>$userID];
        $x['projects']=Project::whereKey($project)->get();


        return view('admin.reports.admin_lead', $x);
    }

    public function users_report(Request $request)
    {
        $request->validate(['date_range'=>'nullable|string|max:30']);
        abort_unless($request->user()->can('read lead')
            && \App\Services\Communication\LeadApprovalNotifications::projectAccess($request->user(),(int)getSelectedTown()),403);
        return redirect()->route('dashboard.leads_by_users_report',$request->only('date_range'));
    }

    public function check_report(Request $request)
    {
        $power = Auth::user()->roles[0]->name;

        $x['title'] = 'Bankers Check Report';
        $x['role'] = Role::get();
        $x['users'] = User::get();
        $x['power'] = $power;
        $x['type'] = 'PPR';
        $x['class'] = 'cash-in';
        $x['bg_voucher'] = 'info-cash-in';
        $old_bank_id = $old_fdate = $old_tdate = null;
        $old_passing_status = 66;

        $query = CustomerLedger::with('customer_list', 'plot_list', 'ledger', 'ledger.projectHeadSubhead.subheadAccounting', 'ledger.projectHeadSubhead.headAccounting')
            ->whereIn('payment_type', [3, 2])
            ->where('is_active', '1')
            ->where('project_id', getSelectedTown())
            ->filterByCustomerId($request->input('customer_id'))
            ->filterByPlotId($request->input('plot_id'))
            ->filterByPassingStatus($request->input('passing_status'))
            ->filterByBankId($request->input('bank_id'))
            ->filterByDateRange($request->input('fdate'), $request->input('tdate'));

        $selectedProjectId = getSelectedTown();

        // Execute the query
        $data = $query->get();

        // A cheque register's filtered total is the instrument face value.
        $totalAmount = $data->reduce(fn($sum,$row)=>bcadd($sum,FinancialAmountColumns::sourceMagnitude($row),2),'0.00');

        $data_list = ProjectHeadSubhead::select('project_id', 'head_accounting_id')
            ->distinct()
            ->with('headAccounting')
            ->where(['project_id' => $selectedProjectId])
            ->get();
        $sub_data_list = ProjectHeadSubhead::select('project_id', 'subhead_accounting_id')
            ->distinct()
            ->with('subheadAccounting')
            ->where(['project_id' => $selectedProjectId])
            ->get();


        $x['data'] = $data;
        $x['old_bank_id'] = $old_bank_id;
        $x['old_fdate'] = $old_fdate;
        $x['old_tdate'] = $old_tdate;
        $x['old_passing_status'] = $old_passing_status;
        $x['head_account_list'] = $data_list;
        $x['subhead_account_list'] = $sub_data_list;
        $x['totalAmount'] = $totalAmount;  // Add the sum value to the array



        return view('admin.reports.vouchers.check_report', $x);
    }


    public function bank_posting_check(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'passing_status' => 'required|integer|in:1,2,3',
            'note' => 'required|string|max:255',
            'bank_post_at' => 'required_if:passing_status,1|nullable|date_format:Y-m-d',
            'id' => 'required|exists:customer_ledger,id',
            'accounts_id' => 'required_if:passing_status,1',
            'subaccounts_id' => 'required_if:passing_status,1',
        ], [
            'passing_status.required' => 'The passing status field is required.',
            'note.required' => 'The note field is required.',
            'id.required' => 'The ID field is required.',
            'accounts_id.required' => 'Bank Account head must be selected.',
            'subaccounts_id.required' => 'Bank Account must be selected',
        ]);

        if ($validator->fails()) {
            if ($request->expectsJson()) return response()->json(['success'=>false,'message'=>'Please correct the highlighted fields.','errors'=>$validator->errors()],422);
            return back()
                ->withErrors($validator)
                ->withInput();
        }

        DB::beginTransaction();
        try {
            $selectedProjectId = getSelectedTown();

            $creditAccountId = null;

            // Lock and scope the target row to current project
            $result = CustomerLedger::where('project_id', $selectedProjectId)
                ->where('id', $request->id)
                ->lockForUpdate()
                ->firstOrFail();

            // Only an active, pending bank/check receipt may enter clearance.
            // A cash receipt or unrelated source must never create BR postings.
            if ((int) $result->is_active !== 1 ||
                !in_array((string) $result->transaction_type, ['CR', 'PPR'], true) ||
                !in_array((int) $result->payment_type, [2, 3], true)) {
                throw new \DomainException('BANK_CLEARANCE_INVALID_SOURCE');
            }

            if ((int) $request->passing_status === 1 &&
                !$request->filled('bank_post_at')) {
                throw new \DomainException('BANK_CLEARANCE_DATE_REQUIRED');
            }

            if ((int) $result->passing_status !== 0) {
                throw new \RuntimeException('This payment has already been processed.');
            }
            $amount = FinancialAmountColumns::sourceMagnitude($result);
            if ((float) $amount <= 0) {
                throw new \DomainException('BANK_CLEARANCE_INVALID_AMOUNT');
            }
            $check_slip = $result->transaction_type . '-' . $result->reference;

            if ($request->passing_status == 1) {
                // Resolve pass account before writing history so credit_account_id is saved.
                $creditAccountId = ProjectHeadSubhead::availableForPosting()->where('head_accounting_id', $request->accounts_id)
                    ->where('project_id', $selectedProjectId)
                    ->where('subhead_accounting_id', $request->subaccounts_id)
                    ->value('id');

                if (!$creditAccountId) {
                    throw new \Exception('Credit account ID not found.');
                }
            }

            // Get the bank name
            $bankName = getBankNameById($result->bank_id);

            // Update the CustomerLedger record
            $result->update([
                'passing_status' => $request->passing_status,
                'note' => '(' . $check_slip . ') ' . $request->note,
                'bank_post_at' => $request->bank_post_at,
            ]);

            // Add to check history
            $result->addCheckHistory([
                'id' => $request->id,
                'check_number' => $result->t_number,
                'passing_date' => $request->bank_post_at,
                'passing_status' => $request->passing_status,
                'description_note' => '(' . $check_slip . ') ' . $request->note,
                'bank_name' => $bankName, // Add bank name to history
                'credit_account_id' => $creditAccountId, // Add credit account ID to history
            ]);

            // Create Ledger entry only if passing_status == 1
            if ($request->passing_status == 1) {
                $clearanceReference = 'BANK_CLEARANCE#' . $result->id;
                // A matching reference linked to another source or an
                // inactive/duplicate posting is a conflict, not idempotency.
                $existingClearance = Ledger::query()
                    ->where('type', 'BR')
                    ->where('reference', $clearanceReference)
                    ->lockForUpdate()
                    ->get();

                if ($existingClearance->count() > 1 ||
                    $existingClearance->contains(fn ($ledger) =>
                        (int) $ledger->customer_ledger_id !== (int) $result->id ||
                        (int) $ledger->is_active !== 1 ||
                        (int) $ledger->project_head_subheads_id !== (int) $creditAccountId ||
                        substr((string) $ledger->date, 0, 10) !== substr((string) $request->bank_post_at, 0, 10) ||
                        round((float) FinancialAmountColumns::debit($ledger,true), 2) !== 0.0 ||
                        round((float) FinancialAmountColumns::credit($ledger,true), 2) !== round((float) $amount, 2)
                    )) {
                    throw new \DomainException('BANK_CLEARANCE_EXISTING_LEDGER_CONFLICT');
                }

                $alreadyPosted = $existingClearance->isNotEmpty();

                if (!$alreadyPosted) {
                    $voucherNumber = getVocuherNumber('BR');
                    $clearance = Ledger::create([
                        'customer_ledger_id' => $result->id,
                        'type' => 'BR',
                        'voucher_number' => $voucherNumber,
                        'type_id' => app(\App\Services\Finance\ProjectVoucherAllocator::class)
                            ->nextLedgerId((int) $selectedProjectId, 'BR'),
                        'project_head_subheads_id' => $creditAccountId,
                        'reference' => $clearanceReference,
                        ...FinancialAmountColumns::amounts('ledgers',true,0,$amount),
                        'is_active' => 1,
                        'date' => $request->bank_post_at, // Adjust this field as per your data
                        'detail' => '(' . $check_slip . ') ' . $request->note,
                        'update_by' => Auth::user()->id,
                        'create_by' => Auth::user()->id,
                        'status' => 0,
                    ]);
                    app(\App\Services\Finance\ProjectVoucherDisplayIdentity::class)->assign(
                        (int) $selectedProjectId, 'ledger', (int) $clearance->id, 'BR',
                        substr((string) $request->bank_post_at, 0, 10)
                    );
                }
            }


            DB::commit();
            if ($request->expectsJson()) return response()->json(['success'=>true,'message'=>'Data updated successfully.']);
            Alert::success('Notification', 'Data updated successfully.')->toToast()->toHtml();
        } catch (\Throwable $th) {
            DB::rollback();
            if ($request->expectsJson()) return response()->json(['success'=>false,'message'=>'Unable to update this payment. Verify its current status and account selection.'],422);
            Alert::error('Notification', 'An error occurred while updating the record.')->toToast()->toHtml();
        }

        return back();
    }

    public function checkHistory($id)
    {
        $projectId = (int) getSelectedTown();
        $ledger = CustomerLedger::with(['customer_list', 'plot_list'])->where('project_id', $projectId)->findOrFail($id);
        $title = 'Customer Check Report';

        // Retrieve check history from the model
        $checkHistory = $ledger->check_history;
        $lifecycleEvents = app(\App\Services\Finance\ChequeLifecycleHistory::class)->events($projectId, (int) $ledger->id);

        return view('admin.reports.bookings.check_history', compact('ledger', 'checkHistory', 'lifecycleEvents', 'title'));
    }




}
