<?php
namespace App\Services\Communication;

use App\Models\Lead;
use App\Models\PendingUpdate;
use App\Models\User;
use App\Support\Crm\IntakeWorkflow;
use App\Support\Crm\LeadRecordAccess;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

final class CrmEmail
{
    public const TYPE='crm_email_message';
    public const NOTICE='App\\Notifications\\CrmEmailReceived';

    public static function enabled(): bool
    {
        return app()->environment('local','testing')&&config('crm_email.enabled')===true;
    }

    public static function mayRead(User $actor,Lead $lead): bool
    {
        return $lead->deleted_at===null&&(int)$lead->is_active===1
            &&LeadApprovalNotifications::projectAccess($actor,(int)$lead->project_id)
            &&$actor->can('read lead')&&LeadRecordAccess::allows($actor,$lead,'conversation');
    }

    private function lead(User $actor,int $project,int $id,bool $write=false): Lead
    {
        $q=Lead::where('project_id',$project)->whereNull('deleted_at')->where('is_active',1);
        $lead=($write?$q->lockForUpdate():$q)->findOrFail($id);
        abort_unless(self::mayRead($actor,$lead)&&(!$write||$actor->can('create calllog')),403);
        return $lead;
    }

    private function address(string $value): string
    {
        $value=strtolower(trim($value));
        abort_unless(strlen($value)<=254&&filter_var($value,FILTER_VALIDATE_EMAIL),422,'Invalid email address.');
        return $value;
    }

