<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class AiChatMessage extends Model
{
    protected $guarded=[];
    protected $hidden=['content','metadata'];
    protected $casts=['content'=>'encrypted','metadata'=>'array','quota_date'=>'date',
        'audio_seconds'=>'decimal:3','reserved_audio_seconds'=>'decimal:3','estimated_cost'=>'decimal:8'];
}
