<?php

namespace App\Console\Commands;

use App\Support\Crm\IdentityReview;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Local maintenance review, never an employee-facing search endpoint. */
final class CrmIdentityReview extends Command
{
    protected $signature = 'crm:identity-review {--show-ids : Show internal lead references for local administrator review}';
    protected $description = 'List deterministic identity review candidates without merging or modifying records';

    public function handle(IdentityReview $review): int
    {
        if (!app()->environment('local','testing')) {
            $this->error('Use a local or isolated testing database.');
            return self::FAILURE;
        }
        $db = DB::connection();
        if (!$db->getSchemaBuilder()->hasColumns('leads', [
            'id','project_id','phone_number','mobile_number','nic_number',
        ])) {
            $this->error('Missing legacy identity schema.');
            return self::FAILURE;
        }
        $groups = $review->candidates($db->table('leads')
            ->select('id','project_id','phone_number','mobile_number','nic_number')->lazyById(1000));
        $ids = [];
        $rows = [];
        foreach ($groups as $group) {
            foreach ($group['lead_ids'] as $id) $ids[$id] = true;
            $rows[] = [$group['kind'], count($group['lead_ids']), $group['scope_review']?'Review scope':'Same project'];
            if ($this->option('show-ids')) $rows[count($rows)-1][] = implode(', ', $group['lead_ids']);
        }
        $headers = ['Evidence type','Records','Project scope'];
        if ($this->option('show-ids')) $headers[] = 'Internal lead references';
        if ($rows !== []) $this->table($headers,$rows);
        $this->info('Candidate groups: '.count($groups));
        $this->info('Distinct candidate records: '.count($ids));
        $this->info('Identity anchors changed: 0');
        $this->info('Review only. Shared contact evidence is not proof of the same customer.');
        return self::SUCCESS;
    }
}
