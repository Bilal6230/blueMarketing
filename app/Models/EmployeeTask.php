<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmployeeTask extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['project_id','assigned_to','employee_profile_id','created_by','title','description','priority','status',
        'start_date','due_date','completed_at','completion_note','recurrence_id','scheduled_for'];
    protected $casts = ['start_date'=>'date','due_date'=>'date','completed_at'=>'datetime','scheduled_for'=>'datetime','execution_history'=>'array','timer_started_at'=>'datetime'];
    public function staffAssignee() { return $this->belongsTo(EmployeeProfile::class,'employee_profile_id'); }
    public function assignee() { return $this->belongsTo(User::class, 'assigned_to')->withTrashed(); }
    public function creator() { return $this->belongsTo(User::class, 'created_by')->withTrashed(); }
    public function recurrence() { return $this->belongsTo(EmployeeTaskRecurrence::class,'recurrence_id'); }
    public function project() { return $this->belongsTo(Project::class); }
}
