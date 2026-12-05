<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

final class BookingProposal extends Model
{
    protected $guarded=['id'];
    protected $casts=['snapshot'=>'array','total_price'=>'decimal:2','valid_until'=>'date:Y-m-d'];
    public function number(): string
    {
        return 'PRP-'.$this->project_id.'-'.str_pad((string)($this->root_id??$this->id),8,'0',STR_PAD_LEFT).'-R'.$this->revision;
    }
}
