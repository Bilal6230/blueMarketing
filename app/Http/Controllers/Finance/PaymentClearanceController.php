<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\CustomerLedger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class PaymentClearanceController extends Controller
{
    private function readableSources(): array
    {
        $user = request()->user();
        $types = [];
        if ($user?->can('finance cr view')) $types[] = 'CR';
        if ($user?->can('finance ppr view') || $user?->can('finance plot-receipt view')) $types[] = 'PPR';
        abort_if($types === [], 403);
        return $types;
    }

    public function index()
    {
        $this->readableSources();

        return view('admin.finance.payment_clearance.index', [
            'title' => 'Payment Clearance Register',
            'dataRoute' => route('finance.payment_clearance.data'),
        ]);
    }

    public function data(Request $request)
    {
        $selectedProjectId = getSelectedTown();

        $query = CustomerLedger::with([
            'ledger.projectHeadSubhead.subheadAccounting:id,name',
            'customer_list:id,first_name,last_name',
            'plot_list:id,name,type',
            'project_list:id,project',
        ])
            ->where('project_id', $selectedProjectId)
            ->where('is_active', 1)
            ->whereIn('payment_type', [2, 3])
            ->whereIn('transaction_type', $this->readableSources())
            ->orderByDesc('id');

        $this->applyFilters($query, $request);

        $rows = $query->get()->map(function (CustomerLedger $customerLedger) {
            $amount = $this->resolveAmount($customerLedger);
            $statusMeta = $this->statusMeta($customerLedger->passing_status);
            $ledger = $customerLedger->ledger;

            return [
                'id' => $customerLedger->id,
                'date' => $customerLedger->date,
                'voucher_number' => $this->resolveVoucherNumber($customerLedger),
                'source' => $this->resolveSourceLabel($customerLedger),
                'customer' => trim(($customerLedger->customer_list?->first_name ?? '') . ' ' . ($customerLedger->customer_list?->last_name ?? '')),
                'plot' => $this->resolvePlotLabel($customerLedger),
                'payment_type' => getPaymentTypeDetails($customerLedger->payment_type)['name'] ?? 'Unknown',
                'payment_type_badge' => getPaymentTypeDetails($customerLedger->payment_type)['badge'] ?? 'badge-secondary',
                'bank' => $customerLedger->bank_id ? getBankNameById($customerLedger->bank_id) : '',
                't_number' => $customerLedger->t_number,
                'amount' => $amount,
                'passing_date' => $customerLedger->passing_date,
                'status' => $statusMeta['label'],
                'status_badge' => $statusMeta['badge'],
                'cleared_date' => $customerLedger->bank_post_at,
                'view_url' => $this->resolveViewUrl($customerLedger),
                'print_url' => $this->resolvePrintUrl($customerLedger),
                'ledger_exists' => (bool) $ledger,
            ];
        })->values();

        return response()->json([
            'status' => 'success',
            'cards' => $this->buildCards(clone $query),
            'data' => $rows,
        ]);
    }

    private function applyFilters(Builder $query, Request $request): void
    {
        $dates = $request->input('dates', []);
        foreach (['date' => 'date', 'passing_date' => 'passing_date', 'cleared_date' => 'bank_post_at'] as $key => $column) {
            $range = $dates[$key] ?? [];
            if (!empty($range['from'])) $query->whereDate($column, '>=', $range['from']);
            if (!empty($range['to'])) $query->whereDate($column, '<=', $range['to']);
        }

        $choice = function (string $key) use ($request): array {
            $values = $request->input('choices.' . $key, []);
            if (!is_array($values)) $values = [$values];
            return array_values($values);
        };
        $activeChoices = $request->input('active_choices', []);
        if (!is_array($activeChoices)) $activeChoices = [];

        $paymentTypes = array_values(array_intersect(array_map(static function ($value) {
            return match (strtolower(trim((string) $value))) {
                'online' => 2,
                'check', 'cheque' => 3,
                default => (int) $value,
            };
        }, $choice('payment_type')), [2, 3]));
        if ($paymentTypes) $query->whereIn('payment_type', $paymentTypes);
        elseif (in_array('payment_type', $activeChoices, true)) $query->whereRaw('1 = 0');

        $statuses = array_values(array_unique(array_filter(array_map(static function ($value) {
            return match (strtolower(trim((string) $value))) {
                'pending' => 0,
                'pass' => 1,
                'return' => 2,
                'cheque bounce', 'check bounce' => 3,
                default => is_numeric($value) ? (int) $value : -1,
            };
        }, $choice('status')), static fn ($status) => in_array($status, [0, 1, 2, 3], true))));
        if ($statuses) {
            $query->where(function (Builder $statusQuery) use ($statuses) {
                if (in_array(0, $statuses, true)) $statusQuery->whereNull('passing_status')->orWhere('passing_status', 0);
                $otherStatuses = array_values(array_diff($statuses, [0]));
                if ($otherStatuses) {
                    $method = in_array(0, $statuses, true) ? 'orWhereIn' : 'whereIn';
                    $statusQuery->{$method}('passing_status', $otherStatuses);
                }
            });
        } elseif (in_array('status', $activeChoices, true)) $query->whereRaw('1 = 0');

        $bankNames = collect(getPakistanBanks())->keyBy('name');
        $bankValues = $choice('bank');
        $bankIds = array_values(array_filter(array_map(static fn ($name) => $bankNames->get($name)['id'] ?? null, array_filter($bankValues, static fn ($name) => $name !== '' && $name !== null))));
        if ($bankIds || in_array('', $bankValues, true)) {
            $query->where(function (Builder $bankQuery) use ($bankIds, $bankValues) {
                if ($bankIds) $bankQuery->whereIn('bank_id', $bankIds);
                if (in_array('', $bankValues, true)) $bankQuery->orWhereNull('bank_id');
            });
        } elseif (in_array('bank', $activeChoices, true)) $query->whereRaw('1 = 0');

        $customerValues = $choice('customer');
        $customerNames = array_values(array_filter($customerValues, static fn ($name) => $name !== '' && $name !== null));
        if ($customerNames || in_array('', $customerValues, true)) {
            $query->where(function (Builder $customerFilter) use ($customerNames, $customerValues) {
                if ($customerNames) {
                    $customerFilter->whereHas('customer_list', function (Builder $customerQuery) use ($customerNames) {
                        $customerQuery->whereRaw("TRIM(CONCAT(COALESCE(first_name, ''), ' ', COALESCE(last_name, ''))) in (" . implode(',', array_fill(0, count($customerNames), '?')) . ')', $customerNames);
                    });
                }
                if (in_array('', $customerValues, true)) $customerFilter->orWhereDoesntHave('customer_list');
            });
        } elseif (in_array('customer', $activeChoices, true)) $query->whereRaw('1 = 0');

        $plotValues = $choice('plot');
        $plotNames = array_values(array_filter($plotValues, static fn ($name) => $name !== '' && $name !== null));
        if ($plotNames || in_array('', $plotValues, true)) {
            $query->where(function (Builder $plotFilter) use ($plotNames, $plotValues) {
                if ($plotNames) {
                    $plotFilter->whereHas('plot_list', function (Builder $plotQuery) use ($plotNames) {
                        $plotQuery->where(function (Builder $labelQuery) use ($plotNames) {
                            foreach ($plotNames as $name) {
                                $labelQuery->orWhereRaw("CONCAT(CASE WHEN type = 1 THEN 'R-' WHEN type = 2 THEN 'C-' ELSE '' END, name) = ?", [$name]);
                            }
                        });
                    });
                }
                if (in_array('', $plotValues, true)) $plotFilter->orWhereDoesntHave('plot_list');
            });
        } elseif (in_array('plot', $activeChoices, true)) $query->whereRaw('1 = 0');

        $sources = array_values(array_intersect(array_map(static function ($value) {
            return match (strtolower(trim((string) $value))) {
                'cash in' => 'CR',
                'received payment' => 'PPR',
                default => strtoupper(trim((string) $value)),
            };
        }, $choice('source')), $this->readableSources()));
        if ($sources) $query->whereIn('transaction_type', $sources);
        elseif (in_array('source', $activeChoices, true)) $query->whereRaw('1 = 0');

        $terms = $request->input('search', []);
        $chequeTerm = trim((string) ($terms['t_number'] ?? ''));
        if ($chequeTerm !== '') $query->where('t_number', 'like', '%' . $chequeTerm . '%');

        $voucherTerm = trim((string) ($terms['voucher_number'] ?? ''));
        if ($voucherTerm !== '') {
            $query->where(function (Builder $voucherQuery) use ($voucherTerm) {
                $voucherQuery->where('reference', 'like', '%' . $voucherTerm . '%')
                    ->orWhereRaw("CONCAT(transaction_type, '-', type_id) like ?", ['%' . $voucherTerm . '%'])
                    ->orWhereHas('ledger', function (Builder $ledgerQuery) use ($voucherTerm) {
                        $ledgerQuery->whereRaw("CONCAT(type, '-', voucher_number) like ?", ['%' . $voucherTerm . '%']);
                    });
            });
        }

        $amountTerm = str_replace(',', '', trim((string) ($terms['amount'] ?? '')));
        if ($amountTerm !== '') {
            $amountSql=\App\Services\Finance\FinancialAmountColumns::sourceMagnitudeSql();
            $query->whereRaw("CAST({$amountSql} AS CHAR) like ?", ['%' . $amountTerm . '%']);
        }
    }

    private function buildCards(Builder $query): array
    {
        $today = now()->toDateString();
        $sumAmount = function (Builder $builder): float {
            return (float) (clone $builder)->sum(DB::raw(\App\Services\Finance\FinancialAmountColumns::sourceMagnitudeSql()));
        };
        $countRows = function (Builder $builder): int {
            return (int) (clone $builder)->count();
        };
        $todayTotalBuilder = (clone $query)->whereDate('date', $today);
        $todayPendingBuilder = (clone $query)
            ->whereDate('date', $today)
            ->where(function (Builder $pendingQuery) {
                $pendingQuery->whereNull('passing_status')->orWhere('passing_status', 0);
            });
        $todayPassedBuilder = (clone $query)
            ->where('passing_status', 1)
            ->whereDate(DB::raw('COALESCE(bank_post_at, passing_date, date)'), $today);
        $todayReturnedBuilder = (clone $query)
            ->where('passing_status', 2)
            ->whereDate(DB::raw('COALESCE(bank_post_at, passing_date, date)'), $today);
        $todayBouncedBuilder = (clone $query)
            ->where('passing_status', 3)
            ->whereDate(DB::raw('COALESCE(bank_post_at, passing_date, date)'), $today);
        $allPendingBuilder = (clone $query)
            ->where(function (Builder $pendingQuery) {
                $pendingQuery->whereNull('passing_status')->orWhere('passing_status', 0);
            });

        return [
            'today_total_amount' => [
                'label' => 'Today Total Amount',
                'amount' => $sumAmount($todayTotalBuilder),
                'count' => $countRows($todayTotalBuilder),
            ],
            'today_pending' => [
                'label' => 'Today Pending',
                'amount' => $sumAmount($todayPendingBuilder),
                'count' => $countRows($todayPendingBuilder),
            ],
            'today_passed' => [
                'label' => 'Today Passed',
                'amount' => $sumAmount($todayPassedBuilder),
                'count' => $countRows($todayPassedBuilder),
            ],
            'today_returned' => [
                'label' => 'Today Returned',
                'amount' => $sumAmount($todayReturnedBuilder),
                'count' => $countRows($todayReturnedBuilder),
            ],
            'today_bounced' => [
                'label' => 'Today Bounced',
                'amount' => $sumAmount($todayBouncedBuilder),
                'count' => $countRows($todayBouncedBuilder),
            ],
            'all_pending_amount' => [
                'label' => 'All Pending Amount',
                'amount' => $sumAmount($allPendingBuilder),
                'count' => $countRows($allPendingBuilder),
            ],
        ];
    }

    private function resolveVoucherNumber(CustomerLedger $customerLedger): string
    {
        $ledgerType = trim((string) optional($customerLedger->ledger)->type);
        $ledgerVoucherNumber = trim((string) optional($customerLedger->ledger)->voucher_number);
        $transactionType = trim((string) $customerLedger->transaction_type);
        $typeId = trim((string) ($customerLedger->type_id ?? ''));
        $reference = trim((string) ($customerLedger->reference ?? ''));

        if ($ledgerType !== '' && $ledgerVoucherNumber !== '') {
            return $ledgerType . '-' . $ledgerVoucherNumber;
        }

        if (in_array($transactionType, ['CR', 'CP'], true) && $typeId !== '') {
            return $transactionType . '-' . $typeId;
        }

        if ($reference !== '' && preg_match('/^[A-Za-z]+-\S+$/', $reference) === 1) {
            return $reference;
        }

        if ($transactionType !== '' && $reference !== '') {
            return $transactionType . '-' . $reference;
        }

        return 'Pending #' . $customerLedger->id;
    }

    private function resolveSourceLabel(CustomerLedger $customerLedger): string
    {
        $transactionType = strtoupper(trim((string) $customerLedger->transaction_type));

        if ($transactionType === 'CR') {
            return 'Cash In';
        }

        if ($transactionType === 'PPR') {
            return 'Received Payment';
        }

        return $transactionType !== '' ? $transactionType : '-';
    }

    private function resolvePlotLabel(CustomerLedger $customerLedger): string
    {
        if (!$customerLedger->plot_list) {
            return '';
        }

        $prefix = (int) $customerLedger->plot_list->type === 1 ? 'R' : ((int) $customerLedger->plot_list->type === 2 ? 'C' : '');

        return trim($prefix !== '' ? $prefix . '-' . $customerLedger->plot_list->name : $customerLedger->plot_list->name);
    }

    private function resolveAmount(CustomerLedger $customerLedger): float
    {
        return (float) \App\Services\Finance\FinancialAmountColumns::sourceMagnitude($customerLedger);
    }

    private function statusMeta($status): array
    {
        $normalizedStatus = is_null($status) ? 0 : (int) $status;

        return match ($normalizedStatus) {
            1 => ['label' => 'Pass', 'badge' => 'badge-success'],
            2 => ['label' => 'Return', 'badge' => 'badge-secondary'],
            3 => ['label' => 'Cheque Bounce', 'badge' => 'badge-danger'],
            default => ['label' => 'Pending', 'badge' => 'badge-warning'],
        };
    }

    private function resolveViewUrl(CustomerLedger $customerLedger): ?string
    {
        $ledger = $customerLedger->ledger;

        if (!$ledger) {
            return null;
        }

        if ($ledger->type === 'PPR') {
            return route('booking.customer.print', $customerLedger->id);
        }

        return route('finance.voucher.print', $ledger->id);
    }

    private function resolvePrintUrl(CustomerLedger $customerLedger): ?string
    {
        return $this->resolveViewUrl($customerLedger);
    }
}
