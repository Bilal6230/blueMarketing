<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ChargeType extends Model
{
    use HasFactory;

    protected $fillable = ['name'];

    public function scopeForProject($query, int $project)
    {
        return $query->whereExists(function ($q) use ($project) {
            $q->selectRaw('1')->from('project_charge_types')
                ->where('project_id',$project)->whereColumn('charge_type_id','charge_types.id');
        });
    }
}
