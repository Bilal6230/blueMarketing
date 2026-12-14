<?php
namespace App\Services\Communication;

use App\Models\Lead;
use App\Models\PendingUpdate;
use App\Models\User;
use App\Support\Crm\SlaCalendar;
use Illuminate\Support\Facades\Crypt;

final class CrmWhatsAppOffHours
{
    public function prepare(PendingUpdate $row,Lead $lead,User $actor): void
    {
        if(config('communication.whatsapp.crm_off_hours_enabled')!==true)return;
        $policy=config('crm_sla.projects',[])[(int)$lead->project_id]??null;
        if(!is_array($policy))return;
        SlaCalendar::validate($policy);
        $v=$row->new_values;
        // Do not generate replies for delayed historical deliveries.
        if(abs(now()->timestamp-(int)$v['received_at'])>300)return;
        $local=(new \DateTimeImmutable('@'.$v['received_at']))->setTimezone(new \DateTimeZone($policy['timezone']));
        $date=$local->format('Y-m-d');$clock=$local->format('H:i');
        if(in_array((int)$local->format('N'),$policy['days'])&&!in_array($date,$policy['holidays']??[],true)
            &&$clock>=$policy['opens']&&$clock<$policy['closes'])return;
        $payload=json_decode(Crypt::decryptString($v['payload']),true,32,JSON_THROW_ON_ERROR);
        $raw=trim((string)$lead->mobile_number)?:trim((string)$lead->phone_number);
        if(!app(WhatsAppService::class)->matchesPhone((int)$lead->project_id,$raw,$payload['from']))return;
        $key=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,'crm-off-hours:'.$lead->project_id.':'.$lead->id.':'.$date);
        try{
            app(CrmWhatsAppIntents::class)->prepare((int)$lead->project_id,(int)$lead->id,(int)$actor->id,$key,CrmWhatsAppIntents::OFF_HOURS);
        }catch(\DomainException|\Illuminate\Auth\Access\AuthorizationException){
            // Missing consent, account or permissions never prevents receipt storage.
        }
    }
}
