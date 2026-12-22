<?php

namespace App\Console\Commands;

use App\Services\Finance\FinancialAmountColumns;

use App\Services\Finance\BalancedBankVoucherIntegrity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Explicit, project-scoped repair of verified two-leg legacy BOR/BOP only. */
final class RepairBankVoucherLedgerDirection extends Command
{
    protected $signature = 'finance:repair-bank-voucher-direction {--project= : Required project ID} {--database= : Exact database name} {--apply : Apply verified changes after preview}';
    protected $description = 'Preview or correct legacy BOR/BOP ledger polarity without changing source amounts or allocations';

    public function handle(): int
    {
        $project=filter_var($this->option('project'),FILTER_VALIDATE_INT,['options'=>['min_range'=>1]]);
        $database=(string)$this->option('database');
        if (!$project || !$database || $database!==DB::connection()->getDatabaseName()) {
            $this->error('Specify --project and --database matching the current database: '.DB::connection()->getDatabaseName());
            return self::INVALID;
        }
        if (!Schema::hasColumn('finance_bank_voucher_allocations','bank_account_id')) {
            $this->error('Bank account allocation identity is missing.');
            return self::FAILURE;
        }
        $apply=(bool)$this->option('apply');
        $changes=[]; $blocked=[]; $already=0;
        DB::transaction(function () use ($project,$apply,&$changes,&$blocked,&$already) {
            if (!DB::table('projects')->where('id',$project)->lockForUpdate()->first()) {
                throw new \DomainException('Project not found.');
            }
            $allocations=DB::table('finance_bank_voucher_allocations as a')
                ->where('a.project_id',$project)->whereIn('a.voucher_type',['BOR','BOP'])
                ->whereNotNull('a.bank_account_id')
                ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('finance_bank_voucher_allocation_releases as r')->whereColumn('r.allocation_id','a.id'))
                ->orderBy('a.id')->lockForUpdate()->get();
            foreach ($allocations as $a) {
                $source=DB::table('customer_ledger')->where('project_id',$project)->where('id',$a->voucher_id)->lockForUpdate()->first();
                $bank=DB::table('project_bank_accounts')->where('project_id',$project)->where('id',$a->bank_account_id)->first();
                $legs=DB::table('ledgers')->where('customer_ledger_id',$a->voucher_id)->lockForUpdate()->get();
                $id=(int)$a->voucher_id; $series=$a->voucher_type; $amount=(string)$a->amount;
                $reason=null;
                if (!$source || !$bank || $legs->count()!==2 ||
                    $legs->contains(fn($leg)=>$leg->type!==$series || (int)$leg->is_active!==(int)$source->is_active)
                    || DB::table('project_head_subheads')->where('project_id',$project)->whereIn('id',$legs->pluck('project_head_subheads_id'))->count()!==2) {
                    $reason='source_or_leg_identity';
                } elseif ($legs->where('project_head_subheads_id',$bank->account_mapping_id)->count()!==1) {
                    $reason='bank_mapping';
                } elseif (Schema::hasTable('finance_posting_lines') && Schema::hasColumn('finance_posting_lines','legacy_ledger_id')
                    && DB::table('finance_posting_lines')->whereIn('legacy_ledger_id',$legs->pluck('id'))->exists()) {
                    $reason='typed_posting_requires_separate_reconciliation';
                } elseif ((int)$source->is_active!==1) {
                    $reason='inactive_or_pending_requires_separate_review';
                }
                if ($reason) { $blocked[]=['source_id'=>$id,'series'=>$series,'reason'=>$reason]; continue; }
                try {
                    BalancedBankVoucherIntegrity::assert($project,$series,$source,$a,$legs);
                    $already++; continue;
                } catch (\DomainException $e) {
                    if ($e->getMessage()!=='BANK_VOUCHER_DOUBLE_ENTRY_DIRECTION_INVALID') {
                        $blocked[]=['source_id'=>$id,'series'=>$series,'reason'=>$e->getMessage()]; continue;
                    }
                }
                $swapped=$legs->map(function($leg){$copy=clone $leg; foreach(FinancialAmountColumns::amounts('ledgers',true,FinancialAmountColumns::credit($leg,true),FinancialAmountColumns::debit($leg,true)) as $column=>$value)$copy->$column=$value; return $copy;});
                try { BalancedBankVoucherIntegrity::assert($project,$series,$source,$a,$swapped); }
                catch (\DomainException $e) { $blocked[]=['source_id'=>$id,'series'=>$series,'reason'=>$e->getMessage()]; continue; }
                foreach ($legs as $index=>$leg) {
                    $new=$swapped[$index];
                    $changes[]=['source_id'=>$id,'series'=>$series,'ledger_id'=>$leg->id,'mapping_id'=>$leg->project_head_subheads_id,
                        'before_debit'=>FinancialAmountColumns::debit($leg,true),'before_credit'=>FinancialAmountColumns::credit($leg,true),'after_debit'=>FinancialAmountColumns::debit($new,true),'after_credit'=>FinancialAmountColumns::credit($new,true)];
                }
            }
            if ($apply && $blocked) throw new \DomainException('Blocked records exist. Run preview and reconcile before applying.');
            if ($apply) {
                foreach ($changes as $row) {
                    DB::table('ledgers')->where('id',$row['ledger_id'])->update(FinancialAmountColumns::amounts('ledgers',true,$row['after_debit'],$row['after_credit']));
                }
                // The before/after list is retained in the operator's command output.
            }
        });
        $this->line(json_encode(['mode'=>$apply?'apply':'preview','project'=>$project,'already_correct'=>$already,'changes'=>$changes,'blocked'=>$blocked],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
        return $blocked ? self::FAILURE : self::SUCCESS;
    }
}
