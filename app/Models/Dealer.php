<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
final class Dealer extends Model
{
    protected $fillable=['project_id','project_head_subhead_id','lead_id','name','agency_name','phone','phone_key','whatsapp','address','ntn_available','ntn_number','cnic','cnic_key','visiting_card','photograph','agreement','remarks','is_active','changed_by'];
    protected $casts=['is_active'=>'boolean','ntn_available'=>'boolean'];
    public function account(){return $this->belongsTo(ProjectHeadSubhead::class,'project_head_subhead_id')->withTrashed();}
    public function lead(){return $this->belongsTo(Lead::class);}
    public function getCodeAttribute(): string{return $this->attributes['dealer_code'] ?? 'DLR-'.str_pad((string)$this->id,7,'0',STR_PAD_LEFT);}
}
