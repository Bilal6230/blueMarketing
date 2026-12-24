<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class Labour extends Model
{
    use \App\Models\Concerns\PreservesDeletedRecords;
    use HasFactory;
     protected $fillable = [
        'name',
        'father_name',
        'cnic',
        'phone',
        'daily_wage',
        'advance',
        'join_date',
        'role',
        'status',
    ];
    public function projectAssignments()
    {
        return $this->hasMany(LabourProjectAssignment::class);
    }

    public function scopeForProject($query, int $projectId)
    {
        if ($projectId < 1) return $query->whereRaw('1 = 0');
        if (Schema::hasTable('labour_project_assignments')) {
            return $query->whereHas('projectAssignments', fn ($assignment) =>
                $assignment->where('project_id', $projectId));
        }
        // Compatibility while the migration is being installed / legacy tests.
        if (Schema::hasColumn('labours', 'project_id')) {
            return $query->where('labours.project_id', $projectId);
        }
        return $query->whereRaw('1 = 0');
    }

    public function assignedSite(int $projectId): ?int
    {
        if (!Schema::hasTable('labour_project_assignments')) return null;
        $site = $this->projectAssignments->firstWhere('project_id', $projectId)?->site_id;
        return $site === null ? null : (int) $site;
    }

    public function attendances()
    {
        return $this->hasMany(LabourAttendance::class)->where('project_id', getSelectedTown());
    }
    public function tAttendances()
    {
        return $this->hasMany(LabourAttendance::class)->where('status', 'present')->where('project_id', getSelectedTown());
    }
    public function getLastVoucherCreatedAtAttribute()
    {
        return LabourAttendance::where('labour_id', $this->id)
            ->where('voucher_status', 'created')
            ->where('status', 'present')
            ->where('project_id', getSelectedTown())
            ->latest()
            ->value('created_at');
    }
    public function labourLedgers()
    {
        return $this->hasMany(LabourLedger::class)->where('project_id', getSelectedTown());
    }
}
