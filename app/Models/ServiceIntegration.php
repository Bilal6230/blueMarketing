<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class ServiceIntegration extends Model
{
    protected $fillable=['service','configuration','revision','created_by','updated_by','last_tested_at','audit'];
    protected $hidden=['configuration','audit'];
    protected $casts=['configuration'=>'encrypted:array','audit'=>'array','revision'=>'integer','last_tested_at'=>'datetime'];
}
