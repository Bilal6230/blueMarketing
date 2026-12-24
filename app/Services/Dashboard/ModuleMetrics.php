<?php

namespace App\Services\Dashboard;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class ModuleMetrics
{
    public function monthlyRecovery(int $projectId, int $months = 12): array
    {
        if (!Schema::hasTable('customer_ledger')) return [];
        $start = now()->startOfMonth()->subMonths($months - 1);
        $totals = DB::table('customer_ledger')->where('project_id', $projectId)->where('is_active', 1)
            ->when(Schema::hasTable('booking_vouchers') && Schema::hasColumn('bookings','lifecycle_status'),fn($q)=>$q->whereNotExists(fn($sub)=>$sub->selectRaw('1')->from('booking_vouchers as v')->join('bookings as b','b.id','=','v.booking_id')->whereColumn('v.customer_ledger_id','customer_ledger.id')->whereNotNull('b.lifecycle_status')->where('b.lifecycle_status','<>','approved')))
            ->where('transaction_type','PPR')->where(fn($q)=>$q->where(fn($cash)=>$cash->where('payment_type',1)->whereNull('passing_status'))->orWhere(fn($bank)=>$bank->whereIn('payment_type',[2,3])->where('passing_status',1)))
            ->whereDate('date', '>=', $start->toDateString())->select('date')->selectRaw(\App\Services\Finance\FinancialAmountColumns::columns('customer_ledger',true)['credit'].' AS credit')->get()
            ->groupBy(fn ($row) => Carbon::parse($row->date)->format('Y-m'))
            ->map(fn ($rows) => (float) $rows->sum('credit'));
        return collect(range(0, $months - 1))->map(function (int $offset) use ($start, $totals): array {
            $month = $start->copy()->addMonths($offset);
            return ['key' => $month->format('Y-m'), 'label' => $month->format('M y'),
                'value' => (float) ($totals[$month->format('Y-m')] ?? 0)];
        })->all();
    }

    public function finance(int $projectId, float $cashBalance = 0, float $bankBalance = 0): array
    {
        $cash = DB::table('project_cash_accounts')->where('project_id', $projectId)->pluck('account_mapping_id')->all();
        $bank = DB::table('project_bank_accounts')->where('project_id', $projectId)->pluck('account_mapping_id')->all();
        $mapping = new \App\Services\Finance\FinancialAccountMapping();
        $receivableHeads = [];
        foreach (['booking.receivable', 'extra_charge.receivable', 'service.receivable'] as $key) {
            $id = $mapping->values($projectId)[$key] ?? null;
            if ($id) $receivableHeads[] = DB::table('project_head_subheads')->where('project_id', $projectId)->where('id', $id)->value('head_accounting_id');
        }
        $today = now()->toDateString();
        $reader = new \App\Services\Finance\UnifiedNormalLedgerReport();
        if ($reader->available()) {
            $rows = $reader->rows($projectId, null, $today, false);
        } else {
            [$debit, $credit] = array_values(\App\Services\Finance\CanonicalLedgerProjection::expressions('l'));
            $rows = DB::table('ledgers as l')->join('project_head_subheads as a', 'a.id', '=', 'l.project_head_subheads_id')
                ->join('head_accountings as h', 'h.id', '=', 'a.head_accounting_id')
                ->where('a.project_id', $projectId)->where('l.is_active', 1)->whereDate('l.date', '<=', $today)
                ->select('l.project_head_subheads_id', 'l.date', 'a.head_accounting_id', 'h.acct_type', 'h.name as head_account_name')
                ->selectRaw("$debit AS debit, $credit AS credit")->get()
                ->map(fn ($row) => (array) $row)->all();
        }
        return $this->financeFromRows($rows, $cash, $bank, array_filter($receivableHeads), $today);
    }

