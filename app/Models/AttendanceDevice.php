<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AttendanceDevice extends Model
{
    protected $fillable = ['project_id', 'name', 'vendor', 'model', 'host', 'port', 'connection_type', 'protocol', 'username', 'password', 'enabled'];

    protected $casts = [
        'password' => 'encrypted',
        'enabled' => 'boolean',
        'cloud_auto_import' => 'boolean',
        'push_last_seen_at' => 'datetime',
    ];

    public function mappings()
    {
        return $this->hasMany(AttendanceDeviceUserMapping::class);
    }
}
