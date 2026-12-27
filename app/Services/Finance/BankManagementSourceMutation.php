<?php

namespace App\Services\Finance;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Milestone 04 management record correction. All mutations are serialized
 * by the selected project lock; verified voucher allocations are never erased.
 */
final class BankManagementSourceMutation
{
    private function table(string $method): string
    {
        return match ($method) {
            'online' => 'finance_online_intakes',
            'cheque' => 'finance_cheque_intakes',
            default => throw new \InvalidArgumentException('Unsupported bank management method.'),
        };
    }

    public function update(int $projectId, string $method, int $sourceId, array $changes): array
    {
        $table = $this->table($method);
        return DB::transaction(function () use ($projectId, $method, $sourceId, $changes, $table): array {
            $this->lockProject($projectId);
            $source = DB::table($table)->where('project_id', $projectId)
                ->where('id', $sourceId)->lockForUpdate()->first();
            if (!$source) throw new \DomainException('BANK_MANAGEMENT_SOURCE_NOT_FOUND');
            $this->assertUnlinkedAndEditable($projectId, $method, $sourceId, $source);
            $updates = array_intersect_key($changes, array_flip($method === 'online'
                ? ['transaction_date','amount','type','sending_bank','sending_account',
                    'receiving_bank','receiving_account','sender_name','receiver_name',
                    'purpose','account_mapping_id','reference']
                : ['cheque_date','received_date','amount','direction','cheque_number',
                    'bank_name','branch','received_from','purpose','cheque_title',
                    'account_mapping_id']));
            if (!$updates) throw new \DomainException('No management fields provided.');
            if($method==='online' && array_key_exists('receiving_account',$updates))$updates=app(OnlineReceivingBank::class)->canonical($projectId,$updates,false,true);
            if ($method === 'online' && isset($updates['reference'])) {
                $updates['reference'] = trim((string) $updates['reference']);
                $updates['reference_key'] = mb_strtoupper($updates['reference'], 'UTF-8');
                $exists = DB::table($table)->where('project_id', $projectId)
                    ->where('reference_key', $updates['reference_key'])
                    ->where('id', '<>', $sourceId)->exists();
                if ($exists) throw new \DomainException('Online reference already exists in this project.');
            }
            if ($method === 'cheque' && (isset($updates['cheque_number']) || isset($updates['bank_name']))) {
                $number = strtoupper(trim((string) ($updates['cheque_number'] ?? $source->cheque_number)));
                $bank = trim((string) ($updates['bank_name'] ?? $source->bank_name));
                if (DB::table($table)->where('project_id', $projectId)
                    ->where('bank_name', $bank)->where('cheque_number', $number)
                    ->where('id', '<>', $sourceId)->exists()) {
                    throw new \DomainException('Cheque and bank reference already exists in this project.');
                }
                $updates['cheque_number'] = $number;
                $updates['bank_name'] = $bank;
            }
            if (isset($updates['account_mapping_id'])) {
                $mapping = DB::table('project_head_subheads')->where('project_id', $projectId)
                    ->where('id', (int) $updates['account_mapping_id'])->exists();
                if (!$mapping) throw new \DomainException('Account mapping belongs to another project.');
            }
            if ($method === 'cheque' && isset($updates['account_mapping_id'])
                && Schema::hasColumn('project_head_subheads','customer_id')) {
                $updates['customer_id']=DB::table('project_head_subheads')
                    ->where('project_id',$projectId)
                    ->where('id',(int)$updates['account_mapping_id'])->value('customer_id');
            }
            // An unlinked source keeps its ID. A verified bank identity
            // changed in-place must go back through bank confirmation, not
            // inherit clearance for a different cheque/reference.
            $identityChanged=$method==='online'
                ? (isset($updates['reference']) && (string)$updates['reference']!==(string)$source->reference)
                    || (isset($updates['type']) && (string)$updates['type']!==(string)$source->type)
                    || (isset($updates['receiving_bank']) && (string)$updates['receiving_bank']!==(string)$source->receiving_bank)
                    || (isset($updates['receiving_account']) && (string)$updates['receiving_account']!==(string)$source->receiving_account)
                : (isset($updates['cheque_number']) && (string)$updates['cheque_number']!==(string)$source->cheque_number)
                    || (isset($updates['bank_name']) && (string)$updates['bank_name']!==(string)$source->bank_name)
                    || (isset($updates['direction']) && (string)$updates['direction']!==(string)$source->direction);
            if($identityChanged && ($method==='online' && $source->status==='confirmed'
                || $method==='cheque' && $source->status==='cleared')) {
                $updates['status']=$method==='online'?'pending':
                    (($updates['direction']??$source->direction)==='out'?'issued':'received');
            }
            $updates['updated_at'] = now();
            DB::table($table)->where('project_id', $projectId)->where('id', $sourceId)
                ->update($updates);
            return ['id'=>$sourceId,'method'=>$method,
                'status'=>(string)($updates['status']??$source->status),
                'changed_fields'=>array_keys($changes)];
        }, 3);
    }

