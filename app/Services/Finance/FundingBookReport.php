<?php

namespace App\Services\Finance;

/** The input is the already authorized, active project ledger. Never infer
 * voucher counterparts from matching amounts, narration or polymorphic IDs. */
final class FundingBookReport
{
    public function build(array $rows, array $accountIds, ?string $from): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $key = $this->identity($row);
            if ($key !== null) $groups[$key][] = $row;
        }
        $rows = array_values(array_filter($rows, fn($row) => in_array((int)$row['project_head_subheads_id'], $accountIds, true)));
        usort($rows, fn($a,$b) => strcmp((string)$a['date'],(string)$b['date']) ?: strnatcmp((string)$a['id'],(string)$b['id']));
        $balance = 0;
        $opening = 0;
        $visible = [];
        foreach ($rows as $row) {
            $net = CanonicalLedgerProjection::net($row);
            $balance += $net;
            if ($from && substr((string)$row['date'],0,10) < $from) {
                $opening = $balance;
                continue;
            }
            $names = [];
            $allocation = $groups[$this->identity($row) ?? ''] ?? [$row];
            foreach ($allocation as $other) {
                if ((int)$other['project_head_subheads_id'] === (int)$row['project_head_subheads_id']) continue;
                $otherNet = CanonicalLedgerProjection::net($other);
                if (($net > 0 && $otherNet < 0) || ($net < 0 && $otherNet > 0)) {
                    $name = trim(($other['head_account_name'] ?? '').' / '.($other['subhead_account_name'] ?? ''), ' /');
                    if ($name !== '') $names[(int)$other['project_head_subheads_id']] = $name;
                }
            }
            $row['counter_account'] = implode(' | ', $names);
            $row['allocation'] = array_map(static fn($leg) => [
                'account' => trim(($leg['head_account_name'] ?? '').' / '.($leg['subhead_account_name'] ?? ''), ' /'),
                'debit' => $leg['debit'], 'credit' => $leg['credit'],
            ], $allocation);
            $row['balance_amount'] = $this->money($balance);
            $visible[] = $row;
        }
        return ['rows' => $visible, 'opening_balance' => $this->money($opening), 'closing_balance' => $this->money($balance)];
    }

    private function money(int $balance): string
    {
        return ($balance < 0 ? '-' : '').intdiv(abs($balance), 100).'.'.str_pad((string)(abs($balance)%100), 2, '0', STR_PAD_LEFT);
    }

    private function identity(array $row): ?string
    {
        if (!empty($row['posting_batch_id'])) return 'posting:'.(int)$row['posting_batch_id'];
        if (!empty($row['document_identity'])) return (string)$row['document_identity'];
        if (!empty($row['customer_ledger_id'])) return 'source:'.(int)$row['customer_ledger_id'].':'.($row['type'] ?? '');
        return null;
    }
}
