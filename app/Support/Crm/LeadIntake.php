<?php

namespace App\Support\Crm;

use App\Models\Lead;
use App\Models\User;
use App\Models\Work;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Shared manual intake. Caller must authorize the project and run a transaction. */
final class LeadIntake
{
    public function repeat(array $input, User $actor, int $project): ?Lead
    {
        DB::table('projects')->orderBy('id')->lockForUpdate()->pluck('id');
        $keys=$this->keys($input);
        $matches=[];
        foreach (DB::table('leads')->select('id','project_id','is_active','deleted_at','first_name','last_name',
            'phone_number','mobile_number','whatsapp_number','email','nic_number')->lazyById(500) as $row) {
            if (array_intersect($keys,$this->keys((array)$row))) $matches[]=$row;
            if (count($matches)>1) break;
        }
        if (!$matches) return null;
        if (count($matches)!==1) $this->review();
        $match=$matches[0];
        if ((int)$match->project_id!==$project || (int)$match->is_active!==1 || $match->deleted_at!==null) $this->review();
        $lead=Lead::query()->whereKey($match->id)->where('project_id',$project)->where('is_active',1)
            ->whereNull('deleted_at')->lockForUpdate()->first();
        if (!$lead) $this->review();
        $name=fn ($v)=>mb_strtolower(trim(preg_replace('/\s+/u',' ',(string)$v)));
        if ($name($input['first_name']??null)!==$name($lead->first_name)
            || $name($input['last_name']??null)!==$name($lead->last_name)) $this->review();
        $cnic=LegacyIdentity::cnic($input['nic_number']??null);
        $oldCnic=LegacyIdentity::cnic($lead->nic_number);
        if ($cnic!==null && $oldCnic!==null && $cnic!==$oldCnic) $this->review();
        if (!$actor->can('read lead') || (!$actor->hasRole('superadmin') &&
            !$lead->users()->where('users.id',$actor->id)->exists())) $this->review();
        if (!array_intersect($keys,$this->keys($lead->getAttributes()))) $this->review();
        $source=(string)$input['crm_source'];
        $business=(string)($input['crm_business_type']??'');
        Work::create(['lead_id'=>$lead->id,'user_id'=>$actor->id,
            'comment'=>'Repeat inquiry | Source: '.$source.($business!==''?' | Business type: '.$business:''),'type'=>1]);
        return $lead;
    }

    private function keys(array $row): array
    {
        $keys=[];
        foreach (['phone_number','mobile_number','whatsapp_number'] as $field) {
            $raw=trim((string)($row[$field]??''));
            $mobile=LegacyIdentity::mobile($raw);
            if ($mobile!==null) $keys[]='phone:'.$mobile;
            elseif (preg_match('/^[0-9]{7,25}$/D',$raw)) $keys[]='exact:'.$raw;
        }
        $email=mb_strtolower(trim((string)($row['email']??'')));
        if (filter_var($email,FILTER_VALIDATE_EMAIL)) $keys[]='email:'.$email;
        $cnic=LegacyIdentity::cnic($row['nic_number']??null);
        if ($cnic!==null) $keys[]='cnic:'.$cnic;
        return array_values(array_unique($keys));
    }

    private function review(): never
    {
        throw ValidationException::withMessages(['phone_number'=>'This inquiry requires identity review. Ask an authorized CRM administrator to verify the customer before creating a new lead.']);
    }
}