    public function withdraw(int $projectId, string $method, int $sourceId, int $actorId, string $reason, bool $cancelPendingForReplacement=false): array
    {
        $table = $this->table($method);
        $reason = trim($reason);
        if ($actorId < 1 || mb_strlen($reason) < 3 || mb_strlen($reason) > 500) {
            throw new \DomainException('A reason of 3–500 characters and authorized actor are required.');
        }
        return DB::transaction(function () use ($projectId, $method, $sourceId, $actorId, $reason, $table,
            $cancelPendingForReplacement): array {
            $this->lockProject($projectId);
            $source = DB::table($table)->where('project_id', $projectId)
                ->where('id', $sourceId)->lockForUpdate()->first();
            if (!$source) throw new \DomainException('BANK_MANAGEMENT_SOURCE_NOT_FOUND');
            if ((string)$source->status === 'withdrawn') {
                throw new \DomainException('This bank management source was already withdrawn.');
            }
            foreach (['finance_bank_voucher_allocations','finance_bank_voucher_allocation_releases'] as $required) {
                if (!Schema::hasTable($required)) throw new \DomainException('Missing bank allocation evidence.');
            }
            $allocations = DB::table('finance_bank_voucher_allocations')
                ->where('project_id', $projectId)->where('source_method', $method)
                ->where('source_id', $sourceId)->orderBy('id')
                ->lockForUpdate()->get(['id','voucher_id','voucher_type']);
            $releases = [];
            if ($allocations->isEmpty()) {
                if ($method==='cheque' && (int)($source->customer_ledger_id??0)>0) {
                    throw new \DomainException('Cheque retains a legacy customer ledger link; manual reconciliation required.');
                }
                $verified = $method === 'online'
                    ? (string)$source->status === 'confirmed'
                    : in_array((string)$source->status,['cleared','returned','rejected'],true);
                if ($verified) {
                    // Verified unallocated sources may be retired, but only if
                    // no historic claim has reserved the instrument.
                    $claimTable=$method==='online'?'finance_online_voucher_claims':'finance_cheque_voucher_claims';
                    $claimColumn=$method==='online'?'online_intake_id':'cheque_intake_id';
                    if (!Schema::hasTable($claimTable) || DB::table($claimTable)
                        ->where('project_id',$projectId)->where($claimColumn,$sourceId)->exists()) {
                        throw new \DomainException('Unreleased historical claim or unavailable evidence.');
                    }
                } else {
                    // Relaxed edit rules must NOT silently relax standalone
                    // Delete/Withdraw permissions for in-flight bank states.
                    if ($method==='online' && (string)$source->status!=='pending'
                        || $method==='cheque' && !in_array((string)$source->status,['received','issued'],true)) {
                        throw new \DomainException('This bank status cannot be directly withdrawn without bank lifecycle review.');
                    }
                    $this->assertUnlinkedAndEditable($projectId, $method, $sourceId, $source);
                }
            } else {
                // Historical fully released allocations remain immutable.
                foreach ($allocations as $allocation) {
                    if (DB::table('finance_bank_voucher_allocation_releases')
                        ->where('project_id', $projectId)->where('allocation_id', $allocation->id)->exists()) {
                        continue;
                    }
                    $type=(string)$allocation->voucher_type;
                    if(in_array($type,['BD','BW','BD_DRAFT','BW_DRAFT'],true)){
                        $releases[]=app(TypedBankVoucherCustody::class)->release(
                            $projectId,$type,(int)$allocation->voucher_id,
                            $actorId,$reason,$cancelPendingForReplacement
                        );
                    }elseif(in_array($type,[
                        TypedPlotReceiptBankCustody::POSTED,
                        TypedPlotReceiptBankCustody::DRAFT],true)){
                        $releases[]=app(TypedPlotReceiptBankCustody::class)->release(
                            $projectId,$type,(int)$allocation->voucher_id,
                            $actorId,$reason,$cancelPendingForReplacement
                        );
                    }else{
                        $releases[]=app(BankVoucherAllocationRelease::class)->release(
                            $projectId, (int)$allocation->voucher_id, $actorId, $reason,
                            $cancelPendingForReplacement
                        );
                    }
                }
                // Refuse any residual live claim after cascade.
                $open = DB::table('finance_bank_voucher_allocations as a')
                    ->where('a.project_id',$projectId)->where('a.source_method',$method)
                    ->where('a.source_id',$sourceId)
                    ->whereNotExists(function($q){
                        $q->selectRaw('1')->from('finance_bank_voucher_allocation_releases as r')
                          ->whereColumn('r.allocation_id','a.id');
                    })->exists();
                if ($open) throw new \DomainException('Active linked allocation remains after cascade.');
            }
            if ($method === 'online') {
                DB::table($table)->where('project_id',$projectId)->where('id',$sourceId)
                    ->update(['status'=>'withdrawn',
                        'remarks'=>trim((string)($source->remarks ?? '') . "\nWithdrawn by #$actorId: $reason"),
                        'updated_at'=>now()]);
            } else {
                // Keep cheque verification and historic bank documents intact.
                DB::table($table)->where('project_id',$projectId)->where('id',$sourceId)
                    ->update(['status'=>'withdrawn','updated_at'=>now()]);
                if (Schema::hasTable('finance_cheque_intake_actions')) {
                    DB::table('finance_cheque_intake_actions')->insert([
                        'project_id'=>$projectId,'cheque_intake_id'=>$sourceId,
                        'action'=>'withdrawn','from_status'=>(string)$source->status,
                        'to_status'=>'withdrawn','action_date'=>now()->toDateString(),
                        'reason'=>$reason,'actor_id'=>$actorId,
                        'bank_name'=>(string)$source->bank_name,
                        'original_amount'=>$source->amount,'created_at'=>now(),
                    ]);
                }
            }
            return ['id'=>$sourceId,'status'=>'withdrawn','released_vouchers'=>$releases,
                'released_count'=>count($releases)];
        }, 3);
    }

