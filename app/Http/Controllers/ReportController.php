<?php

namespace App\Http\Controllers;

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
            'user' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $power = Auth::user()->roles[0]->name;
        $userID = null;
        $status = true;
        $filter = null;
        if (isset($validated['user'])) {
            $userID = $validated['user'];
        } elseif (isset($validated['filter']) && $validated['filter'] != "all") {
            $userID = null;
        } else {
            $userID = Auth::user()->id;
        }
        if (isset($validated['filter'])) {
            $filter = $validated['filter'];
        }


        $x['title'] = 'CRM Leads Report';
        $x['data'] = lead_repo::getLeadsList($userID, $filter, $status);
        $x['role'] = Role::get();
        $x['users'] = User::where('status_id', 1)->get(); //User::get();
        $x['power'] = $power;
        $x['filter']['type'] = $filter;
        $x['filter']['user'] = $userID;
        $projects = Project::get();
        $x['projects'] = $projects;


        return view('admin.reports.admin_lead', $x);
    }

    public function users_report(Request $request)
    {
        $power = Auth::user()->roles[0]->name;

        $x['title'] = 'Agent Report';
        $x['data'] = lead_repo::getLeadsList(Auth::user()->id, $request->filter);
        $x['role'] = Role::get();
        $x['users'] = User::get();
        $x['power'] = $power;
        return view('admin.reports.agent_report', $x);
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

        // Calculate the sum of amount_out
        $totalAmountOut = $data->sum('amount_out');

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
        $x['totalAmountOut'] = $totalAmountOut;  // Add the sum value to the array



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
            // CR stores the incoming receipt in amount_in, while PPR can
            // store the payable amount in amount_out. Never post a zero BR.
            $amount = (float) $result->amount_out > 0
                ? $result->amount_out
                : $result->amount_in;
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
                        round((float) $ledger->amount_in, 2) !== 0.0 ||
                        round((float) $ledger->amount_out, 2) !== round((float) $amount, 2)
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
                        'amount_in' => 0.00, // Adjust this field as per your data
                        'amount_out' => $amount,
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
