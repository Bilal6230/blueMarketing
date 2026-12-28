<?php

namespace App\Http\Controllers;

use App\Models\Ledger;
use App\Models\Setting;
use App\Support\EmployeeAppBranding;
use App\Support\ManagedSettingRecords;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Schema;
use App\Models\AttendanceDevice;
use App\Models\User;
use App\Models\ProjectBankAccount;
use App\Models\ProjectCashAccount;
use App\Models\ProjectHeadSubhead;
use RealRashid\SweetAlert\Facades\Alert;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SettingController extends Controller
{
    public function index()
    {
        $x['title']     = 'Settings';
        $x['types'] = collect(\App\Services\Finance\VoucherAvailability::FAMILIES)
            ->keys()->merge(\App\Services\Finance\ProjectVoucherDisplay::SERIES)
            ->merge(Ledger::distinct()->pluck('type'))->unique()->values()->all();
        $x['category']  = ManagedSettingRecords::exclude(Setting::whereNotIn('type', ['toggle','crm_catalog',EmployeeAppBranding::TYPE])->whereNotIn('key',EmployeeAppBranding::protectedKeys()))->select('category')->groupBy('category')->get();
        $categoryNames = $x['category']->pluck('category')->all();
        $requestedTab = (string) request()->query('tab', '');
        $x['canViewEmployeeAppIcon'] = auth()->user()->hasRole('superadmin') && auth()->user()->can('read setting');
        $x['canManageEmployeeAppIcon'] = $x['canViewEmployeeAppIcon'] && auth()->user()->can('update setting');
        $x['employeeAppIconTabActive'] = $requestedTab === 'employee-app-icon';
        if ($x['employeeAppIconTabActive']) abort_unless($x['canViewEmployeeAppIcon'],403);
        // Fixed deep links to the same existing superadmin-only tabs. Only
        // activation changes here; saved credentials remain API-protected.
        $x['serviceIntegrationTabActive'] = in_array($requestedTab,['service-integrations','erp-assistant-settings'],true);
        // Preserve old Robin settings URLs, but open the unified integration
        // modal inside Service Integrations instead of a separate top-level tab.
        $x['erpAssistantTabActive'] = $requestedTab === 'erp-assistant-settings';
        if ($x['serviceIntegrationTabActive'] || $x['erpAssistantTabActive']) {
            \App\Services\Configuration\ServiceIntegrations::authorize(auth()->user());
        }
        if ($x['canViewEmployeeAppIcon']) {
            $x['employeeAppIcon'] = EmployeeAppBranding::current();
            $x['employeeAppBranding'] = EmployeeAppBranding::payload();
        }

        $x['activeSettingsTab'] = in_array($requestedTab, ['','information','contact'], true)
            ? 'information'
            : (in_array($requestedTab, $categoryNames, true) ? 'information' : null);
        $x['attendanceTabActive'] = $requestedTab === 'attendance-machine';
        $x['financeSettingsTabActive'] = $requestedTab === 'bank-accounts';
        $x['voucherSettingsTabActive'] = $requestedTab === 'voucher-settings';
        $projectId = (int) getSelectedTown();
        $isAttendanceAdmin = auth()->user()->hasAnyRole(['admin', 'superadmin']);
        if (!auth()->user()->hasRole('superadmin') && $projectId > 0) {
            abort_unless((int) auth()->user()->project_id === $projectId, 403);
        }
        $x['plotSettingsTabActive'] = $requestedTab === 'plot-settings';
        $x['plotSettingsReady'] = \App\Support\PlotClassification::ready();
        $x['plotSettingsProjectSelected'] = $projectId > 0 && DB::table('projects')->where('id', $projectId)->exists();
        $x['plotSettingsFlags'] = $x['plotSettingsReady'] && $x['plotSettingsProjectSelected']
            ? \App\Support\PlotClassification::flags($projectId) : ['sector' => false, 'block' => false];
        $x['canManagePlotSettings'] = $x['plotSettingsReady'] && $x['plotSettingsProjectSelected']
            && $isAttendanceAdmin && auth()->user()->can('update setting');
        $x['attendanceTablesAvailable'] = Schema::hasTable('attendance_devices') && Schema::hasTable('attendance_device_user_mappings');
        $x['attendanceDevices'] = $isAttendanceAdmin && $x['attendanceTablesAvailable'] && $projectId > 0
            ? AttendanceDevice::where('project_id', $projectId)->orderBy('name')->get()
            : collect();
        $x['attendanceDevice'] = $isAttendanceAdmin && $x['attendanceTablesAvailable'] && $projectId > 0
            ? AttendanceDevice::with(['mappings.user:id,name'])->where('project_id', $projectId)
                ->when(request()->filled('device_id'), fn ($q) => $q->whereKey(request('device_id')))
                ->when(!request()->filled('device_id') && !request()->boolean('new_device'), fn ($q) => $q->orderBy('id'))
                ->when(request()->boolean('new_device'), fn ($q) => $q->whereRaw('1 = 0'))
                ->first()
            : null;
        $x['attendanceEmployees'] = $isAttendanceAdmin && $projectId > 0
            ? \App\Models\EmployeeProfile::query()->with('user:id,name')
                ->where('project_id', $projectId)->where('is_active', 1)
                ->orderBy('employee_code')->get()
            : collect();
        $x['attendanceProjectId'] = $projectId;
        $x['canManageAttendanceDevice'] = $isAttendanceAdmin;
        $x['financeSettingsProjectId'] = $projectId;
        $x['voucherDisplaySettingsReady'] = Schema::hasTable('project_voucher_display_settings') && Schema::hasTable('project_voucher_display_setting_audits');
        $x['customPaymentMethodsReady'] = Schema::hasTable('project_custom_payment_methods') && Schema::hasTable('project_custom_payment_method_audits');
        $x['customPaymentMethods'] = $x['customPaymentMethodsReady'] && $projectId > 0
            ? DB::table('project_custom_payment_methods')->where('project_id', $projectId)->orderBy('name')->get()
            : collect();
        $x['voucherAvailabilityReady'] = Schema::hasTable('project_voucher_availability');
        $x['voucherAvailability'] = $x['voucherAvailabilityReady'] && $projectId > 0
            ? DB::table('project_voucher_availability')->where('project_id',$projectId)
                ->pluck('is_active','series')
            : collect();
        $x['voucherDisplaySettings'] = $x['voucherDisplaySettingsReady'] && $projectId > 0
            ? DB::table('project_voucher_display_settings')->where('project_id', $projectId)->pluck('prefix', 'series')
            : collect();
        $x['canManageFinanceSettings'] = $isAttendanceAdmin && auth()->user()->can('update setting') && $projectId > 0;
        $financeSchemaReady = Schema::hasTable('project_bank_accounts') && Schema::hasTable('project_bank_account_audits');
        $x['financeSettingsSchemaReady'] = $financeSchemaReady;
        $x['cashSettingsSchemaReady'] = Schema::hasTable('project_cash_accounts') && Schema::hasTable('project_cash_account_audits') && Schema::hasColumn('project_bank_accounts', 'display_title');
        $defaultPaymentLabels = [1 => 'Cash', 2 => 'Online', 3 => 'Check'];
        $x['projectPaymentMethodLabels'] = $projectId > 0 && Schema::hasTable('project_payment_method_labels')
            ? collect($defaultPaymentLabels)->map(fn ($label, $code) => DB::table('project_payment_method_labels')
                ->where('project_id', $projectId)->where('method_code', $code)->value('label') ?: $label)
            : collect($defaultPaymentLabels);
        $x['paymentMethodLabelsReady'] = Schema::hasTable('project_payment_method_labels') && Schema::hasTable('project_payment_method_label_audits');
        $x['paymentMethodLabelAudits'] = $x['paymentMethodLabelsReady'] && $projectId > 0
            ? DB::table('project_payment_method_label_audits as audit')->leftJoin('users as actor', 'actor.id', '=', 'audit.actor_id')
                ->where('audit.project_id', $projectId)->orderByDesc('audit.created_at')->limit(100)
                ->get(['audit.method_code', 'audit.old_label', 'audit.new_label', 'audit.created_at', 'actor.name as actor_name'])
            : collect();
        $x['projectBankAccounts'] = $financeSchemaReady && $projectId > 0
            ? ProjectBankAccount::with(['accountMapping.headAccounting', 'accountMapping.subheadAccounting'])
                ->where('project_id', $projectId)->orderByDesc('is_active')->orderBy('bank_name')->get()
            : collect();
        $x['projectCashAccounts'] = $x['cashSettingsSchemaReady'] && $projectId > 0
            ? ProjectCashAccount::with(['accountMapping.headAccounting','accountMapping.subheadAccounting'])
                ->where('project_id',$projectId)->orderByDesc('is_active')->orderBy('display_title')->get()
            : collect();
        $x['projectBankAccount'] = $financeSchemaReady && $projectId > 0
            ? ProjectBankAccount::where('project_id', $projectId)->when(request()->filled('bank_account_id'),
                fn ($q) => $q->whereKey((int) request('bank_account_id')))->first()
            : null;
        $x['projectBankMappings'] = $financeSchemaReady && $projectId > 0
            ? ProjectHeadSubhead::availableForPosting()->with(['headAccounting:id,name', 'subheadAccounting:id,name'])
                ->where('project_id', $projectId)->whereNull('plot_id')->whereNull('customer_id')
                ->orderBy('head_accounting_id')->orderBy('subhead_accounting_id')->get()
            : collect();
        $x['projectBankAccountAudits'] = $financeSchemaReady && $projectId > 0
            ? DB::table('project_bank_account_audits as audit')
                ->join('project_bank_accounts as bank', function ($join) { $join->on('bank.id', '=', 'audit.bank_account_id')->on('bank.project_id', '=', 'audit.project_id'); })
                ->leftJoin('users as actor', 'actor.id', '=', 'audit.actor_id')
                ->where('audit.project_id', $projectId)
                ->orderByDesc('audit.created_at')->limit(100)
                ->get(['audit.action', 'audit.old_values', 'audit.new_values', 'audit.created_at', 'bank.bank_name', 'bank.account_title', 'actor.name as actor_name'])
            : collect();
        if ($x['projectBankAccount'] && !$x['projectBankMappings']->contains('id', $x['projectBankAccount']->account_mapping_id)) {
            $legacyMapping = ProjectHeadSubhead::with(['headAccounting:id,name', 'subheadAccounting:id,name'])
                ->where('project_id', $projectId)->whereKey($x['projectBankAccount']->account_mapping_id)->first();
            if ($legacyMapping) $x['projectBankMappings']->prepend($legacyMapping);
        }
        // Keep inactive historical COA links selectable in existing S3 edits.
        // New active profiles still require active mappings in the writer.
        if ($x['cashSettingsSchemaReady'] && $projectId > 0) {
            $existingIds = $x['projectBankAccounts']->pluck('account_mapping_id')
                ->merge($x['projectCashAccounts']->pluck('account_mapping_id'))
                ->unique()->filter();
            $missingIds = $existingIds->diff($x['projectBankMappings']->pluck('id'));
            if ($missingIds->isNotEmpty()) {
                $legacy = ProjectHeadSubhead::with(['headAccounting:id,name','subheadAccounting:id,name'])
                    ->where('project_id',$projectId)->whereIn('id',$missingIds->all())->get();
                $x['projectBankMappings'] = $x['projectBankMappings']->concat($legacy);
            }
        }
        $x['financialMappingTabActive'] = $requestedTab === 'financial-account-mapping';
        $x['financialMappingReady'] = Schema::hasColumn('projects','financial_account_mappings');
        $x['financialMappingLabels'] = \App\Services\Finance\FinancialAccountMapping::LABELS;
        $allowed = $projectId > 0 && (auth()->user()->hasRole('superadmin') || (int)auth()->user()->project_id === $projectId);
        $x['financialMappingOptions'] = $allowed && $x['financialMappingReady'] ? app(\App\Services\Finance\FinancialAccountMapping::class)->options($projectId)->with(['headAccounting','subheadAccounting'])->get() : collect();
        $x['financialMappingValues'] = $allowed && $x['financialMappingReady'] ? collect(app(\App\Services\Finance\FinancialAccountMapping::class)->values($projectId)) : collect();
        return view('admin.setting', $x);
    }

    public function previewVoucherPrefix(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['admin','superadmin'])
            && $request->user()->can('update setting'),403);
        $projectId=(int)getSelectedTown();
        abort_unless($projectId>0,400,'Select a project first.');
        if (!$request->user()->hasRole('superadmin')) {
            abort_unless((int)$request->user()->project_id===$projectId,403);
        }
        $data=$request->validate([
            'series'=>['required',\Illuminate\Validation\Rule::in(\App\Services\Finance\ProjectVoucherDisplay::SERIES)],
            'prefix'=>['required','regex:/^[A-Z][A-Z0-9]{1,11}$/D'],
        ]);
        return response()->json(app(\App\Services\Finance\ProjectVoucherPrefixCounter::class)
            ->status($projectId,$data['series'],$data['prefix']));
    }

    public function saveVoucherDisplaySettings(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['admin','superadmin'])
            && $request->user()->can('update setting'),403);
        abort_unless(Schema::hasTable('project_voucher_display_settings')
            && Schema::hasTable('project_voucher_display_setting_audits')
            && Schema::hasTable('project_voucher_prefix_counters'),409,
            'Voucher prefix counter migration is required.');
        $projectId=(int)getSelectedTown();
        abort_unless($projectId>0,400,'Select a project first.');
        if (!$request->user()->hasRole('superadmin')) {
            abort_unless((int)$request->user()->project_id===$projectId,403);
        }
        $data=$request->validate([
            'series'=>['required',\Illuminate\Validation\Rule::in(\App\Services\Finance\ProjectVoucherDisplay::SERIES)],
            'prefix'=>['required','regex:/^[A-Z][A-Z0-9]{1,11}$/D'],
            'start_number'=>['nullable','integer','min:1','max:999999999'],
        ],[
            'prefix.regex'=>'Use 2–12 uppercase letters or numbers, beginning with a letter.',
        ]);
        $result=DB::transaction(function()use($projectId,$data,$request) {
            DB::table('projects')->where('id',$projectId)->lockForUpdate()->firstOrFail();
            $service=app(\App\Services\Finance\ProjectVoucherPrefixCounter::class);
            $query=DB::table('project_voucher_display_settings')
                ->where('project_id',$projectId)->where('series',$data['series']);
            $old=$query->lockForUpdate()->value('prefix');
            $previous=$old ?: ($data['series']==='CP'?'DR':$data['series']);
            // Snapshot the old prefix BEFORE enabling another one. Source type_id
            // keeps advancing even while the old display counter is dormant.
            if ($previous!==$data['prefix']) {
                $service->configure($projectId,$data['series'],$previous,null);
            }
            $state=$service->configure($projectId,$data['series'],$data['prefix'],
                isset($data['start_number'])?(int)$data['start_number']:null);
            if ($old===$data['prefix']) return $state;
            if ($old===null) {
                $query->insert(['project_id'=>$projectId,'series'=>$data['series'],
                    'prefix'=>$data['prefix'],'financial_year_start_month'=>1,
                    'updated_by'=>$request->user()->id,'created_at'=>now(),'updated_at'=>now()]);
            } else {
                $query->update(['prefix'=>$data['prefix'],'updated_by'=>$request->user()->id,
                    'updated_at'=>now()]);
            }
            DB::table('project_voucher_display_setting_audits')->insert([
                'project_id'=>$projectId,'series'=>$data['series'],'old_prefix'=>$old,
                'new_prefix'=>$data['prefix'],'actor_id'=>$request->user()->id,'created_at'=>now(),
            ]);
            return $state;
        },3);
        $message='Prefix saved. The next newly issued voucher will use '.$data['prefix'].'-'.$result['next_number'].'. Existing voucher identities remain unchanged.';
        if ($request->expectsJson()) {
            return response()->json(['success'=>true,'series'=>$data['series'],
                'prefix'=>$data['prefix'],'next_number'=>$result['next_number'],
                'message'=>$message]);
        }
        return redirect()->route('setting.index',['tab'=>'voucher-settings'])->with('success',$message);
    }

    public function saveVoucherAvailability(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['admin','superadmin'])
            && $request->user()->can('update setting'),403);
        abort_unless(Schema::hasTable('project_voucher_availability'),409,'Voucher availability migration required.');
        $projectId=(int)getSelectedTown();
        abort_unless($projectId>0,400,'Select a project first.');
        if (!$request->user()->hasRole('superadmin')) {
            abort_unless((int)$request->user()->project_id===$projectId,403);
        }
        $data=$request->validate([
            'series'=>['required',\Illuminate\Validation\Rule::in(array_keys(\App\Services\Finance\VoucherAvailability::FAMILIES))],
            'is_active'=>['required','boolean'],
        ]);
        DB::transaction(function()use($projectId,$data,$request) {
            DB::table('projects')->where('id',$projectId)->lockForUpdate()->firstOrFail();
            DB::table('project_voucher_availability')->updateOrInsert(
                ['project_id'=>$projectId,'series'=>$data['series']],
                ['is_active'=>(bool)$data['is_active'],'updated_by'=>(int)$request->user()->id,
                    'updated_at'=>now(),'created_at'=>now()]
            );
        },3);
        return response()->json([
            'success'=>true,'series'=>$data['series'],'is_active'=>(bool)$data['is_active'],
            'message'=>$data['series'].' is now '.($data['is_active']?'active':'inactive').'. Existing posted vouchers remain available in history.',
        ]);
    }

    public function saveCustomPaymentMethod(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['admin', 'superadmin']) && $request->user()->can('update setting'), 403);
        abort_unless(Schema::hasTable('project_custom_payment_methods') && Schema::hasTable('project_custom_payment_method_audits'), 409,
            'Custom payment method migration is required.');
        $projectId = (int) getSelectedTown();
        abort_unless($projectId > 0, 400, 'Select a project first.');
        if (!$request->user()->hasRole('superadmin')) abort_unless((int) $request->user()->project_id === $projectId, 403);
        $data = $request->validate([
            'method_id' => ['nullable', 'integer', 'min:1'],
            'code' => ['required', 'regex:/^[A-Z][A-Z0-9_]{1,19}$/D'],
            'name' => ['required', 'string', 'max:80'],
            'base_method_code' => ['required', 'integer', 'in:1,2,3'],
            'is_active' => ['required', 'boolean'],
        ], [
            'code.regex' => 'The payment method code format is invalid. Use 2–20 uppercase letters, numbers, or underscores, starting with a letter.',
            'code.required' => 'Enter a payment method code.',
        ]);
        DB::transaction(function () use ($projectId, $data, $request): void {
            DB::table('projects')->where('id', $projectId)->lockForUpdate()->firstOrFail();
            $query = DB::table('project_custom_payment_methods')->where('project_id', $projectId);
            $existing = !empty($data['method_id']) ? (clone $query)->where('id', $data['method_id'])->lockForUpdate()->first() : null;
            abort_if(!empty($data['method_id']) && !$existing, 404);
            $duplicate = (clone $query)->where('code', $data['code'])
                ->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))->exists();
            abort_if($duplicate, 422, 'This payment method code already exists in this project.');
            if ($existing) {
                abort_if((int) $existing->base_method_code !== (int) $data['base_method_code'], 422,
                    'Payment method behavior cannot be changed. Create a new method instead.');
                abort_if($existing->code !== $data['code'], 422,
                    'Payment method code cannot be changed. Create a new method instead.');
            }
            $values = ['code' => $data['code'], 'name' => trim($data['name']),
                'base_method_code' => (int) $data['base_method_code'], 'is_active' => (bool) $data['is_active']];
            if ($existing) {
                (clone $query)->where('id', $existing->id)->update($values + ['updated_by' => $request->user()->id, 'updated_at' => now()]);
                $methodId = $existing->id;
            } else {
                $methodId = (clone $query)->insertGetId($values + ['project_id' => $projectId,
                    'updated_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
            }
            DB::table('project_custom_payment_method_audits')->insert([
                'project_id' => $projectId, 'method_id' => $methodId, 'action' => $existing ? 'updated' : 'created',
                'old_values' => $existing ? json_encode($existing, JSON_THROW_ON_ERROR) : null,
                'new_values' => json_encode($values, JSON_THROW_ON_ERROR), 'actor_id' => $request->user()->id,
                'created_at' => now(),
            ]);
        }, 3);
        return redirect()->route('setting.index', ['tab' => 'voucher-settings'])->with('success', 'Custom payment method saved.');
    }

    public function saveProjectBankAccount(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['admin', 'superadmin']) && $request->user()->can('update setting'), 403);
        abort_unless(Schema::hasTable('project_bank_accounts') && Schema::hasTable('project_bank_account_audits'), 409,
            'Project bank account migration is required.');
        $projectId = (int) getSelectedTown();
        abort_unless($projectId > 0, 400, 'Select a project first.');
        if (!$request->user()->hasRole('superadmin')) abort_unless((int) $request->user()->project_id === $projectId, 403);

        $data = $request->validate([
            'bank_account_id' => ['nullable', 'integer', 'min:1'],
            'account_mapping_id' => ['required', 'integer', 'min:1'],
            'bank_name' => ['required', 'string', 'max:120'],
            'account_title' => ['required', 'string', 'max:120'],
            'display_title' => ['nullable', 'string', 'max:120'],
            'branch' => ['nullable', 'string', 'max:120'],
            'account_number' => ['nullable', 'string', 'max:255'],
            'is_active' => ['required', 'boolean'],
        ]);

        try {
            $accountId = DB::transaction(function () use ($request, $data, $projectId): int {
                $account = !empty($data['bank_account_id'])
                    ? ProjectBankAccount::where('project_id', $projectId)->lockForUpdate()->findOrFail((int) $data['bank_account_id'])
                    : new ProjectBankAccount(['project_id' => $projectId, 'created_by' => $request->user()->id]);
                $mappingQuery = ProjectHeadSubhead::where('project_id', $projectId)
                    ->whereNull('plot_id')->whereNull('customer_id')
                    ->whereKey((int) $data['account_mapping_id'])->lockForUpdate();
                if ((int) $data['is_active'] !== 1) $mappingQuery->where(function ($q) use ($account, $data) {
                    $q->whereHas('headAccounting', fn ($h) => $h->where('is_active', 1))
                        ->whereHas('subheadAccounting', fn ($s) => $s->where('is_active', 1));
                    if ($account->exists && (int) $account->account_mapping_id === (int) $data['account_mapping_id']) {
                        $q->orWhereKey((int) $data['account_mapping_id']);
                    }
                });
                else $mappingQuery->whereHas('headAccounting', fn ($h) => $h->where('is_active', 1))
                    ->whereHas('subheadAccounting', fn ($s) => $s->where('is_active', 1));
                $mapping = $mappingQuery->first();
                abort_unless($mapping, 422, 'Select an active account mapping from this project. Inactive mappings can only remain linked to a deactivated bank account.');
                if ($account->exists && (int) $account->account_mapping_id !== (int) $mapping->id) {
                    try {
                        app(\App\Services\Finance\AccountMappingHistoryGuard::class)
                            ->assertNoFinancialHistory((int) $account->account_mapping_id);
                    } catch (\DomainException $exception) {
                        throw \Illuminate\Validation\ValidationException::withMessages([
                            'account_mapping_id' => 'This bank account has posted financial history. Keep its existing accounting mapping and create a separate bank profile for another account.',
                        ]);
                    }
                }
                $old = $account->exists ? $this->bankAccountAuditValues($account) : null;
                $account->fill([
                    'account_mapping_id' => $mapping->id, 'bank_name' => trim($data['bank_name']),
                    'account_title' => trim($data['account_title']), 'display_title' => trim((string)($data['display_title'] ?? '')) ?: trim($data['account_title']), 'branch' => isset($data['branch']) ? trim($data['branch']) : null,
                    'is_active' => (bool) $data['is_active'], 'updated_by' => $request->user()->id,
                ]);
                if (!$account->exists || trim((string) ($data['account_number'] ?? '')) !== '') {
                    $account->account_number = trim((string) ($data['account_number'] ?? '')) ?: null;
                }
                $account->save();
                DB::table('project_bank_account_audits')->insert([
                    'project_id' => $projectId, 'bank_account_id' => $account->id,
                    'action' => $old === null ? 'created' : 'updated',
                    'old_values' => $old === null ? null : json_encode($old, JSON_THROW_ON_ERROR),
                    'new_values' => json_encode($this->bankAccountAuditValues($account), JSON_THROW_ON_ERROR),
                    'actor_id' => $request->user()->id, 'created_at' => now(),
                ]);
                return (int) $account->id;
            }, 3);
        } catch (\Illuminate\Database\QueryException $e) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'account_mapping_id' => 'This accounting mapping is already assigned to another bank account in this project.',
            ]);
        }

        if ($request->expectsJson()) {
            return response()->json(['message'=>'Bank account saved. Existing transaction history was not changed.']);
        }
        return redirect()->route('setting.index', ['tab' => 'bank-accounts'])
            ->with('success', 'Project bank account settings saved. Existing transaction history was not changed.');
    }

    /** Project-scoped bank/cash JSON for modal edit; never serialize encrypted bank numbers. */
    public function accountSettingsDetail(Request $request, string $type, int $id)
    {
        $projectId = $this->s3ProjectId($request);
        abort_unless(in_array($type,['bank','cash'],true),404);
        if ($type === 'bank') {
            $a = ProjectBankAccount::where('project_id',$projectId)->findOrFail($id);
            return response()->json(['account'=>[
                'id'=>$a->id,'display_title'=>$a->display_title ?: $a->account_title,
                'bank_name'=>$a->bank_name,'account_title'=>$a->account_title,
                'branch'=>$a->branch,'account_mapping_id'=>$a->account_mapping_id,
                'account_number_last4'=>$a->account_number ? substr($a->account_number,-4) : null,
                'is_active'=>(bool)$a->is_active,
            ]]);
        }
        $a=ProjectCashAccount::where('project_id',$projectId)->findOrFail($id);
        return response()->json(['account'=>[
            'id'=>$a->id,'display_title'=>$a->display_title,'account_mapping_id'=>$a->account_mapping_id,
            'is_active'=>(bool)$a->is_active,
        ]]);
    }

    private function s3ProjectId(Request $request): int
    {
        abort_unless($request->user()->hasAnyRole(['admin','superadmin']) && $request->user()->can('update setting'),403);
        $projectId=(int)getSelectedTown();
        abort_unless($projectId>0,400,'Select a project first.');
        if (!$request->user()->hasRole('superadmin')) abort_unless((int)$request->user()->project_id===$projectId,403);
        return $projectId;
    }

    public function saveFinancialAccountMapping(Request $request)
    {
        $project=$this->s3ProjectId($request);
        abort_unless(Schema::hasColumn('projects','financial_account_mappings'),409,'Financial account mapping migration is required.');
        $data=$request->validate(['account_key'=>'required|string|in:'.implode(',',array_keys(\App\Services\Finance\FinancialAccountMapping::LABELS)), 'account_mapping_id'=>'required|integer|min:1']);
        DB::transaction(function() use ($project,$data,$request) {
            $projectRow=DB::table('projects')->where('id',$project)->lockForUpdate()->first();
            abort_unless($projectRow,404);
            $account=app(\App\Services\Finance\FinancialAccountMapping::class)->options($project)->whereKey($data['account_mapping_id'])->lockForUpdate()->first();
            if (!$account) throw \Illuminate\Validation\ValidationException::withMessages(['account_mapping_id'=>'Select an active account belonging to this project.']);
            if($data['account_key']==='dealer.commission_expense'&&!app(\App\Services\Finance\CommissionExpenseAccount::class)->validExpense($project,(int)$account->id))
                throw \Illuminate\Validation\ValidationException::withMessages(['account_mapping_id'=>'Select an active expense under Purchases & Direct Project Costs.']);
            if(in_array($data['account_key'],\App\Services\Finance\PayrollSalaryJournal::ROLES,true)
                && !\App\Services\Finance\PayrollSalaryJournal::validAccount($project,$data['account_key'],(int)$account->id))
                throw \Illuminate\Validation\ValidationException::withMessages(['account_mapping_id'=>'Select a project account classified for this salary purpose, not a cash or bank account.']);
            $mappings=app(\App\Services\Finance\FinancialAccountMapping::class)->values($project);
            $other=collect($mappings)->except($data['account_key'])->contains(fn($id)=>(int)$id===(int)$account->id);
            if ($other) throw \Illuminate\Validation\ValidationException::withMessages(['account_mapping_id'=>'Select a distinct account for this financial purpose.']);
            $existing=$mappings[$data['account_key']] ?? null;
            if (in_array($data['account_key'],['booking.advance','booking.advance_cash'],true) && $existing && (int)$existing !== (int)$account->id && DB::table('booking_edit_audits')->where('project_id',$project)->whereIn('operation',['draft_receipt','draft_refund'])->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['account_mapping_id'=>'Existing advance transactions require reconciliation before changing this account.']);
            }
            $mappings[$data['account_key']]=(int)$account->id;
            DB::table('projects')->where('id',$project)->update(['financial_account_mappings'=>json_encode($mappings,JSON_THROW_ON_ERROR),'updated_at'=>now()]);
        },3);
        if ($request->expectsJson()) return response()->json(['message'=>'Financial account mapping saved.']);
        return redirect()->route('setting.index',['tab'=>'financial-account-mapping'])->with('success','Financial account mapping saved.');
    }

    public function saveProjectCashAccount(Request $request)
    {
        $projectId=$this->s3ProjectId($request);
        abort_unless(Schema::hasTable('project_cash_accounts') && Schema::hasTable('project_cash_account_audits'),409,'Cash account migration is required.');
        $data=$request->validate([
            'cash_account_id'=>['nullable','integer','min:1'],
            'display_title'=>['required','string','max:120'],
            'account_mapping_id'=>['required','integer','min:1'],
            'is_active'=>['required','boolean'],
        ]);
        DB::transaction(function()use($projectId,$data,$request){
            DB::table('projects')->where('id',$projectId)->lockForUpdate()->firstOrFail();
            $account=!empty($data['cash_account_id'])
                ? ProjectCashAccount::where('project_id',$projectId)->lockForUpdate()->findOrFail((int)$data['cash_account_id'])
                : new ProjectCashAccount(['project_id'=>$projectId,'created_by'=>$request->user()->id]);
            $mapping=ProjectHeadSubhead::where('project_id',$projectId)->whereNull('plot_id')->whereNull('customer_id')
                ->whereKey((int)$data['account_mapping_id'])
                ->when((int)$data['is_active']===1,fn($q)=>$q->availableForPosting())
                ->first();
            if (!$mapping || ((int)$data['is_active']===0 && !$account->exists
                && !ProjectHeadSubhead::availableForPosting()->whereKey($mapping->id)->exists())) {
                throw \Illuminate\Validation\ValidationException::withMessages(['account_mapping_id'=>'Select a valid active project accounting mapping.']);
            }
            if ($account->exists && (int)$account->account_mapping_id!==(int)$mapping->id) {
                try { app(\App\Services\Finance\AccountMappingHistoryGuard::class)->assertNoFinancialHistory((int)$account->account_mapping_id); }
                catch(\DomainException $e){
                    throw \Illuminate\Validation\ValidationException::withMessages(['account_mapping_id'=>'Existing cash account mapping has financial history. Create a separate cash account instead.']);
                }
            }
            if (ProjectCashAccount::where('project_id',$projectId)->where('account_mapping_id',$mapping->id)
                ->when($account->exists,fn($q)=>$q->whereKeyNot($account->id))->exists()) {
                throw \Illuminate\Validation\ValidationException::withMessages(['account_mapping_id'=>'Mapping is already assigned to another cash account.']);
            }
            $old=$account->exists?$account->only(['display_title','account_mapping_id','is_active']):null;
            $account->fill(['display_title'=>trim($data['display_title']),'account_mapping_id'=>$mapping->id,
                'is_active'=>(bool)$data['is_active'],'updated_by'=>$request->user()->id]);
            $account->save();
            DB::table('project_cash_account_audits')->insert([
                'project_id'=>$projectId,'cash_account_id'=>$account->id,'action'=>$old?'updated':'created',
                'old_values'=>$old?json_encode($old,JSON_THROW_ON_ERROR):null,
                'new_values'=>json_encode($account->only(['display_title','account_mapping_id','is_active']),JSON_THROW_ON_ERROR),
                'actor_id'=>$request->user()->id,'created_at'=>now(),
            ]);
        },3);
        return response()->json(['message'=>'Cash account saved; historical financial records remain unchanged.']);
    }

    public function changeProjectAccountStatus(Request $request,string $type,int $id)
    {
        $projectId=$this->s3ProjectId($request);
        abort_unless(in_array($type,['bank','cash'],true),404);
        $data=$request->validate(['is_active'=>['required','boolean']]);
        DB::transaction(function()use($type,$id,$projectId,$data,$request){
            $model=$type==='bank'?ProjectBankAccount::class:ProjectCashAccount::class;
            $account=$model::where('project_id',$projectId)->lockForUpdate()->findOrFail($id);
            $old=$type==='bank'?$this->bankAccountAuditValues($account):$account->only(['display_title','account_mapping_id','is_active']);
            if ((int)$data['is_active']===1) {
                $valid=ProjectHeadSubhead::availableForPosting()->where('project_id',$projectId)
                    ->whereKey($account->account_mapping_id)->whereNull('plot_id')->whereNull('customer_id')->exists();
                if (!$valid)throw \Illuminate\Validation\ValidationException::withMessages(['is_active'=>'The accounting mapping is inactive. Select an active mapping before activating this account.']);
            }
            $account->is_active=(bool)$data['is_active'];
            $account->updated_by=$request->user()->id;$account->save();
            $new=$type==='bank'?$this->bankAccountAuditValues($account):$account->only(['display_title','account_mapping_id','is_active']);
            $table=$type==='bank'?'project_bank_account_audits':'project_cash_account_audits';
            DB::table($table)->insert([
                'project_id'=>$projectId,$type.'_account_id'=>$account->id,'action'=>$account->is_active?'activated':'deactivated',
                'old_values'=>json_encode($old,JSON_THROW_ON_ERROR),'new_values'=>json_encode($new,JSON_THROW_ON_ERROR),
                'actor_id'=>$request->user()->id,'created_at'=>now(),
            ]);
        },3);
        return response()->json(['message'=>'Account status updated.']);
    }

    public function savePaymentMethodLabels(Request $request)
    {
        abort_unless($request->user()->hasAnyRole(['admin', 'superadmin']) && $request->user()->can('update setting'), 403);
        abort_unless(Schema::hasTable('project_payment_method_labels') && Schema::hasTable('project_payment_method_label_audits'), 409,
            'Payment method settings migration is required.');
        $projectId = (int) getSelectedTown();
        abort_unless($projectId > 0, 400, 'Select a project first.');
        if (!$request->user()->hasRole('superadmin')) abort_unless((int) $request->user()->project_id === $projectId, 403);
        $data = $request->validate([
            'labels' => ['required', 'array'],
            'labels.1' => ['required', 'string', 'max:40'],
            'labels.2' => ['required', 'string', 'max:40'],
            'labels.3' => ['required', 'string', 'max:40'],
        ]);
        DB::transaction(function () use ($data, $projectId, $request): void {
            DB::table('projects')->where('id', $projectId)->lockForUpdate()->firstOrFail();
            foreach ([1, 2, 3] as $code) {
                $newLabel = trim($data['labels'][$code]);
                abort_if($newLabel === '', 422, 'Payment method labels cannot be blank.');
                $oldLabel = DB::table('project_payment_method_labels')->where('project_id', $projectId)
                    ->where('method_code', $code)->lockForUpdate()->value('label');
                if ($oldLabel === $newLabel) continue;
                if ($oldLabel === null) {
                    DB::table('project_payment_method_labels')->insert([
                        'project_id' => $projectId, 'method_code' => $code, 'label' => $newLabel,
                        'updated_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                } else {
                    DB::table('project_payment_method_labels')->where('project_id', $projectId)->where('method_code', $code)
                        ->update(['label' => $newLabel, 'updated_by' => $request->user()->id, 'updated_at' => now()]);
                }
                DB::table('project_payment_method_label_audits')->insert([
                    'project_id' => $projectId, 'method_code' => $code, 'old_label' => $oldLabel,
                    'new_label' => $newLabel, 'actor_id' => $request->user()->id, 'created_at' => now(),
                ]);
            }
        }, 3);
        return redirect()->route('setting.index', ['tab' => 'bank-accounts'])->with('success', 'Project payment method labels saved. Their accounting behavior and legacy codes are unchanged.');
    }

    private function bankAccountAuditValues(ProjectBankAccount $account): array
    {
        $number = (string) ($account->account_number ?? '');
        return [
            'account_mapping_id' => (int) $account->account_mapping_id, 'bank_name' => $account->bank_name,
            'account_title' => $account->account_title, 'display_title' => $account->display_title, 'branch' => $account->branch,
            'account_number_last4' => $number === '' ? null : substr($number, -4), 'is_active' => (bool) $account->is_active,
        ];
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name'      => ['required', 'string', 'max:255'],
            'email'     => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password'  => ['required', 'string'],
            'role'      => ['required']
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator)
                ->withInput();
        }
        try {
            $setting = Setting::create([
                'name'      => $request->name,
                'email'     => $request->email,
                'password'  => bcrypt($request->password)
            ]);
            $setting->assignRole($request->role);
            Alert::success('Notification', 'Data <b>' . $setting->name . '</b> successfully Save')->toToast()->toHtml();
        } catch (\Throwable $th) {
            Alert::error('Notification', 'Data <b>' . $setting->name . '</b> failed to Save : ' . $th->getMessage())->toToast()->toHtml();
        }
        return back();
    }

    public function show(Request $request)
    {
        $setting = Setting::find($request->id);
        abort_if(EmployeeAppBranding::protectedSetting($setting) || ManagedSettingRecords::protected($setting),403);
        return response()->json([
            'status'    => Response::HTTP_OK,
            'message'   => 'Data setting by id',
            'data'      => $setting
        ], Response::HTTP_OK);
    }

    public function update(Request $request)
    {
        $validated = $request->validate([
            'key' => ['sometimes', 'array'],
            'key.*' => ['required', 'string', 'max:191'],
            'value' => ['sometimes', 'array'],
            'value.*' => ['nullable', 'string', 'max:10000'],
            'toggles' => ['sometimes', 'array'],
            'toggles.*' => ['required', 'in:0,1'],
            'setting_images' => ['sometimes', 'array'],
            'setting_images.*' => ['file', 'mimes:jpg,jpeg,png,webp,gif', 'max:4096'],
        ]);
        $keys = array_values($validated['key'] ?? []);
        $values = array_values($validated['value'] ?? []);
        // This reserved key may only be changed by the dedicated super-admin endpoint.
        abort_if(collect(array_merge($keys,array_keys($validated['toggles'] ?? []),array_keys($request->file('setting_images', []))))
            ->contains(fn($key)=>EmployeeAppBranding::protectedKey((string)$key) || ManagedSettingRecords::reservedKey((string)$key)),403);

        if (count($keys) !== count($values)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'value' => ['Every setting must have a corresponding value.'],
            ]);
        }
        $available = ManagedSettingRecords::exclude(Setting::query()->whereNotIn('type', ['toggle','crm_catalog',EmployeeAppBranding::TYPE])->whereNotIn('key',EmployeeAppBranding::protectedKeys()))->get()->keyBy('key');
        // Permit headers for supported voucher families before their first posting.
        $allowedReceiptTypes = collect(array_keys(\App\Services\Finance\VoucherAvailability::FAMILIES))
            ->merge(\App\Services\Finance\ProjectVoucherDisplay::SERIES)
            ->merge(Ledger::query()->distinct()->pluck('type')->filter())
            ->unique()->map(fn ($type) => (string) $type.'_Receipt_Header')->all();
        foreach ($keys as $key) {
            if (!$available->has($key)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'key' => ['Unknown or protected setting: '.$key],
                ]);
            }
        }
        foreach (array_keys($validated['toggles'] ?? []) as $key) {
            if (!in_array((string) $key, $allowedReceiptTypes, true)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'toggles' => ['Unknown receipt-header setting.'],
                ]);
            }
        }

        $uploads = $request->file('setting_images', []);
        foreach ($uploads as $key => $file) {
            $setting = $available->get($key);
            if (!$setting || $setting->type !== 'file' || !in_array($setting->category, ['information', 'contact'], true)) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'setting_images.'.$key => ['This image field cannot be uploaded.'],
                ]);
            }
        }
        // Existing image paths are never trusted from the client: they are
        // kept from the database unless a newly validated file is uploaded.
        $written = [];
        $imageUrls = [];
        try {
            foreach ($uploads as $key => $file) {
                $filename = (string) Str::uuid().'.'.strtolower($file->extension());
                $path = $file->storeAs('settings', $filename, 'public');
                if ($path === false) throw new \RuntimeException('Image storage failed.');
                $written[] = $path;
                $imageUrls[$key] = 'storage/'.$path;
            }
            DB::transaction(function () use ($keys, $values, $validated, $available, $imageUrls): void {
                foreach ($keys as $index => $key) {
                    $setting = $available->get($key);
                    if ($setting->type === 'file') continue;
                    $setting->update(['value' => $values[$index]]);
                }
                foreach ($imageUrls as $key => $path) {
                    $available->get($key)->update(['value' => $path]);
                }
                foreach (($validated['toggles'] ?? []) as $key => $value) {
                    $existing = Setting::query()->where('key', $key)->first();
                    if ($existing) {
                        $existing->update(['value' => (string) $value]);
                    } else {
                        Setting::query()->create([
                            'key' => $key,
                            'value' => (string) $value,
                            'name' => str_replace('_', ' ', $key),
                            'type' => 'toggle',
                            'category' => 'information',
                        ]);
                    }
                }
            }, 3);
        } catch (\Throwable $exception) {
            foreach ($written as $path) Storage::disk('public')->delete($path);
            throw $exception;
        }
        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => 'Settings saved successfully.',
                'images' => collect($imageUrls)->map(fn ($path) => asset($path))->all(),
            ]);
        }
        Alert::success('Notification', 'Settings saved successfully')->toToast()->toHtml();
        return back();
    }

    public function destroy(Request $request)
    {
        $record = Setting::find($request->id);
        abort_if(EmployeeAppBranding::protectedSetting($record) || ManagedSettingRecords::protected($record),403);
        abort_if(Setting::whereKey($request->id)->where('type','crm_catalog')->exists(),403,'CRM options can only be deactivated.');
        try {
            $setting = Setting::find($request->id);
            $setting->delete();
            Alert::success('Notification', 'Data <b>' . $setting->name . '</b> successfully deleted')->toToast()->toHtml();
        } catch (\Throwable $th) {
            Alert::error('Notification', 'Data <b>' . $setting->name . '</b> failed to delete : ' . $th->getMessage())->toToast()->toHtml();
        }
        return back();
    }
}
