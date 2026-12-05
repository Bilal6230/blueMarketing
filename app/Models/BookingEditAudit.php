<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BookingEditAudit extends Model
{
    use HasFactory;

    protected $fillable = [
        'booking_id', 'project_id', 'user_id', 'operation', 'reason',
        'old_values', 'new_values', 'old_total', 'new_total', 'delta',
        'old_accounting_principal', 'delta_from_accounting',
        'journal_voucher_id', 'request_key',
    ];

    // Audit snapshots are non-null JSON columns in the production schema.
    protected $attributes = ['old_values' => '[]', 'new_values' => '[]'];

    protected static function booted(): void
    {
        static::creating(function (self $audit): void {
            $audit->old_values = $audit->old_values ?? [];
            $audit->new_values = $audit->new_values ?? [];
        });
    }

    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
    ];
}
