<?php

namespace App\Services\Correspondence;

use App\Services\Communication\CrmEmailTransport;
use App\Services\Communication\WhatsAppService;
use Illuminate\Support\Facades\DB;

final class NoticeElectronicDelivery
{
    private function query(int $project,bool $letter)
    {
        return $letter?RegisterMetadata::outward($project):NoticeDispatch::query($project);
    }

    public static function phone(string $raw): ?string
    {
        if(!preg_match('/^[+0-9 ()-]{8,64}$/D',$raw))return null;
        $phone=str_replace([' ','(',')','-'],'',$raw);
        if(str_starts_with($phone,'00'))$phone='+'.substr($phone,2);
        if(preg_match('/^03[0-9]{9}$/D',$phone))$phone='+92'.substr($phone,1);
        return preg_match('/^\+[1-9][0-9]{7,14}$/D',$phone)&&!str_starts_with($phone,'+920')?$phone:null;
    }

    private function recipient(int $project,object $row,string $channel,bool $lock=false,bool $letter=false): string
    {
        $meta=RegisterMetadata::decode($row->notice_data);
        if($letter){
            abort_unless(in_array($row->status,['Issued','Printed','Hand Delivered','Couriered','Delivered'],true)&&$row->serial&&$row->snapshot,409,'Issue the letter before electronic dispatch.');
            $to=$channel==='email'?trim((string)($meta['recipient_email']??'')):self::phone((string)($meta['recipient_phone']??''));
            abort_unless($channel==='email'?filter_var($to,FILTER_VALIDATE_EMAIL):$to,409,'Recipient contact was not recorded in the issued letter.');
            return $to;
        }
        $identity=app(WhatsAppService::class)->noticeIdentity($row);
        abort_unless($identity,409,'Notice lacks verified historical recipient identity.');
        $q=DB::table('bookings as b')->join('leads as c','c.id','=','b.customer_id')->join('plots as p','p.id','=','b.plot_id')
            ->where('b.project_id',$project)->where('p.project_id',$project)->where('c.project_id',$project)
            ->where('b.id',$identity['booking_id'])->where('b.customer_id',$identity['customer_id'])->where('b.plot_id',$identity['plot_id'])
            ->whereNull('b.deleted_at')->whereNull('c.deleted_at')->whereNull('p.deleted_at')->where('c.is_active',1);
        if(($meta['mode']??'')==='cancellation')$q->where('b.cancel_status','1')->whereNotNull('b.cancel_posted_at');
        else $q->where('b.cancel_status','0')->where('b.status','active')->where('p.sold',1)->whereNotExists(fn($other)=>$other->selectRaw('1')->from('bookings as other')->whereColumn('other.project_id','b.project_id')->whereColumn('other.plot_id','b.plot_id')->whereColumn('other.id','<>','b.id')->where('other.status','active')->where('other.cancel_status','0')->whereNull('other.deleted_at'));
        if($lock)$q->lockForUpdate();
        $lead=$q->first(['c.email','c.mobile_number','c.phone_number']);
        abort_unless($lead,409,'Notice recipient is no longer eligible. Do not send to a new owner.');
        if($channel==='email'){
            $to=strtolower(trim((string)($meta['recipient_email']??'')));
            abort_unless(filter_var($to,FILTER_VALIDATE_EMAIL)&&$to===strtolower(trim((string)$lead->email)),409,'Issued email is missing or changed. Generate a reviewed notice with current contact details.');
            return $to;
        }
        $to=$this->phone((string)$row->contact);
        $current=$this->phone(trim((string)$lead->mobile_number)!==''?(string)$lead->mobile_number:(string)$lead->phone_number);
        abort_unless($to&&$to===$current,409,'Issued phone is missing or changed. Review the recipient.');
        return $to;
    }

    private function state(object $row,string $channel): ?string
    {
        $result=null;
        foreach(RegisterMetadata::decode($row->events) as $event)
            if(($event['details']['channel']??null)===$channel&&str_starts_with($event['action'],'Electronic '))$result=$event['action'];
        return $result;
    }

    private function emailMode(string $to): string
    {
        $mode=CrmEmailTransport::mode();
        abort_unless(filter_var(config('mail.from.address'),FILTER_VALIDATE_EMAIL),503,'Configure an email sender in Service Integrations.');
        CrmEmailTransport::assertAllowed($mode,(string)config('mail.from.address'),$to);
        return $mode;
    }

    private function body(object $row,string $channel,bool $letter=false): string
    {
        if($channel==='sms')return 'Official '.($letter?'letter':'notice').' '.$row->serial.' is available. Please contact the project office for the document and next steps.';
        return trim(html_entity_decode(strip_tags(str_replace(['</p>','<br>','</div>'],["</p>\n","<br>\n","</div>\n"],$row->body_html)),ENT_QUOTES|ENT_HTML5,'UTF-8'));
    }

