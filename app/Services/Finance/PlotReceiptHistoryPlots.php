<?php

namespace App\Services\Finance;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-only, exact plot identities for the selected-project PPR register. */
final class PlotReceiptHistoryPlots
{
    /** @return Collection<int, string> */
    public function posted(int $projectId, Collection $receiptIds): Collection
    {
        if ($receiptIds->isEmpty() || !Schema::hasTable('finance_plot_receipt_allocations')) {
            return collect();
        }

        // The posted allocation is historical evidence. File transfer changes
        // booking.customer_id in place, but preserves its project and plot. Do
        // not lose former-owner receipts by checking the current owner here.
        // Retain only the exact same-project booking/plot, never a customer lookup.
        return DB::table('finance_plot_receipt_allocations as allocation')
            ->join('finance_plot_receipts as receipt', 'receipt.id', '=', 'allocation.receipt_id')
            ->join('plots as plot', 'plot.id', '=', 'allocation.plot_id')
            ->join('bookings as booking', 'booking.id', '=', 'allocation.booking_id')
            ->whereIntegerInRaw('allocation.receipt_id', $receiptIds)
            ->where('receipt.project_id', $projectId)
            ->where('plot.project_id', $projectId)
            ->where('booking.project_id', $projectId)
            ->whereColumn('booking.plot_id', 'allocation.plot_id')
            ->when(Schema::hasColumn('finance_plot_receipt_allocations', 'is_active'),
                fn ($query) => $query->where('allocation.is_active', 1))
            ->orderBy('allocation.id')
            ->get(['allocation.receipt_id', 'plot.id as plot_id', 'plot.name'])
            ->groupBy('receipt_id')
            ->map(fn (Collection $rows) => $this->names($rows));
    }

    /** @return Collection<int, string> */
    public function drafts(int $projectId, Collection $payloads): Collection
    {
        // A draft is unposted. Its saved allocation IDs must still resolve to
        // the same project, customer, and plot; a malformed/stale draft displays
        // no guessed missing plot. Load the bookings in one batch.
        $bookingIds = $payloads->flatMap(fn (array $payload) => $this->allocations($payload)
            ->map(fn (array $allocation) => $this->id($allocation['booking_id'] ?? null)))
            ->filter()->unique()->values();
        if ($bookingIds->isEmpty()) {
            return collect();
        }

        $bookings = DB::table('bookings as booking')
            ->join('plots as plot', 'plot.id', '=', 'booking.plot_id')
            ->whereIntegerInRaw('booking.id', $bookingIds)
            ->where('booking.project_id', $projectId)
            ->where('plot.project_id', $projectId)
            ->get(['booking.id', 'booking.customer_id', 'plot.id as plot_id', 'plot.name'])
            ->keyBy('id');

        return $payloads->map(function (array $payload) use ($bookings) {
            $customerId = $this->id($payload['customer_id'] ?? null);
            $rows = $this->allocations($payload)
                ->map(function (array $allocation) use ($bookings, $customerId) {
                    $booking = $bookings->get($this->id($allocation['booking_id'] ?? null));
                    $plotId = $this->id($allocation['plot_id'] ?? null);
                    return $booking && $customerId && $plotId
                        && (int) $booking->customer_id === $customerId && (int) $booking->plot_id === $plotId
                        ? $booking : null;
                })->filter();

            return $this->names($rows);
        });
    }

    private function allocations(array $payload): Collection
    {
        $allocations = $payload['allocations'] ?? null;
        return collect(is_array($allocations) ? $allocations : [])->filter(fn ($allocation) => is_array($allocation));
    }

    private function id(mixed $value): ?int
    {
        if (!is_int($value) && !is_string($value)) {
            return null;
        }

        return filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null;
    }

    private function names(Collection $rows): string
    {
        return $rows->unique('plot_id')->pluck('name')
            ->map(fn ($name) => trim((string) $name))->filter(fn ($name) => $name !== '')
            ->implode(', ');
    }
}
