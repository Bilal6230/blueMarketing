<?php
namespace App\Services\Communication;

use App\Models\Lead;
use App\Models\PendingUpdate;
use App\Models\User;
use App\Support\Crm\LeadRecordAccess;
use App\Support\Crm\IntakeWorkflow;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

final class CrmWhatsAppInbox
{
    public const TYPE='crm_whatsapp_incoming';
    public const NOTE='crm_whatsapp_internal_note';
    public const NOTICE='App\\Notifications\\CrmWhatsAppIncoming';

    public static function enabled(): bool
    {
        return app()->environment('local','testing') && config('communication.whatsapp.crm_inbox_enabled')===true;
    }

    public static function mayRead(User $user,Lead $lead): bool
    {
        return $lead->deleted_at===null && (int)$lead->is_active===1 && $user->can('read lead')
            && LeadRecordAccess::allows($user,$lead,'conversation');
    }

    /** Called only after raw-body HMAC and provider account/sender validation. */
    public function receive(array $event,string $account,string $sender): void
    {
        if(!self::enabled())return;
        $id=$event['id']??null;$from=$event['from']??null;$at=$event['timestamp']??null;$type=$event['type']??null;
        if(!is_string($id)||!preg_match('/^[A-Za-z0-9._=:+\/-]{1,191}$/D',$id)
            ||!is_string($from)||!preg_match('/^[1-9][0-9]{7,14}$/D',$from)
            ||!is_string($at)||!preg_match('/^[0-9]{10}$/D',$at)||(int)$at<946684800||(int)$at>now()->timestamp+300
            ||!in_array($type,['text','image','document','audio','video'],true))return;
        $body='';$media=null;
        if($type==='text'){
            $body=$event['text']['body']??null;
            if(!is_string($body)||trim($body)===''||strlen($body)>16384)return;
        }else{
            $media=$event[$type]['id']??null;
            if(!is_string($media)||!preg_match('/^[0-9]{1,32}$/D',$media))return;
            $body=$event[$type]['caption']??'';
            if(!is_string($body)||strlen($body)>4096)return;
        }
        // Explicit single-project mapping; never infer routing from sender or payload.
        $project=(int)config('communication.whatsapp.crm_inbox_project');
        $actorId=(int)config('communication.whatsapp.crm_inbox_actor');
        if($project<1||$actorId<1||!app(WhatsAppConfiguration::class)->allowsApi($project,$account))
            throw new \DomainException('CRM_INBOX_CONFIGURATION_INVALID');
        DB::transaction(function()use($project,$actorId,$id,$from,$at,$type,$body,$media,$account,$sender){
            app(IntakeWorkflow::class)->lock();
            $actor=WhatsAppAccess::lockedActor($actorId,$project,'read lead','create lead');
            if(!$actor||!LeadApprovalNotifications::projectAccess($actor,$project))
                throw new \DomainException('CRM_INBOX_ACTOR_INVALID');
            $key=hash('sha256',$account.':'.$id);
            $digest=hash_hmac('sha256',json_encode([$sender,$from,$at,$type,$body,$media],JSON_THROW_ON_ERROR),(string)config('app.key'));
            $prior=PendingUpdate::where('table_name',self::TYPE)->where('new_values->key',$key)->first();
            if($prior){
                if((int)$prior->record_id!==$project||!hash_equals($prior->new_values['digest'],$digest))
                    throw new \DomainException('CRM_INBOX_REPLAY_CONFLICT');
                return;
            }
            $phone='+'.$from;$matches=[];$service=app(WhatsAppService::class);
            // Check all projects, including inactive records; ambiguity never auto-links.
            foreach(DB::table('leads')->select('id','project_id','phone_number','mobile_number','whatsapp_number','is_active','deleted_at')->lazyById(500) as $candidate){
                foreach(['phone_number','mobile_number','whatsapp_number'] as $field){
                    if($service->matchesPhone((int)$candidate->project_id,(string)$candidate->$field,$phone)){
                        $matches[]=$candidate;break;
                    }
                }
                if(count($matches)>1)break;
            }
            $lead=null;
            if(count($matches)===1 && (int)$matches[0]->project_id===$project && (int)$matches[0]->is_active===1 && $matches[0]->deleted_at===null){
                $candidate=Lead::where('project_id',$project)->where('is_active',1)->lockForUpdate()->find($matches[0]->id);
                if($candidate && self::mayRead($actor,$candidate))$lead=$candidate;
            }
            $row=PendingUpdate::create(['table_name'=>self::TYPE,'record_id'=>$project,'submitted_by'=>$actorId,
                'status'=>$lead?'approved':'pending','old_values'=>[],'new_values'=>[
                    'key'=>$key,'digest'=>$digest,'account'=>$account,'sender'=>$sender,'lead_id'=>$lead?(int)$lead->id:null,'type'=>$type,'received_at'=>(int)$at,
                    'payload'=>Crypt::encryptString(json_encode(['from'=>$phone,'body'=>$body,'media_id'=>$media],JSON_THROW_ON_ERROR)),
                ]]);
            $this->notify($row,$lead,$project);
            if($lead)app(CrmWhatsAppOffHours::class)->prepare($row,$lead,$actor);
        },3);
    }

