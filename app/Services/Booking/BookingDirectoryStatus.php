<?php

namespace App\Services\Booking;

final class BookingDirectoryStatus
{
    public static function label($booking, bool $transferred = false): string
    {
        if ($booking->deleted_at) return 'Archived';
        if ((string)$booking->cancel_status === '1' || $booking->cancel_posted_at) {
            return match ($booking->cancel_type) {
                'payment_not_received' => 'Cancelled — Payment not received',
                'plot_purchase' => 'Cancelled — Plot purchase',
                're_sale', 'resale' => 'Cancelled — Resale',
                default => 'Cancelled',
            };
        }
        if (in_array($booking->lifecycle_status, ['draft','submitted','returned','rejected','cancelled'], true))
            return ucfirst($booking->lifecycle_status);
        if ($booking->status !== 'active') return ucfirst((string)$booking->status) ?: 'Unknown';
        return $transferred ? 'File transferred' : 'Active';
    }
}