    public function review(int $project,int $id,bool $letter=false): array
    {
        $row=$this->query($project,$letter)->where('id',$id)->first();abort_unless($row,404);
        $out=[];
        foreach(['email','sms'] as $channel){
            $last=$this->state($row,$channel);
            if($last){$out[$channel]=['available'=>false,'reason'=>$last.'. Review history before any further delivery.'];continue;}
            try{
                $to=$this->recipient($project,$row,$channel,false,$letter);
                if($channel==='email'){
                    $mode=$this->emailMode($to);
                    abort_unless($row->snapshot,409,'Create an individual saved notice PDF first.');
                    // Read verifies snapshot integrity, including project ownership.
                    PrintSnapshot::read($project,$row->snapshot);
                }else{
                    abort_unless(NoticeSmsTransport::ready(),503,'Enable SMS / Twilio in Service Integrations first.');
                    $mode='sms';
                }
                $out[$channel]=['available'=>true,'recipient'=>$to,'body'=>$this->body($row,$channel,$letter),'mode'=>$mode,'serial'=>$row->serial];
            }catch(\Throwable $e){
                $out[$channel]=['available'=>false,'reason'=>$e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface?$e->getMessage():'Delivery configuration or document unavailable.'];
            }
        }
        return $out;
    }

    private function event(int $project,int $id,string $action,array $details,int $actor,bool $letter=false): void
    {
        $row=$this->query($project,$letter)->where('id',$id)->lockForUpdate()->firstOrFail();
        $events=RegisterMetadata::decode($row->events);
        $events[]=['action'=>$action,'user_id'=>$actor,'created_at'=>now()->toDateTimeString(),'details'=>$details];
        $this->query($project,$letter)->where('id',$id)->update(['events'=>json_encode($events,JSON_THROW_ON_ERROR),'updated_by'=>$actor,'updated_at'=>now()]);
    }

    public function send(int $project,int $id,string $channel,string $expected,int $actor,bool $letter=false): array
    {
        // Commit the attempt before contacting a provider; neither timeouts nor a
        // process crash permit an automatic duplicate. Never silently retry.
        $prepared=DB::transaction(function()use($project,$id,$channel,$expected,$actor,$letter){
            $row=$this->query($project,$letter)->where('id',$id)->lockForUpdate()->first();abort_unless($row,404);
            abort_if($this->state($row,$channel)!==null,409,'Delivery already attempted. Review the history; do not resend blindly.');
            $to=$this->recipient($project,$row,$channel,true,$letter);
            abort_unless(hash_equals($to,$expected),409,'Recipient changed. Review again.');
            $mode=$channel==='email'?$this->emailMode($to):'sms';
            $pdf=null;
            if($channel==='email'){
                abort_unless($row->snapshot,409,'Create an individual saved PDF first.');
                $pdf=PrintSnapshot::read($project,$row->snapshot);
                abort_unless(strlen($pdf)<=10*1024*1024,422,'Saved PDF is too large for email delivery.');
            }else abort_unless(NoticeSmsTransport::ready(),503,'Enable SMS / Twilio first.');
            $attempt=bin2hex(random_bytes(16));$details=['channel'=>$channel,'attempt'=>$attempt,'mode'=>$mode,'recipient_hash'=>hash_hmac('sha256',$to,(string)config('app.key'))];
            $this->event($project,$id,'Electronic attempted',$details,$actor,$letter);
            return ['to'=>$to,'mode'=>$mode,'pdf'=>$pdf,'subject'=>$row->subject,'body'=>$this->body($row,$channel,$letter),'details'=>$details];
        });
        try{
            $reference=null;
            if($channel==='email'){
                $from=(string)config('mail.from.address');
                app(CrmEmailTransport::class)->deliver($prepared['mode'],[
                    'from'=>$from,'to'=>$prepared['to'],'subject'=>$prepared['subject'],'body'=>$prepared['body'],
                    'message_id'=>$prepared['details']['attempt'].'@'.($prepared['mode']==='array'?'notice-sandbox.invalid':substr(strrchr($from,'@'),1)),
                    'in_reply_to'=>null,'attachments'=>[['mime'=>'application/pdf','ext'=>'pdf','content'=>base64_encode($prepared['pdf'])]],
                ]);
            }else $reference=app(NoticeSmsTransport::class)->deliver($prepared['to'],$prepared['body']);
        }catch(\Throwable){
            DB::transaction(fn()=>$this->event($project,$id,'Electronic outcome unknown',$prepared['details'],$actor,$letter));
            abort(502,'Delivery was not confirmed. Reconcile with the provider before taking any further action.');
        }
        $sandbox=$prepared['mode']==='array';
        DB::transaction(fn()=>$this->event($project,$id,$sandbox?'Electronic sandbox recorded':'Electronic accepted',$prepared['details']+['provider_reference'=>$reference],$actor,$letter));
        return ['status'=>$sandbox?'sandbox':'accepted','message'=>$sandbox?'Sandbox recorded; no email was sent.':'Provider accepted request; customer delivery has not been confirmed.'];
    }
}
