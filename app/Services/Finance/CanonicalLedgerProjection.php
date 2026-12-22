<?php

namespace App\Services\Finance;

use Illuminate\Support\Facades\Schema;

/** Accounting projection of physical ledger legs while the column rename is staged.
 * Native cash/bank/charge vouchers store credit in amount_in and debit in amount_out.
 * Typed mirrors, journal and the other current typed writers store the opposite.
 * The exact typed ledger FK takes precedence; never guess identity from type_id.
 */
final class CanonicalLedgerProjection
{
    public static function expressions(string $alias = 'ledgers'): array
    {
        if (!in_array($alias, ['ledgers', 'l'], true)) {
            throw new \InvalidArgumentException('INVALID_LEDGER_ALIAS');
        }
        $in = "$alias.amount_in";
        $out = "$alias.amount_out";
        $native = "$alias.type IN ('CCR','CDR','BOR','BOP','EC')";
        // Standard legacy CR/DR/CP use this same credit-first storage only
        // when the exact source owns a posted pair; retain the old projection
        // for unlinked historic one-sided rows until the migration audit.
        if (Schema::hasColumn('ledgers', 'customer_ledger_id')) {
            $native = "($native OR ($alias.type IN ('CR','DR','CP') AND $alias.customer_ledger_id IS NOT NULL AND (SELECT COUNT(*) FROM ledgers AS direction_pair WHERE direction_pair.customer_ledger_id = $alias.customer_ledger_id AND direction_pair.type = $alias.type AND direction_pair.is_active = 1) = 2))";
        }
        // A typed mirror is stored debit-first, including typed EC and bank legs.
        if (Schema::hasTable('finance_posting_lines') && Schema::hasColumn('finance_posting_lines', 'legacy_ledger_id')) {
            $native .= " AND NOT EXISTS (SELECT 1 FROM finance_posting_lines AS direction_line WHERE direction_line.legacy_ledger_id = $alias.id)";
        }
        // Dealer DR/CP/BOP payments are the explicitly debit-first exception in the
        // original bank writer. Identify the exact source's counterpart; do not
        // classify by account label or legacy polymorphic number.
        if (Schema::hasTable('dealers') && Schema::hasColumn('dealers', 'project_head_subhead_id')
            && Schema::hasColumn('ledgers', 'customer_ledger_id')) {
            $native .= " AND NOT ($alias.type IN ('BOP','DR','CP') AND EXISTS (SELECT 1 FROM ledgers AS direction_counter JOIN dealers AS direction_dealer ON direction_dealer.project_head_subhead_id = direction_counter.project_head_subheads_id JOIN project_head_subheads AS direction_account ON direction_account.project_id = direction_dealer.project_id WHERE direction_account.id = $alias.project_head_subheads_id AND direction_counter.customer_ledger_id = $alias.customer_ledger_id AND direction_counter.type = $alias.type))";
        }
        return [
            'debit' => "CASE WHEN $native THEN COALESCE($out,0) ELSE COALESCE($in,0) END",
            'credit' => "CASE WHEN $native THEN COALESCE($in,0) ELSE COALESCE($out,0) END",
        ];
    }

    /** Exact minor units, shared by balances, cash books and dashboard. */
    public static function cents(mixed $amount): int
    {
        $money = (new OriginalLedgerReport())->money($amount ?? '0');
        return (int) str_replace('.', '', $money);
    }

    public static function net(array $row): int
    {
        return self::cents($row['debit']) - self::cents($row['credit']);
    }
}