    public function financeFromRows(array $rows, array $cash, array $bank, array $receivableHeads, string $today): array
    {
        $cash = array_map('intval', $cash);
        $bank = array_map('intval', $bank);
        $receivableHeads = array_map('intval', $receivableHeads);
        $result = array_fill_keys(['cash_balance','bank_balance','receivables','payables','cash_receipts','cash_payments','bank_receipts','bank_payments'], 0);
        $accounts = [];
        foreach ($rows as $row) {
            $date = substr((string) $row['date'], 0, 10);
            if ($date > $today) continue;
            $id = (int) $row['project_head_subheads_id'];
            $in = \App\Services\Finance\CanonicalLedgerProjection::cents($row['debit']);
            $out = \App\Services\Finance\CanonicalLedgerProjection::cents($row['credit']);
            $kind = in_array($id, $cash, true) ? 'cash' : (in_array($id, $bank, true) ? 'bank' : null);
            if ($kind) {
                $result[$kind.'_balance'] += $in - $out;
                if ($date === $today) {
                    $result[$kind.'_receipts'] += $in;
                    $result[$kind.'_payments'] += $out;
                }
                continue;
            }
            $accounts[$id] ??= ['balance' => 0, 'receivable' => in_array((int) $row['head_accounting_id'], $receivableHeads, true) || (int) ($row['acct_type'] ?? 0) === 3,
                'payable' => (bool) preg_match('/supplier|labour|payable/i', (string) ($row['head_account_name'] ?? ''))];
            $accounts[$id]['balance'] += $in - $out;
        }
        foreach ($accounts as $account) {
            if ($account['receivable']) $result['receivables'] += max(0, $account['balance']);
            if ($account['payable'] || $account['receivable']) $result['payables'] += max(0, -$account['balance']);
        }
        return array_map(fn ($cents) => $cents / 100, $result);
    }

    public function plots(int $projectId): array
    {
        $base = DB::table('plots')->whereNull('deleted_at')->where('project_id', $projectId)->where('is_active', 1);
        $total = (clone $base)->count();
        $sold = (clone $base)->where('sold', 1)->count();
        $hold = (clone $base)->where('sold', 0)->whereExists(fn ($q) => $q->selectRaw('1')->from('hold_plots')
            ->whereColumn('hold_plots.plot_id', 'plots.id')->whereNull('hold_plots.deleted_at'))->count();
        $booked = Schema::hasTable('bookings') ? DB::table('bookings as b')->join('plots as p', 'p.id', '=', 'b.plot_id')
            ->where('p.project_id', $projectId)->where('p.sold', 0)->where('b.cancel_status', '0')
            ->where('b.project_id',$projectId)->whereNull('b.deleted_at')->when(Schema::hasColumn('bookings','lifecycle_status'),fn($q)=>$q->where(fn($life)=>$life->whereNull('b.lifecycle_status')->orWhere('b.lifecycle_status','approved')))
            ->distinct()->count('b.plot_id') : 0;
        $cancelled = Schema::hasTable('bookings') ? DB::table('bookings as b')->join('plots as p', 'p.id', '=', 'b.plot_id')
            ->where('p.project_id', $projectId)->where('b.cancel_status', '1')
            ->where('b.project_id',$projectId)->whereNull('b.deleted_at')->when(Schema::hasColumn('bookings','lifecycle_status'),fn($q)=>$q->where(fn($life)=>$life->whereNull('b.lifecycle_status')->orWhere('b.lifecycle_status','approved')))
            ->distinct()->count('b.plot_id') : 0;
        return ['total' => $total, 'sold' => $sold, 'hold' => $hold, 'booked' => $booked,
            'cancelled' => $cancelled, 'available' => max(0, $total - $sold - $hold - $booked)];
    }

