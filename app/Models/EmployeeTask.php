<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmployeeTask extends Model
{
    use HasFactory, SoftDeletes;

    public const PENDING_STATES = ['new', 'pending'];

    public static function canManageFor(User $user): bool
    {
        return self::hasProjectManagement($user) || (bool)\App\Support\Crm\TaskTeamAccess::profileIds($user,(int)$user->project_id);
    }

    public static function hasProjectManagement(User $user): bool
    {
        return $user->hasAnyRole(['superadmin','super-admin','admin']);
    }

    /** Management permissions govern operations; they are not an implicit team grant. */
    public static function canManageRecord(User $user, object $task): bool
    {
        return \App\Support\Crm\TaskTeamAccess::mayManage($user,$task);
    }

    public function scopeVisibleTo($q, User $user)
    {
        if (self::hasProjectManagement($user)) return $q;
        return $q->where(function($rows) use ($user) {
            $rows->assignedToUser((int)$user->id);
            \App\Support\Crm\TaskTeamAccess::appendTeam($rows,$user,(int)$user->project_id,'employee_tasks');
        });
    }

    public function scopeAssignedToUser($q, int $userId)
    {
        return $q->where(fn ($query) => $query->where('assigned_to', $userId)
            ->orWhereHas('staffAssignee', fn ($staff) => $staff->where('user_id', $userId)
                ->whereColumn('employee_profiles.project_id','employee_tasks.project_id')));
    }

    protected $fillable = ['project_id','assigned_to','employee_profile_id','created_by','title','description','priority','status',
        'start_date','due_date','completed_at','completion_note','recurrence_id','scheduled_for'];
    protected $casts = ['start_date'=>'date','due_date'=>'date','completed_at'=>'datetime','scheduled_for'=>'datetime','execution_history'=>'array','timer_started_at'=>'datetime'];
    public function staffAssignee() { return $this->belongsTo(EmployeeProfile::class,'employee_profile_id'); }
    public function assignee() { return $this->belongsTo(User::class, 'assigned_to')->withTrashed(); }
    public function creator() { return $this->belongsTo(User::class, 'created_by')->withTrashed(); }
    public function recurrence() { return $this->belongsTo(EmployeeTaskRecurrence::class,'recurrence_id'); }
    public function project() { return $this->belongsTo(Project::class); }
}
