<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Lead extends Model
{
    use \App\Models\Concerns\ArchivesAssignments;
    use HasFactory;

    protected $fillable = [
        'crm_business_type', 'crm_source', 'crm_category', 'email',
        'whatsapp_number', 'registration_number', 'city', 'customer_notes',
        'crm_product', 'crm_campaign', 'crm_priority', 'crm_expected_value',
        'first_name',
        'last_name',
        'relate',
        'father_name',
        'gender',
        'nic_number',
        'phone_number',
        'mobile_number',
        'area_id',
        'type',
        'business',
        'sectors',
        'designation',
        'zone_id',
        'home_address',
        'office_address',
        'follow_id',
        'project_id',
        'is_customer',
        'follow_status',
        'follow_up',

        'is_active',
        'create_by',

    ];

    private bool $crmLifecycleWrite=false;

    protected static function booted(): void
    {
        static::creating(function(self $lead){
            // Today's initial follow-up is due by end of Pakistan business date,
            // not the database server's UTC CURRENT_TIMESTAMP.
            if (!array_key_exists('follow_up',$lead->getAttributes())
                && $lead->getConnection()->getSchemaBuilder()->hasColumn($lead->getTable(),'follow_up')) {
                $lead->follow_up=now('Asia/Karachi')->endOfDay()->format('Y-m-d H:i:s');
            }
        });
        static::updating(function(self $lead){
            abort_if($lead->isDirty('is_active') && !$lead->crmLifecycleWrite,409,'Use the discontinue approval or reopen workflow.');
        });
        static::deleting(function(self $lead){abort(409,'Lead deletion is not permitted; use discontinue approval.');});
    }

    public function setCrmLifecycleState(bool $active): void
    {
        $this->crmLifecycleWrite=true;
        try{$this->forceFill(['is_active'=>$active?1:0])->save();}
        finally{$this->crmLifecycleWrite=false;}
    }

    public function users()
    {
        //return $this->belongsToMany(User::class);
        return $this->belongsToMany(User::class, 'lead_user');
    }

    public function scopeCrmAccessible($query,int $employee)
    {
        return \App\Support\Crm\LeadDelegation::scope($query,$employee);
    }

    public function comments()
    {
        return $this->hasMany(Work::class)->orderBy("id", "desc");
    }


    // Fetch only active bookings by default
    /** New booking / transfer customers cannot be dealer or sub-dealer leads. */
    public function scopeBookingBuyers($query)
    {
        return $query->where(function ($q) {
            $q->whereNull('leads.type')->orWhereNotIn('leads.type', [1, 2]);
        });
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class)->where('cancel_status', '0')->orderBy("id", "desc");
    }

    // Fetch bookings including soft-deleted ones
    public function allBookings()
    {
        return $this->hasMany(Booking::class)->withTrashed()->orderBy("id", "desc");
    }

    // Fetch only soft-deleted bookings
    public function deletedBookings()
    {
        return $this->hasMany(Booking::class)->onlyTrashed()->orderBy("id", "desc");
    }
    public function cancelledBookings()
    {
        return $this->hasMany(Booking::class)->where('cancel_status', '1')->orderBy("id", "desc");
    }


    public function project()
    {
        return $this->belongsTo(Project::class);
    }


}