    public function stock(int $projectId): array
    {
        if (!Schema::hasTable('stock_items') || !Schema::hasTable('stock_project_item_balances') || !Schema::hasTable('stock_project_item_definitions')) {
            return ['items' => 0, 'quantity' => 0, 'value' => 0, 'inward' => 0, 'outward' => 0, 'by_unit' => []];
        }
        $today = now()->toDateString();
        $rows = (new \App\Services\Finance\StockQuantityReport())->rows($projectId, $today, $today);
        $groups = \App\Services\Finance\StockQuantityReport::byUnit($rows, ['available', 'purchase_qty', 'sale_qty']);
        return [
            'items' => count($rows),
            'quantity' => \App\Services\Finance\StockQuantityReport::singleUnitTotal($groups, 'available'),
            'value' => (float) collect($rows)->sum('value_minor') / 100,
            'inward' => \App\Services\Finance\StockQuantityReport::singleUnitTotal($groups, 'purchase_qty'),
            'outward' => \App\Services\Finance\StockQuantityReport::singleUnitTotal($groups, 'sale_qty'),
            'by_unit' => $groups,
        ];
    }

    public function labour(int $projectId): array
    {
        if (!Schema::hasTable('labours') || !Schema::hasTable('labour_attendances')) {
            return ['active' => 0, 'present' => 0, 'pending_bills' => 0, 'payable' => 0, 'cost' => 0];
        }
        $attendance = DB::table('labour_attendances')->where('project_id', $projectId);
        // Labour identities are global; count explicit project memberships,
        // including newly assigned workers who have no attendance yet.
        $labours = DB::table('labours');
        if (Schema::hasColumn('labours', 'deleted_at')) {
            $labours->whereNull('labours.deleted_at');
        }
        if (Schema::hasColumn('labours', 'status')) {
            $labours->where('labours.status', 'active');
        }
        if (Schema::hasTable('labour_project_assignments')) {
            $labours->whereExists(function ($query) use ($projectId): void {
                $query->selectRaw('1')->from('labour_project_assignments as assignment')
                    ->whereColumn('assignment.labour_id', 'labours.id')
                    ->where('assignment.project_id', $projectId);
            });
        } elseif (Schema::hasColumn('labours', 'project_id')) {
            $labours->where('labours.project_id', $projectId);
        } else {
            $labours->whereExists(function ($query) use ($projectId): void {
                $query->selectRaw('1')
                    ->from('labour_attendances as la')
                    ->whereColumn('la.labour_id', 'labours.id')
                    ->where('la.project_id', $projectId);
            });
        }
        return [
            'active' => $labours->count(),
            'present' => (clone $attendance)->whereDate('date', now())->where('status', 'present')->count(),
            'pending_bills' => (clone $attendance)->where('voucher_status', 'notcreated')->count(),
            'payable' => (float) (clone $attendance)->where('paid_status', 'unpaid')->sum('amount'),
            'cost' => (float) (clone $attendance)->sum('amount'),
        ];
    }

    public function approvals(int $projectId): array
    {
        if (!Schema::hasTable('pending_updates')) {
            return ['finance' => 0, 'leads' => 0, 'sales' => 0, 'commission' => 0, 'total' => 0];
        }
        $finance = DB::table('pending_updates as p')->where('p.status', 'pending')->where(function ($q) use ($projectId) {
            $q->where(function ($x) use ($projectId) {
                $x->where('p.table_name', 'ledgers')->whereExists(fn ($s) => $s->selectRaw('1')->from('ledgers as l')
                    ->join('project_head_subheads as a', 'a.id', '=', 'l.project_head_subheads_id')
                    ->whereColumn('l.id', 'p.record_id')->where('a.project_id', $projectId));
            })->orWhere(function ($x) use ($projectId) {
                $x->where('p.table_name', 'draft_ledgers')->whereExists(fn ($s) => $s->selectRaw('1')->from('draft_ledgers as d')
                    ->whereColumn('d.id', 'p.record_id')->where('d.project_id', $projectId));
            });
        })->count();
        $leads = DB::table('pending_updates as p')->where('p.status', 'pending')->where('p.table_name', 'leads')
            ->whereExists(fn ($s) => $s->selectRaw('1')->from('leads')->whereColumn('leads.id', 'p.record_id')->where('leads.project_id', $projectId))->count();
        $sales = DB::table('pending_updates as p')->where('p.status', 'pending')->where('p.table_name', 'customer_ledger')
            ->whereExists(fn ($s) => $s->selectRaw('1')->from('customer_ledger as c')->whereColumn('c.id', 'p.record_id')->where('c.project_id', $projectId))->count();
        $commission = Schema::hasTable('commision_vouchers') ? DB::table('commision_vouchers')->whereNull('deleted_at')
            ->where('project_id', $projectId)->where('status', 'pending')->count() : 0;
        return compact('finance', 'leads', 'sales', 'commission') + ['total' => $finance + $leads + $sales + $commission];
    }