    private function attachments(array $items): array
    {
        abort_unless(count($items)<=3,422);
        $total=0;$out=[];
        foreach($items as $item){
            $bytes=base64_decode($item['content'],true);
            abort_unless(is_string($bytes)&&$bytes!==''&&strlen($bytes)<=524288,422);
            $total+=strlen($bytes);abort_unless($total<=1048576,422);
            $mime=(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
            $ext=match($mime){'application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png',default=>null};
            abort_unless($ext!==null,422,'Unsupported attachment.');
            $out[]=['mime'=>$mime,'ext'=>$ext,'content'=>base64_encode($bytes)];
        }
        return $out;
    }

    private function payload(PendingUpdate $row): array
    {
        return json_decode(Crypt::decryptString($row->new_values['payload']),true,32,JSON_THROW_ON_ERROR);
    }

    private function store(int $project,int $actor,?int $lead,string $key,string $direction,array $payload,?string $thread,?string $parent): PendingUpdate
    {
        $digest=hash_hmac('sha256',json_encode([$payload,$thread,$parent,$direction,$actor,$lead],JSON_THROW_ON_ERROR),(string)config('app.key'));
        $prior=PendingUpdate::where('table_name',self::TYPE)->where('new_values->key',$key)->first();
        if($prior){
            abort_unless((int)$prior->record_id===$project&&hash_equals($prior->new_values['digest'],$digest),409);
            return $prior;
        }
        return PendingUpdate::create(['table_name'=>self::TYPE,'record_id'=>$project,'submitted_by'=>$actor,
            'status'=>$lead?'approved':'pending','old_values'=>[],'new_values'=>[
                'lead_id'=>$lead,'key'=>$key,'digest'=>$digest,'direction'=>$direction,'thread'=>$thread??$key,
                'delivery'=>$direction==='inbound'?'received':'prepared','parent'=>$parent,
                'payload'=>Crypt::encryptString(json_encode($payload,JSON_THROW_ON_ERROR)),
            ]]);
    }

    public function inbound(array $data): void
    {
        abort_unless(self::enabled(),404);
        $project=(int)config('crm_email.project');$actorId=(int)config('crm_email.actor');
        $from=$this->address($data['from']);$to=$this->address($data['to']);
        abort_unless($to===$this->address((string)config('crm_email.mailbox')),403);
        $key=hash('sha256','inbound:'.$to.':'.$data['message_id']);
        $payload=['from'=>$from,'to'=>$to,'subject'=>$data['subject'],'body'=>$data['body'],
            'message_id'=>$data['message_id'],'in_reply_to'=>$data['in_reply_to']??null,
            'attachments'=>$this->attachments($data['attachments']??[])];
        $fingerprint=hash_hmac('sha256',json_encode($payload,JSON_THROW_ON_ERROR),(string)config('app.key'));
        DB::transaction(function()use($project,$actorId,$from,$key,$payload,$fingerprint){
            app(IntakeWorkflow::class)->lock();
            $actor=User::find($actorId);
            abort_unless($actor&&LeadApprovalNotifications::projectAccess($actor,$project)&&$actor->can('read lead'),403);
            $prior=PendingUpdate::where('table_name',self::TYPE)->where('new_values->key',$key)->first();
            if($prior){
                abort_unless((int)$prior->record_id===$project&&hash_equals($prior->new_values['inbound_fingerprint']??'', $fingerprint),409);
                return;
            }
            $matches=Lead::whereRaw('LOWER(TRIM(email)) = ?',[$from])->limit(2)->lockForUpdate()->get();
            $lead=$matches->count()===1?$matches->first():null;
            if($lead&&((int)$lead->project_id!==$project||!self::mayRead($actor,$lead)))$lead=null;
            $thread=null;$parent=null;
            if($lead&&!empty($payload['in_reply_to'])){
                $p=PendingUpdate::where('table_name',self::TYPE)->where('record_id',$project)
                    ->where('new_values->lead_id',(int)$lead->id)
                    ->where('new_values->message_id_hash',hash('sha256',$payload['in_reply_to']))->first();
                if($p){
                    $previous=$this->payload($p);
                    if($previous['from']===$from||$previous['to']===$from){
                        $thread=$p->new_values['thread'];$parent=$p->new_values['key'];
                    }
                }
            }
            $row=$this->store($project,$actorId,$lead?(int)$lead->id:null,$key,'inbound',$payload,$thread,$parent);
            $v=$row->new_values;$v['inbound_fingerprint']=$fingerprint;$v['message_id_hash']=hash('sha256',$payload['message_id']);
            $row->update(['new_values'=>$v]);
            $this->notify($row,$lead,$project);
        },3);
    }

    public function prepare(User $actor,int $project,int $id,array $data): int
    {
        abort_unless(self::enabled()&&$project===(int)config('crm_email.project'),404);
        return DB::transaction(function()use($actor,$project,$id,$data){
            // Match inbound lock order and serialize replay keys even across leads.
            app(IntakeWorkflow::class)->lock();
            $lead=$this->lead($actor,$project,$id,true);
            $to=$this->address((string)$lead->email);$from=$this->address((string)config('crm_email.mailbox'));
            $mode=CrmEmailTransport::mode();
            CrmEmailTransport::assertAllowed($mode,$from,$to);
            $body=$data['template']==='follow_up'?'Thank you for your inquiry. Please let us know if you need further assistance.':($data['body']??'');
            abort_unless(trim($body)!=='',422);
            $key=hash('sha256','outbound:'.$project.':'.strtolower($data['key']));
            $thread=null;$parent=null;$reply=null;
            if(!empty($data['reply_to'])){
                $p=PendingUpdate::where('table_name',self::TYPE)->where('record_id',$project)
                    ->where('new_values->lead_id',$id)->findOrFail($data['reply_to']);
                $thread=$p->new_values['thread'];$parent=$p->new_values['key'];
                $previous=$this->payload($p);
                abort_unless($previous['from']===$to||$previous['to']===$to,409);
                $reply=$previous['message_id'];
            }
            $messageId=$key.'@'.($mode==='smtp'?substr(strrchr($from,'@'),1):'crm-sandbox.invalid');
            $payload=['from'=>$from,'to'=>$to,'subject'=>$data['subject'],'body'=>$body,'message_id'=>$messageId,
                'in_reply_to'=>$reply,'transport'=>$mode,'attachments'=>$this->attachments($data['attachments']??[])];
            $row=$this->store($project,(int)$actor->id,$id,$key,'outbound',$payload,$thread,$parent);
            $v=$row->new_values;
            if(!isset($v['message_id_hash'])){$v['message_id_hash']=hash('sha256',$messageId);$row->update(['new_values'=>$v]);}
            return (int)$row->id;
        },3);
    }

    public function sandboxSend(User $actor,int $project,int $id): void
    {
        $this->send($actor,$project,$id,'array');
    }

    public function send(User $actor,int $project,int $id,?string $expectedMode=null): void
    {
        abort_unless(self::enabled()&&$project===(int)config('crm_email.project'),404);
        $payload=DB::transaction(function()use($actor,$project,$id,$expectedMode){
            app(IntakeWorkflow::class)->lock();
            $row=PendingUpdate::where('table_name',self::TYPE)->where('record_id',$project)->lockForUpdate()->findOrFail($id);
            $v=$row->new_values;
            abort_unless($v['direction']==='outbound'&&(int)$row->submitted_by===(int)$actor->id,403);
            $lead=$this->lead($actor,$project,(int)$v['lead_id'],true);
            $p=$this->payload($row);
            abort_unless($p['to']===$this->address((string)$lead->email)&&$p['from']===$this->address((string)config('crm_email.mailbox')),409);
            $mode=$p['transport']??'array';
            abort_unless($expectedMode===null||$expectedMode===$mode,409,'Email transport mismatch.');
            if(in_array($v['delivery'],['sandbox_sent','smtp_accepted'],true))return null;
            CrmEmailTransport::assertAllowed($mode,$p['from'],$p['to']);
            abort_unless($v['delivery']==='prepared',409);
            $v['delivery']='sending';$row->update(['new_values'=>$v]);
            return $p;
        },3);
        if(!$payload)return;
        $state='uncertain';
        try{
            $mode=$payload['transport']??'array';
            app(CrmEmailTransport::class)->deliver($mode,$payload);
            $state=$mode==='smtp'?'smtp_accepted':'sandbox_sent';
        }catch(\Throwable){
            // No raw email, address, credentials or provider exception logged.
        }
        DB::transaction(function()use($project,$id,$state){
            $row=PendingUpdate::where('table_name',self::TYPE)->where('record_id',$project)->lockForUpdate()->findOrFail($id);
            $v=$row->new_values;$v['delivery']=$state;$row->update(['new_values'=>$v]);
        });
        abort_unless(in_array($state,['sandbox_sent','smtp_accepted'],true),503,'Email delivery outcome uncertain; do not retry.');
        $row=PendingUpdate::where('table_name',self::TYPE)->where('record_id',$project)->findOrFail($id);
        $lead=Lead::where('project_id',$project)->find($row->new_values['lead_id']);
        if($lead)app(NotificationRealtime::class)->leadChanged($project,$lead->users()->pluck('users.id')->map(fn($id)=>(int)$id)->all());
    }

    public function history(User $actor,int $project,int $id,int $page): array
    {
        $this->lead($actor,$project,$id);
        $rows=PendingUpdate::where('table_name',self::TYPE)->where('record_id',$project)->where('new_values->lead_id',$id)
            ->latest('id')->paginate(25,['*'],'page',$page);
        return ['rows'=>$rows->getCollection()->map(function($row)use($actor){
            $v=$row->new_values;$p=$this->payload($row);
            return ['id'=>(int)$row->id,'direction'=>$v['direction'],'status'=>$v['delivery'],'thread'=>$v['thread'],
                'subject'=>$p['subject'],'body'=>$p['body'],'at'=>(string)$row->created_at,'attachments'=>count($p['attachments']),
                'transport'=>$p['transport']??'array',
                'can_send'=>self::enabled()&&($p['transport']??'array')===config('crm_email.transport','array')&&$actor->can('create calllog')&&(int)$row->submitted_by===(int)$actor->id&&$v['delivery']==='prepared'];
        })->values(),'page'=>$rows->currentPage(),'last_page'=>$rows->lastPage()];
    }

    public function download(User $actor,int $project,int $id,int $index)
    {
        $row=PendingUpdate::where('table_name',self::TYPE)->where('record_id',$project)->findOrFail($id);
        $this->lead($actor,$project,(int)$row->new_values['lead_id']);
        $a=$this->payload($row)['attachments'][$index]??null;abort_unless($a,404);
        return response(base64_decode($a['content'],true),200,['Content-Type'=>'application/octet-stream',
            'Content-Disposition'=>'attachment; filename="email-attachment.'.$a['ext'].'"','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
    }

    public function mayReadReceipt(User $actor,PendingUpdate $row,int $project): bool
    {
        if($row->table_name!==self::TYPE||(int)$row->record_id!==$project
            ||!LeadApprovalNotifications::projectAccess($actor,$project)||!$actor->can('read lead'))return false;
        $id=$row->new_values['lead_id']??null;
        if(!$id)return $actor->hasRole('superadmin');
        $lead=Lead::where('project_id',$project)->find($id);
        return $lead&&self::mayRead($actor,$lead);
    }

    public function review(User $actor,int $project)
    {
        abort_unless($actor->hasRole('superadmin')&&$actor->can('read lead')&&LeadApprovalNotifications::projectAccess($actor,$project),403);
        return PendingUpdate::where('table_name',self::TYPE)->where('record_id',$project)->where('status','pending')
            ->latest('id')->paginate(25)->through(function($row){
                $p=$this->payload($row);
                return ['from'=>$p['from'],'subject'=>$p['subject'],'body'=>$p['body'],'at'=>(string)$row->created_at];
            });
    }

    private function notify(PendingUpdate $row,?Lead $lead,int $project): void
    {
        foreach(User::where('status_id',1)->whereNull('deleted_at')->lazyById(100) as $user){
            if(!$this->mayReadReceipt($user,$row,$project))continue;
            $id=(string)\Ramsey\Uuid\Uuid::uuid5(\Ramsey\Uuid\Uuid::NAMESPACE_URL,'crm-email:'.$row->id.':'.$user->id);
            if(DB::table('notifications')->insertOrIgnore(['id'=>$id,'type'=>self::NOTICE,
                'notifiable_type'=>$user->getMorphClass(),'notifiable_id'=>$user->id,
                'data'=>json_encode(['project_id'=>$project,'pending_id'=>(int)$row->id,'title'=>'Incoming CRM email',
                    'message'=>$lead?'New email on an accessible lead.':'An email requires identity review.'],JSON_THROW_ON_ERROR),
                'created_at'=>now(),'updated_at'=>now()]))app(NotificationRealtime::class)->changed($user);
        }
        if($lead)app(NotificationRealtime::class)->leadChanged($project,$lead->users()->pluck('users.id')->map(fn($id)=>(int)$id)->all());
    }
}
