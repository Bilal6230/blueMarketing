<?php

namespace App\Services\Booking;

use App\Models\Booking;
use App\Models\BookingEditAudit;
use App\Models\HoldPlot;
use App\Models\Plot;
use Illuminate\Support\Facades\DB;

final class DraftLifecycle
{
    public function reserve(Booking $booking, Plot $plot, int $actor): void
    {
        $this->assertTransaction();
        abort_unless((int) $booking->plot_id === (int) $plot->id && (int) $booking->project_id === (int) $plot->project_id, 409);
        abort_if($plot->sold || !$plot->is_active || $plot->holdPlots()->exists() || $booking->lifecycle_status !== null, 409);
        $booking->lifecycle_status = 'draft';
        $booking->draft_number = app(\App\Services\Numbering\ProjectDocumentSequence::class)->next((int)$booking->project_id, 'booking');
        $booking->save();
        $hold = new HoldPlot(['plot_id' => $plot->id, 'reason' => 'Booking '.$booking->draft_number, 'user_id' => $actor]);
        $hold->booking_id = $booking->id;
        $hold->save();
        $this->audit($booking, $actor, null, 'draft', null);
    }

    public function transition(Booking $booking, Plot $plot, string $action, ?string $reason, int $actor, callable $post): void
    {
        $this->assertTransaction();
        $old = $booking->lifecycle_status;
        $next = match ($action) {
            'submit' => in_array($old, ['draft', 'returned'], true) ? 'submitted' : null,
            'approve' => $old === 'submitted' ? 'approved' : null,
            'return' => $old === 'submitted' ? 'returned' : null,
            'reject' => $old === 'submitted' ? 'rejected' : null,
            'cancel' => in_array($old, ['draft', 'returned', 'rejected'], true) ? 'cancelled' : null,
            default => null,
        };
        abort_unless($next !== null, 409, 'Invalid booking lifecycle transition.');
        abort_unless((int) $booking->plot_id === (int) $plot->id && (int) $booking->project_id === (int) $plot->project_id && !$plot->sold, 409);
        if (in_array($action, ['return', 'reject', 'cancel'], true)) {
            abort_if(trim((string) $reason) === '', 422, 'A reason is required.');
        }
        $holds = HoldPlot::query()->where('plot_id', $plot->id)->lockForUpdate()->get();
        abort_unless($holds->count() === 1 && (int) $holds->first()->booking_id === (int) $booking->id, 409, 'Booking hold ownership changed.');
        if ($action === 'approve') {
            abort_unless($plot->is_active && (int) $plot->type === (int) $booking->plot_type && bccomp((string) $plot->size, (string) $booking->plot_size, 4) === 0, 409, 'Plot definition changed.');
            // Approval retains the serial already reserved by the draft.
            $prefix = 'DRF-'.$booking->project_id.'-';
            abort_unless(str_starts_with((string)$booking->draft_number, $prefix)
                && preg_match('/^[0-9]+$/D', substr($booking->draft_number, strlen($prefix))), 409, 'Invalid draft number.');
            $booking->final_booking_number = 'BK-'.substr($booking->draft_number, 4);
            $booking->lifecycle_status = 'approved';
            app(DealerCommissionPolicy::class)->freezeAtApproval($booking);
            $booking->save();
            $post();
            app(DealerAgreementRevision::class)->recordApprovedInitial($booking,$actor);
        }
        if (in_array($action, ['approve', 'cancel'], true)) {
            $holds->first()->delete();
        }
        $booking->lifecycle_status = $next;
        $booking->save();
        $this->audit($booking, $actor, $old, $next, $reason);
    }

    public static function editVersion(Booking $booking): string
    {
        $revision=BookingEditAudit::where('project_id',$booking->project_id)->where('booking_id',$booking->id)->max('id');
        return hash('sha256', json_encode([$booking->getAttributes(),$revision], JSON_THROW_ON_ERROR));
    }

    public static function assertReviewVersion(Booking $booking, string $expected): void
    {
        abort_unless(hash_equals(self::editVersion($booking), $expected), 409,
            'Draft changed since review. Close and reopen the draft before taking action.');
    }

    private function assertTransaction(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new \LogicException('Booking lifecycle requires a transaction and locked plot.');
        }
    }

    private function audit(Booking $booking, int $actor, ?string $old, string $next, ?string $reason): void
    {
        $audit=BookingEditAudit::create([
            'booking_id' => $booking->id, 'project_id' => $booking->project_id, 'user_id' => $actor,
            'operation' => 'lifecycle_transition', 'reason' => $reason,
            'old_values' => ['lifecycle_status' => $old],
            'new_values' => ['lifecycle_status' => $next, 'draft_number' => $booking->draft_number, 'final_booking_number' => $booking->final_booking_number],
            'old_total' => $booking->total_price, 'new_total' => $booking->total_price, 'delta' => '0.00',
        ]);
        app(\App\Services\Booking\DealerCrmActivity::class)->booking((int)$booking->project_id,(int)$booking->id,(int)$audit->id,$next,$actor);
        if ($next==='draft') app(\App\Services\Communication\NotificationRealtime::class)->erpChanged((int)$booking->project_id,'read booking');
        else app(\App\Services\Communication\ErpApprovalNotifications::class)->recorded('draft',(int)$booking->project_id,(int)$audit->id);
    }
}
