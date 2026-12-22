<?php

namespace App\Http\Controllers\Finance;

use App\Services\Finance\FinancialAmountColumns;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-only, project-scoped directory over the existing voucher sources. */
final class DailyVoucherDirectoryController extends Controller
{
    public function index(Request $request)
    {
        $projectId = (int) getSelectedTown();
        $presetType = strtoupper((string) $request->query('type', ''));
        $allowedTypes = ['CR', 'DR', 'CCR', 'CDR', 'BOR', 'BOP', 'CP', 'PPR', 'JV', 'CV', 'BR', 'BO', 'BW', 'BD', 'PR', 'PP', 'SV'];
        abort_unless($presetType === '' || in_array($presetType, $allowedTypes, true), 404);
        $accounts = DB::table('project_head_subheads as account')
            ->leftJoin('head_accountings as head', 'head.id', '=', 'account.head_accounting_id')
            ->leftJoin('subhead_accountings as sub', 'sub.id', '=', 'account.subhead_accounting_id')
            ->where('account.project_id', $projectId)->orderBy('head.name')->orderBy('sub.name')
            ->get(['account.id', 'head.name as head_name', 'sub.name as sub_name']);
        $headOptions=$accounts->pluck('head_name')->filter(fn($name)=>$name!==null && trim((string)$name)!=='')->unique()->sort()->values();
        $subheadOptions=$accounts->pluck('sub_name')->filter(fn($name)=>$name!==null && trim((string)$name)!=='')->unique()->sort()->values();
        $accountRelations=$accounts->map(fn($account)=>[
            'head'=>(string)($account->head_name??''),'subhead'=>(string)($account->sub_name??'')
        ])->unique(fn($pair)=>$pair['head'].'|'.$pair['subhead'])->values();
        $approverOptions=collect(['']);
        if (\App\Services\Finance\VoucherApproverAccess::isSuperAdmin(auth()->user())) {
            // Anyone allowed to decide an approval for this project: active
            // project approvers plus active Super Admin override users.
            $approverOptions=\App\Models\User::query()->where('status_id',1)->orderBy('name')->get()
                ->filter(fn($user)=>\App\Services\Finance\VoucherApproverAccess::isSuperAdmin($user)
                    || \App\Services\Finance\VoucherApproverAccess::eligibleForAssignment($user,$projectId))
                ->pluck('name')->filter()->unique()->sort()->values()->prepend('');
        }
        $initialFilterOptions=[
            'head'=>$headOptions->all(),'subhead'=>$subheadOptions->all(),
            'approved_by'=>$approverOptions->all(),'account_relations'=>$accountRelations->all(),
        ];
        return view('admin.finance.voucher.daily_directory', compact('accounts','presetType','initialFilterOptions'));
    }

