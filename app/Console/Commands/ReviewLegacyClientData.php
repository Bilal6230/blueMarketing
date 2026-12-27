<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\Labour;
use App\Models\ProjectHeadSubhead;
use App\Models\Site;
use App\Services\Booking\BookingSalesAccounts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Client retest #9: identify records requiring a reviewed correction, not
 * an automatic account reclassification or inferred site assignment.
 */
final class ReviewLegacyClientData extends Command
{
    protected $signature = 'erp:review-legacy-client-data {project : Exact existing project ID}
        {--include-unassigned : Also list global worker identities with no known project membership}
        {--json : Output review candidates as JSON}';

    protected $description = 'Read-only review of cancelled buyer account mappings and legacy labour site assignments';

    public function handle(): int
    {
        $id = filter_var($this->argument('project'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false || !DB::table('projects')->where('id', $id)->exists()) {
            $this->error('Select an existing project by its numeric ID.');
            return self::FAILURE;
        }

        // Resolve the same payable head the normal cancellation workflow uses.
        // An absent or ambiguous configuration is a review blocker, never a
        // reason to choose an account by substring or assign it automatically.
        $payableHead = null;
        $mappingError = null;
        try {
            $payableHead = BookingSalesAccounts::oldBuyerHead($id);
        } catch (HttpExceptionInterface $e) {
            $mappingError = $e->getMessage();
        }

        $candidates = [];
        $cancelled = Booking::query()->where('project_id', $id)
            ->where(fn ($q) => $q->where('cancel_status', '1')->orWhereNotNull('cancel_posted_at'));
        foreach ($cancelled->lazyById(200) as $booking) {
            $accounts = ProjectHeadSubhead::query()->where('project_id', $id)
                ->where('customer_id', $booking->customer_id)->where('plot_id', $booking->plot_id)
                ->orderBy('id')->get(['id', 'head_accounting_id']);
            $activeSamePair = Booking::query()->where('project_id', $id)
                ->where('customer_id', $booking->customer_id)->where('plot_id', $booking->plot_id)
                ->where('id', '!=', $booking->id)->where('status', 'active')
                ->where('cancel_status', '0')->whereNull('cancel_posted_at')->exists();

            $reason = match (true) {
                $activeSamePair => 'CURRENT_BOOKING_SHARES_PARTY_AND_PLOT',
                $accounts->isEmpty() => 'NO_CURRENT_PARTY_PLOT_MAPPING',
                $accounts->count() !== 1 => 'AMBIGUOUS_PARTY_PLOT_MAPPINGS',
                $payableHead === null => 'PAYABLE_HEAD_CONFIGURATION_REQUIRED',
                (int) $accounts->first()->head_accounting_id !== $payableHead => 'NOT_UNDER_CURRENT_PAYABLE_HEAD',
                default => null,
            };
            if ($reason === null) continue;
            $candidates[] = [
                'booking_id' => (int) $booking->id,
                'plot_id' => (int) $booking->plot_id,
                'customer_id' => (int) $booking->customer_id,
                'mapping_ids' => $accounts->pluck('id')->map(fn ($v) => (int) $v)->all(),
                'head_ids' => $accounts->pluck('head_accounting_id')->map(fn ($v) => (int) $v)->all(),
                'reason' => $reason,
            ];
        }

        $workers = [];
        $siteIds = Site::query()->where('project_id', $id)->where('is_active', true)
            ->pluck('id')->map(fn ($v) => (int) $v)->all();
        $projectWorkers = Labour::query()->where('status', 'active')->where(function ($q) use ($id) {
            $q->whereJsonContainsKey('labours.project_assignments->'.$id);
            foreach (['labour_attendances', 'labour_ledgers'] as $source) {
                $q->orWhereExists(fn ($history) => $history->selectRaw('1')->from($source)
                    ->whereColumn($source.'.labour_id', 'labours.id')->where($source.'.project_id', $id));
            }
        });
        foreach ($projectWorkers->lazyById(200) as $worker) {
            $site = $worker->assignedSite($id);
            if ($site !== null && in_array($site, $siteIds, true)) continue;

            $historicalSites = DB::table('labour_attendances as a')
                ->join('sites as s', 's.id', '=', 'a.site_id')
                ->where('a.project_id', $id)->where('s.project_id', $id)
                ->where('a.labour_id', $worker->id)->distinct()->orderBy('a.site_id')
                ->pluck('a.site_id')->map(fn ($v) => (int) $v)->all();
            $workers[] = [
                'worker_id' => (int) $worker->id,
                'site_id' => $site,
                'historical_site_ids' => $historicalSites,
                'reason' => $site === null ? 'SITE_NOT_ASSIGNED' : 'SITE_INACTIVE_OR_WRONG_PROJECT',
            ];
        }
        $unassigned = null;
        if ($this->option('include-unassigned')) {
            // Records without project evidence cannot be placed in this or
            // another project automatically; return only IDs for admin review.
            $unassigned = [];
            $unknown = Labour::query()->where('status', 'active');
            foreach (['labour_attendances', 'labour_ledgers'] as $source) {
                $unknown->whereNotExists(fn ($history) => $history->selectRaw('1')->from($source)
                    ->whereColumn($source.'.labour_id', 'labours.id')->where($source.'.project_id', '>', 0));
            }
            foreach ($unknown->lazyById(200) as $worker) {
                if ($worker->projectAssignmentCount() === 0) $unassigned[] = (int) $worker->id;
            }
        }
        $result = [
            'project_id' => $id,
            'expected_payable_head_id' => $payableHead,
            'payable_mapping_blocker' => $mappingError,
            'cancelled_buyer_review' => $candidates,
            'labour_site_review' => $workers,
            'global_unassigned_worker_ids' => $unassigned,
        ];
        if ($this->option('json')) {
            $this->line(json_encode($result, JSON_THROW_ON_ERROR));
        } else {
            $this->info('READ-ONLY legacy data review for project '.$id.'; no records changed.');
            if ($mappingError) $this->warn($mappingError);
            $this->line('Expected payable head: '.($payableHead ?? 'Unresolved'));
            $this->table(['Booking', 'Plot', 'Buyer', 'Mapping IDs', 'Head IDs', 'Review reason'],
                array_map(fn ($row) => [$row['booking_id'], $row['plot_id'], $row['customer_id'],
                    implode(', ', $row['mapping_ids']), implode(', ', $row['head_ids']), $row['reason']], $candidates));
            $this->table(['Worker', 'Assigned site', 'Historical site IDs', 'Review reason'],
                array_map(fn ($row) => [$row['worker_id'], $row['site_id'] ?? 'Missing',
                    implode(', ', $row['historical_site_ids']), $row['reason']], $workers));
            if ($unassigned !== null) $this->line('Global unassigned workers (not attributed to this project): '.implode(', ', $unassigned));
            $this->warn('Review candidates are not instructions to move money or assign a site. Verify original posting evidence and current owner before scheduling separately approved corrections.');
        }

        return self::SUCCESS;
    }
}
