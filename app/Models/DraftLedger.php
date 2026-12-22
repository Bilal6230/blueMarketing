<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DraftLedger extends Model
{
    use \App\Models\Concerns\PreservesDeletedRecords;
    use HasFactory;
    public function getFillable(): array
    {
        return array_merge(parent::getFillable(),\App\Services\Finance\FinancialAmountColumns::allPhysicalNames());
    }

    protected $fillable = [
        // Customer Ledger Fields
        'date',
        'reference',
        'type_id',
        'customer_id',
        'project_id',
        'plot_id',
        'payment_type',
        't_number',
        'bank_id',
        'passing_date',
        'passing_status',
        'check_history',
        'transaction_type',
        'description',
        'is_active',
        'is_approve',
        'note',
        'bank_post_at',

        // Ledger Fields
        'type',
        'project_head_subheads_id',
        'detail',
        'create_by',
        'update_by',
        'status',
    ];
    /** New cash drafts deliberately do not activate a financial posting. */
    public function scopeVisibleDrafts($query)
    {
        return $query->where(fn ($q) => $q->where('is_active', 1)
            ->orWhere(fn ($draft) => $draft->where('is_active', 0)->where('status', 'draft')));
    }

    public function projectHeadSubhead()
    {
        return $this->belongsTo(ProjectHeadSubhead::class, 'project_head_subheads_id')->withTrashed();
    }
    public function createdBy()
    {
        return $this->belongsTo(User::class, 'create_by', 'id')->withTrashed();
    }
}