    public function attendance(int $projectId): array
    {
        $total = DB::table('users')->where('project_id', $projectId)->where('status_id', 1)->whereNull('deleted_at')->count();
        $today = DB::table('punches')->where('project_id', $projectId)->whereDate('punch_in', now()->toDateString());
        $present = (clone $today)->distinct()->count('user_id');
        $missingPunchOut = (clone $today)->whereNull('punch_out')->count();
        $lateArrival = (clone $today)->whereTime('punch_in', '>', config('app.attendance_start_time', '09:00:00'))
            ->distinct()->count('user_id');
        return ['total' => $total, 'present' => $present, 'absent' => max(0, $total - $present),
            'missing_punch' => $missingPunchOut, 'late_arrival' => $lateArrival];
    }

    public function paymentInstruments(int $projectId): array
    {
        // Current management records are authoritative when their tables exist;
        // counting their linked customer-ledger vouchers again duplicates sources.
        if (Schema::hasTable('finance_cheque_intakes') && Schema::hasTable('finance_online_intakes')) {
            $cheques=DB::table('finance_cheque_intakes')->where('project_id',$projectId);
            $online=DB::table('finance_online_intakes')->where('project_id',$projectId);
            $today=now()->toDateString();
            $clearedToday=0;
            if (Schema::hasTable('finance_cheque_intake_actions')) {
                $clearedToday=DB::table('finance_cheque_intake_actions as event')
                    ->join('finance_cheque_intakes as cheque','cheque.id','=','event.cheque_intake_id')
                    ->where('cheque.project_id',$projectId)->where('event.project_id',$projectId)->where('cheque.status','cleared')
                    ->where('event.action','cleared')->whereDate('event.action_date',$today)
                    ->distinct()->count('cheque.id');
            }
            return ['cheques'=>[
                'total'=>(clone $cheques)->count(),
                'pending'=>(clone $cheques)->whereIn('status',['received','pending_clearing'])->count(),
                'passed'=>(clone $cheques)->where('status','cleared')->count(),
                'memo'=>(clone $cheques)->whereIn('status',['returned','rejected'])->count(),
                'received_today'=>(clone $cheques)->whereDate('received_date',$today)->count(),
                'cleared_today'=>$clearedToday,
                'processed'=>(clone $cheques)->whereIn('status',['cleared','returned','rejected','cancelled'])->count(),
            ],'online'=>[
                'total'=>(clone $online)->count(),
                'pending'=>(clone $online)->where('status','pending')->count(),
                'passed'=>(clone $online)->where('status','confirmed')->count(),
            ]];
        }
        if (!Schema::hasTable('customer_ledger')) {
            return ['cheques' => [], 'online' => []];
        }
        $base = DB::table('customer_ledger')->where('project_id', $projectId)->where('is_active', 1)
            ->whereIn('transaction_type', ['CR', 'PPR']);
        $counts = function (int $paymentType) use ($base): array {
            $q = (clone $base)->where('payment_type', $paymentType);
            $byStatus = (clone $q)->selectRaw('passing_status, COUNT(*) total')->groupBy('passing_status')
                ->pluck('total', 'passing_status');
            return [
                'total' => (clone $q)->count(), 'pending' => (int) ($byStatus[0] ?? 0),
                'passed' => (int) ($byStatus[1] ?? 0), 'memo' => (int) ($byStatus[2] ?? 0),
                'cancelled' => (int) ($byStatus[3] ?? 0), 'returned' => (int) ($byStatus[4] ?? 0),
                'received_today' => (clone $q)->whereDate('date', now()->toDateString())->count(),
                'cleared_today' => (clone $q)->where('passing_status', 1)->whereDate('bank_post_at', now()->toDateString())->count(),
                'processed' => (clone $q)->whereIn('passing_status', [1, 2, 3, 4])->count(),
            ];
        };
        return ['cheques' => $counts(3), 'online' => $counts(2)];
    }

