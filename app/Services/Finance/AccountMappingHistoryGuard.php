<?php

namespace App\Services\Finance;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class AccountMappingHistoryGuard
{
    public function assertNoFinancialHistory(int $id): void
    {
        foreach ([
            'ledgers' => 'project_head_subheads_id',
            'draft_ledgers' => 'project_head_subheads_id',
            'journal_voucher_details' => 'account_id',
            'commision_voucher_details' => 'account_id',
            'finance_posting_lines' => 'project_head_subhead_id',
        ] as $table => $column) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column)
                && DB::table($table)->where($column, $id)->exists()) {
                throw new \DomainException('ACCOUNT_MAPPING_HAS_HISTORY');
            }
        }
    }

    /** Protect exact configured generic pairs, not arbitrary mappings of default masters. */
    public function assertNotDefaultMapping(int $id): void
    {
        $mapping = DB::table('project_head_subheads as mapping')
            ->join('head_accountings as head', 'head.id', '=', 'mapping.head_accounting_id')
            ->join('subhead_accountings as child', 'child.id', '=', 'mapping.subhead_accounting_id')
            ->where('mapping.id', $id)->whereNull('mapping.plot_id')->whereNull('mapping.customer_id')
            ->first(['head.default_code as head_code', 'child.default_code as child_code']);

        if (!$mapping) return;

        $pairs = [];
        foreach (config('default_chart_of_accounts.heads', []) as $row) {
            foreach ($row['children'] ?? [] as $child) {
                $pairs[] = [$row['name'], $child];
            }
        }
        foreach (config('default_chart_of_accounts.system_accounts', []) as $row) {
            $pairs[] = [$row['head'], $row['child']];
        }
        foreach ($pairs as [$head, $child]) {
            if ($mapping->head_code === DefaultChartOfAccountsService::defaultCode('head', $head)
                && $mapping->child_code === DefaultChartOfAccountsService::defaultCode('child', $child)) {
                throw new \DomainException('DEFAULT_ACCOUNT_MAPPING_PROTECTED');
            }
        }
    }

    public function assertUnused(int $id): void
    {
        $this->assertNotDefaultMapping($id);
        $this->assertNoFinancialHistory($id);

        foreach ([
            'sites' => 'project_head_subhead_id',
            'stock_party_project_accounts' => 'project_head_subhead_id',
            'project_bank_accounts' => 'account_mapping_id',
            'contractors' => 'project_head_subhead_id',
            'stock_party_project_account_audits' => 'previous_account_id',
        ] as $table => $column) {
            // Include archived and configuration references: account identity
            // is still needed by history, reports, and future audit review.
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column)
                && DB::table($table)->where($column, $id)->exists()) {
                throw new \DomainException('ACCOUNT_MAPPING_HAS_HISTORY');
            }
        }

        if (Schema::hasTable('stock_party_project_account_audits')
            && Schema::hasColumn('stock_party_project_account_audits', 'new_account_id')
            && DB::table('stock_party_project_account_audits')->where('new_account_id', $id)->exists()) {
            throw new \DomainException('ACCOUNT_MAPPING_HAS_HISTORY');
        }
    }
}
