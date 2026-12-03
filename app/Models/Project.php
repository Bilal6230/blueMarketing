<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Project extends Model
{
    use HasFactory;

    protected $fillable = [
        'project',
        'address',
        'project_code',
        'location',
        'opening_date',
        'closing_date',
        'corner_charge_percent',
        'facing_charge_percent',
        'logo',
        'is_active',
        'create_by',
        'master_map_path',
        'booking_sale_rates',

    ];

    protected $casts = [
        'booking_sale_rates' => 'array',
        'opening_date' => 'date',
        'closing_date' => 'date',
        'corner_charge_percent' => 'decimal:2',
        'facing_charge_percent' => 'decimal:2',
    ];

    public function zones()
    {
        return $this->belongsToMany(Zone::class, 'project_zones');
    }
    public function headAccountings()
    {
        return $this->belongsToMany(HeadAccounting::class, 'project_head_subheads');
    }
}