    public function data(Request $request)
    {
        $projectId = (int) getSelectedTown();
        abort_unless($projectId > 0, 404);
        $filters = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'type' => ['nullable', 'string', 'max:12'],
            'search' => ['nullable', 'string', 'max:100'],
            'account' => ['nullable', 'integer', 'min:1'],
            'column_date' => ['nullable', 'string', 'max:100'],
            'column_type' => ['nullable', 'string', 'max:100'],
            'column_number' => ['nullable', 'string', 'max:100'],
            'column_reference' => ['nullable', 'string', 'max:100'],
            'column_head' => ['nullable', 'string', 'max:100'],
            'column_subhead' => ['nullable', 'string', 'max:100'],
            'column_account' => ['nullable', 'string', 'max:100'],
            'column_amount' => ['nullable', 'string', 'max:100'],
            'column_status' => ['nullable', 'string', 'max:100'],
            'column_detail' => ['nullable', 'string', 'max:100'],
            'column_date_from' => ['nullable','date_format:Y-m-d'],
            'column_date_to' => ['nullable','date_format:Y-m-d','after_or_equal:column_date_from'],
            'start' => ['sometimes', 'integer', 'min:0', 'max:50000'],
            'length' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'sort_column' => ['sometimes','string','in:date,number,head,subhead,amount,detail,status,approved_by'],
            'sort_direction' => ['sometimes','string','in:asc,desc'],
            'facet_column' => ['sometimes','string','in:date,number,head,subhead,detail,amount,status,approved_by'],
            'column_values' => ['sometimes','array','max:7'],
            'column_values.*' => ['array','max:250'],
            'column_values.*.*' => ['nullable','string','max:255'],
            'column_excluded' => ['sometimes','array','max:7'],
            'column_excluded.*' => ['array','max:250'],
            'column_excluded.*.*' => ['nullable','string','max:255'],
            'column_empty' => ['sometimes','array','max:7'],
            'column_empty.*' => ['nullable','in:1'],
        ]);
        $rows = collect();
        $total = 0;
        $start = (int) ($filters['start'] ?? 0);
        $length = (int) ($filters['length'] ?? 25);
        $columnFilters = array_filter(array_intersect_key($filters, array_flip([
            'column_date', 'column_type', 'column_number', 'column_reference',
            'column_account', 'column_head', 'column_subhead', 'column_amount', 'column_status', 'column_detail',
        ])), fn ($value) => trim((string) $value) !== '');
        // Load a bounded recent window before applying cross-source column filters.
        // A merged page needs the first (offset + size) rows from every source.
        // Cross-source column filters require a bounded complete candidate set.
        $filterCandidateLimit = 5000;
        $facetColumn=$filters['facet_column']??null;
        $columnKeys=array_flip(['date','number','head','subhead','detail','amount','status','approved_by']);
        $selectedValues=array_intersect_key($filters['column_values']??[],$columnKeys);
        $excludedValues=array_intersect_key($filters['column_excluded']??[],$columnKeys);
        $emptyValues=array_intersect_key($filters['column_empty']??[],$columnKeys);
        $isSuperAdmin=\App\Services\Finance\VoucherApproverAccess::isSuperAdmin(auth()->user());
        if(!$isSuperAdmin && ($facetColumn==='approved_by' ||
            isset($selectedValues['approved_by']) || isset($excludedValues['approved_by']) ||
            isset($emptyValues['approved_by']) ||
            ($filters['sort_column']??null)==='approved_by'))abort(403);
        $sortColumn = (string) ($filters['sort_column'] ?? 'date');
        $sortDirection = (string) ($filters['sort_direction'] ?? 'desc');
        $requiresFullCandidateSet = !empty($filters['column_date_from']) || !empty($filters['column_date_to'])
            || (bool) $columnFilters || (bool)$selectedValues
            || (bool)$excludedValues
            || (bool)$emptyValues
            || $facetColumn !== null || $sortColumn !== 'date' || $sortDirection !== 'desc';
        $window = $requiresFullCandidateSet ? $filterCandidateLimit : $start + $length;
        $identities = app(\App\Services\Finance\ProjectVoucherDisplayIdentity::class);

        if (Schema::hasTable('customer_ledger')) {
            $query = DB::table('customer_ledger as source')->where('source.project_id', $projectId);
            if(Schema::hasColumn('customer_ledger','deleted_at')) $query->whereNull('source.deleted_at');
            // A reversed typed posting deactivates its customer_ledger
            // source for balance reporting, but its voucher stays in history.
            $reversedTypedVisible = \App\Services\Finance\FinanceWorkflowAccess::mergedWriterAllowed()
                && Schema::hasTable('finance_posting_cash_sources')
                && Schema::hasTable('finance_posting_batches');
            $reversedTypedExists = static function ($typed) use ($projectId) {
                $typed->selectRaw('1')->from('finance_posting_cash_sources as posted_cash')
                    ->join('finance_posting_batches as original_batch', 'original_batch.id', '=', 'posted_cash.posting_batch_id')
                    ->join('finance_posting_batches as reversal_batch', 'reversal_batch.reversal_of_batch_id', '=', 'original_batch.id')
                    ->whereColumn('posted_cash.customer_ledger_id', 'source.id')
                    ->where('original_batch.project_id', $projectId)
                    ->where('reversal_batch.project_id', $projectId);
            };
            if(Schema::hasTable('daily_voucher_approvals')){
                $query->where(function($visible)use($projectId, $reversedTypedVisible, $reversedTypedExists){
                    $visible->where('source.is_active',1)
                        ->orWhereExists(function($a)use($projectId){
                            $a->selectRaw('1')->from('daily_voucher_approvals as approval')
                              ->where('approval.project_id',$projectId)
                              ->where('approval.source_table','customer_ledger')
                              ->whereColumn('approval.source_id','source.id')
                              ->whereIn('approval.status',['pending','rejected']);
                        });
                    if(Schema::hasTable('dealer_commission_payment_releases')){
                        $visible->orWhereExists(function($released)use($projectId){
                            $released->selectRaw('1')->from('dealer_commission_payment_releases as cr')
                                ->where('cr.project_id',$projectId)->whereColumn('cr.customer_ledger_id','source.id');
                        });
                    }
                    if ($reversedTypedVisible) {
                        $visible->orWhereExists($reversedTypedExists);
                    }
                    if(Schema::hasTable('finance_bank_voucher_allocation_releases')){
                        $visible->orWhereExists(function($released)use($projectId){
                            $released->selectRaw('1')
                                ->from('finance_bank_voucher_allocation_releases as rls')
                                ->where('rls.project_id',$projectId)
                                ->whereColumn('rls.voucher_id','source.id');
                        });
                    }
                });
            }else $query->where(function ($visible) use ($reversedTypedVisible, $reversedTypedExists) {
                $visible->where('source.is_active', 1);
                if ($reversedTypedVisible) $visible->orWhereExists($reversedTypedExists);
                if(Schema::hasTable('dealer_commission_payment_releases')){
                    $visible->orWhereExists(function($released)use($projectId){
                        $released->selectRaw('1')->from('dealer_commission_payment_releases as cr')
                            ->where('cr.project_id',$projectId)->whereColumn('cr.customer_ledger_id','source.id');
                    });
                }
            });
            // Released commission sources remain visible for audit, even with no approval.
            if (!empty($filters['from'])) $query->whereDate('source.date', '>=', $filters['from']);
            if (!empty($filters['to'])) $query->whereDate('source.date', '<=', $filters['to']);
            if (!empty($filters['type'])) {
                $methodSeries = [
                    'CR' => [['CR'], [1, 2, 3]],
                    'CP' => [['CP','DR'], 1], 'DR' => [['DR','CP'], [1, 2, 3]],
                    'CCR' => [['CCR'], 1], 'CDR' => [['CDR'], 1],
                    'BOR' => [['BOR','CR'], [2, 3]], 'BOP' => [['BOP','CP'], [2, 3]],
                ];
                if (isset($methodSeries[$filters['type']])) {
                    [$sourceTypes, $paymentType] = $methodSeries[$filters['type']];
                    $query->whereIn('source.transaction_type', $sourceTypes);
                    if (in_array($filters['type'], ['CCR','CDR'], true)) {
                        $query->where('source.payment_type',1);
                    } elseif (in_array($filters['type'], ['CR', 'CP', 'DR'], true)) {
                        // Keep historical CR/CP source rows visible even before
                        // display identities are installed. With identities,
                        // exclude rows assigned to one of the new dedicated series.
                        if (Schema::hasTable('project_voucher_display_numbers')) {
                            $legacySeries = $filters['type'] === 'CR' ? 'CR' : ($filters['type'] === 'DR' ? 'DR' : 'CP');
                            $query->where(function ($seriesQuery) use ($projectId, $legacySeries) {
                                $seriesQuery->whereNotExists(function ($identity) use ($projectId) {
                                    $identity->selectRaw('1')->from('project_voucher_display_numbers as display_number')
                                        ->whereColumn('display_number.source_id', 'source.id')
                                        ->where('display_number.source_kind', 'customer_ledger')
                                        ->where('display_number.project_id', $projectId);
                                })->orWhereExists(function ($identity) use ($projectId, $legacySeries) {
                                    $identity->selectRaw('1')->from('project_voucher_display_numbers as display_number')
                                        ->whereColumn('display_number.source_id', 'source.id')
                                        ->where('display_number.source_kind', 'customer_ledger')
                                        ->where('display_number.project_id', $projectId)
                                        ->whereIn('display_number.series', $legacySeries === 'DR' ? ['DR', 'CP'] : [$legacySeries]);
                                });
                            });
                        }
                    } else {
                    is_array($paymentType)
                        ? $query->whereIn('source.payment_type', $paymentType)
                        : $query->where('source.payment_type', $paymentType);
                        if (Schema::hasTable('project_voucher_display_numbers')) {
                            $seriesTypes = in_array($filters['type'], ['BOR', 'BOP'], true)
                                ? [$filters['type'], $filters['type'] === 'BOR' ? 'CHR' : 'CHP']
                                : [$filters['type']];
                            $query->whereExists(function ($identity) use ($projectId, $seriesTypes) {
                                $identity->selectRaw('1')->from('project_voucher_display_numbers as display_number')
                                    ->whereColumn('display_number.source_id', 'source.id')
                                    ->where('display_number.source_kind', 'customer_ledger')
                                    ->where('display_number.project_id', $projectId)
                                    ->whereIn('display_number.series', $seriesTypes);
                            });
                        }
                    }
                } else {
                    $query->where('source.transaction_type', $filters['type']);
                }
            }
            if (!empty($filters['account'])) {
                $query->whereExists(function ($sub) use ($filters, $projectId) {
                    $sub->selectRaw('1')->from('ledgers as linked')->join('project_head_subheads as a', 'a.id', '=', 'linked.project_head_subheads_id')
                        ->whereColumn('linked.customer_ledger_id', 'source.id')->where('a.project_id', $projectId)->where('a.id', (int) $filters['account'])
                        // Active source account filters must not match old,
                        // retired legs left by an approved correction.
                        ->whereColumn('linked.is_active','source.is_active');
                });
            }
            if (!empty($filters['search'])) {
                $term = '%'.addcslashes($filters['search'], '%_\\').'%';
                $hasDisplayNumbers=Schema::hasTable('project_voucher_display_numbers');
                $query->where(function ($q) use ($term,$projectId,$hasDisplayNumbers) {
                    $q->where('source.reference', 'like', $term)->orWhere('source.description', 'like', $term)
                        ->orWhere('source.transaction_type', 'like', $term)->orWhere('source.type_id', 'like', $term);
                    if ($hasDisplayNumbers) {
                        $q->orWhereExists(function ($display) use ($term,$projectId) {
                            $display->selectRaw('1')->from('project_voucher_display_numbers as dn')
                                ->whereColumn('dn.source_id','source.id')
                                ->where('dn.source_kind','customer_ledger')
                                ->where('dn.project_id',$projectId)
                                ->where('dn.display_number','like',$term);
                        });
                    }
                });
            }
            $total += (clone $query)->count();
            $sources = $query->orderByDesc('source.date')->orderByDesc('source.id')->limit($window)->get();
            $leadIds = $sources->pluck('customer_id')->filter()->unique();
            $leadNames = $leadIds->isNotEmpty() && Schema::hasTable('leads')
                ? DB::table('leads')->whereIn('id', $leadIds)->get()->keyBy('id')->map(function ($lead) {
                    return trim(implode(' ', array_filter([$lead->first_name ?? null, $lead->last_name ?? null]))) ?: (string) ($lead->business ?? '—');
                }) : collect();
            $sourceApprovals=app(\App\Services\Finance\VoucherApprovalStatusReader::class)->forSources($projectId,'customer_ledger',$sources->pluck('id'));
            $labourPaymentSources=Schema::hasTable('labour_ledgers') && Schema::hasColumn('labour_ledgers','customer_ledger_id')
                ? DB::table('labour_ledgers')->where('project_id',$projectId)->whereIn('customer_ledger_id',$sources->pluck('id'))
                    ->distinct()->pluck('customer_ledger_id')->map(fn($id)=>(int)$id)->flip()
                : collect();
            $attachments=collect();
            if (Schema::hasTable('cash_voucher_attachments')
                && Schema::hasColumn('cash_voucher_attachments','status') && $sources->isNotEmpty()) {
                $attachments=DB::table('cash_voucher_attachments')
                    ->where('project_id',$projectId)
                    ->where('status','applied')
                    ->whereIn('customer_ledger_id',$sources->pluck('id'))
                    ->orderByDesc('id')->get(['id','customer_ledger_id','original_name'])
                    ->unique('customer_ledger_id')->keyBy('customer_ledger_id');
            }
            $commissionReleases=Schema::hasTable('dealer_commission_payment_releases')
                ?DB::table('dealer_commission_payment_releases')->where('project_id',$projectId)
                    ->whereIn('customer_ledger_id',$sources->pluck('id'))->get()->keyBy('customer_ledger_id'):collect();
            $commissionPayments=Schema::hasTable('dealer_commission_payment_allocations')?DB::table('dealer_commission_payment_allocations')->where('project_id',$projectId)->whereIn('customer_ledger_id',$sources->pluck('id'))->pluck('customer_ledger_id')->flip():collect();
            $bankAllocations=collect();
            if(Schema::hasTable('finance_bank_voucher_allocations') && $sources->isNotEmpty()){
                $bankAllocations=DB::table('finance_bank_voucher_allocations')
                    ->where('project_id',$projectId)
                    ->whereIn('voucher_type',['CR','DR','BOR','BOP','PPR'])
                    ->whereIn('voucher_id',$sources->pluck('id'))->get()->keyBy('voucher_id');
            }
            $bankReleases=collect();
            if(Schema::hasTable('finance_bank_voucher_allocation_releases') && $sources->isNotEmpty()){
                $bankReleases=DB::table('finance_bank_voucher_allocation_releases')
                    ->where('project_id',$projectId)
                    ->whereIn('voucher_id',$sources->pluck('id'))->get()
                    ->keyBy('voucher_id');
            }
            $typedCash=collect();
            if ($sources->isNotEmpty()
                && \App\Services\Finance\FinanceWorkflowAccess::mergedWriterAllowed()
                && Schema::hasTable('finance_posting_cash_sources')) {
                $typedCash=DB::table('finance_posting_cash_sources as posting')
                    ->join('finance_posting_batches as batch', 'batch.id', '=', 'posting.posting_batch_id')
                    ->leftJoin('finance_posting_batches as rev', 'rev.reversal_of_batch_id', '=', 'batch.id')
                    ->where('batch.project_id', $projectId)
                    ->whereIn('posting.customer_ledger_id', $sources->pluck('id'))
                    ->get(['posting.customer_ledger_id', 'rev.id as reversal_id'])
                    ->keyBy('customer_ledger_id');
            }
            $pendingEdits=collect();
            if (Schema::hasTable('daily_voucher_edit_snapshots') && $sources->isNotEmpty()) {
                $pendingEdits=DB::table('daily_voucher_edit_snapshots')
                    ->where('project_id',$projectId)->where('status','pending')
                    ->whereIn('source_id',$sources->pluck('id'))
                    ->orderByDesc('id')->get()->unique('source_id')->keyBy('source_id');
            }
            // Reversal settings vary by canonical posted series, not row ID.
            $reversalPolicy=app(\App\Services\Finance\VoucherReversalPolicy::class);
            $reversalBySeries=[];
            foreach ($sources as $source) {
                $bankRelease=$bankReleases->get($source->id);
                $commissionRelease=$commissionReleases->get($source->id);
                $typedPosting=$typedCash->get($source->id);
                $series = $identities->series($projectId, 'customer_ledger', (int) $source->id);
                $display = $identities->lookup($projectId, 'customer_ledger', (int) $source->id)
                    ?: trim((string) $source->transaction_type.'-'.(string) ($source->type_id ?? $source->id));
                $displayType = match ($series) {
                    'CP' => 'DR', 'CHR' => 'BOR', 'CHP' => 'BOP',
                    default => $series ?: (string) $source->transaction_type,
                };
                if ($series === 'CHR') $display = preg_replace('/^CHR(?=-)/', 'BOR', $display);
                if ($series === 'CHP') $display = preg_replace('/^CHP(?=-)/', 'BOP', $display);
                $module = \App\Support\Finance\FinanceActionPermission::moduleForSeries($displayType);
                $canEdit = $module !== null && auth()->user()?->can('finance '.$module.' edit');
                $canDelete = $module !== null && auth()->user()?->can('finance '.$module.' delete');
                $reversalSeries=in_array($series,['CHR','CHP'],true)
                    ? $displayType : ($series ?: $displayType);
                if(!array_key_exists($reversalSeries,$reversalBySeries)){
                    $reversalBySeries[$reversalSeries]=$reversalPolicy->enabled($projectId,$reversalSeries);
                }
                $canReverse = $module !== null && auth()->user()?->can('finance '.$module.' reverse')
                    && $reversalBySeries[$reversalSeries];
                $canRelease = $module !== null && auth()->user()?->can('finance '.$module.' release');
                $direction=\App\Services\Finance\CanonicalLedgerProjection::expressions('linked');
                $linkedLines = DB::table('ledgers as linked')
                    ->join('project_head_subheads as a', 'a.id', '=', 'linked.project_head_subheads_id')
                    ->leftJoin('head_accountings as h', 'h.id', '=', 'a.head_accounting_id')
                    ->leftJoin('subhead_accountings as s', 's.id', '=', 'a.subhead_accounting_id')
                    ->where('linked.customer_ledger_id', $source->id)->where('a.project_id', $projectId)
                    ->when((int)$source->is_active===1,
                        fn($q)=>$q->where('linked.is_active',1))
                    ->orderBy('linked.id')->select(['linked.id', 'a.id as account_id', 'h.name as head_name', 's.name as subhead_name', 'linked.detail'])
                    ->selectRaw("{$direction['debit']} AS debit, {$direction['credit']} AS credit")->get();
                // BOR/BOP use the legacy party-ledger cash-flow convention.
                // Voucher debit/credit is derived from those persisted legs.
                $balancedBank = in_array($displayType, ['BOR','BOP'], true)
                    && $linkedLines->count() === 2
                    && !empty($bankAllocations->get($source->id)?->bank_account_id)
                    && ($bankAllocations->get($source->id)?->voucher_type === $displayType);
                $ledgerId = $linkedLines->first()->id ?? null;
                $pending=$pendingEdits->get($source->id);
                $proposed=$pending ? json_decode((string)$pending->proposed_snapshot,true) : null;
                $proposedAccount=is_array($proposed) ? DB::table('project_head_subheads as p')
                    ->leftJoin('head_accountings as h','h.id','=','p.head_accounting_id')
                    ->leftJoin('subhead_accountings as sub','sub.id','=','p.subhead_accounting_id')
                    ->where('p.project_id',$projectId)->where('p.id',(int)($proposed['account_id']??0))
                    ->first(['h.name as head_name','sub.name as sub_name']) : null;
                $rows->push([
                    'date' => is_array($proposed) ? (string)$proposed['date'] : (string) $source->date, 'type' => $displayType,
                    'number' => $display, 'reference' => (string) ($source->reference ?? ''),
                    'attachment_url' => $attachments->has($source->id)
                        ? route('finance.voucher.cash-only.attachment',
                            ['attachment'=>$attachments->get($source->id)->id]) : null,
                    'attachment_name' => $attachments->get($source->id)?->original_name,
                    'head' => (string) ($proposedAccount?->head_name ?? $linkedLines->first()->head_name ?? '—'),
                    'subhead' => (string) ($proposedAccount?->sub_name ?? $linkedLines->first()->subhead_name ?? '—'),
                    'account' => $leadNames->get($source->customer_id)
                        ?: ($linkedLines->first()
                            ? trim(($linkedLines->first()->head_name ? $linkedLines->first()->head_name.' / ' : '').($linkedLines->first()->subhead_name ?: 'Account #'.$linkedLines->first()->account_id))
                            : '—'),
                    'amount' => is_array($proposed)
                        ? FinancialAmountColumns::snapshotMagnitude($proposed)
                        : (float)FinancialAmountColumns::sourceMagnitude($source),
                    'status' => $commissionRelease ? ($commissionRelease->action==='posted_void_release'?'Voided':'Released') : ($typedPosting && $typedPosting->reversal_id
                        ? 'Reversed'
                        : ($bankRelease
                            ? ($bankRelease->action==='posted_void_release'?'Voided':'Released')
                            : ucfirst((string)($sourceApprovals[$source->id]['status']??(!empty($source->is_active)?'posted':'inactive'))))),
                    'approval_approver' => $sourceApprovals[$source->id]['approver']??null,
                    'approved_by' => \App\Services\Finance\VoucherApproverAccess::isSuperAdmin(auth()->user())
                        ? ($sourceApprovals[$source->id]['approved_by'] ?? null) : null,
                    'rejection_reason' => $sourceApprovals[$source->id]['reason'] ?? null,
                    'last_edit_status' => $sourceApprovals[$source->id]['last_edit_status'] ?? null,
                    'last_edit_reason' => $sourceApprovals[$source->id]['last_edit_reason'] ?? null,
                    'detail' => is_array($proposed) ? (string)$proposed['description'] : (string) ($source->description ?? ''),
                    'pending_edit' => (bool)$pending,
                    'audit' => array_filter([
                        'Prepared by' => $source->created_by ?? $source->create_by ?? null,
                        'Updated by' => $source->updated_by ?? $source->update_by ?? null,
                        'Created at' => $source->created_at ?? null,
                        'Updated at' => $source->updated_at ?? null,
                        'Cheque history' => $source->check_history ?? null,
                        'Cheque purpose' => $source->cheque_purpose ?? null,
                        'Online transaction' => (int) ($source->payment_type ?? 0) === 2 ? $source->t_number : null,
                        'Bank account ID' => (int) ($source->payment_type ?? 0) === 2 ? $source->bank_id : null,
                        'Bank passing date' => (int) ($source->payment_type ?? 0) === 2 ? $source->passing_date : null,
                        'Bank status' => (int) ($source->payment_type ?? 0) === 2 ? $source->passing_status : null,
                        'Rejection Reason' => $sourceApprovals[$source->id]['reason'] ?? null,
                        'Commission release' => $commissionRelease ? (string)$commissionRelease->reason : null,
                        'Allocation release' => $bankRelease
                            ? 'Audited '.(string)$bankRelease->action.' · '.(string)$bankRelease->reason : null,
                        'Last Edit Decision' => ($sourceApprovals[$source->id]['last_edit_status'] ?? '') === 'rejected' ? 'Rejected' : null,
                        'Edit Rejection Reason' => $sourceApprovals[$source->id]['last_edit_reason'] ?? null,
                        'Pending Edit' => $pending ? 'Proposed fields shown; original ledger posting unchanged until decision' : null,
                        'Original Amount' => $pending ? (float)FinancialAmountColumns::sourceMagnitude($source) : null,
                    ], fn ($value) => $value !== null && $value !== ''),
                    'release_url' => !$commissionRelease && !$bankRelease
                        && $bankAllocations->has($source->id)
                        && in_array($displayType,['CR','DR','BOR','BOP'],true)
                        && in_array((int)$source->payment_type,[2,3],true)
                        && (
                            (($sourceApprovals[$source->id]['status']??'')==='rejected'
                                && (int)$source->is_active===0)
                            || (((int)$source->is_active===1)
                                && in_array(($sourceApprovals[$source->id]['status']??'posted'),
                                    ['posted','approved'],true))
                        )
                        && (!$commissionPayments->has($source->id) || ($displayType==='BOP' && ((int)$source->is_active===0 || $reversalBySeries[$reversalSeries])))
                        && $canRelease
                        && \App\Services\Finance\VoucherApproverAccess::isSuperAdmin(auth()->user())
                        ? route('finance.daily-vouchers.bank-allocation.release',
                            ['customerLedger'=>$source->id]) : null,
                    'revise_url' => !$labourPaymentSources->has((int)$source->id) && !$commissionPayments->has($source->id) && !$bankRelease && ($sourceApprovals[$source->id]['status'] ?? '') === 'rejected'
                        && in_array((int)$source->payment_type,[1,2,3],true)
                        && in_array((string)$source->transaction_type,['CR','DR','CP','CCR','CDR'],true)
                        && $canEdit
                        && (\App\Services\Finance\VoucherApproverAccess::isSuperAdmin(auth()->user())
                            || (int)auth()->user()->project_id===$projectId)
                        ? route('finance.daily-vouchers.revise.edit',['customerLedger'=>$source->id]) : null,
                    'commission_void' => $commissionPayments->has($source->id) && $displayType==='DR',
                    'reverse_url' => (($commissionPayments->has($source->id) && !$commissionRelease && $displayType==='DR' && (int)$source->is_active===1 && in_array(($sourceApprovals[$source->id]['status']??'posted'),['posted','approved'],true)) || (!$commissionPayments->has($source->id) && $typedPosting && !$typedPosting->reversal_id))
                        && in_array((int) ($source->payment_type ?? 1), [0,1], true)
                        && !$pendingEdits->has($source->id)
                        && $canReverse
                        ? route('finance.daily-vouchers.sources.reverse', ['customerLedger' => $source->id]) : null,
                    'delete_url' => !$labourPaymentSources->has((int)$source->id) && !$commissionPayments->has($source->id) && !$bankAllocations->has($source->id)
                        && $ledgerId && $canDelete
                        && in_array((string) $source->transaction_type, ['CR', 'DR', 'CP','CCR','CDR'], true)
                        && (empty($sourceApprovals[$source->id]) ||
                            (($sourceApprovals[$source->id]['status'] ?? '') === 'approved'
                                && (int) $source->payment_type === 1 && (int) $source->is_active === 1))
                        ? route('ledger.destroy') : null,
                    'delete_id' => $ledgerId,
                    // Editable posted/untracked and approved cash vouchers use the same source ID.
                    // Role Edit is independent of the original submitter; financial lifecycle
                    // validation still runs inside the transactional revision service.
                    'edit_url' => !$labourPaymentSources->has((int)$source->id) && $ledgerId && $canEdit
                        && in_array((string)$source->transaction_type,['CR','DR','CP','CCR','CDR'],true)
                        && (int)$source->is_active===1
                        && ((int)$source->payment_type===1 || ($displayType==='BOP' && $commissionPayments->has($source->id)))
                        && in_array((string)($sourceApprovals[$source->id]['status']??'posted'),['posted','approved'],true)
                        ? route('finance.daily-vouchers.revise.edit',['customerLedger'=>$source->id]) : null,
                    'url' => $ledgerId
                        ? route('finance.voucher.print', ['id' => $ledgerId])
                        : route('finance.daily-vouchers.source.print', ['customerLedger' => $source->id]),
                    'lines' => $linkedLines->map(fn ($line) => [
                        'account' => trim(($line->head_name ? $line->head_name.' / ' : '').($line->subhead_name ?: 'Account #'.$line->account_id)),
                        'description' => $balancedBank
                            ? \App\Services\Finance\VerifiedBankVoucherNarration::compact((string)($source->description ?? $line->detail ?? ''))
                            : (string) ($line->detail ?? ''),
                        'debit' => (float)$line->debit,
                        'credit' => (float)$line->credit,
                    ])->all(),
                ]);
            }
        }

        foreach ([['journal_vouchers', 'JV', 'journal_voucher', 'journal.voucher.print'], ['journal_vouchers', 'SV', 'journal_voucher', 'journal.voucher.print'], ['commision_vouchers', 'CV', 'commission_voucher', 'commision.voucher.print']] as [$table, $type, $kind, $printRoute]) {
            if (!empty($filters['type']) && $filters['type'] !== $type) continue;
            if (!auth()->user()?->can('finance '.strtolower($type).' view')) continue;
            if (!Schema::hasTable($table) || !Schema::hasColumn($table, 'project_id')) continue;
            $query = DB::table($table)->where('project_id', $projectId);
            if (Schema::hasColumn($table, 'deleted_at')) $query->whereNull('deleted_at');
            if (!empty($filters['from'])) $query->whereDate('date', '>=', $filters['from']);
            if (!empty($filters['to'])) $query->whereDate('date', '<=', $filters['to']);
            if ($table === 'journal_vouchers' && Schema::hasColumn($table, 'type')) $query->where('type', $type);
            if (!empty($filters['search'])) {
                $term = '%'.addcslashes($filters['search'], '%_\\').'%';
                $query->where(function ($q) use ($term) {
                    $q->where('voucher_number', 'like', $term)->orWhere('reference', 'like', $term)->orWhere('description', 'like', $term);
                });
            }
            if (!empty($filters['account'])) {
                $detailsTable = $table === 'journal_vouchers' ? 'journal_voucher_details' : 'commision_voucher_details';
                if (!Schema::hasTable($detailsTable)) continue;
                $foreignKey = $table === 'journal_vouchers' ? 'journal_voucher_id' : 'commision_voucher_id';
                $query->whereExists(fn ($sub) => $sub->selectRaw('1')->from($detailsTable.' as vd')
                    ->join('project_head_subheads as detail_account', 'detail_account.id', '=', 'vd.account_id')
                    ->whereColumn('vd.'.$foreignKey, $table.'.id')->where('detail_account.project_id', $projectId)
                    ->where('vd.account_id', (int) $filters['account']));
            }
            $total += (clone $query)->count();
            $voucherResults=$query->orderByDesc('date')->orderByDesc('id')->limit($window)->get();
            $voucherApprovals=$table==='journal_vouchers'
                ? app(\App\Services\Finance\VoucherApprovalStatusReader::class)->forSources($projectId,'journal_vouchers',$voucherResults->pluck('id'))
                : [];
            $typedCommissionIds=[];
            if($type==='CV' && \App\Services\Finance\FinanceWorkflowAccess::mergedWriterAllowed()
                && Schema::hasTable('finance_posting_commission_sources')){
                $typedCommissionIds=array_fill_keys(DB::table('finance_posting_commission_sources as source')
                    ->join('finance_posting_batches as batch','batch.id','=','source.posting_batch_id')
                    ->where('batch.project_id',$projectId)->whereIn('source.commision_voucher_id',$voucherResults->pluck('id'))
                    ->whereNotExists(fn($reversal) => $reversal->selectRaw('1')->from('finance_posting_batches as reversal')
                        ->whereColumn('reversal.reversal_of_batch_id','batch.id')->where('reversal.project_id',$projectId))
                    ->pluck('source.commision_voucher_id')->all(),true);
            }
            foreach ($voucherResults as $voucher) {
                $actualType = (string) ($voucher->type ?? $type);
                $isCommissionDraft=$type==='CV' && (string)($voucher->status??'')==='draft';
                $isTypedCommission=$type==='CV' && isset($typedCommissionIds[(int)$voucher->id]);
                $detailsTable = $table === 'journal_vouchers' ? 'journal_voucher_details' : 'commision_voucher_details';
                $foreignKey = $table === 'journal_vouchers' ? 'journal_voucher_id' : 'commision_voucher_id';
                $lines = Schema::hasTable($detailsTable)
                    ? DB::table($detailsTable.' as vd')
                        ->join('project_head_subheads as a', 'a.id', '=', 'vd.account_id')
                        ->leftJoin('head_accountings as h', 'h.id', '=', 'a.head_accounting_id')
                        ->leftJoin('subhead_accountings as s', 's.id', '=', 'a.subhead_accounting_id')
                        ->where('a.project_id', $projectId)
                        ->where("vd.$foreignKey", $voucher->id)
                        ->when(Schema::hasColumn($detailsTable, 'deleted_at'), fn ($q) => $q->whereNull('vd.deleted_at'))
                        ->orderBy('vd.id')
                        ->get(['a.id as account_id', 'h.name as head_name', 's.name as subhead_name', 'vd.debit', 'vd.credit', 'vd.description'])
                        ->map(fn ($line) => [
                            'account_id' => $line->account_id,
                            'head' => (string) ($line->head_name ?? '—'),
                            'subhead' => (string) ($line->subhead_name ?? '—'),
                            'account' => $line->account_id
                                ? trim(($line->head_name ? $line->head_name.' / ' : '').($line->subhead_name ?: 'Account #'.$line->account_id))
                                : 'Unavailable account',
                            'debit' => (float) ($line->debit ?? 0), 'credit' => (float) ($line->credit ?? 0),
                            'description' => (string) ($line->description ?? ''),
                        ])->all()
                    : [];
                $rows->push([
                    'date' => (string) $voucher->date, 'type' => $actualType,
                    'number' => $identities->lookup($projectId, $kind, (int) $voucher->id) ?: ($actualType==='SV' ? 'SV-'.(int)$voucher->voucher_number : (string)$voucher->voucher_number),
                    'reference' => (string) ($voucher->reference ?? ''), 'account' => $lines[0]['account'] ?? '—',
                    'head' => $lines[0]['head'] ?? '—', 'subhead' => $lines[0]['subhead'] ?? '—',
                    'amount' => (float) ($voucher->total_debit ?? 0),
                    'status' => ucfirst((string)($type==='CV'?($voucher->status??'posted'):($voucherApprovals[$voucher->id]['status']??'posted'))),
                    'approval_approver' => $voucherApprovals[$voucher->id]['approver']??null,
                    'approved_by' => \App\Services\Finance\VoucherApproverAccess::isSuperAdmin(auth()->user())
                        ? ($voucherApprovals[$voucher->id]['approved_by'] ?? null) : null,
                    'detail' => (string) ($voucher->description ?? ''),
                    'lines' => $lines,
                    'audit' => array_filter([
                        'Prepared by user ID' => $voucher->created_by ?? null,
                        'Updated by user ID' => $voucher->updated_by ?? null,
                        'Created at' => $voucher->created_at ?? null,
                        'Updated at' => $voucher->updated_at ?? null,
                    ], fn ($value) => $value !== null && $value !== ''),
                    'url' => auth()->user()?->can('finance '.strtolower($type).' print') ? route($printRoute, ['id' => $voucher->id]) : null,
                    'edit_url' => $type !== 'SV' && auth()->user()?->can('finance '.strtolower($type).' edit') ? route($type === 'JV' ? 'journal.voucher.edit' : 'commision.voucher.edit', ['id' => $voucher->id]) : null,
                    'delete_url' => ($type==='JV' && auth()->user()?->can('finance jv delete'))
                        || ($type==='CV' && $isCommissionDraft && auth()->user()?->can('finance cv delete'))
                        || ($type==='CV' && !$isCommissionDraft && $isTypedCommission
                            && auth()->user()?->can('finance cv delete') && auth()->user()?->can('finance cv reverse'))
                            ? route($type === 'JV' ? 'journal.voucher.delete' : 'commision.voucher.delete', ['id' => $voucher->id]) : null,
                    'delete_is_reverse' => $type==='CV' && !$isCommissionDraft && $isTypedCommission
                        && auth()->user()?->can('finance cv delete') && auth()->user()?->can('finance cv reverse'),
                    'delete_is_commission_draft' => $isCommissionDraft,
                ]);
            }
        }

        // Unlinked legacy ledger vouchers (D/C/BR/BO/BW etc.). Linked CR/CP/PPR
        // legs are represented by their customer_ledger source above; JV/CV
        // parent vouchers are represented by their own records.
        if (Schema::hasTable('ledgers') && Schema::hasTable('project_head_subheads')) {
            $query = DB::table('ledgers as l')->join('project_head_subheads as account', 'account.id', '=', 'l.project_head_subheads_id')
                ->leftJoin('head_accountings as head', 'head.id', '=', 'account.head_accounting_id')
                ->leftJoin('subhead_accountings as subhead', 'subhead.id', '=', 'account.subhead_accounting_id')
                ->where('account.project_id', $projectId)->whereNull('l.customer_ledger_id');
            $query->whereNotIn(DB::raw('UPPER(l.type)'), ['JV', 'CV']);
            // Exact document relationships only: the parent is displayed by
            // its own directory branch, so do not count its accounting legs again.
            if (Schema::hasColumn('ledgers','journal_voucher_detail_id')
                && Schema::hasTable('journal_voucher_details') && Schema::hasTable('journal_vouchers')
                && auth()->user()?->can('finance sv view')) {
                $query->whereNotExists(fn($parent)=>$parent->selectRaw('1')
                    ->from('journal_voucher_details as d')->join('journal_vouchers as v','v.id','=','d.journal_voucher_id')
                    ->whereColumn('d.id','l.journal_voucher_detail_id')->where('v.project_id',$projectId)
                    ->where('v.type','SV')->when(Schema::hasColumn('journal_vouchers','deleted_at'),fn($q)=>$q->whereNull('v.deleted_at')));
            }
            // PP/PR and bank transfer use the typed source and retain an exact
            // legacy ledger FK. Avoid duplicate rows without guessing type_id.
            if (Schema::hasTable('finance_posting_lines') && Schema::hasColumn('finance_posting_lines','legacy_ledger_id')
                && Schema::hasTable('finance_posting_batches')) {
                foreach ([
                    ['finance_plot_purchases','finance_plot_purchase_postings','source_id','PP'],
                    ['finance_plot_receipts','finance_plot_receipt_postings','source_id','PR'],
                ] as [$parentTable,$linkTable,$foreignKey,$series]) {
                    if (!Schema::hasTable($parentTable) || !Schema::hasTable($linkTable)) continue;
                    $query->whereNotExists(fn($parent)=>$parent->selectRaw('1')->from('finance_posting_lines as line')
                        ->join($linkTable.' as link','link.posting_batch_id','=','line.posting_batch_id')
                        ->join($parentTable.' as parent','parent.id','=','link.'.$foreignKey)
                        ->whereColumn('line.legacy_ledger_id','l.id')->where('parent.project_id',$projectId)
                        ->when(Schema::hasColumn($parentTable,'is_active'),fn($q)=>$q->where('parent.is_active',1))
                        ->when(Schema::hasColumn($parentTable,'deleted_at'),fn($q)=>$q->whereNull('parent.deleted_at')));
                }
            }
            if (Schema::hasColumn('ledgers', 'is_active')) $query->where('l.is_active', 1);
            if (!empty($filters['from'])) $query->whereDate('l.date', '>=', $filters['from']);
            if (!empty($filters['to'])) $query->whereDate('l.date', '<=', $filters['to']);
            if (!empty($filters['type'])) $query->where('l.type', $filters['type']);
            if (!empty($filters['account'])) $query->where('account.id', (int) $filters['account']);
            if (!empty($filters['search'])) {
                $term = '%'.addcslashes($filters['search'], '%_\\').'%';
                $query->where(function ($q) use ($term) { $q->where('l.voucher_number', 'like', $term)->orWhere('l.reference', 'like', $term)->orWhere('l.detail', 'like', $term); });
            }
            $ledgerColumns = ['l.id','l.date','l.type','l.voucher_number','l.reference','l.detail',...FinancialAmountColumns::select('ledgers','l',true),'account.subhead_accounting_id', 'head.name as head_name', 'subhead.name as subhead_name'];
            foreach (['create_by', 'update_by'] as $auditColumn) {
                if (Schema::hasColumn('ledgers', $auditColumn)) $ledgerColumns[] = 'l.'.$auditColumn;
            }
            $total += (clone $query)->count();
            $ledgers = $query->orderByDesc('l.date')->orderByDesc('l.id')->limit($window)->get($ledgerColumns);
            $subheadIds = $ledgers->pluck('subhead_accounting_id')->filter()->unique();
            $subheadNames = $subheadIds->isNotEmpty() && Schema::hasTable('subhead_accountings')
                ? DB::table('subhead_accountings')->whereIn('id', $subheadIds)->pluck('name', 'id') : collect();
            foreach ($ledgers as $ledger) {
                if (in_array(strtoupper((string) $ledger->type), ['JV', 'CV'], true)) continue;
                $rows->push([
                    'date' => (string) $ledger->date, 'type' => (string) $ledger->type,
                    'number' => $identities->lookup($projectId, 'ledger', (int) $ledger->id) ?: trim((string) $ledger->type.'-'.(string) $ledger->voucher_number, '-'),
                    'reference' => (string) ($ledger->reference ?? ''), 'account' => $subheadNames->get($ledger->subhead_accounting_id) ?: '—',
                    'head' => (string) ($ledger->head_name ?? '—'), 'subhead' => (string) ($ledger->subhead_name ?? '—'),
                    'amount' => (float)FinancialAmountColumns::sourceMagnitude($ledger), 'status' => 'Posted',
                    'detail' => (string) ($ledger->detail ?? ''),
                    'lines' => [],
                    'audit' => array_filter([
                        'Prepared by user ID' => $ledger->create_by ?? null,
                        'Updated by user ID' => $ledger->update_by ?? null,
                    ], fn ($value) => $value !== null && $value !== ''),
                    'delete_url' => auth()->user()?->can('finance '.strtolower((string)$ledger->type).' delete') && in_array((string) $ledger->type, ['CR', 'CP'], true)
                        ? route('ledger.destroy') : null,
                    'delete_id' => (int) $ledger->id,
                    'url' => route('finance.voucher.print', ['id' => $ledger->id]),
                ]);
            }
        }

        // Typed isolated-pilot vouchers are separate immutable sources. Include
        // them in the same project-scoped register without duplicating their
        // legacy/customer-ledger counterparts.
        if (Schema::hasTable('finance_bank_transfer_sources') && Schema::hasTable('finance_posting_batches')) {
            $query = DB::table('finance_bank_transfer_sources as source')
                ->join('finance_posting_batches as batch', 'batch.id', '=', 'source.posting_batch_id')
                ->where('source.project_id', $projectId)
                ->when(Schema::hasColumn('finance_bank_transfer_sources','is_active'),
                    fn($q)=>$q->where('source.is_active',1))
                ->when(Schema::hasColumn('finance_bank_transfer_sources','deleted_at'),
                    fn($q)=>$q->whereNull('source.deleted_at'));
            if (!empty($filters['from'])) $query->whereDate('batch.effective_date', '>=', $filters['from']);
            if (!empty($filters['to'])) $query->whereDate('batch.effective_date', '<=', $filters['to']);
            if (!empty($filters['type'])) $query->where('batch.voucher_series', $filters['type']);
            if (!empty($filters['account']) && !Schema::hasTable('finance_posting_lines')) {
                $query->whereRaw('1 = 0');
            } elseif (!empty($filters['account'])) {
                $query->whereExists(fn ($sub) => $sub->selectRaw('1')->from('finance_posting_lines as filtered_line')
                    ->whereColumn('filtered_line.posting_batch_id', 'batch.id')
                    ->where('filtered_line.project_head_subhead_id', (int) $filters['account'])
                    ->when(Schema::hasColumn('finance_posting_lines','is_active'),
                        fn($q)=>$q->where('filtered_line.is_active',1)));
            }
            if (!empty($filters['search'])) {
                $term = '%'.addcslashes($filters['search'], '%_\\').'%';
                $query->where(function ($q) use ($term) {
                    $q->where('batch.voucher_number', 'like', $term)->orWhere('source.narration', 'like', $term)
                        ->orWhere('source.amount', 'like', $term);
                });
            }
            $total += (clone $query)->count();
            foreach ($query->orderByDesc('batch.effective_date')->orderByDesc('batch.id')->limit($window)
                ->get(['source.posting_batch_id', 'source.transfer_kind', 'source.amount', 'source.narration', 'batch.voucher_series', 'batch.voucher_number', 'batch.effective_date']) as $source) {
                $batchId = (int) $source->posting_batch_id;
                $lines = $this->postingLines($batchId, $projectId);
                $rows->push([
                    'date' => (string) $source->effective_date, 'type' => (string) $source->voucher_series,
                    'number' => trim((string) $source->voucher_series.'-'.(string) $source->voucher_number, '-'),
                    'reference' => '', 'account' => ucfirst((string) $source->transfer_kind), 'amount' => (float) $source->amount,
                    'status' => 'Posted', 'detail' => (string) $source->narration, 'lines' => $lines,
                    'head' => $lines[0]['head'] ?? '—', 'subhead' => $lines[0]['subhead'] ?? '—',
                    'audit' => [], 'url' => route('finance.voucher.transfer.print', ['kind' => $source->transfer_kind, 'postingBatch' => $batchId]),
                ]);
            }
        }

        foreach ([
            ['table' => 'finance_plot_receipts', 'posting' => 'finance_plot_receipt_postings', 'kind' => 'receipt', 'type' => 'PR', 'number' => 'receipt_number', 'date' => 'receipt_date', 'print' => 'receipt'],
            ['table' => 'finance_plot_purchases', 'posting' => 'finance_plot_purchase_postings', 'kind' => 'purchase', 'type' => 'PP', 'number' => 'purchase_number', 'date' => 'purchase_date', 'print' => 'purchase'],
        ] as $typed) {
            if (!Schema::hasTable($typed['table']) || !Schema::hasTable($typed['posting'])) continue;
            $query = DB::table($typed['table'].' as source')->where('source.project_id', $projectId)
                ->when(Schema::hasColumn($typed['table'],'is_active'),
                    fn($q)=>$q->where('source.is_active',1))
                ->when(Schema::hasColumn($typed['table'],'deleted_at'),
                    fn($q)=>$q->whereNull('source.deleted_at'));
            if (!empty($filters['from'])) $query->whereDate('source.'.$typed['date'], '>=', $filters['from']);
            if (!empty($filters['to'])) $query->whereDate('source.'.$typed['date'], '<=', $filters['to']);
            if (!empty($filters['type']) && $filters['type'] !== $typed['type']) continue;
            if (!empty($filters['account']) && !Schema::hasTable('finance_posting_lines')) continue;
            if (!empty($filters['account'])) {
                $query->whereExists(fn ($sub) => $sub->selectRaw('1')->from($typed['posting'].' as source_posting')
                    ->join('finance_posting_lines as filtered_line', 'filtered_line.posting_batch_id', '=', 'source_posting.posting_batch_id')
                    ->whereColumn('source_posting.source_id', 'source.id')
                    ->where('filtered_line.project_head_subhead_id', (int) $filters['account'])
                    ->when(Schema::hasColumn('finance_posting_lines','is_active'),
                        fn($q)=>$q->where('filtered_line.is_active',1)));
            }
            if (!empty($filters['search'])) {
                $term = '%'.addcslashes($filters['search'], '%_\\').'%';
                $query->where(function ($q) use ($term, $typed) {
                    $q->where('source.'.$typed['number'], 'like', $term)->orWhere('source.narration', 'like', $term)
                        ->orWhere('source.amount', 'like', $term);
                });
            }
            $total += (clone $query)->count();
            foreach ($query->orderByDesc('source.'.$typed['date'])->orderByDesc('source.id')->limit($window)->get() as $source) {
                $link = DB::table($typed['posting'])->where('source_id', $source->id)->first(['posting_batch_id']);
                $lines = $link ? $this->postingLines((int) $link->posting_batch_id, $projectId) : [];
                $row = [
                    'date' => (string) $source->{$typed['date']}, 'type' => $typed['type'], 'number' => (string) $source->{$typed['number']},
                    'reference' => '', 'account' => $typed['kind'] === 'receipt' ? 'Plot receipt' : 'Plot purchase',
                    'amount' => (float) $source->amount, 'status' => 'Posted', 'detail' => (string) $source->narration,
                    'lines' => $lines, 'audit' => ['Prepared by user ID' => $source->created_by ?? null],
                    'head' => $lines[0]['head'] ?? '—', 'subhead' => $lines[0]['subhead'] ?? '—',
                    'url' => $typed['kind'] === 'purchase'
                        ? route('finance.voucher.plot-purchase.print', ['purchaseId' => $source->id]) : null,
                ];
                if ($typed['kind'] === 'receipt') {
                    $allocations = DB::table('finance_plot_receipt_allocations as allocation')
                        ->join('plots as plot', 'plot.id', '=', 'allocation.plot_id')
                        ->where('allocation.receipt_id', $source->id)
                        ->when(Schema::hasColumn('finance_plot_receipt_allocations','is_active'),
                            fn($q)=>$q->where('allocation.is_active',1))
                        ->orderBy('allocation.id')->get(['allocation.plot_id', 'allocation.amount', 'plot.name as plot_name']);
                    foreach ($allocations as $allocation) {
                        $row['prints'][] = [
                            'label' => (string) $allocation->plot_name.' · '.number_format((float) $allocation->amount, 2),
                            'url' => route('finance.voucher.plot-receipt.print', ['receiptId' => $source->id, 'plotId' => $allocation->plot_id]),
                        ];
                    }
                }
                $rows->push($row);
            }
        }

        // Apply row-level authorization before facet values, counts and URLs are returned.
        // A mixed voucher directory must not expose another voucher's data or actions.
        $viewer = $request->user();
        $beforePermissionFilter = $rows->count();
        $rows = $rows->filter(function (array $row) use ($viewer): bool {
            $module = \App\Support\Finance\FinanceActionPermission::moduleForSeries((string)($row['type'] ?? ''));
            return $module !== null && $viewer?->can('finance '.$module.' view');
        })->map(function (array $row) use ($viewer): array {
            $module = \App\Support\Finance\FinanceActionPermission::moduleForSeries((string)($row['type'] ?? ''));
            foreach (['edit_url'=>'edit', 'revise_url'=>'edit', 'delete_url'=>'delete',
                'reverse_url'=>'reverse', 'release_url'=>'release', 'url'=>'print'] as $field=>$action) {
                if (!$viewer->can('finance '.$module.' '.$action)) $row[$field] = null;
            }
            if (!$viewer->can('finance '.$module.' print')) $row['prints'] = [];
            return $row;
        })->values();
        if ($rows->count() !== $beforePermissionFilter) {
            // Never report counts that include records hidden by permissions.
            $total = $rows->count();
        }

        if ($requiresFullCandidateSet && $total > $filterCandidateLimit) {
            return response()->json([
                'message' => 'Too many vouchers to sort or filter completely. Select a narrower date range first.',
            ], 422);
        }
        // Sort AFTER combining the voucher sources, so ASC/DESC acts on the
        // actual displayed column instead of on one source table alone.
        $rows = $rows->sort(function (array $a, array $b) use ($sortColumn, $sortDirection) {
            $aValue = $a[$sortColumn] ?? '';
            $bValue = $b[$sortColumn] ?? '';
            $comparison = $sortColumn === 'amount'
                ? ((float) $aValue <=> (float) $bValue)
                : strnatcasecmp((string) $aValue, (string) $bValue);
            if ($comparison === 0) {
                $comparison = strcmp((string) ($a['date'] ?? ''), (string) ($b['date'] ?? ''))
                    ?: strnatcasecmp((string) ($a['number'] ?? ''), (string) ($b['number'] ?? ''));
            }
            return $sortDirection === 'asc' ? $comparison : -$comparison;
        })->values();
        if (!empty($filters['column_date_from']) || !empty($filters['column_date_to'])) {
            $rows=$rows->filter(fn(array $row)=>
                (empty($filters['column_date_from']) || ($row['date']??'') >= $filters['column_date_from'])
                && (empty($filters['column_date_to']) || ($row['date']??'') <= $filters['column_date_to'])
            )->values();
        }
        if ($columnFilters) {
            $keys = [
                'column_date' => 'date', 'column_type' => 'type', 'column_number' => 'number',
                'column_reference' => 'reference', 'column_account' => 'account',
                'column_head' => 'head', 'column_subhead' => 'subhead',
                'column_amount' => 'amount', 'column_status' => 'status', 'column_detail' => 'detail',
            ];
            $rows = $rows->filter(function (array $row) use ($columnFilters, $keys) {
                foreach ($columnFilters as $filter => $needle) {
                    $value = $row[$keys[$filter]] ?? '';
                    $searchValue = trim((string) $needle);
                    if ($filter === 'column_amount') {
                        $value = number_format((float) $value, 2, '.', '');
                        $searchValue = str_replace([',', ' '], '', $searchValue);
                    }
                    if (stripos((string) $value, $searchValue) === false) return false;
                }
                return true;
            })->values();
        }
        if ($selectedValues) {
            $rows=$rows->filter(function(array $row) use($selectedValues) {
                foreach($selectedValues as $key=>$choices) {
                    if (!$choices) return false;
                    $actual=$key==='amount'
                        ? number_format((float)($row[$key]??0),2,'.','')
                        : (string)($row[$key]??'');
                    if (!in_array($actual,array_map('strval',$choices),true)) return false;
                }
                return true;
            })->values();
        }
        if ($excludedValues) {
            $rows=$rows->filter(function(array $row)use($excludedValues){
                foreach($excludedValues as $key=>$choices) {
                    $actual=$key==='amount'
                        ? number_format((float)($row[$key]??0),2,'.','')
                        : (string)($row[$key]??'');
                    if(in_array($actual,array_map('strval',$choices),true))return false;
                }
                return true;
            })->values();
        }
        if ($emptyValues) {
            $rows=$rows->filter(function(array $row)use($emptyValues){
                foreach($emptyValues as $key=>$empty) if($empty==='1') return false;
                return true;
            })->values();
        }
        if ($facetColumn !== null) {
            $options=$rows->map(fn($row)=>$facetColumn==='amount'
                ? number_format((float)($row['amount']??0),2,'.','')
                : (string)($row[$facetColumn]??''))
                ->unique()->sort(SORT_NATURAL|SORT_FLAG_CASE)->values()->take(500);
            return response()->json(['options'=>$options,'truncated'=>$rows->count()>5000,
                'more_options'=>$rows->pluck($facetColumn)->unique()->count()>500]);
        }
        $filteredTotal = ($columnFilters || $selectedValues || $excludedValues || $emptyValues
            || !empty($filters['column_date_from']) || !empty($filters['column_date_to']))
            ? $rows->count() : $total;
        return response()->json([
            'draw' => (int) $request->input('draw', 1), 'recordsTotal' => $total,
            'recordsFiltered' => $filteredTotal, 'data' => $rows->slice($start, $length)->values(),
        ]);
    }

    private function postingLines(int $batchId, int $projectId): array
    {
        if (!Schema::hasTable('finance_posting_lines')) return [];
        return DB::table('finance_posting_lines as line')
            ->join('project_head_subheads as account', function ($join) use ($projectId) {
                $join->on('account.id', '=', 'line.project_head_subhead_id')->where('account.project_id', '=', $projectId);
            })->leftJoin('head_accountings as head', 'head.id', '=', 'account.head_accounting_id')
            ->leftJoin('subhead_accountings as sub', 'sub.id', '=', 'account.subhead_accounting_id')
            ->where('line.posting_batch_id', $batchId)
            ->when(Schema::hasColumn('finance_posting_lines','is_active'),
                fn($q)=>$q->where('line.is_active',1))
            ->orderBy('line.id')
            ->get(['account.id as account_id', 'head.name as head_name', 'sub.name as subhead_name', 'line.debit', 'line.credit', 'line.description'])
            ->map(fn ($line) => [
                'account' => trim(($line->head_name ? $line->head_name.' / ' : '').($line->subhead_name ?: 'Account #'.$line->account_id)),
                'head' => (string) ($line->head_name ?? '—'),
                'subhead' => (string) ($line->subhead_name ?? '—'),
                'description' => (string) ($line->description ?? ''), 'debit' => (float) $line->debit, 'credit' => (float) $line->credit,
            ])->all();
    }

    /** Reverse an exact V2 typed cash source, preserving its original posting history. */
    public function reverseTypedCashSource(Request $request, int $customerLedger)
    {
        $projectId = (int) getSelectedTown();
        \App\Services\Finance\FinanceWorkflowAccess::authorize($projectId);
        abort_unless(auth()->user()?->can('finance '.\App\Support\Finance\FinanceActionPermission::sourceModule($customerLedger).' reverse'), 403);
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:200'],
            'effective_date' => ['required', 'date_format:Y-m-d'],
            'request_key' => ['nullable', 'string', 'regex:/^[A-Za-z0-9_-]{16,128}$/D'],
        ]);
        try {
            if(Schema::hasTable('dealer_commission_payment_allocations') && DB::table('dealer_commission_payment_allocations')
                ->where('project_id',$projectId)->where('customer_ledger_id',$customerLedger)->exists()){
                if($data['effective_date']!==now()->toDateString())throw new \DomainException('Administrative commission void uses today’s date.');
                $releaseId=app(\App\Services\Finance\DealerCommissionPaymentAllocation::class)
                    ->voidCash($projectId,$customerLedger,(int)auth()->id(),$data['reason']);
                return response()->json(['status'=>'success','message'=>'Commission payment voided; capacity restored.','data'=>['release_id'=>$releaseId]]);
            }
            $reversalId = (new \App\Services\Finance\CashVoucherLifecycleService())->reverse(
                $projectId, $customerLedger,
                $data['request_key'] ?? (string) \Illuminate\Support\Str::uuid(),
                $data['effective_date'], trim($data['reason']), (int) auth()->id()
            );
        } catch (\DomainException $e) {
            return response()->json(['status' => 'error',
                'message' => $e->getMessage() === 'VOUCHER_REVERSAL_DISABLED'
                    ? 'Reversal is disabled for this voucher type in the selected project.'
                    : ($e->getMessage() === 'V2_CASH_REVERSE_BANK_CUSTODY_REQUIRED'
                    ? 'Bank and cheque vouchers require their own custody reversal workflow.'
                    : 'Cash voucher reversal was not permitted. Check the source, corrections and reversal history.'),
            ], 409);
        }
        return response()->json(['status' => 'success',
            'message' => 'Voucher reversed; original financial history preserved.',
            'data' => ['posting_batch_id' => $reversalId]]);
    }

    public function printSource(int $customerLedger)
    {
        $projectId = (int) getSelectedTown();
        $source = DB::table('customer_ledger as source')
            ->leftJoin('leads as customer', 'customer.id', '=', 'source.customer_id')
            ->where('source.id', $customerLedger)->where('source.project_id', $projectId)
            ->first(['source.*', 'customer.first_name', 'customer.last_name', 'customer.business']);
        abort_if(!$source || $projectId < 1, 404);

        [$debit,$credit]=array_values(\App\Services\Finance\CanonicalLedgerProjection::expressions('linked'));
        $lines = DB::table('ledgers as linked')
            ->join('project_head_subheads as a', 'a.id', '=', 'linked.project_head_subheads_id')
            ->leftJoin('head_accountings as h', 'h.id', '=', 'a.head_accounting_id')
            ->leftJoin('subhead_accountings as s', 's.id', '=', 'a.subhead_accounting_id')
            ->where('linked.customer_ledger_id', $customerLedger)->where('a.project_id', $projectId)
            ->orderBy('linked.id')->select('h.name as head_name', 's.name as subhead_name', 'linked.detail')
            ->selectRaw("$debit AS debit, $credit AS credit")->get();

        // Typed V2 cash documents never had to mirror their posting lines
        // into legacy ledgers. Render the exact source-verified lines if the
        // original print otherwise has no ledger legs; never guess type_id.
        if ($lines->isEmpty()
            && \App\Services\Finance\FinanceWorkflowAccess::mergedWriterAllowed()
            && Schema::hasTable('finance_posting_cash_sources')) {
            try {
                $typed = collect((new \App\Services\Finance\OriginalLedgerReport())->rows($projectId, null, null))
                    ->where('source_kind', 'cash')
                    ->where('source_id', $customerLedger);
                $lines = $typed->map(fn (array $row) => (object) [
                    'head_name' => $row['head_account_name'],
                    'subhead_name' => $row['subhead_account_name'],
                    'debit' => $row['debit'],
                    'credit' => $row['credit'],
                    'detail' => $row['detail'],
                ])->values();
            } catch (\DomainException $exception) {
                abort(409, 'Voucher print integrity checks failed.');
            }
        }

        $displayNumber = app(\App\Services\Finance\ProjectVoucherDisplayIdentity::class)
            ->lookup($projectId, 'customer_ledger', $customerLedger)
            ?: trim((string) $source->transaction_type.'-'.(string) ($source->type_id ?? $source->id), '-');
        $projectName = DB::table('projects')->where('id', $projectId)->value('name') ?: 'Project '.$projectId;
        $customerName = trim(implode(' ', array_filter([$source->first_name ?? null, $source->last_name ?? null])))
            ?: ((string) ($source->business ?? ''));
        $lifecycleEvents = app(\App\Services\Finance\ChequeLifecycleHistory::class)
            ->events($projectId, $customerLedger);
        $onlineLifecycleEvents = app(\App\Services\Finance\OnlineLifecycleHistory::class)
            ->events($projectId, $customerLedger);

        $sourceAmount=\App\Services\Finance\FinancialAmountColumns::sourceMagnitude($source);
        return view('admin.finance.voucher.daily_source_print', compact('sourceAmount','source', 'lines', 'displayNumber', 'projectName', 'customerName', 'lifecycleEvents', 'onlineLifecycleEvents'));
    }

}
