<?php
namespace App\Services\Communication;

use App\Models\Lead;
use App\Support\Crm\LeadRecordAccess;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** CRM-only, explicitly released sandbox text templates. No arbitrary body or attachment. */
final class CrmWhatsAppIntents
{
    public const SOURCE='crm_lead';
    public const TEMPLATE='crm_follow_up';
    public const LANGUAGE='en';
    public const OFF_HOURS='crm_off_hours';
    public const OFF_HOURS_BODY='Thank you for your message. Our office is currently closed. We will respond during working hours.';
    public const BODY='Hello, we are following up on your inquiry. Please let us know if you need further assistance.';

    public static function approvedTemplate(string $template): bool
    {
        return match($template){
            self::TEMPLATE=>config('communication.whatsapp.crm_template_approved')===true,
            self::OFF_HOURS=>config('communication.whatsapp.crm_off_hours_enabled')===true
                &&config('communication.whatsapp.crm_off_hours_template_approved')===true,
            default=>false,
        };
    }

    public static function body(string $template): string
    {
        return match($template){self::TEMPLATE=>self::BODY,self::OFF_HOURS=>self::OFF_HOURS_BODY,
            default=>throw new \DomainException('CRM_WHATSAPP_TEMPLATE_INVALID')};
    }

    public static function enabled(): bool
    {
        return app()->environment('local','testing')
            && config('communication.whatsapp.crm_sandbox_enabled')===true;
    }

    private function source(int $project,int $leadId,int $actorId): Lead
    {
        $actor=WhatsAppAccess::lockedActor($actorId,$project,'read lead','create calllog');
        $lead=Lead::where('project_id',$project)->where('is_active',1)->whereNull('deleted_at')
            ->lockForUpdate()->find($leadId);
        if(!$actor||!$lead||!LeadRecordAccess::allows($actor,$lead,'conversation'))
            throw new AuthorizationException();
        return $lead;
    }

    private function phone(Lead $lead): string
    {
        $service=app(WhatsAppService::class);
        // Match the existing consent service's authoritative contact selection.
        $raw=trim((string)$lead->mobile_number)?:trim((string)$lead->phone_number);
        $phone=$service->normalizePhone((int)$lead->project_id,$raw);
        if(trim((string)$lead->whatsapp_number)!==''&&!$service->matchesPhone((int)$lead->project_id,(string)$lead->whatsapp_number,$phone))
            throw new \DomainException('CRM_WHATSAPP_CONTACT_MISMATCH');
        return $phone;
    }

    private function consent(Lead $lead,string $phone): bool
    {
        if(!Schema::hasTable('whatsapp_consent_events'))return false;
        $latest=DB::table('whatsapp_consent_events')->where('project_id',$lead->project_id)
            ->where('customer_id',$lead->id)->orderByDesc('id')->lockForUpdate()->first();
        return $latest&&(bool)$latest->opted_in&&$latest->phone===$phone;
    }

    /** Trusted server caller only; project and actor must originate from authenticated context. */
    public function prepare(int $project,int $leadId,int $actorId,string $requestKey,string $template=self::TEMPLATE,?string $attachment=null): int
    {
        if(!self::enabled()||!in_array($template,[self::TEMPLATE,self::OFF_HOURS],true)||$attachment!==null
            ||!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/Di',$requestKey))
            throw new \DomainException('CRM_WHATSAPP_INTENT_NOT_ALLOWED');
        try {
            return DB::transaction(function()use($project,$leadId,$actorId,$requestKey,$template){
                if($template===self::OFF_HOURS&&!self::approvedTemplate($template))throw new \DomainException('CRM_WHATSAPP_TEMPLATE_INVALID');
                $active=DB::table('projects')->where('id',$project)->where('is_active',1)->whereNull('deleted_at')->lockForUpdate()->first();
                if(!$active)throw new AuthorizationException();
                $lead=$this->source($project,$leadId,$actorId);
                $phone=$this->phone($lead);
                $account=config('communication.whatsapp.api.business_account_id');
                if(!app(WhatsAppConfiguration::class)->allowsApi($project,$account)
                    ||!$this->consent($lead,$phone)||!self::sandboxRecipient($phone))
                    throw new \DomainException('CRM_WHATSAPP_NOT_ELIGIBLE');
                $key=hash('sha256','crm-whatsapp:'.$project.':'.strtolower($requestKey));
                $prior=DB::table('whatsapp_outbox')->where('project_id',$project)->where('idempotency_key',$key)->lockForUpdate()->first();
                if($prior){
                    if($prior->source_type!==self::SOURCE||(int)$prior->source_id!==$leadId||(int)$prior->created_by!==$actorId
                        ||$prior->recipient_phone!==$phone||$prior->message!==self::body($template))
                        throw new \DomainException('CRM_WHATSAPP_INTENT_CONFLICT');
                    return (int)$prior->id;
                }
                return (int)DB::table('whatsapp_outbox')->insertGetId([
                    'project_id'=>$project,'source_type'=>self::SOURCE,'source_id'=>$leadId,
                    'recipient_phone'=>$phone,'message'=>self::body($template),'mode'=>'api','status'=>'prepared',
                    'idempotency_key'=>$key,'created_by'=>$actorId,
                    'metadata'=>WhatsAppOutbox::audit(['delivery_blocked'=>true,'consent_verified'=>false,
                        'template'=>$template,'language'=>self::LANGUAGE,
                        'prepared_account'=>$account,'prepared_sender'=>config('communication.whatsapp.api.phone_number_id')],
                        'prepared',0,null,$actorId),
                    'created_at'=>now('UTC'),'updated_at'=>now('UTC'),
                ]);
            },3);
        } catch(\Illuminate\Database\QueryException) {
            throw new \RuntimeException('CRM_WHATSAPP_PERSISTENCE_FAILED');
        }
    }

    public static function sandboxRecipient(string $phone): bool
    {
        $list=json_decode((string)config('communication.whatsapp.sandbox_recipients'),true);
        if(!is_array($list)||!array_is_list($list)||count($list)<1||count($list)>10)return false;
        foreach($list as $value)if(!is_string($value)||!preg_match('/^\+[1-9][0-9]{7,14}$/D',$value))return false;
        return in_array($phone,$list,true);
    }

    public function eligible(object $row,int $project,array $meta): bool
    {
        if(!self::enabled()||$row->source_type!==self::SOURCE||(int)$row->project_id!==$project
            ||$row->mode!=='api'||!self::approvedTemplate($meta['template']??'')||$row->message!==self::body($meta['template'])||$row->attachment_path!==null||$row->attachment_sha256!==null
            ||($meta['language']??null)!==self::LANGUAGE
            ||($meta['prepared_account']??null)!==$row->provider_account_id
            ||($meta['prepared_sender']??null)!==config('communication.whatsapp.api.phone_number_id')
            ||!self::sandboxRecipient($row->recipient_phone))return false;
        try{
            $lead=$this->source($project,(int)$row->source_id,(int)$row->created_by);
            return $this->phone($lead)===$row->recipient_phone&&$this->consent($lead,$row->recipient_phone);
        }catch(AuthorizationException|\DomainException){return false;}
    }
}