    public function employeeTasks(int $projectId, ?int $employeeId = null): array
    {
        if (!Schema::hasTable('employee_tasks')) return ['metrics'=>array_fill_keys(['total','new','pending','in_progress','completed','due_today','overdue','rework','cancelled'],0),'performance'=>[]];
        $q = DB::table('employee_tasks as et')->whereNull('et.deleted_at')->where('et.project_id',$projectId)
            ->when($employeeId, function ($x) use ($employeeId) {
                $x->where(function ($assigned) use ($employeeId) {
                    $assigned->where('et.assigned_to', $employeeId);
                    if (Schema::hasColumn('employee_tasks','employee_profile_id') && Schema::hasTable('employee_profiles')) {
                        $assigned->orWhereExists(fn ($staff) => $staff->selectRaw('1')->from('employee_profiles as ep')
                            ->whereColumn('ep.id', 'et.employee_profile_id')->where('ep.user_id', $employeeId));
                    }
                });
            });
        $metrics = [
            'total'=>(clone $q)->count(), 'new'=>(clone $q)->where('status','new')->count(),
            'pending'=>(clone $q)->whereIn('status', \App\Models\EmployeeTask::PENDING_STATES)->count(), 'in_progress'=>(clone $q)->where('status','in_progress')->count(),
            'completed'=>(clone $q)->where('status','completed')->count(), 'due_today'=>(clone $q)->whereNotIn('status',['completed','cancelled'])->whereDate('due_date',now())->count(),
            'overdue'=>(clone $q)->whereNotIn('status',['completed','cancelled'])->whereDate('due_date','<',now())->count(),
            'rework'=>(clone $q)->where('status','rework')->count(), 'cancelled'=>(clone $q)->where('status','cancelled')->count(),
        ];
        $performance = (clone $q)->join('users','users.id','=','et.assigned_to')
            ->groupBy('users.id','users.name')->orderByDesc(DB::raw("SUM(status='completed')"))->limit(10)
            ->get(['users.name', DB::raw('COUNT(*) assigned'),
                DB::raw("SUM(status='completed') completed"), DB::raw("SUM(status IN ('new','pending')) pending"),
                DB::raw("SUM(status='in_progress') in_progress"),
                DB::raw("SUM(status NOT IN ('completed','cancelled') AND due_date < CURRENT_DATE) overdue"),
                DB::raw("SUM(status='completed' AND due_date IS NOT NULL AND completed_at <= CONCAT(due_date,' 23:59:59')) on_time")])
            ->map(fn($r)=>['employee'=>$r->name,'assigned'=>(int)$r->assigned,'completed'=>(int)$r->completed,
                'pending'=>(int)$r->pending,'in_progress'=>(int)$r->in_progress,'overdue'=>(int)$r->overdue,
                'on_time'=>(int)$r->on_time,'completion_rate'=>$r->assigned?round($r->completed/$r->assigned*100,1):0])->all();
        return compact('metrics','performance');
    }
}
