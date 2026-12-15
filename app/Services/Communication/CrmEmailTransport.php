<?php
namespace App\Services\Communication;

use Illuminate\Support\Facades\Mail;

class CrmEmailTransport
{
    public static function mode(): string
    {
        $mode=config('crm_email.transport','array');
        abort_unless(in_array($mode,['array','smtp'],true),503,'Invalid CRM email transport.');
        return $mode;
    }

    public static function assertAllowed(string $mode,string $from,string $to): void
    {
        abort_unless($mode===self::mode(),409,'Email transport changed; prepare a new email.');
        if($mode==='array'){
            abort_unless(config('mail.mailers.array.transport')==='array',503);
            return;
        }
        // Real sends restricted to explicitly opted-in local test environment and exact recipients.
        abort_unless(app()->environment('local','testing')&&config('crm_email.live_enabled')===true
            &&config('crm_email.test_only')===true,403,'Real CRM email requires test-only release.');
        $list=json_decode((string)config('crm_email.test_recipients'),true);
        abort_unless(is_array($list)&&array_is_list($list)&&count($list)>0&&count($list)<=10,403,'Configure test recipients.');
        foreach($list as $address)
            abort_unless(is_string($address)&&filter_var($address,FILTER_VALIDATE_EMAIL),403,'Invalid test recipient configuration.');
        abort_unless(in_array(strtolower($to),array_map('strtolower',$list),true),403,'Recipient is not approved for real testing.');
        $mail=config('mail.mailers.crm_gmail',[]);
        abort_unless(($mail['transport']??null)==='smtp'&&($mail['host']??null)==='smtp.gmail.com'
            &&(int)($mail['port']??0)===587&&($mail['require_tls']??null)===true
            &&($mail['scheme']??null)==='smtp'&&empty($mail['url'])
            &&is_string($mail['username']??null)&&strtolower($mail['username'])===strtolower($from)
            &&is_string($mail['password']??null)&&trim($mail['password'])!==''
            &&strtolower((string)config('crm_email.mailbox'))===strtolower($from),503,'Gmail SMTP configuration incomplete.');
    }

    public function deliver(string $mode,array $payload): void
    {
        self::assertAllowed($mode,$payload['from'],$payload['to']);
        Mail::mailer($mode==='smtp'?'crm_gmail':'array')->raw($payload['body'],function($m)use($payload){
            $m->from($payload['from'])->to($payload['to'])->subject($payload['subject']);
            $headers=$m->getSymfonyMessage()->getHeaders();
            $headers->addIdHeader('Message-ID',$payload['message_id']);
            if(is_string($payload['in_reply_to'])&&preg_match('/^[A-Za-z0-9._+-]+@[A-Za-z0-9.-]+$/D',$payload['in_reply_to']))
                $headers->addIdHeader('In-Reply-To',$payload['in_reply_to']);
            foreach($payload['attachments'] as $a)$m->attachData(base64_decode($a['content'],true),'attachment.'.$a['ext'],['mime'=>$a['mime']]);
        });
    }
}
