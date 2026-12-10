<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Plot extends Model
{
    use \App\Models\Concerns\PreservesDeletedRecords;
    use HasFactory;

    protected $fillable = [
        'name',
        'type',
        'size',
        'unit',
        'amount',
        'description',
        'is_corner',
        'project_id',
        'sector_id',
        'block_id',
        'road_id',
        'facing_id',
        'is_active',
        'sold',
        'plot_history',
        'map_polygon',
        'create_by',

    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'map_polygon' => 'array',
    ];

    public function sector()
    {
        return $this->belongsTo(Zone::class, 'sector_id');
    }

    public function block()
    {
        return $this->belongsTo(Block::class);
    }

    public function holdPlots()
    {
        return $this->hasOne(HoldPlot::class);
    }
    public function bookings()
    {
        return $this->hasMany(Booking::class, 'plot_id', 'id');
    }
    public function projectHeadSubheads()
    {
        return $this->hasMany(ProjectHeadSubhead::class, 'plot_id', 'id');
    }


}
