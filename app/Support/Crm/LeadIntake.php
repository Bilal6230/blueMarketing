<?php

namespace App\Support\Crm;

use App\Models\Lead;
use App\Models\User;
use App\Models\Work;
use App\Services\Communication\RepeatInquiryNotifications;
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
        $fields=[];
        $candidateIds=[];
        foreach (DB::table('leads')->select('id','project_id','is_active','deleted_at','first_name','last_name',
            'phone_number','mobile_number','whatsapp_number','email','nic_number')->lazyById(500) as $row) {
            $matched=array_intersect($keys,$this->keys((array)$row));
            if ($matched) {
                $matches[]=$row;
                $candidateIds[]=(int)$row->id;
                foreach (array_keys($matched) as $field) $fields[$field]=true;
            }
        }
        if (!$matches) return null;
        $this->candidateIds=$candidateIds;
        // Lock actual matching records before canonical resolution. A link is
        // identity evidence, never authorization to read another lead.
        $workflow=app(IntakeWorkflow::class);
        $members=Lead::query()->whereIn('id',$candidateIds)->where('project_id',$project)
            ->where('is_active',1)->orderBy('id')->lockForUpdate()->get();
        if ($members->count()!==count($candidateIds)
            || !$members->every(fn ($member)=>RepeatInquiryNotifications::mayRead($actor,$member)
                && $this->matches($input,$member))) {
            $this->review(array_keys($fields),'An existing identity match requires authorized review.');
        }
        $roots=$members->map(fn ($member)=>$workflow->root((int)$member->id,$project))->unique()->values();
        if ($roots->count()!==1) $this->review(array_keys($fields),'Multiple possible customer records match the submitted identity details.');
        $lead=Lead::query()->whereKey($roots->first())->where('project_id',$project)->where('is_active',1)
            ->lockForUpdate()->first();
        if (!$lead || !RepeatInquiryNotifications::mayRead($actor,$lead)) {
            $this->review(array_keys($fields),'An existing identity match requires authorized review.');
        }
        $name=fn ($v)=>mb_strtolower(trim(preg_replace('/\s+/u',' ',(string)$v)));
        // Check record authorization BEFORE revealing any mismatch details.
        if (!$actor->can('read lead') || (!$actor->hasRole('superadmin') &&
            !$lead->users()->where('users.id',$actor->id)->exists())) $this->review(array_keys($fields),'An existing identity match requires authorized review.');
        $nameErrors=[];
        // The same full name can be split differently between the two fields.
        // Compare the combined normalized name; do not require real names to
        // follow one particular split. Contact identity and project checks above still apply.
        if ($name(($input['first_name']??'').' '.($input['last_name']??'')) !== $name($lead->first_name.' '.$lead->last_name)) {
            foreach (['first_name','last_name'] as $field) {
                if ($name($input[$field]??null)!==$name($lead->{$field})) {
                    $nameErrors[$field]=($field==='first_name'?'First name':'Last name').' does not match the existing customer identity.';
                }
            }
        }
        if ($nameErrors) $this->review(array_keys($fields),'The matched customer name differs.',$nameErrors);
        $cnic=LegacyIdentity::cnic($input['nic_number']??null);
        $oldCnic=LegacyIdentity::cnic($lead->nic_number);
        if ($cnic!==null && $oldCnic!==null && $cnic!==$oldCnic) $this->review(array_keys($fields),'The matched customer CNIC differs.',['nic_number'=>'CNIC does not match the existing customer identity.']);
        // The incoming contact may belong to an explicitly linked alias, not the canonical record.
        $source=(string)$input['crm_source'];
        $business=(string)($input['crm_business_type']??'');
        $work=Work::create(['lead_id'=>$lead->id,'user_id'=>$actor->id,
            'comment'=>'Repeat inquiry | Source: '.$source.($business!==''?' | Business type: '.$business:'').self::opportunityComment($input),'type'=>1]);
        app(\App\Services\Communication\RepeatInquiryNotifications::class)->record($lead,$work);
        return $lead;
    }

    public static function opportunityComment(array $input): string
    {
        $parts=[];
        foreach (['crm_product'=>'Product','crm_campaign'=>'Campaign','crm_priority'=>'Priority','crm_expected_value'=>'Expected value'] as $field=>$label) {
            if (isset($input[$field]) && $input[$field]!=='') $parts[]=$label.': '.$input[$field];
        }
        return $parts?' | '.implode(' | ',$parts):'';
    }

    private array $candidateIds=[];

    public function matches(array $input,Lead $lead): bool
    {
        return (bool)array_intersect($this->keys($input),$this->keys($lead->getAttributes()));
    }

    private function keys(array $row): array
    {
        $keys=[];
        foreach (['phone_number','mobile_number','whatsapp_number'] as $field) {
            $raw=trim((string)($row[$field]??''));
            $mobile=LegacyIdentity::mobile($raw);
            if ($mobile!==null) $keys[$field]='phone:'.$mobile;
            elseif (preg_match('/^[0-9]{7,25}$/D',$raw)) $keys[$field]='exact:'.$raw;
        }
        $email=mb_strtolower(trim((string)($row['email']??'')));
        if (filter_var($email,FILTER_VALIDATE_EMAIL)) $keys['email']='email:'.$email;
        $cnic=LegacyIdentity::cnic($row['nic_number']??null);
        if ($cnic!==null) $keys['nic_number']='cnic:'.$cnic;
        return $keys;
    }

    private function review(array $fields, string $reason, array $additional=[]): never
    {
        $labels=['phone_number'=>'First phone number','mobile_number'=>'Second phone number',
            'whatsapp_number'=>'WhatsApp number','email'=>'Email','nic_number'=>'CNIC'];
        $errors=[];
        foreach ($fields as $field) {
            $errors[$field]=($labels[$field]??'Identity field').' matches an existing customer record. '.$reason.' Ask an authorized CRM administrator to review.';
        }
        $exception=new IdentityReviewRequired(validator([],[]));
        foreach ($errors+$additional as $field=>$message) $exception->validator->errors()->add($field,$message);
        $exception->candidateIds=$this->candidateIds;
        throw $exception;
    }
}
