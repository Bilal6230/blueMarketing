<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ChargeType extends Model
{
    use HasFactory;

    protected $fillable = ['name'];

    protected $casts = ['project_ids'=>'array'];
    protected $hidden = ['project_ids'];

    public function scopeForProject($query, int $project)
    {
        // Compare a JSON number, not a string or a partial substring.
        return $project>0 ? $query->whereJsonContains('charge_types.project_ids',$project)
            : $query->whereRaw('1=0');
    }
}
