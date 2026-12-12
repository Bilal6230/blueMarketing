<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PendingUpdate extends Model
{
    use HasFactory;
    protected $fillable = [
        'table_name',      // e.g. 'ledgers'
        'record_id',       // ID of the record in that table
        'old_values',      // JSON of old values
        'new_values',      // JSON of new values
        'status',          // pending | approved | rejected
        'submitted_by',    // user who submitted
        'approved_by',     // admin who approved/rejected
    ];

    // Optionally cast JSON columns to arrays for easier access
    protected $casts = [
        'old_values' => 'array',
        'new_values' => 'array',
    ];
    
    protected static function booted(): void
    {
        static::created(function (self $pending): void {
            if ($pending->status!=='pending' || !in_array($pending->table_name,['ledgers','draft_ledgers','customer_ledger'],true)) return;
            // Resolve from persisted record, not the selected session or requested changes.
            $project=0;
            try {
                if ($pending->table_name==='ledgers') {
                    $project=(int)\Illuminate\Support\Facades\DB::table('ledgers as l')
                        ->join('project_head_subheads as a','a.id','=','l.project_head_subheads_id')
                        ->where('l.id',$pending->record_id)->value('a.project_id');
                } else {
                    $project=(int)\Illuminate\Support\Facades\DB::table($pending->table_name)
                        ->where('id',$pending->record_id)->value('project_id');
                }
            } catch (\Throwable) {
                \Illuminate\Support\Facades\Log::warning('Legacy finance notification source unavailable.');
                return;
            }
            if ($project>0) app(\App\Services\Communication\ErpApprovalNotifications::class)
                ->recorded('legacy-finance',$project,(int)$pending->id,'pending');
        });
    }

    public function submittedBy()
    {
        return $this->belongsTo(User::class, 'submitted_by')->withTrashed();
    }

    /**
     * Get the admin who approved or rejected this update.
     */
    public function approvedBy()
    {
        return $this->belongsTo(User::class, 'approved_by')->withTrashed();
    }
}
