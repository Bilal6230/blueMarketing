<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Aggregate-only CRM preflight; never repairs or modifies business data. */
final class CrmSchemaPreflight extends Command
{
    protected $signature = 'crm:schema-preflight';
    protected $description = 'Verify CRM legacy schema and count identity/reference review candidates without writes';

    public function handle(): int
    {
        $db = DB::connection();
        if (!app()->environment('local', 'testing') || !in_array($db->getDriverName(), ['mysql', 'mariadb', 'sqlite'], true)) {
            $this->error('Use the configured local or isolated testing database.');
            return self::FAILURE;
        }

        $schema = $db->getSchemaBuilder();
        $required = [
            'leads' => ['id','project_id','phone_number','mobile_number','nic_number','is_active','deleted_at'],
            'users' => ['id','project_id','status_id','deleted_at'],
            'projects' => ['id','is_active','deleted_at'],
            'lead_user' => ['id','lead_id','user_id','deleted_at'],
            'works' => ['id','lead_id','user_id'],
            'bookings' => ['id','customer_id','project_id','deleted_at'],
            'booking_details' => ['id','booking_id','deleted_at'],
            'booking_vouchers' => ['id','booking_id','customer_id','customer_ledger_id','ledger_id','project_id'],
            'customer_ledger' => ['id','customer_id','project_id'],
            'pending_updates' => ['id','table_name','record_id','submitted_by','status'],
        ];
        $missing = [];
        foreach ($required as $table => $columns) {
            foreach ($columns as $column) {
                if (!$schema->hasColumn($table, $column)) {
                    $missing[] = [$table, $column];
                }
            }
        }
        if ($missing !== []) {
            $this->table(['Table','Missing column'], $missing);
            $this->error('Schema contract incomplete; do not run an identity backfill.');
            return self::FAILURE;
        }

        $rows = [];
        foreach (array_keys($required) as $table) {
            $rows[] = [$table, $db->table($table)->count()];
        }
        $this->table(['Existing table','Total rows (including archived)'], $rows);

        $refs = [
            ['leads','project_id','projects'],
            ['lead_user','lead_id','leads'],
            ['lead_user','user_id','users'],
            ['works','lead_id','leads'],
            ['works','user_id','users'],
            ['bookings','customer_id','leads'],
            ['booking_details','booking_id','bookings'],
            ['booking_vouchers','customer_id','leads'],
            ['booking_vouchers','booking_id','bookings'],
            ['customer_ledger','customer_id','leads'],
        ];
        $orphans = [];
        $missingFks = [];
        foreach ($refs as [$table,$column,$target]) {
            $count = $db->table($table.' as source')
                ->leftJoin($target.' as target','source.'.$column,'=','target.id')
                ->whereNotNull('source.'.$column)->whereNull('target.id')->count();
            $orphans[] = [$table.'.'.$column.' -> '.$target.'.id',$count];
            $hasFk = collect($schema->getForeignKeys($table))->contains(fn ($fk) =>
                $fk['columns'] === [$column] && $fk['foreign_table'] === $target && $fk['foreign_columns'] === ['id']);
            if (!$hasFk) $missingFks[] = [$table.'.'.$column,$target.'.id'];
        }
        $this->table(['Reference','Orphan rows'], $orphans);
        if ($missingFks !== []) $this->table(['Missing FK (review)','Expected target'], $missingFks);

        // Aggregate duplicate groups only: never output phone/CNIC values.
        // Exact trimmed values are a baseline, not full phone normalization.
        $duplicates = [];
        foreach (['phone_number','mobile_number','nic_number'] as $column) {
            $groups = $db->table('leads')->whereNotNull($column)
                ->whereRaw("TRIM($column) <> ''")->selectRaw("TRIM($column) as identity_value")
                ->groupByRaw("TRIM($column)")->havingRaw('COUNT(*) > 1');
            $duplicates[] = [$column, $db->query()->fromSub($groups,'groups_found')->count()];
        }
        $overlap = $db->table('leads as a')->whereNotNull('a.phone_number')
            ->whereRaw("TRIM(a.phone_number) <> ''")->whereExists(function ($query) {
                $query->selectRaw('1')->from('leads as b')->whereColumn('a.id','<>','b.id')
                    ->whereRaw('TRIM(a.phone_number) = TRIM(b.mobile_number)');
            })->count();
        $duplicates[] = ['Primary-to-secondary overlap (lead rows)', $overlap];
        $this->table(['Identity review candidate','Count'], $duplicates);

        $duplicateAssignments = $db->table('lead_user')->whereNull('deleted_at')
            ->select('lead_id','user_id')->groupBy('lead_id','user_id')->havingRaw('COUNT(*) > 1');
        $this->table(['Scope review candidate','Count'], [
            ['Leads missing project', $db->table('leads')->whereNull('project_id')->count()],
            ['Active unarchived leads in inactive/archived project', $db->table('leads as l')->join('projects as p','p.id','=','l.project_id')->where('l.is_active',1)->whereNull('l.deleted_at')->where(fn ($q) => $q->where('p.is_active','<>',1)->orWhereNotNull('p.deleted_at'))->count()],
            ['Active assignment pairs duplicated', $db->query()->fromSub($duplicateAssignments,'pairs_found')->count()],
            ['Booking/lead project mismatch (review only)', $db->table('bookings as b')->join('leads as l','l.id','=','b.customer_id')->whereColumn('b.project_id','<>','l.project_id')->count()],
        ]);
        $this->info('Read-only preflight finished. No rows changed. Nonzero candidates require review, never automatic merge or repair.');
        return self::SUCCESS;
    }
}
