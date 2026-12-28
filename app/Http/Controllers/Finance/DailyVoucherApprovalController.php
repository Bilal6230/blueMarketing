<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\DailyVoucherApproval;
use App\Models\DailyVoucherApprovalPolicy;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class DailyVoucherApprovalController extends Controller
{
    private const TYPES = ['CR', 'CP', 'CCR', 'CDR', 'BOR', 'BOP', 'JV', 'SV', 'BD', 'BW', 'DR', 'CV', 'PPR', 'PP'];

    public function index()
    {
        $this->authorizeManager();
        $projectId = (int) getSelectedTown();
        abort_unless($projectId > 0 && Schema::hasTable('daily_voucher_approval_policies'), 409, 'Run the Daily Entries approval migration first.');
        abort_unless(\App\Services\Finance\VoucherApproverAccess::isSuperAdmin(auth()->user())
            || (int) auth()->user()->project_id === $projectId, 403);
        $policies = DailyVoucherApprovalPolicy::query()->where('project_id', $projectId)->get()->keyBy('voucher_type');
        $approvers = User::query()->where('status_id', 1)->where(fn($q)=>$q->where('project_id',$projectId)->orWhereHas('roles',fn($r)=>$r->whereIn('name',['superadmin','super-admin'])))->with(['roles.permissions','permissions'])->orderBy('name')->get(['id', 'name', 'project_id', 'status_id'])
            ->filter(fn (User $user) => \App\Services\Finance\VoucherApproverAccess::eligibleForAssignment($user,$projectId))->values();
        $isSuperAdmin = \App\Services\Finance\VoucherApproverAccess::isSuperAdmin(auth()->user());
        $queueQuery = DailyVoucherApproval::query()->with(['assignedApprover:id,name', 'submitter:id,name', 'events'])
            ->where('project_id', $projectId)->where('status', 'pending');
        if (!$isSuperAdmin) $queueQuery->where('assigned_approver_id', (int) auth()->id())->whereIn('voucher_type', $this->authorizedTypes());
        // Count all authorized pending requests before paginating each family.
        $pendingCounts = (clone $queueQuery)->reorder()->select('voucher_type', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('voucher_type')->pluck('aggregate','voucher_type');
        $totalPending = (int) $pendingCounts->sum();
        $myPending = (clone $queueQuery)->where('assigned_approver_id',(int)auth()->id())->count();
        $queues = [];
        foreach ($pendingCounts->keys()->sort() as $type) {
            $pageName = 'queue_'.strtolower($type);
            $family = (clone $queueQuery)->where('voucher_type',$type);
            $page = $family->latest()->orderByDesc('id')->paginate(10,['*'],$pageName);
            if ($page->currentPage() > $page->lastPage()) {
                $page = $family->paginate(10,['*'],$pageName,$page->lastPage());
            }
            $queues[$type] = $page->withQueryString();
        }
        $queueItems = collect($queues)->flatMap(fn($page) => $page->items());
        $historyQuery = DailyVoucherApproval::query()->with(['assignedApprover:id,name', 'submitter:id,name', 'events'])
            ->where('project_id', $projectId)
            ->where(function ($query) {
                $query->whereIn('status', ['approved', 'rejected'])
                    ->orWhere(function ($posted) {
                        $posted->where('status', 'posted')
                            ->whereHas('events', fn ($event) => $event->where('event','rejected'));
                    });
            });
        if (!$isSuperAdmin) $historyQuery->where('assigned_approver_id', (int) auth()->id())->whereIn('voucher_type', $this->authorizedTypes());
        $history = $historyQuery->latest('decided_at')->limit(50)->get();
        $reader=app(\App\Services\Finance\VoucherApprovalDetailReader::class);
        $voucherDetails=$queueItems->concat($history)->unique('id')
            ->mapWithKeys(fn($approval)=>[$approval->id=>$reader->read($approval)])->all();
        $editDecisions=[];
        if (Schema::hasTable('daily_voucher_edit_snapshots')) {
            $approvalIds=$queueItems->concat($history)->pluck('id')->all();
            if ($approvalIds) {
                $editDecisions=DB::table('daily_voucher_edit_snapshots')
                    ->where('project_id',$projectId)->whereIn('approval_id',$approvalIds)
                    ->whereIn('status',['applied','rejected'])
                    ->orderByDesc('id')->get()->unique('approval_id')->keyBy('approval_id')->all();
            }
        }
        $auditUserIds=$queueItems->concat($history)
            ->flatMap(fn($approval)=>$approval->events->pluck('actor_id'))
            ->filter()->unique()->values()->all();
        $auditActors=$auditUserIds
            ? User::query()->whereIn('id',$auditUserIds)->pluck('name','id')->all()
            : [];
        return view('admin.finance.voucher.approvals',
            compact('policies','approvers','queues','pendingCounts','totalPending','myPending','history','voucherDetails','auditActors','editDecisions'));
    }

    public function savePolicy(Request $request)
    {
        $this->authorizeManager();
        abort_unless(\App\Services\Finance\VoucherApproverAccess::isSuperAdmin($request->user()) && $request->user()->can('update setting'),403);
        $projectId = (int) getSelectedTown();
        $data = $request->validate([
            'voucher_type' => ['required', 'in:CR,CP,CCR,CDR,BOR,BOP,JV,SV,BD,BW,DR,CV,PPR,PP'],
            'approval_required' => ['nullable', 'boolean'],
            'approver_user_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $required = $request->boolean('approval_required');
        $approverId = $data['approver_user_id'] ?? null;
        if ($required) {
            $approver = $approverId ? User::query()->where('status_id', 1)->whereKey($approverId)->first() : null;
            abort_unless($approver && \App\Services\Finance\VoucherApproverAccess::eligibleForAssignment($approver,$projectId,$data['voucher_type']), 422, 'Select an active authorized voucher approver from this project.');
            // The actual submitter and independent decision are validated by the workflow.
        } else {
            $approverId = null;
        }
        DailyVoucherApprovalPolicy::query()->updateOrCreate(
            ['project_id' => $projectId, 'voucher_type' => $data['voucher_type']],
            ['approval_required' => $required, 'approver_user_id' => $approverId, 'updated_by' => auth()->id()]
        );
        return back()->with('success', 'Voucher approval policy saved.');
    }

    public function decide(Request $request, DailyVoucherApproval $approval, string $decision)
    {
        abort_unless(in_array($decision, ['approve', 'reject'], true), 404);
        $this->authorizeManager();
        $data = $request->validate(['reason' => [$decision === 'reject' ? 'required' : 'nullable', 'string', 'min:2', 'max:1000']]);
        abort_unless((int) $approval->project_id === (int) getSelectedTown(), 404);
        abort_unless(\App\Services\Finance\VoucherApproverAccess::isSuperAdmin(auth()->user())
            || (int) auth()->user()->project_id === (int) $approval->project_id, 403);
        abort_unless(in_array($approval->voucher_type, self::TYPES, true), 403);
        $sameSourceRequest = Schema::hasTable('daily_voucher_edit_snapshots')
            && DB::table('daily_voucher_edit_snapshots')
                ->where('project_id',$approval->project_id)
                ->where('approval_id',$approval->id)
                ->where('status','pending')->exists();
        try {
            app(\App\Services\Finance\DailyVoucherApprovalWorkflow::class)->decide(
                $approval, (int) auth()->id(), $decision === 'approve' ? 'approved' : 'rejected', $data['reason'] ?? null
            );
        } catch (\DomainException $e) {
            abort(409, match ($e->getMessage()) {
                'DAILY_VOUCHER_APPROVAL_ALREADY_PROCESSED' => 'This approval request has already been processed.',
                'DAILY_VOUCHER_APPROVER_NOT_AUTHORIZED' => 'You are not the assigned approver for this voucher.',
                'DAILY_VOUCHER_SOURCE_NOT_FOUND' => 'The voucher source could not be found in this project.',
                'DAILY_VOUCHER_APPROVER_INACTIVE' => 'Approver permission or active project access is missing.',
                default => $approval->voucher_type==='CV'?\App\Services\Booking\DealerCommissionReservation::message($e->getMessage()):'The voucher approval could not be completed safely.',
            });
        }
        $message = $sameSourceRequest
            ? ($decision === 'approve'
                ? 'Original voucher updated under the same number and ID. Audit snapshot saved.'
                : 'Proposed edit rejected. Original voucher fields and accounting posting are unchanged.')
            : ($decision === 'approve'
                ? 'Voucher approved and existing guarded posting activated.'
                : 'Voucher rejected; posting remains inactive.');
        if($approval->voucher_type==='SV'&&!$sameSourceRequest){
            $message=$decision==='approve'
                ? 'Sales voucher approved; the balanced SV posting is now recorded.'
                : 'Sales voucher rejected; no financial posting was created.';
        }
        $actualStatus=$approval->fresh()?->status;
        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => $message,
                'data' => ['id' => $approval->id, 'status' => $actualStatus]])
                ->header('Cache-Control', 'private, no-store');
        }
        return back()->with('success', $message);
    }

    private function authorizedTypes(): array
    {
        return array_values(array_filter(self::TYPES,fn($type)=>\App\Services\Finance\VoucherApproverAccess::mayApprove(auth()->user(),$type)));
    }

    private function authorizeManager(): void
    {
        abort_unless(\App\Services\Finance\VoucherApproverAccess::mayApprove(auth()->user()), 403);
    }
}
