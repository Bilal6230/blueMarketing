<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class CrmTicket extends Model {
 protected $guarded=['id'];
 protected $casts=['history'=>'array','due_date'=>'date','version'=>'integer'];
 protected $hidden=['id','project_id','request_key','history'];
 public function lead(){return $this->belongsTo(Lead::class);}
 public function assignee(){return $this->belongsTo(User::class,'assigned_to');}
}
