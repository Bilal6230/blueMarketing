<?php

namespace App\Services\Finance;

use App\Models\ProjectHeadSubhead;
use Illuminate\Support\Facades\DB;

final class ExtraChargeAccounts
{
    public function settlementAccount(int $projectId, string $kind): int
    {
        if (!in_array($kind, ['Cash', 'Bank'], true) ||
            DB::transactionLevel() < 1 ||
            !DB::table('projects')->where('id', $projectId)->lockForUpdate()->exists()) {
            throw new \DomainException('EC_SETTLEMENT_ACCOUNT_SCOPE_INVALID');
        }
        return app(FinancialAccountMapping::class)->resolve($projectId, $kind === 'Cash' ? 'extra_charge.cash' : 'extra_charge.bank');
    }

    public function forProject(int $projectId, int $customerId, int $plotId): array
    {
        if (DB::transactionLevel() < 1 || !DB::table('projects')->where('id', $projectId)->lockForUpdate()->exists()) {
            throw new \DomainException('EC_PROJECT_ACCOUNT_TRANSACTION_REQUIRED');
        }
        $resolver = app(FinancialAccountMapping::class);
        $anchor = $resolver->options($projectId)->whereKey($resolver->resolve($projectId,'extra_charge.receivable'))->firstOrFail();
        $income = $resolver->resolve($projectId,'extra_charge.income');
        $mapping = ProjectHeadSubhead::firstOrCreate([
            'project_id' => $projectId,
            'head_accounting_id' => $anchor->head_accounting_id,
            'subhead_accounting_id' => $anchor->subhead_accounting_id,
            'plot_id' => $plotId,
            'customer_id' => $customerId,
        ]);
        abort_unless(ProjectHeadSubhead::availableForPosting()->whereKey($mapping->id)->exists(),409,'Extra Charges Customer Receivable Account is inactive. Check System Settings > Financial Account Mapping.');
        if ((int)$mapping->id === $income) throw new \DomainException('EC_ACCOUNT_SIDES_NOT_DISTINCT');
        return ['debit_account_id'=>(int)$mapping->id,'credit_account_id'=>$income];
    }
}
