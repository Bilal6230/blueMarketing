<?php

namespace App\Support\Crm;

use Illuminate\Database\Connection;
use RuntimeException;

/** Read-only, aggregate evidence; no raw customer or financial records leave the database. */
final class RehearsalSnapshot
{
    public const TABLES=[
        'projects'=>['id','is_active','deleted_at'],
        'users'=>['id','project_id','status_id','deleted_at'],
        'leads'=>['id','project_id','is_active','deleted_at','phone_number','mobile_number','nic_number'],
        'lead_user'=>['id','lead_id','user_id','deleted_at'],
        'works'=>['id','lead_id','user_id','comment','created_at'],
        'bookings'=>['id','project_id','customer_id','total_price','cancel_status','deleted_at'],
        'booking_details'=>['id','booking_id','amount','due_date','deleted_at'],
        'booking_vouchers'=>['id','booking_id','customer_id','ledger_id','customer_ledger_id','project_id'],
        'customer_ledger'=>['id','customer_id','project_id'],
        'ledgers'=>['id'],
        'pending_updates'=>['id','table_name','record_id','submitted_by','status','old_values','new_values'],
    ];

    public function capture(Connection $db,string $key): array
    {
        if(strlen($key)<32)throw new RuntimeException('A stable application key is required.');
        $schema=$db->getSchemaBuilder();$out=[];
        foreach(self::TABLES as $table=>$columns){
            if(!$schema->hasColumns($table,$columns))throw new RuntimeException('Required schema missing: '.$table);
            $ids=hash_init('sha256',HASH_HMAC,$key);
            $data=hash_init('sha256',HASH_HMAC,$key);
            $count=0;
            foreach($db->table($table)->select($columns)->lazyById(1000,'id') as $row){
                $values=(array)$row;
                foreach($values as &$value)if($value!==null)$value=(string)$value;
                unset($value);
                hash_update($ids,json_encode([$values['id']],JSON_THROW_ON_ERROR)."\n");
                hash_update($data,json_encode($values,JSON_THROW_ON_ERROR)."\n");
                ++$count;
            }
            $out[$table]=['count'=>$count,'ids'=>hash_final($ids),'content'=>hash_final($data)];
        }
        return ['version'=>1,'key_check'=>hash_hmac('sha256','crm-rehearsal-v1',$key),'tables'=>$out];
    }

    public static function differences(array $before,array $after): array
    {
        if(($before['version']??null)!==1||($after['version']??null)!==1||
            !is_string($before['key_check']??null)||($before['key_check']??null)!==($after['key_check']??null))
            throw new RuntimeException('Snapshot format or application key differs.');
        $changes=[];
        foreach(self::TABLES as $table=>$columns){
            $a=$before['tables'][$table]??null;$b=$after['tables'][$table]??null;
            foreach(['count','ids','content'] as $field){
                if(!is_array($a)||!is_array($b)||!array_key_exists($field,$a)||!array_key_exists($field,$b)||$a[$field]!==$b[$field])$changes[]=$table.'.'.$field;
            }
        }
        return $changes;
    }
}
