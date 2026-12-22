<?php

namespace App\Services\Finance;

use Illuminate\Support\Facades\{DB, Schema};

/** Active, project-owned, exact account balances, with typed mirrors counted once. */
final class CanonicalAccountBalances
{
    public function totals(int $projectId,array $accountIds,string $through): array
    {
        $ids = array_values(array_unique(array_map('intval',$accountIds)));
        $totals = array_fill_keys($ids,['debit'=>0,'credit'=>0]);
        if (!$ids) return $totals;
        if (Schema::hasTable('ledgers') && Schema::hasColumn('ledgers','amount_in')) {
            [$debit,$credit] = array_values(CanonicalLedgerProjection::expressions('l'));
            $rows = DB::table('ledgers as l')->join('project_head_subheads as a','a.id','=','l.project_head_subheads_id')
                ->where('a.project_id',$projectId)->whereIn('l.project_head_subheads_id',$ids)
                ->where('l.is_active',1)->whereDate('l.date','<=',$through)
                ->select('l.project_head_subheads_id')->selectRaw("$debit AS debit, $credit AS credit")->get();
            foreach ($rows as $row) {
                $id=(int)$row->project_head_subheads_id;
                $totals[$id]['debit']+=CanonicalLedgerProjection::cents($row->debit);
                $totals[$id]['credit']+=CanonicalLedgerProjection::cents($row->credit);
            }
        }
        if ((new UnifiedNormalLedgerReport())->available()) {
            foreach ((new PostingGateway())->postingLines($projectId,null,$through) as $row) {
                $id=(int)$row['project_head_subhead_id'];
                if ($row['legacy_ledger_id']!==null || !isset($totals[$id])) continue;
                $totals[$id]['debit']+=CanonicalLedgerProjection::cents($row['debit']);
                $totals[$id]['credit']+=CanonicalLedgerProjection::cents($row['credit']);
            }
        }
        return $totals;
    }

    public function attachTo(\Illuminate\Support\Collection $accounts,int $projectId,string $through): \Illuminate\Support\Collection
    {
        $totals=$this->totals($projectId,$accounts->pluck('id')->all(),$through);
        return $accounts->map(function ($item) use ($totals) {
            $amounts=$totals[(int)$item->id];
            $item->total_debit=self::money($amounts['debit']);
            $item->total_credit=self::money($amounts['credit']);
            $balance=$amounts['debit']-$amounts['credit'];
            $item->balance=self::money($balance);
            $item->balance_display=self::display($balance);
            return $item;
        });
    }

    public function available(int $projectId,int $accountId,string $through): int
    {
        $row=$this->totals($projectId,[$accountId],$through)[$accountId];
        return $row['debit']-$row['credit'];
    }

    public function assertSufficient(int $projectId,int $accountId,string $date,int $amount,string $label): void
    {
        $balance=min($this->available($projectId,$accountId,$date),$this->available($projectId,$accountId,now()->toDateString()));
        if ($amount>$balance) throw new \DomainException('Insufficient '.$label.' Balance. Available: Rs. '.self::money(max(0,$balance)));
    }

    public static function money(int $cents): string
    {
        return ($cents<0?'-':'').intdiv(abs($cents),100).'.'.str_pad((string)(abs($cents)%100),2,'0',STR_PAD_LEFT);
    }

    public static function display(int $cents): string
    {
        return self::money(abs($cents)).($cents<0?' Cr':($cents>0?' Dr':''));
    }
}
