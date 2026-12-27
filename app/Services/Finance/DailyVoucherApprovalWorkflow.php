<?php

namespace App\Services\Finance;

use App\Models\DailyVoucherApproval;
use App\Models\DailyVoucherApprovalPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class DailyVoucherApprovalWorkflow
{
    public function policy(int $projectId, string $type): ?DailyVoucherApprovalPolicy
    {
        // Approval policies apply to every voucher family in unified ERP mode.
        // The configured policy, not the frontend/runtime mode, decides posting.
        if (!Schema::hasTable('daily_voucher_approval_policies')) return null;
        return DailyVoucherApprovalPolicy::query()->where('project_id', $projectId)
            ->where('voucher_type', $type)->where('approval_required', true)->first();
    }

    public function submitIfRequired(int $projectId, string $type, string $sourceTable, int $sourceId, int $userId): bool
    {
        if (!Schema::hasTable('daily_voucher_approval_policies')) {
            return false;
        }

        $policy = DailyVoucherApprovalPolicy::query()
            ->where('project_id', $projectId)->where('voucher_type', $type)
            ->where('approval_required', true)->first();
        if (!$policy) {
            return false;
        }
        $configuredApprover = $policy->approver_user_id
            ? \App\Models\User::query()->find($policy->approver_user_id) : null;
        if (!VoucherApproverAccess::eligibleForAssignment($configuredApprover, $projectId,$type)) {
            throw new \DomainException('DAILY_VOUCHER_APPROVER_NOT_CONFIGURED_OR_SELF_APPROVAL');
        }
        if ((int) $policy->approver_user_id === $userId
            && !VoucherApproverAccess::isSuperAdmin(\App\Models\User::find($userId))) {
            throw new \DomainException('DAILY_VOUCHER_APPROVER_NOT_CONFIGURED_OR_SELF_APPROVAL');
        }

        $approval = DailyVoucherApproval::query()->create([
            'project_id' => $projectId, 'voucher_type' => $type,
            'source_table' => $sourceTable, 'source_id' => $sourceId,
            'status' => 'pending', 'assigned_approver_id' => $policy->approver_user_id,
            'submitted_by' => $userId,
        ]);
        DB::table('daily_voucher_approval_events')->insert([
            'approval_id' => $approval->id, 'event' => 'submitted',
            'actor_id' => $userId, 'created_at' => now(),
        ]);
        $this->notifyApproval($approval, 'request');

        return true;
    }

    public function decide(DailyVoucherApproval $approval, int $actorId, string $decision, ?string $reason = null): void
    {
        if (!in_array($decision, ['approved', 'rejected'], true)) {
            throw new \DomainException('DAILY_VOUCHER_APPROVAL_INVALID_DECISION');
        }
        if ($decision === 'rejected' && mb_strlen(trim((string) $reason)) < 2) {
            throw new \DomainException('DAILY_VOUCHER_REJECTION_REASON_REQUIRED');
        }

        DB::transaction(function () use ($approval, $actorId, $decision, $reason): void {
            if(($approval->source_table==='commision_vouchers' && $approval->voucher_type==='CV') || ($approval->source_table==='customer_ledger' && in_array($approval->voucher_type,['DR','BOP','CDR'],true))) DB::table('projects')->where('id',$approval->project_id)->lockForUpdate()->firstOrFail();
            $locked = DailyVoucherApproval::query()->whereKey($approval->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'pending') {
                throw new \DomainException('DAILY_VOUCHER_APPROVAL_ALREADY_PROCESSED');
            }
            $actor = \App\Models\User::query()->find($actorId);
            if (!VoucherApproverAccess::mayDecide($actor, (int) $locked->project_id,
                (int) $locked->assigned_approver_id, (int) $locked->submitted_by,$locked->voucher_type)) {
                throw new \DomainException('DAILY_VOUCHER_APPROVER_NOT_AUTHORIZED');
            }

            // Persist the CV decision before activating its ledger. Both writes
            // remain in this transaction; a posting failure rolls back the decision.
            if($locked->source_table==='commision_vouchers' && $locked->voucher_type==='CV'){
                if(!$actor->can('finance cv '.($decision==='approved'?'approve':'reject')))
                    throw new \DomainException('DAILY_VOUCHER_APPROVER_NOT_AUTHORIZED');
                $locked->forceFill(['status'=>$decision,'decided_by'=>$actorId,
                    'decided_at'=>now(),'rejection_reason'=>$decision==='rejected'?$reason:null])->save();
                DB::table('daily_voucher_approval_events')->insert([
                    'approval_id'=>$locked->id,'event'=>$decision,'actor_id'=>$actorId,
                    'remarks'=>$decision==='rejected'?$reason:null,'created_at'=>now(),
                ]);
                $this->setPostingState($locked,$decision==='approved',$actorId);
                if($decision==='rejected')app(\App\Services\Booking\DealerCrmActivity::class)->commission((int)$locked->project_id,(int)$locked->source_id,'rejected',$actorId);
                $this->notifyApproval($locked, $decision);
                return;
            }

            $sameSourceEdit = false;
            if ($locked->source_table === 'customer_ledger' &&
                Schema::hasTable('daily_voucher_edit_snapshots')) {
                $sameSourceEdit=app(SameSourceCashVoucherEdit::class)
                    ->decide($locked,$actorId,$decision);
            }
            // Old append-only requests already submitted before the same-ID
            // migration retain their original settlement behavior.
            if (!$sameSourceEdit) {
            // Legacy posted cash edit: original stays posted while correction
            // is awaiting approval. Only after approval activate its matched
            // reversal and corrected leg together, in this one transaction.
            if ($decision === 'approved' && $locked->source_table === 'customer_ledger') {
                $legacyCorrection = DB::table('daily_voucher_approval_events')
                    ->where('approval_id',$locked->id)
                    ->where('event','legacy_cash_correction')
                    ->lockForUpdate()->first();
                if ($legacyCorrection) {
                    $meta = json_decode((string)$legacyCorrection->remarks,true);
                    $oldId=(int)($meta['original_source_id']??0);
                    $reverseId=(int)($meta['reversal_source_id']??0);
                    if (!$oldId || !$reverseId || $oldId===$reverseId ||
                        $reverseId===(int)$locked->source_id) {
                        throw new \DomainException('INVALID_LEGACY_CORRECTION_LINK');
                    }
                    $original=DB::table('customer_ledger')->where('id',$oldId)
                        ->where('project_id',$locked->project_id)->lockForUpdate()->first();
                    $reversal=DB::table('customer_ledger')->where('id',$reverseId)
                        ->where('project_id',$locked->project_id)->lockForUpdate()->first();
                    $corrected=DB::table('customer_ledger')->where('id',$locked->source_id)
                        ->where('project_id',$locked->project_id)->lockForUpdate()->first();
                    if (!$original || !$reversal || !$corrected ||
                        $original->transaction_type !== $locked->voucher_type ||
                        $reversal->transaction_type !== $locked->voucher_type ||
                        $corrected->transaction_type !== $locked->voucher_type ||
                        (int)$original->payment_type !== 1 || (int)$reversal->payment_type !== 1 ||
                        (int)$corrected->payment_type !== 1 ||
                        (int)$original->is_active !== 1 ||
                        (int)$reversal->is_active !== 0 ||
                        (int)$corrected->is_active !== 0 ||
                        round((float)FinancialAmountColumns::debit($reversal,true),2) !== round((float)FinancialAmountColumns::credit($original,true),2) ||
                        round((float)FinancialAmountColumns::credit($reversal,true),2) !== round((float)FinancialAmountColumns::debit($original,true),2)) {
                        throw new \DomainException('LEGACY_CASH_REVERSAL_INTEGRITY_FAILED');
                    }
                    $originalLeg = DB::table('ledgers as ledger')
                        ->join('project_head_subheads as account','account.id','=','ledger.project_head_subheads_id')
                        ->where('ledger.customer_ledger_id',$oldId)
                        ->where('ledger.type',$locked->voucher_type)
                        ->where('account.project_id',$locked->project_id)
                        ->lockForUpdate()->get(['ledger.id','ledger.is_active']);
                    $correctedLeg = DB::table('ledgers as ledger')
                        ->join('project_head_subheads as account','account.id','=','ledger.project_head_subheads_id')
                        ->where('ledger.customer_ledger_id',$locked->source_id)
                        ->where('ledger.type',$locked->voucher_type)
                        ->where('account.project_id',$locked->project_id)
                        ->lockForUpdate()->get(['ledger.id','ledger.is_active']);
                    if ($originalLeg->count()!==1 || (int)$originalLeg->first()->is_active!==1 ||
                        $correctedLeg->count()!==1 || (int)$correctedLeg->first()->is_active!==0) {
                        throw new \DomainException('LEGACY_CASH_CORRECTION_LEDGER_INVALID');
                    }
                    $leg=DB::table('ledgers as ledger')
                        ->join('project_head_subheads as account','account.id','=','ledger.project_head_subheads_id')
                        ->where('ledger.customer_ledger_id',$reverseId)
                        ->where('ledger.type',$locked->voucher_type)
                        ->where('account.project_id',$locked->project_id)
                        ->lockForUpdate()->get(['ledger.id','ledger.is_active']);
                    if ($leg->count()!==1 || (int)$leg->first()->is_active!==0) {
                        throw new \DomainException('LEGACY_CASH_REVERSAL_LEG_INVALID');
                    }
                    DB::table('customer_ledger')->where('id',$reverseId)
                        ->where('project_id',$locked->project_id)->update(['is_active'=>1,'is_approve'=>1]);
                    DB::table('ledgers')->where('id',$leg->first()->id)->update(['is_active'=>1]);
                    DB::table('daily_voucher_approval_events')->insert([
                        'approval_id'=>$locked->id,'event'=>'legacy_corr_activated',
                        'actor_id'=>$actorId,'remarks'=>'Approved original offset and corrected posting',
                        'created_at'=>now(),
                    ]);
                }
            }
            // An approved cash correction is append-only. Keep the original
            // posting active while the replacement is pending/rejected. Only
            // when the authorized approver accepts the replacement, atomically
            // deactivate the original source and its matching ledger leg.
            if ($decision === 'approved' && $locked->source_table === 'customer_ledger') {
                $revision = DB::table('daily_voucher_approval_events')
                    ->where('approval_id', $locked->id)
                    ->where('event', 'revision_from_approved')
                    ->lockForUpdate()->first();
                if ($revision) {
                    $context = json_decode((string) $revision->remarks, true);
                    $originalId = (int) ($context['old_source_id'] ?? 0);
                    $originalApprovalId = (int) ($context['old_approval_id'] ?? 0);
                    if ($originalId <= 0 || $originalApprovalId <= 0) {
                        throw new \DomainException('INVALID_APPROVED_CORRECTION_LINK');
                    }
                    $originalApproval = DailyVoucherApproval::query()
                        ->whereKey($originalApprovalId)->where('project_id', $locked->project_id)
                        ->where('source_table', 'customer_ledger')->where('source_id', $originalId)
                        ->where('voucher_type', $locked->voucher_type)->lockForUpdate()->firstOrFail();
                    if ($originalApproval->status !== 'approved') {
                        throw new \DomainException('ORIGINAL_APPROVAL_CHANGED');
                    }
                    $original = DB::table('customer_ledger')
                        ->where('id', $originalId)->where('project_id', $locked->project_id)
                        ->where('transaction_type', $locked->voucher_type)
                        ->lockForUpdate()->first();
                    if (!$original || (int) $original->payment_type !== 1 ||
                        (int) $original->is_active !== 1) {
                        throw new \DomainException('ORIGINAL_CASH_SOURCE_NOT_ACTIVE');
                    }
                    $originalLegs = DB::table('ledgers as ledger')
                        ->join('project_head_subheads as account', 'account.id', '=', 'ledger.project_head_subheads_id')
                        ->where('ledger.customer_ledger_id', $originalId)
                        ->where('ledger.type', $locked->voucher_type)
                        ->where('account.project_id', $locked->project_id)
                        ->lockForUpdate()->get(['ledger.id', 'ledger.is_active']);
                    if ($originalLegs->count() !== 1 || (int) $originalLegs->first()->is_active !== 1) {
                        throw new \DomainException('ORIGINAL_CASH_LEDGER_NOT_ACTIVE');
                    }
                    $voidReason = 'Superseded by approved voucher source #'.$locked->source_id;
                    DB::table('ledgers')->where('id', $originalLegs->first()->id)
                        ->update(['is_active'=>0, 'delete_reason'=>$voidReason, 'update_by'=>$actorId]);
                    DB::table('customer_ledger')->where('id', $originalId)
                        ->where('project_id', $locked->project_id)
                        ->update(['is_active'=>0, 'delete_reason'=>$voidReason]);
                    DB::table('daily_voucher_approval_events')->insert([
                        'approval_id'=>$originalApprovalId, 'event'=>'approved_corr_superseded',
                        'actor_id'=>$actorId,
                        'remarks'=>json_encode(['replacement_source_id'=>$locked->source_id,
                            'replacement_approval_id'=>$locked->id], JSON_THROW_ON_ERROR),
                        'created_at'=>now(),
                    ]);
                }
            }
            if($decision==='approved' && $locked->source_table==='customer_ledger'
                && in_array($locked->voucher_type,['DR','BOP'],true)){
                app(DealerCommissionPaymentAllocation::class)->assertPendingApproval(
                    (int)$locked->project_id,(int)$locked->source_id,(string)$locked->voucher_type);
            }
            if($decision==='rejected' && $locked->source_table==='customer_ledger'
                && in_array($locked->voucher_type,['DR','BOP'],true)){
                app(DealerCommissionPaymentAllocation::class)->assertPendingRejection(
                    (int)$locked->project_id,(int)$locked->source_id);
            }
            $this->setPostingState($locked, $decision === 'approved', $actorId);
            }
            $previousStatus=null;
            $previousDecisionActor=null;
            if ($sameSourceEdit && $decision==='rejected') {
                $submission=DB::table('daily_voucher_approval_events')
                    ->where('approval_id',$locked->id)->where('event','same_source_edit')
                    ->orderByDesc('id')->first(['remarks']);
                $context=$submission ? json_decode((string)$submission->remarks,true) : null;
                $previousStatus=is_array($context) ? ($context['previous_status']??'posted') : 'posted';
                $previousDecisionActor=is_array($context) ? ($context['previous_decided_by']??null) : null;
                if (!in_array($previousStatus,['posted','approved','rejected'],true)) {
                    throw new \DomainException('INVALID_PREVIOUS_VOUCHER_STATUS');
                }
            }
            $locked->forceFill([
                'status' => $previousStatus ?? $decision,
                'decided_by' => $previousStatus === 'approved' ? $previousDecisionActor : $actorId,
                'rejection_reason' => $decision === 'rejected' ? $reason : null,
                'decided_at' => now(),
            ])->save();
            // The voucher's previous approval remains valid when a proposed
            // edit is rejected, but the latest EDIT decision must be recorded
            // independently so UI history never labels that rejection as an
            // approval. The source itself is NOT deactivated here.
            DB::table('daily_voucher_approval_events')->insert([
                'approval_id' => $locked->id,
                'event' => $sameSourceEdit
                    ? ($decision === 'rejected' ? 'edit_rejected' : 'edit_approved')
                    : $decision,
                'actor_id' => $actorId,
                'remarks' => $decision === 'rejected' ? $reason : null,
                'created_at' => now(),
            ]);
            if(!$sameSourceEdit&&$locked->source_table==='customer_ledger'&&in_array($locked->voucher_type,['DR','BOP'],true))
                app(\App\Services\Booking\DealerCrmActivity::class)->payment((int)$locked->project_id,(int)$locked->source_id,$decision,$actorId);
            $this->notifyApproval($locked, $decision);
        },3);
    }

    /** Notification failures must not alter an authorized financial decision. */
    public function notifyApproval(DailyVoucherApproval $approval, string $event): void
    {
        if (!in_array($event,['request','approved','rejected'],true)) return;
        $project=(int)$approval->project_id;
        $id=(int)$approval->id;
        app(\App\Services\Communication\NotificationRealtime::class)->voucherChanged($project);
        // Capture the latest decision event identity, including same-source edit decisions.
        $eventId=DB::table('daily_voucher_approval_events')->where('approval_id',$id)->max('id');
        $deliver=function () use ($project,$id,$event,$eventId): void {
            try {
                if (!Schema::hasTable('notifications')) return;
                $current=DailyVoucherApproval::query()->whereKey($id)->where('project_id',$project)->first();
                if (!$current || ($event==='request' && $current->status!=='pending')) return;
                $latest=DB::table('daily_voucher_approval_events')->where('approval_id',$id)->max('id');
                if ((string)$latest!==(string)$eventId && $event!=='request') return;
                $users=\App\Models\User::query()->where('project_id',$project)->where('status_id',1)->whereNull('deleted_at');
                if ($event==='request') {
                    $recipients=\App\Models\User::query()->where('status_id',1)->whereNull('deleted_at')->get()->filter(fn($u)=>VoucherApproverAccess::mayDecide($u,$project,
                        (int)$current->assigned_approver_id,(int)$current->submitted_by,$current->voucher_type));
                } else {
                    $recipients=$users->whereKey($current->submitted_by)->get();
                }
                foreach ($recipients as $user) {
                    $key='voucher-inbox:'.$project.':'.$id.':'.$event.':'.$eventId.':'.$user->id;
                    $uuid=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,$key);
                    $title=match($event){'request'=>'Voucher approval requested','approved'=>'Voucher approved',default=>'Voucher rejected'};
                    $message=$current->voucher_type.' voucher '.($event==='request'?'is awaiting approval.':($event==='approved'?'was approved.':'was rejected.'));
                    $inserted=DB::table('notifications')->insertOrIgnore([
                        'id'=>$uuid,'type'=>$event==='request'?'App\\Notifications\\DailyVoucherApprovalRequested':'App\\Notifications\\DailyVoucherApprovalDecided',
                        'notifiable_type'=>$user->getMorphClass(),'notifiable_id'=>$user->id,
                        'data'=>json_encode(['project_id'=>$project,'approval_id'=>$id,'title'=>$title,'message'=>$message,
                            'event'=>'voucher.'.$event,'priority'=>$event==='rejected'?'high':'medium'],JSON_THROW_ON_ERROR),
                        'created_at'=>now(),'updated_at'=>now(),
                    ]);
                    if ($inserted) app(\App\Services\Communication\NotificationRealtime::class)->changed($user);
                }
            } catch (\Throwable) {
                \Illuminate\Support\Facades\Log::warning('Voucher notification delivery unavailable.');
            }
        };
        if (DB::transactionLevel()>0) DB::afterCommit($deliver); else $deliver();
    }

    private function setPostingState(DailyVoucherApproval $approval, bool $active, int $actorId): void
    {
        if ($approval->source_table === 'ledgers') {
            $ledger = DB::table('ledgers as ledger')
                ->join('project_head_subheads as account', 'account.id', '=', 'ledger.project_head_subheads_id')
                ->where('ledger.id', $approval->source_id)
                ->where('ledger.type', $approval->voucher_type)
                ->where('account.project_id', $approval->project_id)
                ->lockForUpdate()->first(['ledger.id']);
            if (!$ledger) throw new \DomainException('DAILY_VOUCHER_SOURCE_NOT_FOUND');
            DB::table('ledgers')->where('id', $ledger->id)->update(['is_active' => $active ? 1 : 0]);
            return;
        }

        if ($approval->source_table === 'customer_ledger') {
            $source = DB::table('customer_ledger')->where('id', $approval->source_id)
                ->where('project_id', $approval->project_id)->lockForUpdate()->first();
            if (!$source) {
                throw new \DomainException('DAILY_VOUCHER_SOURCE_NOT_FOUND');
            }
            if($approval->voucher_type==='DR'){
                $identity=Schema::hasTable('project_voucher_display_numbers')
                    ?DB::table('project_voucher_display_numbers')
                        ->where('project_id',$approval->project_id)
                        ->where('source_kind','customer_ledger')
                        ->where('source_id',$source->id)->where('series','DR')
                        ->exists():false;
                if(!$identity || !in_array((string)$source->transaction_type,['CP','DR'],true)){
                    throw new \DomainException('DEBIT_VOUCHER_APPROVAL_SOURCE_MISMATCH');
                }
            }
            // BOR/BOP are persisted as CR/CP legacy accounting legs but have
            // distinct, immutable display identities and independent approvals.
            // A bank approval must NEVER activate an unrelated CR/CP source.
            if (in_array((string)$approval->voucher_type,['BOR','BOP'],true)) {
                $series=(string)$approval->voucher_type;
                $sourceType=$series==='BOR'?'CR':'CP';
                if (!Schema::hasTable('project_voucher_display_numbers')
                    || !Schema::hasTable('finance_bank_voucher_allocations')
                    || !in_array((string)$source->transaction_type,[$sourceType,$series],true)
                    || !in_array((int)$source->payment_type,[2,3],true)) {
                    throw new \DomainException('BANK_APPROVAL_SOURCE_IDENTITY_MISMATCH');
                }
                $identity=DB::table('project_voucher_display_numbers')
                    ->where('project_id',$approval->project_id)
                    ->where('source_kind','customer_ledger')
                    ->where('source_id',$source->id)
                    ->where('series',$series)->lockForUpdate()->first();
                $allocation=DB::table('finance_bank_voucher_allocations')
                    ->where('project_id',$approval->project_id)
                    ->where('voucher_type',$series)
                    ->where('voucher_id',$source->id)->lockForUpdate()->first();
                $legs=DB::table('ledgers as leg')
                    ->join('project_head_subheads as account','account.id','=','leg.project_head_subheads_id')
                    ->where('leg.customer_ledger_id',$source->id)
                    ->where('account.project_id',$approval->project_id)
                    ->lockForUpdate()->get(['leg.id','leg.type','leg.project_head_subheads_id',
                        ...FinancialAmountColumns::select('ledgers','leg',true),'leg.is_active']);
                $balanced=$allocation && (int)($allocation->bank_account_id??0)>0;
                $expectedLegs=$balanced?2:1;
                if (!$identity || !$allocation || $legs->count()!==$expectedLegs
                    || DB::table('ledgers')->where('customer_ledger_id',$source->id)
                        ->count()!==$expectedLegs
                    || !Schema::hasTable('finance_bank_voucher_allocation_releases')
                    || DB::table('finance_bank_voucher_allocation_releases')
                        ->where('allocation_id',$allocation?->id)->exists()
                    || ((int)$source->payment_type===2 && $allocation->source_method!=='online')
                    || ((int)$source->payment_type===3 && $allocation->source_method!=='cheque')
                    || abs((float)$allocation->amount -
                        (float)FinancialAmountColumns::sourceMagnitude($source))>0.001
                    || (int)$source->is_active!==0
                    || $legs->contains(fn($leg)=>(int)$leg->is_active!==0)) {
                    throw new \DomainException('BANK_APPROVAL_LEDGER_OR_ALLOCATION_MISMATCH');
                }
                if($balanced){
                    BalancedBankVoucherIntegrity::assert((int)$approval->project_id,
                        $series,$source,$allocation,$legs);
                    if ($series==='BOP') {
                        $bankAccount = DB::table('project_bank_accounts')->where('project_id',$approval->project_id)
                            ->where('id',$allocation->bank_account_id)->value('account_mapping_id');
                        if (!$bankAccount) throw new \DomainException('BANK_APPROVAL_ACCOUNT_MISSING');
                        app(CanonicalAccountBalances::class)->assertSufficient((int)$approval->project_id,(int)$bankAccount,
                            (string)$source->date,CanonicalLedgerProjection::cents($allocation->amount),'Bank');
                    }
                }else{
                    $leg=$legs->first();
                    if(!in_array((string)$leg->type,[$sourceType,$series],true)
                        || abs((float)FinancialAmountColumns::sourceMagnitude($leg)
                            - (float)FinancialAmountColumns::sourceMagnitude($source))>0.001){
                        throw new \DomainException('BANK_APPROVAL_LEGACY_LEDGER_INVALID');
                    }
                    BankVoucherLegIntegrity::assert($series,$source,$leg,
                        (float)$allocation->amount);
                }
            }
            // New standard vouchers have two project-owned balanced legs;
            // historical one-leg CR/DR/CCR/CDR remains readable/approvable.
            if(in_array((string)$approval->voucher_type,['CR','DR','CP','CCR','CDR'],true)
                && $active){
                $series=(string)$approval->voucher_type;
                $expectedSourceTypes=$series==='DR'?['DR','CP']:[$series];
                if(!in_array((string)$source->transaction_type,$expectedSourceTypes,true)){
                    throw new \DomainException('STANDARD_APPROVAL_SOURCE_TYPE_INVALID');
                }
                $standardLegs=DB::table('ledgers as leg')
                    ->join('project_head_subheads as account','account.id','=','leg.project_head_subheads_id')
                    ->where('account.project_id',$approval->project_id)
                    ->where('leg.customer_ledger_id',$source->id)
                    ->lockForUpdate()->get(['leg.id','leg.type','leg.project_head_subheads_id',
                        'leg.type_id','leg.voucher_number',...FinancialAmountColumns::select('ledgers','leg',true),'leg.is_active']);
                $count=$standardLegs->count();
                if(!in_array($count,[1,2],true)
                    || DB::table('ledgers')->where('customer_ledger_id',$source->id)->count()!==$count
                    || $standardLegs->contains(fn($leg)=>(int)$leg->is_active!==0)
                    || (int)$source->is_active!==0){
                    throw new \DomainException('STANDARD_APPROVAL_LEDGER_STATE_INVALID');
                }
                if($count===2){
                    BalancedStandardVoucherIntegrity::assert($series,$source,$standardLegs);
                    if(in_array($series,['DR','CP'],true)){
                        $ordered=$standardLegs->sortBy('id')->values();
                        DealerPaymentAccount::assertOutgoing((int)$approval->project_id,$series,
                            (int)$ordered[0]->project_head_subheads_id,
                            (int)$ordered[1]->project_head_subheads_id,(int)$source->payment_type);
                    }
                }elseif($series==='CR' || $series==='DR'){
                    BankVoucherLegIntegrity::assert($series,$source,$standardLegs->first(),
                        (float)FinancialAmountColumns::sourceMagnitude($source));
                }
            }
            // Original single-booking PPR keeps its booking_vouchers.ledger_id
            // receivable FK, plus one bank/cash counter row for NEW entries.
            if((string)$approval->voucher_type==='PPR' && $active){
                if((string)$source->transaction_type!=='PPR'){
                    throw new \DomainException('PPR_APPROVAL_SOURCE_TYPE_INVALID');
                }
                $pprLegs=DB::table('ledgers as l')
                    ->join('project_head_subheads as a','a.id','=','l.project_head_subheads_id')
                    ->where('l.customer_ledger_id',$source->id)
                    ->where('a.project_id',$approval->project_id)
                    ->lockForUpdate()->get(['l.id','l.type','l.project_head_subheads_id',
                        ...FinancialAmountColumns::select('ledgers','l',false),'l.is_active']);
                $pprCount=$pprLegs->count();
                if(!in_array($pprCount,[1,2],true)
                    || DB::table('ledgers')->where('customer_ledger_id',$source->id)->count()!==$pprCount
                    || (int)$source->is_active!==0
                    || $pprLegs->contains(fn($l)=>(int)$l->is_active!==0)){
                    throw new \DomainException('PPR_APPROVAL_POSTING_STATE_INVALID');
                }
                $booking=DB::table('booking_vouchers')
                    ->where('project_id',$approval->project_id)
                    ->where('customer_ledger_id',$source->id)
                    ->where('voucher_series','PPR')->lockForUpdate()->first();
                if(!$booking){
                    throw new \DomainException('PPR_APPROVAL_BOOKING_LINK_MISSING');
                }
                if($pprCount===2){
                    BalancedOriginalPprIntegrity::assert($source,$pprLegs,(int)$booking->ledger_id);
                }else{
                    $only=$pprLegs->first();
                    if((int)$only->id!==(int)$booking->ledger_id){
                        throw new \DomainException('PPR_APPROVAL_LEGACY_BOOKING_MISMATCH');
                    }
                    BankVoucherLegIntegrity::assert('PPR',$source,$only,(float)FinancialAmountColumns::credit($source,true));
                }
            }
            // First approval must never activate malformed cash-only source
            // amounts or extra hidden/cross-project legs. An approver may
            // still REJECT a malformed pending voucher without posting it.
            if (in_array((string)$approval->voucher_type,['CCR','CDR'],true)
                && $active) {
                $legs = DB::table('ledgers as ledger')
                    ->join('project_head_subheads as account','account.id','=','ledger.project_head_subheads_id')
                    ->where('ledger.customer_ledger_id',$source->id)
                    ->where('account.project_id',$approval->project_id)
                    ->lockForUpdate()->get(['ledger.id','ledger.type','ledger.type_id',
                        'ledger.project_head_subheads_id',
                        'ledger.voucher_number',...FinancialAmountColumns::select('ledgers','ledger',true),
                        'ledger.is_active']);
                if($legs->count()===1
                    && DB::table('ledgers')->where('customer_ledger_id',$source->id)->count()===1){
                    CashOnlyVoucherApprovalIntegrity::assert(
                        (string)$approval->voucher_type,$source,$legs->first());
                }elseif($legs->count()===2
                    && DB::table('ledgers')->where('customer_ledger_id',$source->id)->count()===2){
                    BalancedStandardVoucherIntegrity::assert(
                        (string)$approval->voucher_type,$source,$legs);
                    if ($approval->voucher_type==='CDR') {
                        $counter=$legs->sortBy('id')->last();
                        if (!Schema::hasTable('project_cash_accounts')
                            || !DB::table('project_cash_accounts')->where('project_id',$approval->project_id)
                                ->where('account_mapping_id',$counter->project_head_subheads_id)->where('is_active',1)
                                ->lockForUpdate()->exists()) {
                            throw new \DomainException('Select an active configured Cash Account in Settings.');
                        }
                        app(CanonicalAccountBalances::class)->assertSufficient((int)$approval->project_id,(int)$counter->project_head_subheads_id,
                            (string)$source->date,CanonicalLedgerProjection::cents(FinancialAmountColumns::debit($source,false)),'Cash');
                    }
                }else{
                    throw new \DomainException('CASH_ONLY_APPROVAL_LEDGER_CARDINALITY_INVALID');
                }
            }
            // Labour-origin cash payments own exact worker rows. A pending DR
            // must not reduce their balances until the central approval commits.
            if ($approval->voucher_type==='DR' && Schema::hasTable('labour_ledgers')
                && Schema::hasColumn('labour_ledgers','customer_ledger_id')) {
                $members=DB::table('labour_ledgers')->where('customer_ledger_id',$source->id)
                    ->lockForUpdate()->get();
                if ($members->isNotEmpty()) {
                    if (!in_array((string)$source->transaction_type,['CP','DR'],true)
                        || (int)$source->payment_type!==1 || (int)$source->is_active!==0
                        || $members->contains(fn($m)=>(int)$m->project_id!==(int)$approval->project_id
                            || (int)$m->is_active!==0 || $m->deleted_at!==null)) {
                        throw new \DomainException('LABOUR_APPROVAL_MEMBERSHIP_STATE_INVALID');
                    }
                    if ($active) {
                        $total=0;
                        foreach ($members as $member) {
                            $amount=OriginalCustomerWorkflow::money($member->amount);
                            $cents=(int)str_replace('.','',$amount);
                            if ($cents<=0) throw new \DomainException('LABOUR_APPROVAL_AMOUNT_INVALID');
                            $total+=$cents;
                        }
                        if ($total!==(int)str_replace('.','',OriginalCustomerWorkflow::money(FinancialAmountColumns::debit($source,false)))
                            || OriginalCustomerWorkflow::money(FinancialAmountColumns::credit($source,false))!=='0.00'
                            || $members->pluck('labour_id')->unique()->count()!==$members->count()) {
                            throw new \DomainException('LABOUR_APPROVAL_MEMBER_TOTAL_MISMATCH');
                        }
                        DB::table('labour_ledgers')->where('project_id',$approval->project_id)
                            ->where('customer_ledger_id',$source->id)->update(['is_active'=>1,'updated_at'=>now()]);
                    }
                }
            }
            $sourceUpdate = [];
            if (Schema::hasColumn('customer_ledger', 'is_active')) $sourceUpdate['is_active'] = $active ? 1 : 0;
            if (Schema::hasColumn('customer_ledger', 'is_approve')) $sourceUpdate['is_approve'] = $active ? 1 : 2;
            if ($sourceUpdate) DB::table('customer_ledger')->where('id', $source->id)->where('project_id', $approval->project_id)->update($sourceUpdate);

            DB::table('ledgers')->where('customer_ledger_id', $source->id)
                ->whereIn('project_head_subheads_id', DB::table('project_head_subheads')
                    ->select('id')->where('project_id', $approval->project_id))
                ->update(['is_active' => $active ? 1 : 0]);
            return;
        }

        if($approval->source_table==='finance_plot_approval_drafts'
            && in_array((string)$approval->voucher_type,['PPR','PP'],true)){
            $writer=app(PlotVoucherApprovalDraftWriter::class);
            if($active){
                $writer->finalizeApproved((int)$approval->project_id,
                    (int)$approval->source_id,(string)$approval->voucher_type,$actorId);
            }else{
                $writer->reject((int)$approval->project_id,
                    (int)$approval->source_id,(string)$approval->voucher_type,$actorId);
            }
            return;
        }

        if($approval->source_table==='commision_vouchers' && $approval->voucher_type==='CV'){
            $source=DB::table('commision_vouchers')
                ->where('project_id',$approval->project_id)
                ->where('id',$approval->source_id)->whereNull('deleted_at')
                ->lockForUpdate()->first();
            if(!$source || $source->status!=='draft'
                || DB::table('finance_posting_commission_sources')
                    ->where('commision_voucher_id',$approval->source_id)->exists()){
                throw new \DomainException('CV_APPROVAL_SOURCE_INVALID');
            }
            if($active){
                app(CommissionDraftWorkflow::class)->approveAndPost(
                    (int)$approval->project_id,(int)$approval->source_id,
                    'commission_approval_'.(int)$approval->id.'_'.(int)$approval->source_id,
                    $actorId
                );
            }else{
                // Keep the original source and inactive draft lines intact for
                // audit; reject blocks subsequent direct/manual posting.
            }
            return;
        }

        if ($approval->source_table === 'finance_bank_transfer_approval_drafts'
            && in_array((string)$approval->voucher_type,['BD','BW'],true)) {
            $draft=DB::table('finance_bank_transfer_approval_drafts')
                ->where('id',$approval->source_id)->where('project_id',$approval->project_id)
                ->where('transfer_kind',$approval->voucher_type==='BD'?'deposit':'withdrawal')
                ->where('status','pending')->lockForUpdate()->first();
            if(!$draft)throw new \DomainException('BANK_APPROVAL_DRAFT_NOT_PENDING');
            if($active){
                $result=(new BankTransferWriter())->post(
                    (int)$approval->project_id,(int)$draft->bank_account_id,
                    (string)$draft->transfer_kind,(string)$draft->request_key,
                    (string)$draft->effective_date,(string)$draft->amount,
                    (string)$draft->narration,
                    [['account_id'=>(int)$draft->cash_account_id,
                      'amount'=>(string)$draft->amount]],
                    $actorId,$draft->linked_customer_ledger_id===null?null:
                        (int)$draft->linked_customer_ledger_id,(int)$draft->id,
                    ($draft->passed_source_method??null)===null?null:(string)$draft->passed_source_method,
                    ($draft->passed_source_id??null)===null?null:(int)$draft->passed_source_id
                );
                DB::table('finance_bank_transfer_approval_drafts')
                    ->where('id',$draft->id)->where('project_id',$approval->project_id)
                    ->update(['status'=>'approved','posting_batch_id'=>$result['posting_batch_id'],
                        'updated_at'=>now()]);
            }else{
                if(($draft->passed_source_method??null)!==null){
                    app(TypedBankVoucherCustody::class)->release(
                        (int)$approval->project_id,
                        (string)$approval->voucher_type.'_DRAFT',
                        (int)$draft->id,$actorId,
                        'Rejected typed bank voucher approval',true
                    );
                }
                DB::table('finance_bank_transfer_approval_drafts')
                    ->where('id',$draft->id)->where('project_id',$approval->project_id)
                    ->update(['status'=>'rejected','updated_at'=>now()]);
            }
            return;
        }

        if ($approval->source_table === 'journal_vouchers' && $approval->voucher_type === 'SV') {
            $voucher=DB::table('journal_vouchers')->where('id',$approval->source_id)
                ->where('project_id',$approval->project_id)->where('type','SV')
                ->whereNull('deleted_at')->lockForUpdate()->first();
            if(!$voucher)throw new \DomainException('DAILY_VOUCHER_SOURCE_NOT_FOUND');
            $posted=DB::table('finance_posting_journal_sources')
                ->where('journal_voucher_id',$voucher->id)->exists();
            if($posted){
                throw new \DomainException('SV_APPROVAL_ALREADY_POSTED');
            }
            if($active){
                (new PostingGateway())->postSalesVoucher(
                    (int)$approval->project_id,(int)$voucher->id,
                    'sales_approval_request_'.(int)$approval->id.'_'.(int)$voucher->id,
                    $actorId
                );
            }
            DB::table('journal_vouchers')->where('id',$voucher->id)
                ->where('project_id',$approval->project_id)->where('type','SV')
                ->update(['status'=>$active?'approved':'rejected','updated_at'=>now()]);
            return;
        }

        if ($approval->source_table === 'journal_vouchers') {
            $voucher = DB::table('journal_vouchers')->where('id', $approval->source_id)
                ->where('project_id', $approval->project_id)->lockForUpdate()->first();
            if (!$voucher) throw new \DomainException('DAILY_VOUCHER_SOURCE_NOT_FOUND');
            DB::table('journal_vouchers')->where('id', $voucher->id)->where('project_id', $approval->project_id)
                ->update(['status' => $active ? 'approved' : 'rejected', 'updated_at' => now()]);
            if (Schema::hasColumn('ledgers', 'journal_voucher_detail_id')
                && Schema::hasColumn('journal_voucher_details', 'deleted_at')) {
                // Approve only current detail-linked JV legs. Older rejected revisions stay inactive.
                $currentIds = DB::table('journal_voucher_details')->where('journal_voucher_id', $voucher->id)
                    ->whereNull('deleted_at')->pluck('id');
                $currentLegs = DB::table('ledgers')->where('type', 'JV')->where('type_id', $voucher->id)
                    ->whereIn('journal_voucher_detail_id', $currentIds)
                    ->whereIn('project_head_subheads_id', DB::table('project_head_subheads')
                        ->select('id')->where('project_id', $approval->project_id));
                if ($currentIds->count() < 2 || (clone $currentLegs)->count() !== $currentIds->count())
                    throw new \DomainException('DAILY_VOUCHER_JV_CURRENT_POSTING_PROVENANCE_INVALID');
                $currentLegs->update(['is_active' => $active ? 1 : 0]);
            } else {
                DB::table('ledgers')->where('type', $approval->voucher_type)->where('type_id', $voucher->id)
                    ->whereIn('project_head_subheads_id', DB::table('project_head_subheads')
                        ->select('id')->where('project_id', $approval->project_id))
                    ->update(['is_active' => $active ? 1 : 0]);
            }
            return;
        }

        throw new \DomainException('DAILY_VOUCHER_SOURCE_TYPE_UNSUPPORTED');
    }
}
