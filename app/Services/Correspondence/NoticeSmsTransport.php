<?php
namespace App\Services\Correspondence;

use Illuminate\Support\Facades\Http;

class NoticeSmsTransport
{
    public static function ready(): bool
    {
        return (string)config('services.notice_sms.enabled')==='1'
            && preg_match('/^AC[a-fA-F0-9]{32}$/D',(string)config('services.notice_sms.account_sid'))
            && preg_match('/^[a-fA-F0-9]{32}$/D',(string)config('services.notice_sms.auth_token'))
            && preg_match('/^\+[1-9][0-9]{7,14}$/D',(string)config('services.notice_sms.from'));
    }

    public function deliver(string $to,string $body): string
    {
        abort_unless(self::ready(),503,'SMS configuration is incomplete.');
        abort_unless(!app()->environment('testing'),403,'Real SMS is disabled during automated tests.');
        $account=config('services.notice_sms.account_sid');
        $response=Http::withBasicAuth($account,config('services.notice_sms.auth_token'))
            ->asForm()->connectTimeout(5)->timeout(20)->withoutRedirecting()
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$account}/Messages.json",[
                'From'=>config('services.notice_sms.from'),'To'=>$to,'Body'=>$body,
            ]);
        $sid=$response->json('sid');
        if(!$response->successful()||!is_string($sid)||!preg_match('/^SM[a-fA-F0-9]{32}$/D',$sid))throw new \RuntimeException('SMS provider outcome not confirmed.');
        return $sid;
    }
}
