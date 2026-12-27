<?php

namespace App\Support\Audit;

use App\Services\Finance\FinancialAmountColumns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/**
 * Request-scoped capture. SQL statements indicate only possible table impact:
 * queries cannot prove which rows changed, especially after transaction rollback.
 * Eloquent events supply model identities and allowlisted field-level values,
 * but unlike DB-trigger snapshots they do not independently prove commit.
 */
final class ActivityAuditCapture
{
    private bool $active = true;
    private array $rows = [];
    private array $statements = [];
    private array $transactionSnapshots = [];
    private array $observedProjectIds = [];

    /** Only known non-secret values can leave the originating business record. */
    private const VISIBLE = [
        'id', 'project_id', 'booking_id', 'plot_id', 'customer_id',
        'journal_voucher_id', 'journal_voucher_detail_id', 'customer_ledger_id',
        'account_id', 'project_head_subheads_id', 'type_id', 'role_id',
        'project_head_subhead_id', 'lead_id', 'ntn_available', 'changed_by',
        'voucher_number', 'type', 'status', 'is_active', 'is_approve',
        'date', 'booking_date', 'due_date', 'passing_date',
        'total_debit', 'total_credit', ...FinancialAmountColumns::PHYSICAL_NAMES, 'total_price', 'plot_rate', 'dicount_value',
        'is_corner', 'is_park', 'park_facing', 'carner_price',
        'assigned_to', 'priority', 'start_date', 'completed_at',
        'name', 'title',
    ];

    private const MAX_ROWS = 150;
    private const MAX_TABLES = 75;

    public function start(): void
    {
        // SQL and Eloquent hooks fire *before* the surrounding DB transaction
        // is committed. Save a snapshot at each transaction boundary so a
        // caught rollback does not masquerade as a committed model mutation.
        Event::listen(TransactionBeginning::class, function (TransactionBeginning $event): void {
            if (!$this->active) return;
            $this->transactionSnapshots[] = [
                'rows' => $this->rows,
                'statements' => $this->statements,
                'projects' => $this->observedProjectIds,
            ];
        });
        Event::listen(TransactionCommitted::class, function (TransactionCommitted $event): void {
            if (!$this->active || $this->transactionSnapshots === []) return;
            array_pop($this->transactionSnapshots);
        });
        Event::listen(TransactionRolledBack::class, function (TransactionRolledBack $event): void {
            if (!$this->active || $this->transactionSnapshots === []) return;
            $snapshot = array_pop($this->transactionSnapshots);
            $this->rows = $snapshot['rows'];
            $this->statements = $snapshot['statements'];
            $this->observedProjectIds = $snapshot['projects'];
        });
        DB::listen(function (QueryExecuted $query): void {
            if (!$this->active) {
                return;
            }
            $sql = ltrim($query->sql);
            if (!preg_match('/^(?:INSERT(?:\\s+IGNORE)?\\s+INTO|REPLACE\\s+INTO|UPDATE|DELETE\\s+FROM)\\s+[`"\\[]?([a-zA-Z_][a-zA-Z_0-9]*)/i', $sql, $match)) {
                return;
            }
            $verb = strtoupper(strtok($sql, ' '));
            $operation = in_array($verb, ['INSERT', 'REPLACE'], true) ? 'INSERT' : $verb;
            $table = strtolower($match[1]);
            if (str_starts_with($table, 'activity_audit') || in_array($table, ['sessions', 'cache', 'cache_locks', 'ai_chat_sessions', 'ai_chat_messages'], true)) {
                return;
            }
            $key = $table.':'.$operation;
            if (!isset($this->statements[$key]) && count($this->statements) >= self::MAX_TABLES) {
                return;
            }
            $this->statements[$key] = [
                'table_name' => $table,
                'operation' => $operation,
                'statement_count' => ($this->statements[$key]['statement_count'] ?? 0) + 1,
            ];
        });

        foreach (['created' => 'INSERT', 'updated' => 'UPDATE', 'deleted' => 'DELETE'] as $event => $operation) {
            Event::listen('eloquent.'.$event.': *', function ($name, array $data) use ($operation): void {
                $model = $data[0] ?? null;
                if (!$this->active || !$model instanceof Model) {
                    return;
                }
                $table = $model->getTable();
                if (str_starts_with($table, 'activity_audit') || in_array($table, ['sessions', 'ai_chat_sessions', 'ai_chat_messages'], true)) {
                    return;
                }
                // Never record password, API tokens, free-text narration,
                // phone, email, ID documents, bank instruments or attachments.
                $before = $operation === 'INSERT' ? [] : $model->getRawOriginal();
                $after = $operation === 'DELETE' ? [] : $model->getAttributes();
                foreach ([$before['project_id'] ?? null, $after['project_id'] ?? null] as $projectId) {
                    if ((is_int($projectId) || is_string($projectId)) && ctype_digit((string) $projectId) && (int) $projectId > 0) {
                        $this->observedProjectIds[(int) $projectId] = true;
                    }
                }
                if (count($this->rows) >= self::MAX_ROWS) return;
                $fields = $operation === 'UPDATE' ? array_keys($model->getChanges()) :
                    array_unique(array_merge(array_keys($before), array_keys($after)));
                $fields = array_values(array_intersect($fields, self::VISIBLE));
                $left = [];
                $right = [];
                foreach ($fields as $field) {
                    if (array_key_exists($field, $before)) $left[$field] = $before[$field];
                    if (array_key_exists($field, $after)) $right[$field] = $after[$field];
                }
                $this->rows[] = [
                    'table_name' => substr($table, 0, 100),
                    'operation' => $operation,
                    'record_id' => substr((string) $model->getKey(), 0, 100),
                    'capture_type' => 'eloquent_row',
                    'before_values' => $left === [] ? null : json_encode($left),
                    'after_values' => $right === [] ? null : json_encode($right),
                ];
            });
        }
    }

    public function stop(): void
    {
        $this->active = false;
    }

    /**
     * A write-style HTTP method is not proof that a business mutation happened.
     * Many legacy account lookup endpoints are POST requests with no writes.
     */
    public function hasObservedWrites(): bool
    {
        return $this->rows !== [] || $this->statements !== [];
    }

    public function hasOtherProject(int $selectedProject): bool
    {
        foreach (array_keys($this->observedProjectIds) as $project) {
            if ($project !== $selectedProject) return true;
        }
        return false;
    }

    public function impacts(): array
    {
        $out = [];
        foreach ($this->rows as $row) {
            $out[] = $row + ['statement_count' => 1];
        }
        foreach ($this->statements as $row) {
            $out[] = $row + [
                'record_id' => null,
                'capture_type' => 'sql_statement',
                'before_values' => null,
                'after_values' => null,
            ];
        }
        return $out;
    }
}
