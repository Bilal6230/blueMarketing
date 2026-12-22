<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Work extends Model
{
    use HasFactory;

    protected $fillable = [
        'lead_id',
        'comment',
        'call_duration',
        'call_status',
        'recording_path',
        'user_id',
        'follow_up',
        'type',
        'activity_type','purpose','response','next_action','activity_at','activity_attachment','booking_proposal_id',

    ];

    /** Only saved customer activities carry a valid outcome; audit/assignment rows do not. */
    public function scopeActualActivity($query)
    {
        return $query->whereIn('call_status', \App\Services\Crm\FollowUpStatus::VALUES);
    }

    public function leads()
    {
        return $this->belongsTo(Lead::class,'lead_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public static function getTodayWorkReport()
    {
        return self::whereDate('created_at', Carbon::today())
            ->with([
                'leads' => function ($query) {
                    $query->select('id', 'first_name', 'last_name', 'phone_number','follow_up','created_at');
                },
                'user' => function ($query) {
                    $query->select('id', 'name');
                },
            ])
            ->get()
            ->groupBy(['user_id', 'lead_id']); // Group after fetching relationships
    }

    


    
    
}
