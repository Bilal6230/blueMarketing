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
    // Project membership is maintained in an existing-table JSON column,
    // with exact project keys. Never serialize unrelated project assignments.
    protected $casts = ['project_assignments' => 'array'];
    protected $hidden = ['project_assignments'];

    public function scopeForProject($query, int $projectId)
    {
        if ($projectId < 1) return $query->whereRaw('1 = 0');
        if (Schema::hasColumn('labours', 'project_assignments')) {
            return $query->whereJsonContainsKey('labours.project_assignments->'.$projectId);
        }
        if (Schema::hasColumn('labours', 'project_id')) {
            return $query->where('labours.project_id', $projectId);
        }
        return $query->whereRaw('1 = 0');
    }

    public function scopeForAssignedSite($query, int $projectId, int $siteId)
    {
        if ($projectId < 1 || $siteId < 1 || !Schema::hasColumn('labours','project_assignments')) {
            return $query->whereRaw('1 = 0');
        }
        return $query->where('labours.project_assignments->'.$projectId.'->site_id', $siteId);
    }

    public function hasProjectAssignment(int $projectId): bool
    {
        return array_key_exists($projectId, $this->project_assignments ?? []);
    }

    public function projectAssignmentCount(): int
    {
        return count($this->project_assignments ?? []);
    }

    public function assignedSite(int $projectId): ?int
    {
        $site = ($this->project_assignments ?? [])[$projectId]['site_id'] ?? null;
        return $site === null ? null : (int) $site;
    }

    /** Caller must hold this worker's row lock within a transaction. */
    public function assignProjectSite(int $projectId, int $siteId): void
    {
        if ($projectId < 1 || $siteId < 1) throw new \InvalidArgumentException('Invalid project or site.');
        $assignments = $this->project_assignments ?? [];
        $assignments[$projectId] = ['site_id'=>$siteId];
        $this->project_assignments = $assignments;
        $this->save();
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
