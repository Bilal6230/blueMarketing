<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

final class AiChatSession extends Model
{
    use HasUuids;
    protected $guarded=[];
    protected $hidden=['context_summary','workflow_state'];
    protected $casts=['context_summary'=>'encrypted','workflow_state'=>'encrypted:array','last_message_at'=>'datetime'];
}
