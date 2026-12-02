<?php
namespace App\Services\Correspondence;

use Illuminate\Support\Facades\DB;

/** Explicit project/plot mapping, never inferred from road or plot number. */
final class NoticeBlockMap
{
    public static function read(int $project):array
    {
        $configured=config('correspondence.block_map',[]);
        $map=$configured[$project]??[];
        if(!is_array($map)||!$map)return [];
        $valid=[];
        foreach($map as $id=>$name){
            if(ctype_digit((string)$id)&&(int)$id>0&&is_string($name)&&trim($name)!==''&&mb_strlen(trim($name))<=100)
                $valid[(int)$id]=trim($name);
        }
        if(!$valid)return [];
        $ids=DB::table('plots')->where('project_id',$project)->whereNull('deleted_at')->whereIn('id',array_keys($valid))->pluck('id')->all();
        return array_intersect_key($valid,array_flip($ids));
    }
}
