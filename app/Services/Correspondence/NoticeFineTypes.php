<?php
namespace App\Services\Correspondence;

use DomainException;
use Illuminate\Support\Facades\DB;

/** Explicit classification; an empty configured list means no fine types only when explicitly confirmed. */
final class NoticeFineTypes
{
    public static function classify(int $project, int $type): string
    {
        $map=config('correspondence.project_fine_types',[]);
        $configured=$map[$project]??null;
        if($configured===null){
            $legacy=trim((string)config('correspondence.fine_type_ids',''));
            if($legacy==='')throw new DomainException('FINE_TYPE_MAPPING_REQUIRED');
            $configured=explode(',',$legacy);
        }
        if(!is_array($configured))throw new DomainException('FINE_TYPE_MAPPING_INVALID');
        $ids=[];
        foreach($configured as $id){
            if(!is_scalar($id)||!ctype_digit((string)$id)||(int)$id<1)throw new DomainException('FINE_TYPE_MAPPING_INVALID');
            $ids[]=(int)$id;
        }
        $known=DB::table('charge_types')->whereIn('id',array_unique(array_merge($ids,[$type])))->pluck('id')->map(fn($id)=>(int)$id)->all();
        if(array_diff(array_merge($ids,[$type]),$known))throw new DomainException('FINE_TYPE_MAPPING_INVALID');
        return in_array($type,$ids,true)?'fine':'other';
    }
}
