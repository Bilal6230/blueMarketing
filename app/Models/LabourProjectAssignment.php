<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LabourProjectAssignment extends Model
{
    protected $fillable = ['project_id', 'labour_id', 'site_id'];
    public function site() { return $this->belongsTo(Site::class); }
}
