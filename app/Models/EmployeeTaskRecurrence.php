<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmployeeTaskRecurrence extends Model
{
    protected $fillable = ['project_id','assigned_to','employee_profile_id','created_by','title','description','priority',
        'repeat_every','repeat_unit','due_after_days','next_run_at','ends_at','last_run_at','is_active'];

    protected $casts = [
        'next_run_at'=>'datetime','ends_at'=>'datetime','last_run_at'=>'datetime','is_active'=>'boolean',
        'repeat_every'=>'integer','due_after_days'=>'integer',
    ];
    public function staffAssignee() { return $this->belongsTo(EmployeeProfile::class,'employee_profile_id'); }
    public function assignee() { return $this->belongsTo(User::class,'assigned_to')->withTrashed(); }
    public function creator() { return $this->belongsTo(User::class,'created_by')->withTrashed(); }
    public function tasks() { return $this->hasMany(EmployeeTask::class,'recurrence_id'); }
}
