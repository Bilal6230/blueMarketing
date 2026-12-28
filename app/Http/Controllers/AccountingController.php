<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\AccountType;
use App\Models\AccountGroup;
use App\Models\HeadAccounting;
use App\Models\ProjectHeadSubhead;
use App\Models\SubheadAccounting;
use App\Models\AccountingExpense;
use App\Models\Ledger;
use App\Models\Project;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Schema;
use App\Models\Role;
use RealRashid\SweetAlert\Facades\Alert;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Auth;
use Exception;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AccountingController extends Controller
{
    private function accountTypeProjectId(): int
    {
        $id = (int) getSelectedTown();
        abort_unless($id > 0, 400, 'Select a project first.');
        if (!Auth::user()->hasRole('superadmin')) {
            abort_unless((int) Auth::user()->project_id === $id, 403);
        }
        return $id;
    }



    public function index(Request $request)
    {
        $projectId = (int) getSelectedTown();
        abort_if($projectId < 1, 403, 'Select a project first.');
        $power = Auth::user()->roles[0]->name;
        $x['title'] = 'Accounts List';
        $x['role'] = Role::get();
        $x['users'] = User::get();
        $x['power'] = $power;
        // $x['data']      = AccountingExpense::get();


        // $x['data'] = AccountingExpense::where(['is_active' => 1])->get();


        $x['data'] = AccountingExpense::with('projectHeadSubhead.headAccounting', 'projectHeadSubhead.subheadAccounting', 'projectHeadSubhead.project')
            ->whereHas('projectHeadSubhead', fn ($query) => $query->where('project_id', $projectId))
            ->where('is_active', 1)->get();
        // dd($x['data']);


        $projects = Project::whereKey($projectId)->get();
        // $headaccounts = HeadAccounting::get();
        // $subheadaccounts = SubheadAccounting::get();

        $x['projects'] = $projects;
        // $x['headaccounts'] = $headaccounts;
        // $x['subheadaccounts'] = $subheadaccounts;
        return view('admin.finance.voucher.accounting_index', $x);
    }


    public function store(Request $request)
    {
        $projectId = (int) getSelectedTown();
        abort_if($projectId < 1, 403, 'Select a project first.');
        $validator = Validator::make($request->all(), [
            'price' => ['required', 'numeric', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'detail' => ['required'],
            'accounts_id' => ['required'],
            'subaccounts_id' => ['required'],
            'projects_id' => ['required'],
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)
                ->withInput();
        }
        abort_unless((int) $request->input('projects_id') === $projectId, 403,
            'The account must belong to the selected project.');

        $data = DB::transaction(function () use ($request, $projectId): AccountingExpense {
            $projectHeadSubhead = ProjectHeadSubhead::availableForPosting()
                ->where('head_accounting_id', $request->accounts_id)
                ->where('subhead_accounting_id', $request->subaccounts_id)
                ->where('project_id', $projectId)->lockForUpdate()
                ->first();
            if (!$projectHeadSubhead) {
                throw ValidationException::withMessages([
                    'subaccounts_id' => 'Select an active account from the selected project.',
                ]);
            }
            return AccountingExpense::create([
                'price' => $request->price,
                'detail' => $request->detail,
                'cash_in' => $request->boolean('cash_in'),
                'project_head_subheads_id' => $projectHeadSubhead->id,
                'create_by' => Auth::user()->id
            ]);
        });

        Alert::success('Notification', 'Accounting entry saved successfully.')->toToast()->toHtml();
        return back();
    }


    public function get_accounts_by_project(Request $request)
    {
        $projectId = (int) getSelectedTown();
        abort_if($projectId < 1, 403, 'Select a project first.');
        if ($request->filled('projectID')) {
            abort_unless((int) $request->input('projectID') === $projectId, 403, 'Account mappings must belong to the selected project.');
        }
        $data_list = ProjectHeadSubhead::availableForPosting()
            ->with('headAccounting')->where('project_id', $projectId)->get();
        // dd($data_list);


        return $data_list;
    }
    public function Accountant(Request $request)
    {
        $x['title'] = 'Accountants List';
        $selectedProjectId = getSelectedTown();
        $accountants = User::query()
            // include users in the project OR users with any ledger in the project
            ->where(function ($q) use ($selectedProjectId) {
                $q->where('users.project_id', $selectedProjectId)
                    ->orWhereHas('ledgers.projectHeadSubhead', function ($qq) use ($selectedProjectId) {
                        $qq->where('project_id', $selectedProjectId);
                    });
            })
            // pick columns first (so withCount isn’t wiped)
            ->select([
                'users.id',
                'users.name',
                'users.phone_number',
                'users.email',
                'users.nic_number',
                'users.project_id',
            ])
            // count only ledgers for this project
            ->withCount([
                'ledgers as matching_ledgers_count' => function ($q) use ($selectedProjectId) {
                    $q->whereHas('projectHeadSubhead', function ($e) use ($selectedProjectId) {
                        $e->where('project_id', $selectedProjectId);
                    });
                }
            ])
            ->orderByDesc('matching_ledgers_count')
            ->orderBy('users.name')
            ->get();
        $x['accountants'] = $accountants;
        return view('admin.finance.accountant.index', $x);
    }
    public function AccountantLedgers(User $user, Request $request)
    {
        $projectId = (int) getSelectedTown();
        abort_if($projectId < 1, 403, 'Select a project first.');
        if ($request->filled('project_id')) {
            abort_unless($request->integer('project_id') === $projectId, 403,
                'Ledger records must belong to the selected project.');
        }

        [$debit,$credit]=array_values(\App\Services\Finance\CanonicalLedgerProjection::expressions());
        $ledgers = Ledger::query()
            ->where('is_active',1)->where('create_by', $user->id) // or ->where('user_id', $user->id) depending on your schema
            ->whereHas('projectHeadSubhead', fn($q) => $q->where('project_id', $projectId))
            ->with(['projectHeadSubhead:id,project_id,head_accounting_id,subhead_accounting_id,plot_id,customer_id'])
            ->orderBy('date', 'asc')
            ->select([
                'id',
                'type',
                'type_id',
                'project_head_subheads_id',
                'reference',
                'detail',
                'create_by',
                'date',
                'created_at'
            ])->selectRaw("$debit AS debit, $credit AS credit")->get();

        return response()->json(['ledgers' => $ledgers]);
    }

    public function get_account(Request $request)
    {

        $action = $request->input('action');
        $selectedProjectId = getSelectedTown();
        try {

            switch ($action) {

                case 'get_head':

                    $query = ProjectHeadSubhead::availableForPosting();
                    $typeId = (int) $request->acct_type;
                    $headIdsForType = DB::table('head_accountings as heads')
                        ->leftJoin('project_head_account_types as assigned', function ($join) use ($selectedProjectId) {
                            $join->on('assigned.head_accounting_id', '=', 'heads.id')
                                ->where('assigned.project_id', '=', (int) $selectedProjectId);
                        })
                        ->whereRaw('CASE WHEN assigned.id IS NOT NULL THEN assigned.account_type_id ELSE heads.acct_type END = ?', [$typeId])
                        ->select('heads.id');
                    $data_list = $query->select('project_id', 'head_accounting_id')
                        ->distinct()
                        ->whereIn('head_accounting_id', $headIdsForType)
                        ->where(['project_id' => $selectedProjectId])
                        ->with('headAccounting')
                        ->get();

                    $response = $data_list;
                    break;

                case 'get_child':

                    $query = ProjectHeadSubhead::availableForPosting();
                    $data_list = $query->with(['subheadAccounting', 'headAccounting'])
                        ->where(['head_accounting_id' => $request->accountID])
                        ->where(['project_id' => $selectedProjectId])
                        ->get();
                    $totals = app(\App\Services\Finance\CanonicalAccountBalances::class)
                        ->totals((int)$selectedProjectId,$data_list->pluck('id')->all(),now()->toDateString());
                    $data_list = $data_list->map(function ($item) use ($totals) {
                        $amounts=$totals[(int)$item->id];
                        $item->total_debit=\App\Services\Finance\CanonicalAccountBalances::money($amounts['debit']);
                        $item->total_credit=\App\Services\Finance\CanonicalAccountBalances::money($amounts['credit']);
                        $balance=$amounts['debit']-$amounts['credit'];
                        $item->balance=\App\Services\Finance\CanonicalAccountBalances::money($balance);
                        $item->balance_display=\App\Services\Finance\CanonicalAccountBalances::display($balance);
                        return $item;
                    });


                    $response = $data_list;
                    break;
            }
            return $response;
        } catch (Exception $ex) {
            // $response['msg'] = AppRepo::create_error_log("Tag", "get_slide_html_($action)_by_$app_user_id", $ex, $app_user_id);
        }
    }


    public function get_subaccounts_by_project(Request $request)
    {
        $projectId = (int) getSelectedTown();
        abort_if($projectId < 1, 403, 'Select a project first.');
        abort_unless((int) $request->input('projectID') === $projectId, 403, 'Account mappings must belong to the selected project.');
        $query = ProjectHeadSubhead::availableForPosting()->with('subheadAccounting');
        $data_list = $query->where('head_accounting_id', $request->accountID)->where('project_id', $projectId)->get();
        // dd($data_list);


        return $data_list;
    }


    public function head_index(Request $request)
    {

        $power = Auth::user()->roles[0]->name;

        $x['title'] = 'Main Accounts';
        $x['data'] = HeadAccounting::get();
        $x['role'] = Role::get();
        $x['users'] = User::get();
        $x['power'] = $power;
        $projectId = $this->accountTypeProjectId();
        abort_unless($projectId > 0, 400, 'Select a project first.');
        $x['accountTypes'] = AccountType::query()
            ->where('status', 1)
            ->where(fn ($q) => $q->whereNull('project_id')->orWhere('project_id', $projectId))
            ->orderBy('name')->get();
        $x['accountTypeAssignments'] = DB::table('project_head_account_types')
            ->where('project_id', $projectId)->pluck('account_type_id', 'head_accounting_id');
        $x['typeNames'] = AccountType::query()
            ->where(fn($q)=>$q->whereNull('project_id')->orWhere('project_id',$projectId))
            ->pluck('name','id');
        return view('admin.finance.accounting.head_accounts', $x);
    }

    public function head_store(Request $request)
    {
        if (is_string($request->input('name'))) $request->merge(['name'=>trim($request->input('name'))]);
        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
            'acct_type' => ['nullable', 'integer', Rule::exists('account_types','id')->where(function ($query) {
                $projectId=$this->accountTypeProjectId();
                $query->where('status',1)
                    ->where(fn($q)=>$q->whereNull('project_id')->orWhere('project_id',$projectId));
            })],
        ]);
        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Please correct the account fields.', 'errors' => $validator->errors()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }


        try {
            DB::beginTransaction();
            $projectId=$this->accountTypeProjectId();
            abort_unless($projectId > 0,400,'Select a project first.');
            $chosenType=$request->filled('acct_type') ? (int)$request->acct_type : null;
            // Head masters are shared across projects and account types. Serialize
            // manual create/rename on a common existing row before locking the
            // selected project, rather than locking only the requested type.
            DB::table('projects')->orderBy('id')->lockForUpdate()->firstOrFail();
            Project::whereKey($projectId)->lockForUpdate()->firstOrFail();
            // Preserve the existing type-master lock and assignment semantics.
            $type=$chosenType ? AccountType::whereKey($chosenType)->lockForUpdate()->firstOrFail() : null;
            $this->assertUniqueHeadName($request->name);
            $data = HeadAccounting::create([

                'name' => $request->name,
                'is_active' => $request->is_active,
                'acct_type' => $type && $type->project_id === null ? $chosenType : null,
                'create_by' => Auth::user()->id

            ]);

            DB::table('project_head_account_types')->updateOrInsert(
                ['project_id'=>$projectId,'head_accounting_id'=>$data->id],
                ['account_type_id'=>$chosenType,'updated_at'=>now(),'created_at'=>now()]
            );
            DB::commit();
            if ($request->expectsJson()) {
                return response()->json(['status' => 'success', 'message' => 'Account created successfully.', 'id' => $data->id], 201);
            }
            Alert::success('Notification', 'Account created successfully: '.e($data->name))->toToast()->toHtml();
        } catch (\Throwable $th) {
            DB::rollBack();
            if ($th instanceof ValidationException) throw $th;
            if ($request->expectsJson()) {
                report($th);
                return response()->json(['message' => 'Account could not be created. Please try again.'], 422);
            }
            Alert::error('Notification', 'Data <b>' . $th->getMessage())->toToast()->toHtml();
        }
        return back();
    }

    /** No new manual duplicate of a shared head, including Pending and inactive masters. */
    private function assertUniqueHeadName(string $name, ?int $except = null): void
    {
        $query = HeadAccounting::query()->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($name))]);
        if ($except !== null) $query->where('id', '!=', $except);
        // Locking read sees the latest committed row under MySQL repeatable-read.
        if ($query->lockForUpdate()->first(['id'])) {
            throw ValidationException::withMessages(['name' => 'A Main Account with this name already exists. Choose the existing account or enter a different name.']);
        }
    }

    /** For unchanged names in historical duplicates, keep the original type-assignment protection. */
    private function assertUniqueHeadTypeAssignment(int $projectId, ?int $typeId, string $name, ?int $except = null): void
    {
        $query = HeadAccounting::query()->leftJoin('project_head_account_types as assignment', function ($join) use ($projectId) {
            $join->on('assignment.head_accounting_id','=','head_accountings.id')->where('assignment.project_id',$projectId);
        })->whereRaw('LOWER(TRIM(head_accountings.name)) = ?', [mb_strtolower(trim($name))]);
        if ($except !== null) $query->where('head_accountings.id','!=',$except);
        $effective = 'CASE WHEN assignment.head_accounting_id IS NULL THEN head_accountings.acct_type ELSE assignment.account_type_id END';
        $typeId === null ? $query->whereRaw("($effective) IS NULL") : $query->whereRaw("($effective) = ?", [$typeId]);
        if ($query->lockForUpdate()->first(['head_accountings.id'])) throw ValidationException::withMessages(['name'=>'A Main Account with this name already exists for the selected account type.']);
    }

    private function normalizePartyInput(Request $request): void
    {
        $name = $request->input('name');
        if (is_string($name)) $request->merge(['name'=>trim($name)]);
        $cnic = $request->input('cnic');
        if (is_string($cnic)) {
            $cnic = trim($cnic);
            $request->merge(['cnic'=>$cnic === '' ? null : (preg_match('/^[0-9]{5}-[0-9]{7}-[0-9]$/D',$cnic) ? str_replace('-','',$cnic) : $cnic)]);
        }
        $phone = $request->input('phone');
        if (is_string($phone)) $request->merge(['phone'=>trim($phone) !== '' ? trim($phone) : null]);
    }

    private function normalizedPhone(?string $phone): string
    {
        $digits = preg_replace('/\D/','',(string)$phone);
        // Recognize the same Pakistan number stored in local or +92 format.
        if (preg_match('/^92[0-9]{10}$/D',$digits)) $digits = '0'.substr($digits,2);
        if (preg_match('/^0092[0-9]{10}$/D',$digits)) $digits = '0'.substr($digits,4);
        return $digits;
    }

    /**
     * Generic party masters without a mapping are shared by design. Mapped
     * generic parties are compared only within the exact selected project/head.
     * Booking/customer identities are excluded; repeated customer identities
     * on separate plots are intentional and must remain distinct.
     */
    private function assertUniqueParty(int $projectId, array $headIds, array $data, ?int $except = null, bool $checkName = true, bool $checkIdentity = true): void
    {
        $mapping = DB::table('project_head_subheads as party_mapping')->selectRaw('1')
            ->whereColumn('party_mapping.subhead_accounting_id','subhead_accountings.id');
        $query = SubheadAccounting::query()->whereNotExists((clone $mapping)
            ->where(fn($q)=>$q->whereNotNull('party_mapping.plot_id')->orWhereNotNull('party_mapping.customer_id')))
            ->where(function ($q) use ($mapping,$projectId,$headIds) {
                $q->whereNotExists(clone $mapping);
                $q->orWhereExists((clone $mapping)->where('party_mapping.project_id',$projectId)
                    ->when($headIds,fn($m)=>$m->whereIn('party_mapping.head_accounting_id',$headIds)));
            });
        if ($except !== null) $query->where('subhead_accountings.id','!=',$except);
        if ($checkName && (clone $query)->whereRaw('LOWER(TRIM(name)) = ?', [mb_strtolower(trim($data['name']))])->exists()) {
            throw ValidationException::withMessages(['name'=>'A Party Account with this name already exists in this account scope.']);
        }
        $cnic = str_replace('-','',(string)($data['cnic'] ?? ''));
        $phone = $this->normalizedPhone($data['phone'] ?? null);
        if ($checkIdentity && $cnic !== '' && $phone !== '') {
            foreach ((clone $query)->whereRaw("REPLACE(cnic, '-', '') = ?",[$cnic])->get(['phone']) as $party) {
                if ($this->normalizedPhone($party->phone) === $phone) {
                    throw ValidationException::withMessages(['cnic'=>'A Party Account with this CNIC and phone already exists in this account scope.']);
                }
            }
        }
    }

    public function head_show(Request $request)
    {
        $data_list = HeadAccounting::where(['id' => $request->id])->firstOrFail();
        $projectId = $this->accountTypeProjectId();
        $override = DB::table('project_head_account_types')
            ->where('project_id',$projectId)->where('head_accounting_id',$data_list->id)->first();
        $data_list->acct_type = $override ? $override->account_type_id : $data_list->acct_type;
        return response()->json([
            'status' => Response::HTTP_OK,
            'message' => 'Data Project by id',
            'data' => $data_list
        ], Response::HTTP_OK);
    }

    public function head_update(Request $request)
    {
        if (is_string($request->input('name'))) $request->merge(['name'=>trim($request->input('name'))]);
        $rules = [
            'id' => ['required', 'integer', 'exists:head_accountings,id'],
            'name' => ['required', 'string', 'max:255'],
            'acct_type' => ['nullable', 'integer', Rule::exists('account_types','id')->where(function ($query) {
                $projectId=$this->accountTypeProjectId();
                $query->where('status',1)
                    ->where(fn($q)=>$q->whereNull('project_id')->orWhere('project_id',$projectId));
            })],
            'is_active' => ['required', 'boolean'],
            'status_change_reason' => ['nullable', 'string', 'max:500'],
        ];

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Please correct the account fields.', 'errors' => $validator->errors()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }

        DB::beginTransaction();
        try {
            $projectId=$this->accountTypeProjectId();
            DB::table('projects')->orderBy('id')->lockForUpdate()->firstOrFail();
            Project::whereKey($projectId)->lockForUpdate()->firstOrFail();
            $result = HeadAccounting::whereKey($request->id)->lockForUpdate()->firstOrFail();
            $oldStatus = (int) $result->is_active;
            $newStatus = (int) $request->is_active;
            if ($oldStatus !== $newStatus) {
                Validator::make($request->all(), [
                    'status_change_reason' => ['required', 'string', 'max:500'],
                ])->validate();
            }

            $chosenType=$request->filled('acct_type') ? (int)$request->acct_type : null;
            $assignment=DB::table('project_head_account_types')->where('project_id',$projectId)->where('head_accounting_id',$result->id)->first();
            $currentType=$assignment ? $assignment->account_type_id : $result->acct_type;
            $renamed = mb_strtolower(trim((string)$result->name)) !== mb_strtolower($request->name);
            $typeChanged = ($currentType === null ? null : (int)$currentType) !== $chosenType;
            $reactivated = $oldStatus === 0 && $newStatus === 1;
            if ($renamed || $typeChanged || $reactivated) {
                if ($chosenType !== null) AccountType::whereKey($chosenType)->lockForUpdate()->firstOrFail();
                if ($renamed || $reactivated) {
                    $this->assertUniqueHeadName($request->name, $result->id);
                } else {
                    $this->assertUniqueHeadTypeAssignment($projectId, $chosenType, $request->name, $result->id);
                }
            }
            $result->update([
                'name' => $request->name,
                'is_active' => $request->is_active,
            ]);
            DB::table('project_head_account_types')->updateOrInsert(
                ['project_id'=>$projectId,'head_accounting_id'=>$result->id],
                ['account_type_id'=>$chosenType,'updated_at'=>now(),'created_at'=>now()]
            );
            if ($oldStatus !== $newStatus) {
                app(\App\Services\Finance\AccountDefinitionStatusAudit::class)->record(
                    'head', (int) $result->id, $oldStatus, $newStatus,
                    (string) $request->status_change_reason, Auth::id()
                );
            }

            DB::commit();
            if ($request->expectsJson()) {
                return response()->json(['status' => 'success', 'message' => 'Account updated successfully.', 'id' => $result->id]);
            }

            Alert::success('Notification', 'Data <b>' . $result->name . '</b> updated successfully')->toToast()->toHtml();
        } catch (\Throwable $th) {
            DB::rollback();
            if ($th instanceof \Illuminate\Validation\ValidationException) {
                throw $th;
            }
            if ($request->expectsJson()) {
                report($th);
                return response()->json(['message' => 'Account update could not be completed.'], 422);
            }
            Alert::error('Notification', 'Update failed: <b>' . $th->getMessage() . '</b>')->toToast()->toHtml();
        }

        return back();
    }



    public function head_destroy(Request $request)
    {
        // No account-definition deletion lifecycle exists. In particular, these
        // master IDs may back historical finance postings and account mappings.
        // Return a truthful failure rather than silently treating a no-op as a delete.
        abort(409, 'Main account deletion is unavailable because account history must be preserved.');
    }








    public function subhead_index(Request $request)
    {

        $power = Auth::user()->roles[0]->name;

        $x['title'] = 'Party Accounts';
        $projectId = $this->accountTypeProjectId();
        $x['data'] = app(\App\Services\Finance\PartyAccountVisibility::class)->query($projectId)->get();
        $x['headaccounts'] = HeadAccounting::where('is_active', 1)->orderBy('name')->get(['id','name']);
        $x['role'] = Role::get();
        $x['users'] = User::get();
        $x['power'] = $power;
        return view('admin.finance.accounting.child_accounts', $x);
    }


    public function subhead_store(Request $request)
    {
        $this->normalizePartyInput($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'urdu_name' => ['nullable', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
            'cnic' => ['nullable', 'string', 'regex:/^[0-9]{13}$/D'],
            'phone' => ['nullable', 'string', 'max:30'],
            'head_accounting_id' => ['nullable', 'integer', 'exists:head_accountings,id'],
        ], [
            'cnic.regex' => 'Enter a valid 13-digit CNIC (with or without dashes), or leave blank.',
        ]);
        $projectId = $this->accountTypeProjectId();

        try {
            $subhead = DB::transaction(function () use ($data, $projectId) {
                Project::whereKey($projectId)->lockForUpdate()->firstOrFail();
                if (!empty($data['head_accounting_id'])) {
                    $head = HeadAccounting::whereKey((int)$data['head_accounting_id'])->lockForUpdate()->firstOrFail();
                    if ((int)$head->is_active !== 1 || (int)$data['is_active'] !== 1) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'head_accounting_id' => 'Both Head and Party Accounts must be active to create a Joint Account.',
                        ]);
                    }
                }
                $this->assertUniqueParty($projectId, isset($data['head_accounting_id']) ? [(int)$data['head_accounting_id']] : [], $data);
                $subhead = SubheadAccounting::create([
                    'name' => $data['name'],
                    'urdu_name' => $data['urdu_name'] ?? null,
                    'is_active' => $data['is_active'],
                    'cnic' => $data['cnic'] ?? null,
                    'phone' => $data['phone'] ?? null,
                    'create_by' => Auth::id(),
                ]);
                if (!empty($data['head_accounting_id'])) {
                    ProjectHeadSubhead::create([
                        'project_id' => $projectId,
                        'head_accounting_id' => (int)$data['head_accounting_id'],
                        'subhead_accounting_id' => $subhead->id,
                        'plot_id' => null,
                        'customer_id' => null,
                    ]);
                }
                return $subhead;
            }, 3);
            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'success', 'message' => 'Party Account created successfully.',
                    'id' => $subhead->id,
                ], 201);
            }
            return back()->with('success', 'Party Account created successfully.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Party Account could not be created.'], 422);
            }
            return back()->withErrors(['name' => 'Party Account could not be created.'])->withInput();
        }
    }


    public function subhead_show(Request $request)
    {
        $projectId = $this->accountTypeProjectId();
        $data_list = app(\App\Services\Finance\PartyAccountVisibility::class)->query($projectId)->whereKey($request->id)->firstOrFail();


        return response()->json([
            'status' => Response::HTTP_OK,
            'message' => 'Data Project by id',
            'data' => $data_list
        ], Response::HTTP_OK);
    }




    public function subhead_update(Request $request)
    {
        $this->normalizePartyInput($request);
        $projectId = $this->accountTypeProjectId();
        $existing = app(\App\Services\Finance\PartyAccountVisibility::class)->query($projectId)->whereKey($request->input('id'))->first();
        if($request->filled('id') && (int)$request->input('id')>0 && !$existing) abort(404,'Party account not found in the selected project.');
        $isDefault = $existing && !empty($existing->default_code);
        $rules = [
            'id' => ['required', 'integer', 'exists:subhead_accountings,id'],
            'name' => ['required', 'string', 'max:255'],
            'urdu_name' => ['nullable', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
            'cnic' => ['nullable', 'string', 'regex:/^[0-9]{13}$/D'],
            'phone' => ['nullable', 'string', 'max:30'],
            'status_change_reason' => ['nullable', 'string', 'max:500'],
        ];

        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Please correct the account fields.', 'errors' => $validator->errors()], 422);
            }
            return back()->withErrors($validator)->withInput();
        }
        $data = [
            'name' => $request->name,
            'urdu_name' => $request->urdu_name,
            'cnic' => $request->cnic,
            'phone' => $request->phone,
            'is_active' => $request->is_active,
        ];

        DB::beginTransaction();
        try {
            Project::whereKey($projectId)->lockForUpdate()->firstOrFail();
            $result = app(\App\Services\Finance\PartyAccountVisibility::class)->query($projectId)->whereKey($request->id)->lockForUpdate()->firstOrFail();
            $oldStatus = (int) $result->is_active;
            $newStatus = (int) $request->is_active;
            if ($oldStatus !== $newStatus) {
                Validator::make($request->all(), [
                    'status_change_reason' => ['required', 'string', 'max:500'],
                ])->validate();
            }
            // Generic definitions may be reused in several head/project mappings.
            // Never collapse plot/customer identities into the generic party check.
            $mappings=DB::table('project_head_subheads')->where('subhead_accounting_id',$result->id);
            $linked=(clone $mappings)->where(fn($q)=>$q->whereNotNull('plot_id')->orWhereNotNull('customer_id'))->exists();
            if (!$linked) {
                $nameChanged=mb_strtolower(trim((string)$result->name))!==mb_strtolower($data['name']);
                $identityChanged=str_replace('-','',(string)$result->cnic)!==(string)$data['cnic']
                    || $this->normalizedPhone($result->phone)!==$this->normalizedPhone($data['phone']);
                $reactivating=$oldStatus===0 && $newStatus===1;
                if ($nameChanged || $identityChanged || $reactivating) {
                    $heads=(clone $mappings)->where('project_id',$projectId)->whereNull('plot_id')->whereNull('customer_id')
                        ->pluck('head_accounting_id')->map(fn($id)=>(int)$id)->all();
                    $this->assertUniqueParty($projectId,$heads,$data,$result->id,$nameChanged||$reactivating,$identityChanged||$reactivating);
                }
            }
            $result->update($data);
            if ($oldStatus !== $newStatus) {
                app(\App\Services\Finance\AccountDefinitionStatusAudit::class)->record(
                    'subhead', (int) $result->id, $oldStatus, $newStatus,
                    (string) $request->status_change_reason, Auth::id()
                );
            }
            //$result->syncRoles($request->role);
            DB::commit();
            if ($request->expectsJson()) {
                return response()->json(['status' => 'success', 'message' => 'Account updated successfully.', 'id' => $result->id]);
            }
            Alert::success('Notification', 'Party Account updated successfully: '.e($result->name))->toToast()->toHtml();
        } catch (\Throwable $th) {
            DB::rollback();
            if ($th instanceof \Illuminate\Validation\ValidationException) {
                throw $th;
            }
            if ($request->expectsJson()) {
                report($th);
                return response()->json(['message' => 'Account update could not be completed.'], 422);
            }
            Alert::error('Notification', 'Update failed: ' . $th->getMessage())->toToast()->toHtml();
        }
        return back();
    }


    public function subhead_destroy(Request $request)
    {
        // No account-definition deletion lifecycle exists. In particular, these
        // master IDs may back historical finance postings and account mappings.
        // Return a truthful failure rather than silently treating a no-op as a delete.
        abort(409, 'Party account deletion is unavailable because account history must be preserved.');
    }

    public function account_groups_index(Request $request)
    {
        $storageReady = $this->accountGroupsStorageReady();
        $projectId = (int) getSelectedTown();
        $preview = null;
        if ($storageReady && ($request->filled('source_group_id') || $request->filled('target_group_id'))) {
            $data = $request->validate([
                'source_group_id' => ['required', 'integer', 'exists:account_groups,id'],
                'target_group_id' => ['required', 'integer', 'exists:account_groups,id', 'different:source_group_id'],
            ]);
            $preview = app(\App\Services\Finance\AccountGroupMergePreview::class)
                ->build($projectId, (int) $data['source_group_id'], (int) $data['target_group_id']);
        }
        return view('admin.finance.accounting.account_groups', [
            'title' => 'Account Groups',
            'storageReady' => $storageReady,
            'projectId' => $projectId,
            'groups' => $storageReady ? AccountGroup::with(['parent', 'heads' => fn ($query) => $query->wherePivot('project_id', $projectId)->orderBy('name')])
                ->where('project_id', $projectId)->orderBy('name')->get() : collect(),
            'parents' => $storageReady ? AccountGroup::where('project_id', $projectId)->where('is_active', 1)->orderBy('name')->get() : collect(),
            'unassignedHeads' => $storageReady ? HeadAccounting::where('is_active', 1)
                ->whereHas('projects', fn ($query) => $query->where('projects.id', $projectId))
                ->whereNotIn('id', DB::table('project_head_account_groups')->select('head_accounting_id')->where('project_id', $projectId))
                ->orderBy('name')->get() : collect(),
            'preview' => $preview,
        ]);
    }

    public function account_group_store(Request $request)
    {
        abort_unless($this->accountGroupsStorageReady(), 503, 'Account Group migrations must be applied before editing groups.');
        $projectId = (int) getSelectedTown();
        abort_unless($projectId > 0, 422, 'Select a project before creating account groups.');
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('account_groups', 'code')->where(fn ($query) => $query->where('project_id', $projectId))],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'parent_id' => ['nullable', 'integer', 'exists:account_groups,id'],
        ]);
        DB::transaction(function () use ($data, $projectId) {
            $this->lockAccountGroupProject($projectId);
            if (!empty($data['parent_id'])) {
                $parent = AccountGroup::where('project_id', $projectId)->whereKey($data['parent_id'])->lockForUpdate()->firstOrFail();
                abort_unless($parent->is_active, 422, 'Select an active parent group.');
            }
            $group = AccountGroup::create($data + ['project_id' => $projectId, 'is_active' => 1, 'create_by' => Auth::id()]);
            app(\App\Services\Finance\AccountGroupAudit::class)->record(
                $projectId, (int) $group->id, 'created', Auth::id(), null, null, $group->only(['parent_id', 'code', 'name', 'description', 'is_active'])
            );
        });
        return back()->with('success', 'Account group created.');
    }

    public function account_group_update(Request $request, AccountGroup $group)
    {
        abort_unless($this->accountGroupsStorageReady(), 503, 'Account Group migrations must be applied before editing groups.');
        $projectId = (int) getSelectedTown();
        abort_unless((int) $group->project_id === $projectId, 404);
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('account_groups', 'code')->where(fn ($query) => $query->where('project_id', $projectId))->ignore($group->id)],
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
            'parent_id' => ['nullable', 'integer', 'exists:account_groups,id'],
            'is_active' => ['required', 'boolean'],
        ]);

        DB::transaction(function () use ($group, $data, $projectId) {
            $this->lockAccountGroupProject($projectId);
            // Serialize hierarchy edits so concurrent requests cannot create a cycle.
            AccountGroup::where('project_id', $projectId)->orderBy('id')->lockForUpdate()->get(['id']);
            $locked = AccountGroup::where('project_id', $projectId)->whereKey($group->id)->lockForUpdate()->firstOrFail();
            $parentId = isset($data['parent_id']) ? (int) $data['parent_id'] : null;
            if ($parentId !== null) {
                if ($parentId === (int) $locked->id) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['parent_id' => 'A group cannot be its own parent.']);
                }
                if (!AccountGroup::where('project_id', $projectId)->whereKey($parentId)->where('is_active', 1)->exists()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['parent_id' => 'Select an active parent group.']);
                }
                if ($this->accountGroupDescendants((int) $locked->id, $projectId)->contains($parentId)) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['parent_id' => 'A group cannot be moved under one of its descendants.']);
                }
            }
            $before = $locked->only(['parent_id', 'code', 'name', 'description', 'is_active']);
            $locked->update(array_merge($data, ['parent_id' => $parentId]));
            app(\App\Services\Finance\AccountGroupAudit::class)->record(
                $projectId, (int) $locked->id, 'updated', Auth::id(), null, $before,
                $locked->fresh()->only(['parent_id', 'code', 'name', 'description', 'is_active'])
            );
        });

        return back()->with('success', 'Account group updated.');
    }

    public function account_group_assign_head(Request $request, AccountGroup $group)
    {
        abort_unless($this->accountGroupsStorageReady(), 503, 'Account Group migrations must be applied before assigning Heads.');
        $data = $request->validate(['head_id' => ['required', 'integer', 'exists:head_accountings,id']]);
        $projectId = (int) getSelectedTown();
        abort_unless((int) $group->project_id === $projectId, 404);
        DB::transaction(function () use ($group, $data, $projectId) {
            $this->lockAccountGroupProject($projectId);
            $lockedGroup = AccountGroup::where('project_id', $projectId)->whereKey($group->id)->where('is_active', 1)->lockForUpdate()->firstOrFail();
            $head = HeadAccounting::whereKey($data['head_id'])->where('is_active', 1)->lockForUpdate()->firstOrFail();
            abort_unless($head->projects()->where('projects.id', $projectId)->exists(), 422,
                'This Head is not mapped to the selected project.');
            abort_unless(!DB::table('project_head_account_groups')->where('project_id', $projectId)->where('head_accounting_id', $head->id)->exists(), 409,
                'This Head already belongs to a group. Use a reviewed group merge before changing its classification.');
            $before = ['account_group_id' => null, 'project_id' => $projectId];
            DB::table('project_head_account_groups')->insert([
                'project_id' => $projectId, 'head_accounting_id' => $head->id,
                'account_group_id' => $lockedGroup->id, 'create_by' => Auth::id(),
                'created_at' => now(), 'updated_at' => now(),
            ]);
            app(\App\Services\Finance\AccountGroupAudit::class)->record(
                $projectId, (int) $lockedGroup->id, 'head_assigned', Auth::id(), (int) $head->id, $before,
                ['account_group_id' => (int) $lockedGroup->id, 'project_id' => $projectId]
            );
        });

        return back()->with('success', 'Head assigned to the account group.');
    }

    public function account_group_merge_apply(Request $request, AccountGroup $group)
    {
        abort_unless($this->accountGroupsStorageReady(), 503, 'Account Group migrations must be applied before merging groups.');
        $data = $request->validate([
            'target_group_id' => ['required', 'integer', 'exists:account_groups,id', 'not_in:'.$group->id],
            'confirm_merge' => ['required', 'accepted'],
        ]);
        $projectId = (int) getSelectedTown();
        abort_unless((int) $group->project_id === $projectId, 404);

        DB::transaction(function () use ($group, $data, $projectId) {
            $this->lockAccountGroupProject($projectId);
            AccountGroup::where('project_id', $projectId)->orderBy('id')->lockForUpdate()->get(['id']);
            $source = AccountGroup::where('project_id', $projectId)->whereKey($group->id)->lockForUpdate()->firstOrFail();
            $target = AccountGroup::where('project_id', $projectId)->whereKey($data['target_group_id'])->lockForUpdate()->firstOrFail();
            $preview = app(\App\Services\Finance\AccountGroupMergePreview::class)->build(
                $projectId, (int) $source->id, (int) $target->id
            );
            abort_unless($preview['can_apply'], 409, 'Merge blocked. Resolve every preview finding and rebuild the preview.');

            $sourceHeadIds = $preview['source_heads']->pluck('head_accounting_id')->map(fn ($id) => (int) $id)->all();
            $mappingIds = DB::table('project_head_subheads')->where('project_id', $projectId)
                ->whereIn('head_accounting_id', $sourceHeadIds)->orWhere(function ($query) use ($projectId, $preview) {
                    $targetHeadIds = $preview['target_heads']->pluck('head_accounting_id')->all();
                    $query->where('project_id', $projectId)->whereIn('head_accounting_id', $targetHeadIds);
                })->lockForUpdate()->pluck('id')->map(fn ($id) => (int) $id)->all();
            $before = $this->accountGroupMergeLedgerSnapshot($mappingIds);

            $updated = DB::table('project_head_account_groups')->where('project_id', $projectId)
                ->where('account_group_id', $source->id)->update(['account_group_id' => $target->id, 'updated_at' => now()]);
            abort_unless($updated === count($sourceHeadIds), 409, 'The source Head assignments changed. Refresh the preview.');

            $after = $this->accountGroupMergeLedgerSnapshot($mappingIds);
            abort_unless($before === $after, 409, 'Ledger totals changed during merge. The operation was rolled back.');

            foreach ($sourceHeadIds as $headId) {
                app(\App\Services\Finance\AccountGroupAudit::class)->record(
                    $projectId, (int) $source->id, 'head_assigned', Auth::id(), $headId,
                    ['account_group_id' => (int) $source->id], ['account_group_id' => (int) $target->id]
                );
            }
            $sourceBefore = $source->only(['is_active', 'parent_id', 'code', 'name']);
            $source->update(['is_active' => 0]);
            app(\App\Services\Finance\AccountGroupAudit::class)->record(
                $projectId, (int) $source->id, 'merge_applied', Auth::id(), null, $sourceBefore,
                ['merged_into_group_id' => (int) $target->id, 'moved_head_ids' => $sourceHeadIds, 'ledger_snapshot' => $after]
            );
        });

        return redirect()->route('accounting.groups')->with('success', 'Group classification merged for this project. Ledger rows were not changed.');
    }

    private function accountGroupMergeLedgerSnapshot(array $mappingIds): array
    {
        if ($mappingIds === []) return ['ledger_rows' => 0, 'debit_cents' => 0, 'credit_cents' => 0];
        [$debit,$credit]=array_values(\App\Services\Finance\CanonicalLedgerProjection::expressions());
        $totals = DB::table('ledgers')->whereIn('project_head_subheads_id', $mappingIds)->where('is_active', 1)
            ->selectRaw("COUNT(*) as ledger_rows, COALESCE(SUM($debit), 0) as debit, COALESCE(SUM($credit), 0) as credit")->first();
        $totalDebit = (string) $totals->debit;
        $totalCredit = (string) $totals->credit;
        $toCents = static function (string $amount): int {
            $negative = str_starts_with($amount, '-');
            $amount = ltrim($amount, '-');
            if (str_contains($amount, '.')) $amount = rtrim(rtrim($amount, '0'), '.');
            if (!preg_match('/^\d+(?:\.\d{1,2})?$/D', $amount)) {
                throw new \DomainException('ACCOUNT_GROUP_MERGE_INVALID_AMOUNT');
            }
            [$whole, $decimal] = array_pad(explode('.', $amount, 2), 2, '');
            $cents = ((int) $whole * 100) + (int) str_pad($decimal, 2, '0');
            return $negative ? -$cents : $cents;
        };
        return [
            'ledger_rows' => (int) $totals->ledger_rows,
            'debit_cents' => $toCents($totalDebit),
            'credit_cents' => $toCents($totalCredit),
        ];
    }

    private function lockAccountGroupProject(int $projectId): void
    {
        abort_unless(DB::table('projects')->where('id', $projectId)->lockForUpdate()->first(), 404,
            'Selected project no longer exists.');
    }

    private function accountGroupDescendants(int $groupId, int $projectId): \Illuminate\Support\Collection
    {
        $seen = collect();
        $pending = collect([$groupId]);
        while ($pending->isNotEmpty()) {
            $parentId = (int) $pending->shift();
            $children = AccountGroup::where('project_id', $projectId)->where('parent_id', $parentId)->pluck('id')
                ->map(fn ($id) => (int) $id)->filter(fn ($id) => !$seen->contains($id));
            $seen = $seen->merge($children);
            $pending = $pending->merge($children);
        }
        return $seen;
    }

    private function accountGroupsStorageReady(): bool
    {
        return Schema::hasTable('account_groups')
            && Schema::hasTable('project_head_account_groups')
            && Schema::hasTable('account_group_audits');
    }




    public function details_index(Request $request)
    {
        $selectedProjectId = (int) getSelectedTown();
        abort_if($selectedProjectId < 1, 403, 'Select a project first.');
        if ($request->filled('projects_id')) {
            abort_unless((int) $request->input('projects_id') === $selectedProjectId, 403,
                'Accounting details must belong to the selected project.');
        }
        $x['title'] = 'Party Ledger';
        $power = Auth::user()->roles[0]->name;
        $x['role'] = Role::get();
        $x['users'] = User::get();
        $x['power'] = $power;
        $query = AccountingExpense::with('projectHeadSubhead.headAccounting', 'projectHeadSubhead.subheadAccounting', 'projectHeadSubhead.project')
            ->whereHas('projectHeadSubhead', fn ($q) => $q->where('project_id', $selectedProjectId));

        if (isset($request->accounts_id)) {
            $query->whereHas('projectHeadSubhead.headAccounting', function ($q) use ($request) {
                $q->where('id', $request->accounts_id);
            });
        }

        if (isset($request->subaccounts_id)) {
            $query->whereHas('projectHeadSubhead.subheadAccounting', function ($q) use ($request) {
                $q->where('id', $request->subaccounts_id);
            });
        }

        if (isset($request->projects_id)) {
            $query->whereHas('projectHeadSubhead.project', function ($q) use ($request) {
                $q->where('id', $request->projects_id);
            });
        }

        $x['data'] = $query->where('is_active', 1)->where('cash_in', 0)->get();

        $totalPrice = 0;

        foreach ($x['data'] as $expense) {
            $totalPrice += $expense->price;
        }

        // dd($totalPrice);
        $x['total_price'] = $totalPrice;

        // $projects = Project::get();
        $projects = Project::where('id', $selectedProjectId)->get();

        $headSubHeads = ProjectHeadSubhead::with(['headAccounting', 'subheadAccounting'])
            ->where('project_id', $selectedProjectId)
            ->get();

        $headSubHeads = $headSubHeads->filter(fn ($mapping) => $mapping->headAccounting && $mapping->subheadAccounting);
        $headaccounts = $headSubHeads->pluck('headAccounting')->unique('id')->values();
        $subheadaccounts = $headSubHeads->pluck('subheadAccounting')->unique('id')->values();
        $x['subaccountHeads'] = $headSubHeads->groupBy('subhead_accounting_id')
            ->map(fn ($mappings) => $mappings->pluck('head_accounting_id')->unique()->values());
        $x['selectedProjectId'] = $selectedProjectId;

        $x['projects'] = $projects;
        $x['headaccounts'] = $headaccounts;
        $x['subheadaccounts'] = $subheadaccounts;

        return view('admin.finance.reports.details_index', $x);
    }




    public function category_index(Request $request)
    {
        $power = Auth::user()->roles[0]->name;

        $x['title'] = 'Category Details';
        $x['role'] = Role::get();
        $x['users'] = User::get();
        $x['power'] = $power;

        $selectedProjectId = $this->accountTypeProjectId();
        $x['headaccounts'] = HeadAccounting::where('is_active', 1)->orderBy('name')->get();
        $x['subheadaccounts'] = app(\App\Services\Finance\PartyAccountVisibility::class)->query($selectedProjectId)->where('is_active', 1)->orderBy('name')->get();
        $x['projects'] = Project::whereKey($selectedProjectId)->get();

        $x['categoryMappings'] = ProjectHeadSubhead::query()
            ->leftJoin('projects', 'projects.id', '=', 'project_head_subheads.project_id')
            ->leftJoin('head_accountings', 'head_accountings.id', '=', 'project_head_subheads.head_accounting_id')
            ->leftJoin('subhead_accountings', 'subhead_accountings.id', '=', 'project_head_subheads.subhead_accounting_id')
            ->where('projects.id', $selectedProjectId)
            ->whereNull('project_head_subheads.plot_id')
            ->whereNull('project_head_subheads.customer_id')
            ->select(
                'project_head_subheads.id',
                'projects.project as project_name',
                'head_accountings.name as head_name',
                'subhead_accountings.name as subhead_name'
            )
            ->orderBy('project_head_subheads.id', 'desc')
            ->get();

        return view('admin.finance.accounting.category_index', $x);
    }




    public function category_store(Request $request)
    {
        $selectedProjectId = $this->accountTypeProjectId();
        $data = $request->validate([
            'accounts_id' => ['required', 'integer', 'min:1', 'exists:head_accountings,id'],
            'subaccounts_id' => ['required', 'integer', 'min:1', 'exists:subhead_accountings,id'],
        ]);
        app(\App\Services\Finance\PartyAccountVisibility::class)->assertVisible($selectedProjectId,(int)$data['subaccounts_id']);
        try {
            DB::transaction(function () use ($data, $selectedProjectId): void {
                Project::whereKey($selectedProjectId)->lockForUpdate()->firstOrFail();
                $head = HeadAccounting::whereKey((int) $data['accounts_id'])->lockForUpdate()->firstOrFail();
                $subhead = app(\App\Services\Finance\PartyAccountVisibility::class)->query($selectedProjectId)->whereKey((int) $data['subaccounts_id'])->lockForUpdate()->firstOrFail();
                abort_unless((int) $head->is_active === 1 && (int) $subhead->is_active === 1, 422,
                    'Inactive account definitions cannot be assigned for new posting.');

                $exists = ProjectHeadSubhead::query()->where('project_id', $selectedProjectId)
                    ->where('head_accounting_id', $head->id)->where('subhead_accounting_id', $subhead->id)
                    ->whereNull('plot_id')->whereNull('customer_id')->exists();
                abort_if($exists, 409, 'This account mapping already exists in the selected project.');

                ProjectHeadSubhead::create([
                    'project_id' => $selectedProjectId, 'head_accounting_id' => $head->id,
                    'subhead_accounting_id' => $subhead->id, 'plot_id' => null, 'customer_id' => null,
                ]);
            }, 3);

            if ($request->expectsJson()) {
                return response()->json(['status' => 'success', 'message' => 'Joint account mapping saved successfully.'], 201);
            }
            Alert::success('Notification', 'Account mapping saved successfully.')->toToast()->toHtml();
        } catch (\Throwable $th) {
            if ($request->expectsJson()) {
                report($th);
                return response()->json(['message' => 'Joint account mapping was not saved. Check existing mappings and account status.'], 422);
            }
            Alert::error('Notification', 'Account mapping could not be saved. ' . $th->getMessage())->toToast()->toHtml();
        }
        return back();
    }
    public function category_edit($id)
    {
        // Get the record
        $record = DB::table('project_head_subheads as phs')
            ->leftJoin('subhead_accountings as sh', 'sh.id', '=', 'phs.subhead_accounting_id')
            ->select(
                'phs.id',
                'phs.project_id',
                'phs.subhead_accounting_id',
                'phs.head_accounting_id',
                'sh.name as subhead_name'
            )
            ->where('phs.project_id', getSelectedTown())
            ->whereNull('phs.plot_id')
            ->whereNull('phs.customer_id')
            ->where('phs.id', $id)
            ->first();

        if (!$record) {
            return response()->json([
                'status' => 'error',
                'message' => 'Record not found'
            ]);
        }

        // Offer active heads for new mappings, retaining the current head only
        // when it has since been deactivated so historical identity is visible.
        $allHeads = DB::table('head_accountings')
            ->select('id', 'name')
            ->where(function ($query) use ($record): void {
                $query->where('is_active', 1)->orWhere('id', $record->head_accounting_id);
            })
            ->orderBy('name')
            ->get();

        return response()->json([
            'status' => 'success',
            'data' => [
                'id' => $record->id,
                'subhead_name' => $record->subhead_name,
                'selected_head_id' => $record->head_accounting_id, // just the id
            ],
            'heads' => $allHeads // array of {id, name}
        ]);
    }


    public function category_update(Request $request, $id)
    {
        $data = $request->validate([
            'head_ids' => ['required', 'array', 'min:1'],
            'head_ids.*' => ['required', 'integer', 'min:1', 'distinct', 'exists:head_accountings,id'],
        ]);

        // Get the base record
        $baseRecord = ProjectHeadSubhead::query()->where('id', $id)
            ->where('project_id', getSelectedTown())->whereNull('plot_id')->whereNull('customer_id')->first();
        if (!$baseRecord) {
            return response()->json(['status' => 'error', 'message' => 'Record not found']);
        }

        $projectId = $baseRecord->project_id;
        $subheadId = $baseRecord->subhead_accounting_id;
        $newHeadIds = array_values(array_unique(array_map('intval', $data['head_ids'])));

        DB::beginTransaction();
        try {
            // Serialize edits to this project's generic mappings so concurrent
            // requests cannot both pass the duplicate check and reassign the
            // same base row from a stale snapshot.
            Project::whereKey($projectId)->lockForUpdate()->firstOrFail();

            // Get existing head IDs for this project + subhead
            $existingHeadIds = ProjectHeadSubhead::query()
                ->where('project_id', $projectId)
                ->where('subhead_accounting_id', $subheadId)
                ->whereNull('plot_id')->whereNull('customer_id')
                ->orderBy('id')->lockForUpdate()
                ->pluck('head_accounting_id')
                ->toArray();

            $activeHeadIds = HeadAccounting::query()->whereIn('id', $newHeadIds)
                ->where('is_active', 1)->lockForUpdate()->pluck('id')->map(fn ($value) => (int) $value)->all();
            $inactiveNewHeadIds = array_diff($newHeadIds, $activeHeadIds, array_map('intval', $existingHeadIds));
            if ($inactiveNewHeadIds !== []) {
                throw new \InvalidArgumentException('Inactive head accounts cannot be assigned to a new mapping.');
            }

            // Filter new heads that don't already exist
            $filteredHeads = array_diff($newHeadIds, $existingHeadIds);

            if (empty($filteredHeads)) {
                // If all already exist, just return success (no change)
                DB::commit();
                return response()->json([
                    'status' => 'success',
                    'message' => 'No new head accounts to update.'
                ]);
            }

            if (!SubheadAccounting::whereKey($subheadId)->where('is_active', 1)->exists()) {
                throw new \InvalidArgumentException('An inactive sub-head cannot receive a new account mapping.');
            }

            // Use first new head to update existing record
            $firstHeadId = array_shift($filteredHeads);

            ProjectHeadSubhead::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            app(\App\Services\Finance\AccountMappingHistoryGuard::class)->assertUnused((int) $id);

            ProjectHeadSubhead::query()
                ->where('id', $id)
                ->where('project_id', $projectId)
                ->whereNull('plot_id')->whereNull('customer_id')
                ->update([
                    'head_accounting_id' => $firstHeadId,
                    'updated_at' => now()
                ]);

            // Insert remaining heads (if any)
            foreach ($filteredHeads as $headId) {
                // Double-check again for duplicates (race condition safety)
                $exists = ProjectHeadSubhead::query()
                    ->where('project_id', $projectId)
                    ->where('subhead_accounting_id', $subheadId)
                    ->where('head_accounting_id', $headId)
                    ->whereNull('plot_id')->whereNull('customer_id')
                    ->exists();

                if (!$exists) {
                    ProjectHeadSubhead::query()->insert([
                        'project_id' => $projectId,
                        'subhead_accounting_id' => $subheadId,
                        'head_accounting_id' => $headId,
                        'created_at' => now(),
                        'updated_at' => now()
                    ]);
                }
            }

            DB::commit();

            return response()->json([
                'status' => 'success',
                'message' => 'Head Accounts updated successfully!'
            ]);

        } catch (\InvalidArgumentException $e) {
            DB::rollBack();
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        } catch (\DomainException $e) {
            DB::rollBack();
            return response()->json(['status' => 'error', 'message' => $e->getMessage() === 'DEFAULT_ACCOUNT_MAPPING_PROTECTED'
                ? 'Default account mappings cannot be reassigned. Edit the account name or add a separate mapping instead.'
                : 'Account has financial history and cannot be reassigned.'], 409);
        } catch (\Throwable $e) {
            DB::rollBack();
            return response()->json([
                'status' => 'error',
                'message' => 'Error updating: ' . $e->getMessage()
            ]);
        }
    }

    public function category_delete($id)
    {
        try {
            $deleted = DB::transaction(function () use ($id): bool {
                $projectId = (int) getSelectedTown();
                Project::whereKey($projectId)->lockForUpdate()->first();
                $mapping = ProjectHeadSubhead::query()->whereKey($id)
                    ->where('project_id', $projectId)->whereNull('plot_id')->whereNull('customer_id')
                    ->lockForUpdate()->first();
                if (!$mapping) {
                    return false;
                }
                app(\App\Services\Finance\AccountMappingHistoryGuard::class)->assertUnused((int) $id);
                $mapping->delete();
                return true;
            });
            if (!$deleted) {
                return response()->json(['status' => 'error', 'message' => 'Record not found'], 404);
            }

            return response()->json(['status' => 'success', 'message' => 'Record deleted successfully!']);
        } catch (\DomainException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage() === 'DEFAULT_ACCOUNT_MAPPING_PROTECTED'
                ? 'Default account mappings cannot be deleted.'
                : 'Account has financial history and cannot be deleted.'], 409);
        } catch (\Exception $e) {
            return response()->json(['status' => 'error', 'message' => 'Something went wrong!']);
        }
    }
    public function details_party_ledger(Request $request)
    {
        $projects_id = $this->accountTypeProjectId();
        if($request->filled('projects_id')) abort_unless((int)$request->projects_id===$projects_id,403);
        if($request->filled('subaccounts_id') && !is_array($request->input('subaccounts_id'))) {
            $request->merge(['subaccounts_id'=>[$request->input('subaccounts_id')]]);
        }
        $request->validate([
            'fdate'=>['required','date_format:d-m-Y'],
            'tdate'=>['required','date_format:d-m-Y','after_or_equal:fdate'],
            'accounts_id'=>['nullable','integer','min:1'],
            'subaccounts_id'=>['nullable','array'],
            'subaccounts_id.*'=>['integer','min:1'],
        ]);
        // Get ProjectHeadSubhead ID(s)
        $query = ProjectHeadSubhead::where('project_id', $projects_id);

        // Filter by head_accounting_id if provided
        if ($request->filled('accounts_id')) {
            $query->where('head_accounting_id', $request->accounts_id);
        }

        // Filter by subhead_accounting_id if provided
        if ($request->filled('subaccounts_id')) {
            $query->whereIn('subhead_accounting_id', $request->subaccounts_id);
        }

        // Fetch the matching ProjectHeadSubhead records
        $projectHeadSubheads = $query->pluck('id');
        if ($projectHeadSubheads->isEmpty()) {
            return redirect()->back()->with('error', 'No matching records found for the given criteria.');
        }

        $fdate = Carbon::createFromFormat('d-m-Y', $request->fdate)->format('Y-m-d');
        $tdate = Carbon::createFromFormat('d-m-Y', $request->tdate)->format('Y-m-d');

        $reader = new \App\Services\Finance\UnifiedNormalLedgerReport();
        if ($reader->available()) {
            $ledgerRows = $reader->rows((int)$projects_id,null,$tdate);
        } else {
            [$debit,$credit] = array_values(\App\Services\Finance\CanonicalLedgerProjection::expressions());
            $voucherDisplay = app(\App\Services\Finance\LedgerVoucherDisplayService::class);
            $ledgerRows = Ledger::whereIn('project_head_subheads_id',$projectHeadSubheads)->whereDate('date','<=',$tdate)
                ->where('is_active',1)->select('ledgers.*')->selectRaw("$debit AS debit, $credit AS credit")->get()
                ->map(function ($ledger) use ($voucherDisplay,$projects_id) {
                    $ledger->display_voucher_number=$voucherDisplay->display($ledger,(int)$projects_id);
                    return $ledger->toArray();
                })->all();
        }
        $book=(new \App\Services\Finance\FundingBookReport())->build($ledgerRows,$projectHeadSubheads->map(fn($id)=>(int)$id)->all(),$fdate);
        $openingBalance=$book['opening_balance'];
        $ledgerDetails=collect($book['rows'])->map(fn($row)=>(object)$row);

        // Fetch party details
        $partyDetails = ProjectHeadSubhead::whereIn('id', $projectHeadSubheads)
            ->with(['project', 'headAccounting', 'subheadAccounting'])
            ->get()
            ->map(function ($item) {
                return [
                    'project_name' => $item->project->project ?? '',
                    'head_accounting' => $item->headAccounting->name ?? '',
                    'subhead_accounting' => $item->subheadAccounting->name ?? '',
                    'customer_id' => $item->customer_id ?? '',
                ];
            });

        // Get project name for the header
        $projectName = Project::find($projects_id)->project ?? 'N/A';
        // Return the Blade view with data
        return view('admin.finance.reports.party_ledger_report', [
            'reportTitle' => "Ledger Report",
            'fdate' => $request->fdate,
            'tdate' => $request->tdate,
            'projectName' => $projectName,
            'opening_balance' => $openingBalance ?? 0,
            'ledger_details' => $ledgerDetails,
            'party_details' => $partyDetails,
        ]);
    }
}
