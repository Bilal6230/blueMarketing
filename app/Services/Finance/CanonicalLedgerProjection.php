<?php

namespace App\Services\Finance;

use Illuminate\Support\Facades\Schema;

/** Accounting projection of physical ledger legs while the column rename is staged.
 * Native cash/bank/charge vouchers use the historical credit-first layout.
 * Original PPR also has a credit-first receivable leg. Typed mirrors, journal
 * and debit-first writers use the opposite.
 * The exact typed ledger FK takes precedence; never guess identity from type_id.
 */
final class CanonicalLedgerProjection
{
    public static function expressions(string $alias = 'ledgers'): array
    {
        if (!in_array($alias, ['ledgers', 'l', 'linked', 'ledger'], true)) {
            throw new \InvalidArgumentException('INVALID_LEDGER_ALIAS');
        }
        $columns=FinancialAmountColumns::columns('ledgers',true);
        $in="$alias.{$columns['debit']}";
        $out="$alias.{$columns['credit']}";
        // Physical canonical columns are identical across source families.
        // The legacy projection must NOT swap a canonical ledger again.
        if ($columns['debit']==='debit') return ['debit'=>"COALESCE($in,0)",'credit'=>"COALESCE($out,0)"];
        $native = "$alias.type IN ('CCR','CDR','BOR','BOP','EC','PPR')";
        // Standard legacy CR/DR/CP use this same credit-first storage only
        // when the exact source owns a posted pair; retain the old projection
        // for unlinked historic one-sided rows until the migration audit.
        if (Schema::hasColumn('ledgers', 'customer_ledger_id')) {
            $native = "($native OR ($alias.type IN ('CR','DR','CP') AND $alias.customer_ledger_id IS NOT NULL AND (SELECT COUNT(*) FROM ledgers AS direction_pair WHERE direction_pair.customer_ledger_id = $alias.customer_ledger_id AND direction_pair.type = $alias.type AND direction_pair.is_active = $alias.is_active) = 2))";
        }
        // Legacy unposted sale journals were written credit-first; exact
        // detail/header identity and pending status distinguish them from typed sales.
        if(Schema::hasColumn('ledgers','journal_voucher_detail_id') && Schema::hasTable('journal_voucher_details')
            && Schema::hasColumn('journal_voucher_details','journal_voucher_id') && Schema::hasTable('journal_vouchers')
            && Schema::hasColumn('journal_vouchers','status') && Schema::hasColumn('journal_vouchers','type')){
            $native="($native OR ($alias.type='SV' AND EXISTS (SELECT 1 FROM journal_voucher_details AS direction_detail JOIN journal_vouchers AS direction_header ON direction_header.id=direction_detail.journal_voucher_id WHERE direction_detail.id=$alias.journal_voucher_detail_id AND direction_header.type='SV' AND direction_header.status='pending')))";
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

    /** Exact attached physical ledger, projected using the same rule as reports. */
    public static function readById(int $id): array
    {
        $direction=self::expressions('ledgers');
        $row=\Illuminate\Support\Facades\DB::table('ledgers')->where('id',$id)
            ->selectRaw("{$direction['debit']} AS debit, {$direction['credit']} AS credit")->first();
        if(!$row) throw new \DomainException('LEDGER_PROJECTION_SOURCE_MISSING');
        return ['debit'=>$row->debit,'credit'=>$row->credit];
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