    public function notify(PendingUpdate $row,?Lead $lead,int $project): void
    {
        foreach(User::where('status_id',1)->whereNull('deleted_at')->lazyById(100) as $user){
            if(!$this->mayReadReceipt($user,$row,$project,$lead))continue;
            $uuid=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,'crm-incoming:'.$row->id.':'.$user->id);
            $insert=DB::table('notifications')->insertOrIgnore(['id'=>$uuid,'type'=>self::NOTICE,
                'notifiable_type'=>$user->getMorphClass(),'notifiable_id'=>$user->id,
                'data'=>json_encode(['project_id'=>$project,'pending_id'=>(int)$row->id,
                    'title'=>'Incoming WhatsApp inquiry','message'=>$lead?'New message on an accessible lead.':'An incoming inquiry requires identity review.'],JSON_THROW_ON_ERROR),
                'created_at'=>now('UTC'),'updated_at'=>now('UTC')]);
            if($insert)app(NotificationRealtime::class)->changed($user);
        }
        if($lead)app(NotificationRealtime::class)->leadChanged($project,$lead->users()->pluck('users.id')->map(fn($id)=>(int)$id)->all());
    }

    public function mayReadReceipt(User $user,PendingUpdate $row,int $project,?Lead $lead=null): bool
    {
        if($row->table_name!==self::TYPE||(int)$row->record_id!==$project
            ||!LeadApprovalNotifications::projectAccess($user,$project)||!$user->can('read lead'))return false;
        $id=$row->new_values['lead_id']??null;
        if(!$id)return $row->status==='pending' && $user->hasRole('superadmin');
        $lead=$lead??Lead::where('project_id',$project)->find($id);
        return $lead&&(int)$lead->id===(int)$id&&(int)$lead->project_id===$project&&self::mayRead($user,$lead);
    }

    public function history(User $actor,int $project,int $leadId,int $page): array
    {
        $lead=Lead::where('project_id',$project)->findOrFail($leadId);
        abort_unless(self::mayRead($actor,$lead),403);
        // Merge only scoped CRM outbox rows, never notice/finance messages.
        $incoming=PendingUpdate::whereIn('table_name',[self::TYPE,self::NOTE])->where('record_id',$project)
            ->where('new_values->lead_id',$leadId)->selectRaw("id, created_at, 'receipt' as origin");
        $combined=$incoming;
        if(\Illuminate\Support\Facades\Schema::hasTable('whatsapp_outbox')){
            $out=DB::table('whatsapp_outbox')->where('project_id',$project)->where('source_type',CrmWhatsAppIntents::SOURCE)
                ->where('source_id',$leadId)->selectRaw("id, created_at, 'outbound' as origin");
            $combined=$incoming->toBase()->unionAll($out);
        }else $combined=$incoming->toBase();
        $rows=DB::query()->fromSub($combined,'chat_rows')->orderByDesc('created_at')->orderByDesc('id')
            ->orderByDesc('origin')->paginate(25,['*'],'page',$page);
        return ['rows'=>$rows->getCollection()->map(function($entry)use($project,$leadId){
            if($entry->origin==='outbound'){
                $out=DB::table('whatsapp_outbox')->where('project_id',$project)->where('source_type',CrmWhatsAppIntents::SOURCE)
                    ->where('source_id',$leadId)->where('id',$entry->id)->first();
                return ['kind'=>'outbound','type'=>'text','body'=>$out->message,'at'=>(string)$out->created_at,
                    'status'=>$out->status,'media_pending'=>false];
            }
            $row=PendingUpdate::whereIn('table_name',[self::TYPE,self::NOTE])->where('record_id',$project)
                ->where('new_values->lead_id',$leadId)->findOrFail($entry->id);
            $v=$row->new_values;$payload=json_decode(Crypt::decryptString($v['payload']),true,32,JSON_THROW_ON_ERROR);
            return ['kind'=>$row->table_name===self::NOTE?'internal_note':'incoming','type'=>$v['type'],
                'body'=>$payload['body'],'at'=>gmdate('Y-m-d H:i:s',$v['received_at']),
                'media_pending'=>$v['type']!=='text','media_receipt'=>$v['type']!=='text'?(int)$row->id:null];
        })->values(),'page'=>$rows->currentPage(),'last_page'=>$rows->lastPage()];
    }

    public function note(User $actor,int $project,int $leadId,string $body,string $key): void
    {
        DB::transaction(function()use($actor,$project,$leadId,$body,$key){
            $lead=Lead::where('project_id',$project)->lockForUpdate()->findOrFail($leadId);
            abort_unless(self::mayRead($actor,$lead)&&$actor->can('create calllog'),403);
            $digest=hash_hmac('sha256',$body,(string)config('app.key'));
            $prior=PendingUpdate::where('table_name',self::NOTE)->where('record_id',$project)->where('new_values->lead_id',$leadId)
                ->where('submitted_by',$actor->id)->where('new_values->key',$key)->first();
            if($prior){abort_unless(hash_equals($prior->new_values['digest'],$digest),409);return;}
            PendingUpdate::create(['table_name'=>self::NOTE,'record_id'=>$project,'submitted_by'=>$actor->id,'status'=>'approved','old_values'=>[],
                'new_values'=>['lead_id'=>$leadId,'key'=>$key,'digest'=>$digest,'type'=>'text','received_at'=>now()->timestamp,
                    'payload'=>Crypt::encryptString(json_encode(['body'=>$body],JSON_THROW_ON_ERROR))]]);
        },3);
    }
}
