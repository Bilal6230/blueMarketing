<?php

namespace App\Support\Crm;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class LeadCatalog
{
    public const FIELDS = ['crm_business_type','crm_source','crm_category','email','whatsapp_number','registration_number','city','customer_notes','crm_product','crm_campaign','crm_priority','crm_expected_value'];

    public const KINDS = [
        'business_type'=>['real_estate'=>'Real Estate','digital_agency'=>'Digital Agency','pos'=>'POS','ecommerce'=>'E-Commerce','distribution'=>'Distribution','other'=>'Other'],
        'source'=>['phone'=>'Phone Call','walk_in'=>'Walk-in','referral'=>'Referral','whatsapp'=>'WhatsApp (manual)','facebook'=>'Facebook (manual)','instagram'=>'Instagram (manual)','website'=>'Website (manual)','other'=>'Other'],
        'category'=>['individual'=>'Individual','business'=>'Business','other'=>'Other'],
        'product'=>[], 'campaign'=>[],
        'stage'=>['new'=>'New','qualified'=>'Qualified','proposal'=>'Proposal','negotiation'=>'Negotiation','closed_won'=>'Closed Won','closed_lost'=>'Closed Lost'],
        'priority'=>['low'=>'Low','normal'=>'Normal','high'=>'High','urgent'=>'Urgent'],
    ];

    public function all(): array
    {
        $result = [];
        foreach (self::KINDS as $kind=>$options) {
            $result[$kind]=[];
            foreach ($options as $code=>$label) $result[$kind][$code] = ['label'=>$label,'active'=>true];
        }
        foreach (DB::table('settings')->where('type','crm_catalog')->whereNull('deleted_at')->get(['key','name','value']) as $row) {
            $parts = explode('.', $row->key);
            if (count($parts)!==4 || $parts[0]!=='crm' || $parts[1]!=='catalog' || !isset(self::KINDS[$parts[2]])) continue;
            if (!preg_match('/^[a-z][a-z0-9_]{0,39}$/D',$parts[3]) || str_starts_with($parts[3],'integration_')) continue;
            $result[$parts[2]][$parts[3]] = ['label'=>$row->name,'active'=>$row->value==='1'];
        }
        return $result;
    }

    public function save(array $data): void
    {
        $key = 'crm.catalog.'.$data['kind'].'.'.$data['code'];
        if (str_starts_with($data['code'],'integration_')) {
            throw ValidationException::withMessages(['code'=>'Integration source codes are reserved.']);
        }
        DB::transaction(function () use ($data,$key) {
            $existing = DB::table('settings')->where('key',$key)->lockForUpdate()->first();
            if ($existing && ($existing->type!=='crm_catalog' || $existing->deleted_at!==null)) {
                throw ValidationException::withMessages(['code'=>'This code is reserved or archived.']);
            }
            $values = ['name'=>trim($data['label']),'value'=>$data['active']?'1':'0','type'=>'crm_catalog','category'=>'information','updated_at'=>now()];
            if ($existing) DB::table('settings')->where('id',$existing->id)->update($values);
            else DB::table('settings')->insert($values+['key'=>$key,'created_at'=>now()]);
        },3);
    }

    public function rules(bool $create, ?\App\Models\Lead $lead=null): array
    {
        $catalog=$this->all();
        $rules=[];
        foreach (['crm_business_type'=>'business_type','crm_source'=>'source','crm_category'=>'category','crm_product'=>'product','crm_campaign'=>'campaign','crm_priority'=>'priority'] as $field=>$kind) {
            $allowed=array_keys(array_filter($catalog[$kind],fn ($option)=>$option['active']));
            $current=$lead?->{$field};
            if ($current!==null && $current!=='') $allowed[]=$current;
            $rules[$field]=[$create && $field==='crm_source'?'required':'sometimes','nullable','string','max:40',Rule::in(array_unique($allowed))];
            if ($field==='crm_source' && is_string($current) && str_starts_with($current,'integration_')) {
                $rules[$field]=['sometimes','required',Rule::in([$current])];
            }
        }
        return $rules+[
            'email'=>['sometimes','nullable','email:rfc','max:254'],
            'whatsapp_number'=>['sometimes','nullable','string','max:30','regex:/^[+0-9() .-]+$/D'],
            'registration_number'=>['sometimes','nullable','string','max:100'],
            'city'=>['sometimes','nullable','string','max:100'],
            'customer_notes'=>['sometimes','nullable','string','max:4000'],
            'crm_expected_value'=>['sometimes','nullable','regex:/^\\d{1,16}(?:\\.\\d{1,4})?$/D'],
        ];
    }

    public function validateChanges(array $fields, \App\Models\Lead $lead): void
    {
        // Repeat against the locked record so a stale edit cannot replace an integrated source.
        validator($fields,$this->rules(false,$lead))->validate();
    }
}
