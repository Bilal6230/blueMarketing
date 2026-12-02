<?php
namespace App\Services\Correspondence;

use Illuminate\Validation\ValidationException;

final class NoticeRecipientSelection
{
    public static function eligible(array $row,string $mode):bool
    {
        return $mode==='general'
            ? ($row['evidence_status']??null)==='Not required'
            : ($row['evidence_status']??null)==='Verified';
    }

    public static function ids(array $rows,string $mode):array
    {
        return array_values(array_map(fn($row)=>(int)$row['booking_id'],
            array_filter($rows,fn($row)=>self::eligible($row,$mode))));
    }

    /** Validate against fresh project-scoped, filtered audience; never trust client amounts. */
    public static function validate(array $rows,array $requested,string $mode):array
    {
        $ids=array_map('intval',$requested);
        if(!$ids || count($ids)!==count(array_unique($ids)) || array_diff($ids,self::ids($rows,$mode)))
            throw ValidationException::withMessages(['booking_ids'=>'Selection contains unavailable or unverified recipients. Refresh and select again.']);
        $byId=array_column($rows,null,'booking_id');
        return array_map(fn($id)=>$byId[$id],$ids);
    }
}
