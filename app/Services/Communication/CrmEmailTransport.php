<?php
namespace App\Services\Communication;

use Illuminate\Support\Facades\Mail;

class CrmEmailTransport
{
    public static function mode(): string
    {
        $mode=config('mail.default');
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
        // Automated tests must never contact a real SMTP server.
        abort_unless(!app()->environment('testing'),403,'Real SMTP is disabled during automated tests.');
        abort_unless(filter_var($to,FILTER_VALIDATE_EMAIL),422,'Invalid recipient email.');
        $mail=config('mail.mailers.crm_gmail',[]);
        abort_unless(($mail['transport']??null)==='smtp'&&in_array($mail['host']??null,\App\Services\Configuration\ServiceIntegrations::SMTP_HOSTS,true)
            &&in_array((int)($mail['port']??0),[465,587],true)&&($mail['require_tls']??null)===true
            &&($mail['scheme']??null)===((int)$mail['port']===465?'smtps':'smtp')&&empty($mail['url'])
            &&is_string($mail['username']??null)&&$mail['username']!==''
            &&(($mail['host']??null)!=='smtp.gmail.com'||strtolower($mail['username'])===strtolower($from))
            &&is_string($mail['password']??null)&&trim($mail['password'])!==''
            &&strtolower((string)config('mail.from.address'))===strtolower($from),503,'SMTP configuration incomplete.');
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
