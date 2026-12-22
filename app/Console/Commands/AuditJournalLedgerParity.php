<?php

namespace App\Console\Commands;

use App\Services\Finance\FinancialAmountColumns;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class AuditJournalLedgerParity extends Command
{
    protected $signature = 'finance:audit-jv-ledger-parity {--database= : Explicit DB name} {--id= : Optional journal_vouchers.id} {--limit=25 : Maximum detailed examples per category}';
    protected $description = 'Read-only account/amount multiset reconciliation of JV details against ledger legs, scoped by project and voucher number';

    public function handle(): int
    {
        $db = (string) DB::connection()->getDatabaseName();
        if ($this->option('database') !== $db || $db === '') {
            $this->error('Specify --database='.$db.' explicitly.');
            return self::INVALID;
        }
        $id = $this->option('id');
        if ($id !== null && (!ctype_digit((string)$id) || (int)$id < 1)) {
            $this->error('--id requires positive JV header ID');
            return self::INVALID;
        }
        $limit = max(1, min(500, (int) $this->option('limit')));
        $result = [
            'database' => $db,
            'mode' => 'read_only',
            'scope' => $id === null ? 'all_active_jv_headers' : 'jv_header_'.$id,
            'headers_checked' => 0, 'balanced_headers' => 0,
            'headers_with_missing_legs' => 0, 'headers_with_extra_legs' => 0,
            'missing_legs' => 0, 'extra_legs' => 0,
            'missing_debit_cents' => 0, 'missing_credit_cents' => 0,
            'extra_debit_cents' => 0, 'extra_credit_cents' => 0,
            'examples' => [], 'same_type_id_other_project' => []
        ];
        $headers = DB::table('journal_vouchers')
            ->where('type', 'JV')->whereNull('deleted_at')
            ->when($id !== null, fn ($q) => $q->where('id', (int) $id))
            ->orderBy('id')->get();
        foreach ($headers as $h) {
            $result['headers_checked']++;
            $details = DB::table('journal_voucher_details')->where('journal_voucher_id', $h->id)
                ->whereNull('deleted_at')->orderBy('id')
                ->get(['id','account_id','debit','credit','created_at']);
            $ledger = DB::table('ledgers as l')
                ->join('project_head_subheads as a', 'a.id', '=', 'l.project_head_subheads_id')
                ->where('a.project_id', $h->project_id)
                ->where('l.type', 'JV')->where('l.type_id', $h->id)
                    ->orderBy('l.id')
                ->get(['l.id','l.voucher_number','l.project_head_subheads_id',...FinancialAmountColumns::select('ledgers','l',true),'l.is_active','l.date','l.created_at']);
            if ($id !== null) {
                $other = DB::table('ledgers as l')
                    ->leftJoin('project_head_subheads as a', 'a.id', '=', 'l.project_head_subheads_id')
                    ->where('l.type', 'JV')->where('l.type_id', $h->id)
                    ->where(function ($q) use ($h) {
                        $q->where('a.project_id', '<>', $h->project_id)
                          ->orWhereNull('a.project_id');
                    })->orderBy('l.id')->limit(100)
                    ->get(['l.id', 'l.voucher_number', 'a.project_id',
                        'l.project_head_subheads_id',...FinancialAmountColumns::select('ledgers','l',true),
                        'l.date','l.created_at','l.detail','l.reference']);
                $result['same_type_id_other_project'] = $other->toArray();
            }
            $keys = [];
            foreach ($ledger as $row) {
                $key = $this->key($row->project_head_subheads_id, FinancialAmountColumns::debit($row,true), FinancialAmountColumns::credit($row,true));
                $keys[$key][] = $row;
            }
            $missing = []; $extra = []; $voucherNumberDifferences = [];
            foreach ($details as $d) {
                $key = $this->key($d->account_id, $d->debit, $d->credit);
                if (!empty($keys[$key])) {
                    $matchedRow = array_shift($keys[$key]);
                    if ((string)$matchedRow->voucher_number !== (string)$h->voucher_number) {
                        $voucherNumberDifferences[] = ['ledger_id' => $matchedRow->id,
                            'ledger_voucher_number' => $matchedRow->voucher_number];
                    }
                } else {
                    $missing[] = ['detail_id' => $d->id, 'account_id' => $d->account_id,
                        'debit' => $d->debit, 'credit' => $d->credit];
                    $result['missing_debit_cents'] += $this->cents($d->debit);
                    $result['missing_credit_cents'] += $this->cents($d->credit);
                }
            }
            foreach ($keys as $rows) {
                foreach ($rows as $row) {
                    $extra[] = ['ledger_id' => $row->id, 'account_id' => $row->project_head_subheads_id,
                        'debit' => FinancialAmountColumns::debit($row,true), 'credit' => FinancialAmountColumns::credit($row,true),
                        'is_active' => $row->is_active, 'date' => $row->date,
                        'created_at' => $row->created_at];
                    $result['extra_debit_cents'] += $this->cents(FinancialAmountColumns::debit($row,true));
                    $result['extra_credit_cents'] += $this->cents(FinancialAmountColumns::credit($row,true));
                }
            }
            if ($missing) $result['headers_with_missing_legs']++;
            if ($extra) $result['headers_with_extra_legs']++;
            if (!$missing && !$extra) $result['balanced_headers']++;
            $result['missing_legs'] += count($missing);
            $result['extra_legs'] += count($extra);
            if (($missing || $extra || ($id !== null && $voucherNumberDifferences)) && count($result['examples']) < $limit) {
                $result['examples'][] = ['jv_id' => $h->id,
                    'project_id' => $h->project_id, 'voucher_number' => $h->voucher_number,
                    'detail_count' => $details->count(), 'ledger_count' => $ledger->count(),
                    'missing' => $missing, 'extra' => $extra,
                    'voucher_number_differences' => $voucherNumberDifferences];
            }
        }
        // Cross-project rows with the same polymorphic type_id are NOT classified
        // as journal-owned extras: they may belong to stock/labour.
        $this->line(json_encode($result, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        return self::SUCCESS;
    }

    private function key($account, $debit, $credit): string
    {
        return (string)$account . ':' . $this->cents($debit) . ':' . $this->cents($credit);
    }

    private function cents($value): int
    {
        return (int) round((float)$value * 100);
    }
}
