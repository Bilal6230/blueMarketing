<?php

namespace App\Services\Correspondence;

use DateTimeImmutable;
use DomainException;

/** Pure calculation only. Inputs must come from verified, booking-scoped evidence. */
final class NoticeBalanceCalculator
{
    private function date(string $value): DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if (!$date || $date->format('Y-m-d') !== $value) {
            throw new DomainException('NOTICE_INVALID_DATE');
        }
        return $date;
    }

    private function cents(mixed $value): int
    {
        if (!is_string($value) && !is_int($value)) {
            throw new DomainException('NOTICE_INVALID_MONEY');
        }
        if (!preg_match('/^(0|[1-9][0-9]{0,11})(?:\.([0-9]{1,2}))?$/D', (string) $value, $m)) {
            throw new DomainException('NOTICE_INVALID_MONEY');
        }
        return (int) $m[1] * 100 + (int) str_pad($m[2] ?? '', 2, '0');
    }

    /**
     * Schedule: id, due_date, amount. Receipts: id, amount, effective_date,
     * state (verified/pending/rejected/reversed/unresolved). Charges: id,
     * kind (fine/other), charged, paid; already net of verified reversals.
     * This is a current snapshot, not a historical approval reconstruction.
     */
    public function calculate(string $sale, array $schedule, array $receipts, array $charges, string $today, int $upcomingDays = 7, string $transferredCredit = '0.00'): array
    {
        $asOf = $this->date($today);
        if ($upcomingDays < 1 || $upcomingDays > 365) {
            throw new DomainException('NOTICE_INVALID_WINDOW');
        }
        $total = $this->cents($sale);
        $paid = $pending = $scheduled = $due = $short = $upcoming = 0;
        $seen = [];
        foreach ($receipts as $r) {
            if (isset($seen[$r['id']])) throw new DomainException('NOTICE_DUPLICATE_RECEIPT');
            $seen[$r['id']] = true;
            $amount = $this->cents($r['amount']);
            if (!in_array($r['state'], ['verified','pending','rejected','reversed'], true)) {
                throw new DomainException('NOTICE_UNRESOLVED_RECEIPT');
            }
            if ($this->date($r['effective_date']) > $asOf) continue;
            if ($r['state'] === 'verified') $paid += $amount;
            if ($r['state'] === 'pending') $pending += $amount;
        }
        usort($schedule, fn ($a, $b) => [$a['due_date'], $a['id']] <=> [$b['due_date'], $b['id']]);
        $shift = $this->cents($transferredCredit);
        $credit = $paid + $shift;
        $oldest = null;
        $next = null;
        $nextDue = null;
        $seen = [];
        foreach ($schedule as $row) {
            if (isset($seen[$row['id']])) throw new DomainException('NOTICE_DUPLICATE_INSTALLMENT');
            $seen[$row['id']] = true;
            $date = $this->date($row['due_date']);
            $amount = $this->cents($row['amount']);
            $scheduled += $amount;
            $allocated = min($credit, $amount);
            $credit -= $allocated;
            $remaining = $amount - $allocated;
            if ($date > $asOf && $remaining > 0 && $nextDue === null) $nextDue = $date;
            if ($date <= $asOf) {
                $due += $amount;
                $short += $remaining;
                if ($remaining > 0 && $oldest === null) $oldest = $date;
            } elseif ($date <= $asOf->modify('+'.$upcomingDays.' days')) {
                $upcoming += $remaining;
                if ($remaining > 0 && $next === null) $next = $date;
            }
        }
        if ($scheduled !== $total) throw new DomainException('NOTICE_SCHEDULE_TOTAL_MISMATCH');
        $fine = $finePaid = $other = $otherPaid = 0;
        $seen = [];
        foreach ($charges as $row) {
            if (isset($seen[$row['id']])) throw new DomainException('NOTICE_DUPLICATE_CHARGE');
            $seen[$row['id']] = true;
            $charged = $this->cents($row['charged']);
            $settled = $this->cents($row['paid']);
            if ($settled > $charged) throw new DomainException('NOTICE_CHARGE_OVERPAID');
            if ($row['kind'] === 'fine') { $fine += $charged; $finePaid += $settled; }
            elseif ($row['kind'] === 'other') { $other += $charged; $otherPaid += $settled; }
            else throw new DomainException('NOTICE_UNCLASSIFIED_CHARGE');
        }
        return [
            'sale_cents'=>$total, 'paid_cents'=>$paid, 'transferred_credit_cents'=>$shift, 'pending_cents'=>$pending,
            'due_cents'=>$due, 'short_cents'=>$short,
            'remaining_cents'=>max(0,$total-$paid-$shift), 'advance_cents'=>max(0,$paid+$shift-$total),
            'next_due_date'=>$nextDue?->format('Y-m-d'), 'upcoming_cents'=>$upcoming, 'next_unpaid_date'=>$next?->format('Y-m-d'), 'oldest_unpaid_date'=>$oldest?->format('Y-m-d'),
            'overdue_days'=>$oldest ? (int) $oldest->diff($asOf)->days : 0,
            'fine_cents'=>$fine, 'fine_paid_cents'=>$finePaid,
            'fine_outstanding_cents'=>$fine-$finePaid,
            'other_outstanding_cents'=>$other-$otherPaid,
            'combined_due_cents'=>$short+$fine-$finePaid+$other-$otherPaid,
        ];
    }
}