    /**
     * Linked Edit is an audited replacement, never an in-place mutation of
     * evidence already used to confirm a bank transaction. The replacement is
     * unconfirmed and must pass bank management again before voucher creation.
     */
    public function replace(int $projectId, string $method, int $sourceId,
        int $actorId, string $reason, array $changes): array
    {
        $table=$this->table($method);
        $reason=trim($reason);
        if ($actorId<1 || mb_strlen($reason)<3 || mb_strlen($reason)>500) {
            throw new \DomainException('An audited replacement reason of 3–500 characters is required.');
        }
        return DB::transaction(function () use ($projectId,$method,$sourceId,$actorId,$reason,$changes,$table): array {
            $this->lockProject($projectId);
            $source=DB::table($table)->where('project_id',$projectId)
                ->where('id',$sourceId)->lockForUpdate()->first();
            if (!$source) throw new \DomainException('BANK_MANAGEMENT_SOURCE_NOT_FOUND');
            $links=DB::table('finance_bank_voucher_allocations')
                ->where('project_id',$projectId)->where('source_method',$method)
                ->where('source_id',$sourceId)->exists();
            if (!$links || (string)$source->status==='withdrawn') {
                throw new \DomainException('Replacement requires an existing non-withdrawn source with voucher history.');
            }
            if (!DB::table('project_head_subheads')->where('project_id',$projectId)
                ->where('id',(int)($changes['account_mapping_id']??0))->exists()) {
                throw new \DomainException('Replacement account does not belong to this project.');
            }
            if ($method==='online') {
                $reference=trim((string)($changes['reference']??''));
                $key=mb_strtoupper($reference,'UTF-8');
                if ($key==='' || DB::table($table)->where('project_id',$projectId)
                    ->where('reference_key',$key)->exists()) {
                    throw new \DomainException('A replacement requires a NEW unique online reference.');
                }
            } else {
                $number=strtoupper(trim((string)($changes['cheque_number']??'')));
                $bank=trim((string)($changes['bank_name']??''));
                if ($number==='' || $bank==='' ||
                    DB::table($table)->where('project_id',$projectId)
                        ->where('bank_name',$bank)->where('cheque_number',$number)->exists()) {
                    throw new \DomainException('A replacement requires a NEW unique cheque/bank reference.');
                }
            }
            $withdrawn=$this->withdraw($projectId,$method,$sourceId,$actorId,$reason,true);
            if ($method==='online') {
                $row=array_intersect_key($changes,array_flip([
                    'reference','transaction_date','amount','type','sending_bank','sending_account',
                    'receiving_bank','receiving_account','sender_name','receiver_name','purpose',
                    'account_mapping_id']));
                $row += ['proof_path'=>null]; // Never reuse proof for a newly verified reference.
                $row['reference_key']=$key;
                $row['remarks']='Audited replacement for Online #'.$sourceId.': '.$reason;
                $row['status']='pending';
            } else {
                $row=array_intersect_key($changes,array_flip([
                    'cheque_number','cheque_title','direction','cheque_date','received_date',
                    'amount','bank_name','branch','received_from','purpose','account_mapping_id']));
                $row['cheque_number']=$number;
                $row['bank_name']=$bank;
                $row['customer_id']=Schema::hasColumn('project_head_subheads','customer_id')
                    ? DB::table('project_head_subheads')->where('project_id',$projectId)
                        ->where('id',(int)$changes['account_mapping_id'])->value('customer_id')
                    : $source->customer_id;
                $row['attachment_path']=null; // Old cheque image belongs only to the archived source.
                $row['customer_ledger_id']=null;
                $row['status']=$changes['direction']==='out'?'issued':'received';
            }
            $row['project_id']=$projectId;
            $row['created_by']=$actorId;
            $row['created_at']=now();
            $row['updated_at']=now();
            $replacementId=(int)DB::table($table)->insertGetId($row);
            if ($method==='cheque' && Schema::hasTable('finance_cheque_intake_actions')) {
                $eventId=DB::table('finance_cheque_intake_actions')
                    ->where('project_id',$projectId)->where('cheque_intake_id',$sourceId)
                    ->where('action','withdrawn')->where('actor_id',$actorId)
                    ->orderByDesc('id')->value('id');
                if ($eventId) DB::table('finance_cheque_intake_actions')
                    ->where('id',$eventId)
                    ->update(['remarks'=>'Replaced by cheque source #'.$replacementId]);
            }
            return ['old_source_id'=>$sourceId,'replacement_source_id'=>$replacementId,
                'new_status'=>$row['status'],'released_count'=>$withdrawn['released_count'],
                'method'=>$method];
        },3);
    }

    private function lockProject(int $projectId): void
    {
        if ($projectId < 1 || !DB::table('projects')->where('id',$projectId)->lockForUpdate()->first()) {
            throw new \DomainException('Selected project not found.');
        }
    }

    private function assertUnlinkedAndEditable(int $projectId, string $method, int $id, object $source): void
    {
        // Voucher history, not verification status, determines direct edit.
        if (!Schema::hasTable('finance_bank_voucher_allocations')) {
            throw new \DomainException('Allocation evidence is unavailable.');
        }
        if (DB::table('finance_bank_voucher_allocations')->where('project_id',$projectId)
            ->where('source_method',$method)->where('source_id',$id)->exists()) {
            throw new \DomainException('Linked source cannot be edited directly.');
        }
        if ($method==='cheque' && (int)($source->customer_ledger_id??0)>0) {
            throw new \DomainException('Legacy linked cheque must be reconciled before direct edit.');
        }
        $claimTable = $method === 'online'?'finance_online_voucher_claims':'finance_cheque_voucher_claims';
        $claimColumn = $method === 'online'?'online_intake_id':'cheque_intake_id';
        if (!Schema::hasTable($claimTable) || DB::table($claimTable)
            ->where('project_id',$projectId)->where($claimColumn,$id)->exists()) {
            throw new \DomainException('Historical claim exists or claim evidence unavailable.');
        }
    }
}
