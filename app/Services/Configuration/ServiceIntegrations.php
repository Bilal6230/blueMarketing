<?php
namespace App\Services\Configuration;

use App\Models\ServiceIntegration;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Installation-wide service profiles. One authoritative record per service.
 * No generic client-controlled config paths. No persistent plaintext cache.
 */
final class ServiceIntegrations
{
    public const SMTP_HOSTS=[
        'smtp.gmail.com','smtp.office365.com','smtp-mail.outlook.com','smtp.mail.yahoo.com',
        'smtp.mailgun.org','smtp.eu.mailgun.org','smtp.sendgrid.net','smtp.zoho.com',
        'email-smtp.us-east-1.amazonaws.com','email-smtp.eu-west-1.amazonaws.com',
    ];

    /** Provider-specific supported SMTP submission profiles, shared by validation and UI. */
    public static function smtpProfiles(): array
    {
        return [
            'smtp.gmail.com'=>['name'=>'Gmail / Google Workspace','ports'=>[587,465],'username'=>'Google email address','password'=>'Google App Password','help'=>'Enable two-step verification and create an App Password. Sender must match the mailbox.'],
            'smtp.office365.com'=>['name'=>'Microsoft 365','ports'=>[587],'username'=>'Microsoft 365 mailbox','password'=>'SMTP credential','help'=>'Authenticated SMTP must be enabled for the mailbox; password-based SMTP must be permitted by the provider. OAuth-only accounts are not supported here.'],
            'smtp-mail.outlook.com'=>['name'=>'Outlook.com','ports'=>[587],'username'=>'Outlook email address','password'=>'SMTP credential','help'=>'Use only if your account permits password-based SMTP; OAuth-only accounts require another integration.'],
            'smtp.mail.yahoo.com'=>['name'=>'Yahoo Mail','ports'=>[465,587],'username'=>'Yahoo email address','password'=>'Yahoo App Password','help'=>'Generate an app password in your Yahoo account.'],
            'smtp.mailgun.org'=>['name'=>'Mailgun (US)','ports'=>[587,465],'username'=>'Mailgun SMTP username','password'=>'Mailgun SMTP password','help'=>'Use SMTP credentials for your verified sending domain.'],
            'smtp.eu.mailgun.org'=>['name'=>'Mailgun (EU)','ports'=>[587,465],'username'=>'Mailgun SMTP username','password'=>'Mailgun SMTP password','help'=>'Use the SMTP credentials of your EU sending domain.'],
            'smtp.sendgrid.net'=>['name'=>'SendGrid','ports'=>[587,465],'username'=>'SMTP username (apikey)','password'=>'SendGrid API key','help'=>'Username is apikey; use a key with Mail Send permission and a verified sender.','fixed_username'=>'apikey'],
            'smtp.zoho.com'=>['name'=>'Zoho Mail (US)','ports'=>[587,465],'username'=>'Zoho email address','password'=>'SMTP / App Password','help'=>'Use the SMTP credentials for your account and verified sender. Other Zoho regions are not included.'],
            'email-smtp.us-east-1.amazonaws.com'=>['name'=>'Amazon SES (US East)','ports'=>[587,465],'username'=>'SES SMTP username','password'=>'SES SMTP password','help'=>'Use region-specific SMTP credentials, not AWS console credentials. Verify the sender.'],
            'email-smtp.eu-west-1.amazonaws.com'=>['name'=>'Amazon SES (EU West)','ports'=>[587,465],'username'=>'SES SMTP username','password'=>'SES SMTP password','help'=>'Use region-specific SMTP credentials and a verified sender.'],
        ];
    }

    // field => [config path, validation, sensitive]
    public static function fields(): array
    {
        $secret='required|string|max:8192';
        return [
            'ai'=>[
                'provider'=>['services.crm_ai.provider','required|in:'.implode(',',array_keys(AiProvider::PROVIDERS)),false],
                'model'=>['services.crm_ai.model','required|regex:'.AiProvider::MODEL_PATTERN,false],
                'api_key'=>['services.crm_ai.api_key',$secret,true],
                'enabled'=>['services.crm_ai.enabled','required|in:0,1',false],
            ],
            'smtp'=>[
                'host'=>['mail.mailers.smtp.host','required|in:'.implode(',',self::SMTP_HOSTS),false],
                'port'=>['mail.mailers.smtp.port','required|integer|in:465,587',false],
                'username'=>['mail.mailers.smtp.username','required|string|max:254',true],
                'password'=>['mail.mailers.smtp.password',$secret,true],
                'from_address'=>['mail.from.address','required|email:rfc|max:254',false],
                'from_name'=>['mail.from.name','required|string|max:120',false],
            ],
            'sms'=>[
                'enabled'=>['services.notice_sms.enabled','required|in:0,1',false],
                'account_sid'=>['services.notice_sms.account_sid','required|regex:/^AC[a-fA-F0-9]{32}$/D',false],
                'auth_token'=>['services.notice_sms.auth_token','required|regex:/^[a-fA-F0-9]{32}$/D',true],
                'from'=>['services.notice_sms.from','required|regex:/^\+[1-9][0-9]{7,14}$/D',false],
            ],
            'pusher'=>[
                'app_id'=>['broadcasting.connections.pusher.app_id','required|regex:/^[0-9]{1,20}$/D',false],
                'key'=>['broadcasting.connections.pusher.key','required|regex:/^[A-Za-z0-9_-]{1,128}$/D',false],
                'secret'=>['broadcasting.connections.pusher.secret','required|regex:/^[A-Za-z0-9_-]{1,128}$/D',true],
                'cluster'=>['broadcasting.connections.pusher.options.cluster','required|regex:/^[a-z][a-z0-9]{0,15}$/D',false],
            ],
            'whatsapp'=>[
                'business_account_id'=>['communication.whatsapp.api.business_account_id','required|regex:/^[1-9][0-9]{0,31}$/D',false],
                'phone_number_id'=>['communication.whatsapp.api.phone_number_id','required|regex:/^[1-9][0-9]{0,31}$/D',false],
                'graph_version'=>['communication.whatsapp.api.graph_version','required|regex:/^v[1-9][0-9]*\.[0-9]+$/D',false],
                'access_token'=>['communication.whatsapp.api.access_token',$secret,true],
                'app_secret'=>['communication.whatsapp.api.app_secret',$secret,true],
                'webhook_verify_token'=>['communication.whatsapp.api.webhook_verify_token',$secret,true],
            ],
            'recaptcha'=>[
                'site_key'=>['recaptcha.api_site_key','required|string|max:512',false],
                'secret_key'=>['recaptcha.api_secret_key','required|string|max:512',true],
            ],
            'meta'=>[
                'app_secret'=>['crm_capture.meta_app_secret',$secret,true],
                'verify_token'=>['crm_capture.meta_verify_token',$secret,true],
                'graph_version'=>['crm_capture.meta_graph_version','required|regex:/^v[1-9][0-9]*\.[0-9]+$/D',false],
            ],
            'email_inbound'=>[
                'project'=>['crm_email.project','required|integer|min:1|exists:projects,id',false],
                'actor'=>['crm_email.actor','required|integer|min:1|exists:users,id',false],
                'inbound_secret'=>['crm_email.inbound_secret','required|string|min:32|max:512',true],
            ],
        ];
    }

    public static function authorize(User $user,bool $write=false): void
    {
        abort_unless($user->exists && (int)$user->status_id===1 && $user->deleted_at===null && $user->hasRole('superadmin')
            &&$user->can('read setting')&&(!$write||$user->can('update setting')),403);
    }

    public static function ready(): bool
    {
        return Schema::hasTable('service_integrations');
    }

    private function values(string $service,?ServiceIntegration $row): array
    {
        if($row)return $row->configuration;
        $v=[];
        foreach(self::fields()[$service] as $name=>[$path])$v[$name]=config($path);
        return $v;
    }

    public function summary(): array
    {
        abort_unless(self::ready(),503,'Run the service integrations migration.');
        $rows=ServiceIntegration::whereIn('service',array_keys(self::fields()))->get()->keyBy('service');$result=[];
        foreach(self::fields() as $service=>$fields){
            $row=$rows->get($service);$v=$this->values($service,$row);$safe=[];$present=[];
            foreach($fields as $name=>[$path,$rule,$secret]){
                $present[$name]=isset($v[$name])&&$v[$name]!=='';
                if(!$secret)$safe[$name]=$v[$name]??null;
            }
            $result[$service]=['values'=>$safe,'present'=>$present,'revision'=>$row?->revision??0,
                'source'=>$row?'database':'environment','last_tested_at'=>$row?->last_tested_at?->toDateTimeString()];
        }
        return $result;
    }

    private function validated(string $service,array $input,array $old): array
    {
        $fields=self::fields()[$service]??null;abort_unless($fields,404);
        $rules=[];$merged=[];
        foreach($fields as $name=>[$path,$rule,$secret]){
            $rules[$name]=$rule;
            $merged[$name]=($secret&&(!isset($input[$name])||$input[$name]===''))?($old[$name]??null):($input[$name]??null);
        }
        if($service==='smtp'){
            $host=$merged['host']??null;
            $profile=is_string($host)?(self::smtpProfiles()[$host]??null):null;
            if($profile){
                $rules['port']='required|integer|in:'.implode(',',$profile['ports']);
                if(($old['host']??null)!==$host){
                    foreach(['username','password'] as $name)$merged[$name]=$input[$name]??null;
                }
                if(isset($profile['fixed_username']))$merged['username']=$profile['fixed_username'];
            }
        }
        if($service==='ai'&&($old['provider']??null)!==($merged['provider']??null))$merged['api_key']=$input['api_key']??null;
        if($service==='sms'&&($old['account_sid']??null)!==($merged['account_sid']??null))$merged['auth_token']=$input['auth_token']??null;
        $v=validator($merged,$rules)->validate();
        if($service==='ai'){
            if($v['provider']==='gemini'){
                $v['model']=preg_replace('/^models\//','',$v['model']);
                if(!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$/D',$v['model']))throw ValidationException::withMessages(['model'=>'Enter a Gemini model ID, not a URL or project path.']);
            }
            $v['enabled']=(string)$v['enabled'];
            if(preg_match('/\\s/',$v['api_key']))throw ValidationException::withMessages(['api_key'=>'Whitespace is not allowed.']);
        }
        foreach($v as $name=>$value){
            if(is_string($value)&&preg_match('/[\x00-\x1f\x7f]/',$value))
                throw ValidationException::withMessages([$name=>'Invalid control characters.']);
        }
        if($service==='smtp'){
            $v['port']=(int)$v['port'];
            if(!filter_var($v['from_address'],FILTER_VALIDATE_EMAIL))
                throw ValidationException::withMessages(['from_address'=>'Invalid sender address.']);
            if($v['host']==='smtp.gmail.com'&&strcasecmp($v['username'],$v['from_address'])!==0)
                throw ValidationException::withMessages(['from_address'=>'Gmail sender must match the authenticated mailbox.']);
        }
        if($service==='whatsapp'||$service==='meta'){
            foreach($fields as $name=>[$path,$rule,$secret]){
                if($secret&&preg_match('/\s/',$v[$name]))throw ValidationException::withMessages([$name=>'Whitespace is not allowed.']);
            }
        }
        if($service==='email_inbound'){
            $actor=User::find($v['actor']);
            if(!$actor||!\App\Services\Communication\LeadApprovalNotifications::projectAccess($actor,(int)$v['project'])||!$actor->can('read lead'))
                throw ValidationException::withMessages(['actor'=>'Select an active authorized employee in the configured project.']);
            $v['project']=(int)$v['project'];$v['actor']=(int)$v['actor'];
        }
        return $v;
    }

    public function save(User $actor,string $service,int $revision,array $input): void
    {
        self::authorize($actor,true);
        abort_unless(self::ready(),503,'Run the service integrations migration.');
        abort_unless(isset(self::fields()[$service]),404);
        DB::transaction(function()use($actor,$service,$revision,$input){
            // Serialize concurrent writes, including the first insertion, on the existing administrator row.
            $locked=User::whereKey($actor->id)->lockForUpdate()->firstOrFail();self::authorize($locked,true);
            $row=ServiceIntegration::where('service',$service)->lockForUpdate()->first();
            abort_unless(($row?->revision??0)===$revision,409,'Settings changed. Reload before saving.');
            $v=$this->validated($service,$input,$this->values($service,$row));
            $next=$revision+1;
            $audit=$row?->audit??[];
            $audit[]=['actor_id'=>(int)$actor->id,'revision'=>$next,'event'=>'saved','at'=>now()->toIso8601String()];
            $data=['configuration'=>$v,'revision'=>$next,'updated_by'=>$actor->id,'last_tested_at'=>null,'audit'=>array_slice($audit,-100)];
            if($row)$row->update($data);
            else ServiceIntegration::create($data+['service'=>$service,'created_by'=>$actor->id]);
        },3);
    }

    /** Apply once on application boot. Stored profiles replace the corresponding env fields.
     * Operational WhatsApp release gates and project routing remain independent.
     */
    public function apply(): void
    {
        if(!self::ready())return;
        foreach(ServiceIntegration::whereIn('service',array_keys(self::fields()))->get() as $row){
            $fields=self::fields()[$row->service]??null;
            if(!$fields)continue;
            $v=$row->configuration;
            if(!is_array($v)||array_diff_key($fields,$v))throw new \RuntimeException('Service configuration unavailable.');
            if($row->service==='ai')continue; // Resolve committed encrypted AI profile at call time, not boot.
            foreach($fields as $name=>[$path])config([$path=>$v[$name]]);
            if($row->service==='smtp'){
                $mail=['transport'=>'smtp','scheme'=>(int)$v['port']===465?'smtps':'smtp','host'=>$v['host'],
                    'port'=>(int)$v['port'],'username'=>$v['username'],'password'=>$v['password'],'require_tls'=>true,'timeout'=>20];
                config(['mail.default'=>'smtp','mail.mailers.smtp'=>$mail,'mail.mailers.crm_gmail'=>$mail]);
            }elseif($row->service==='pusher'){
                config(['broadcasting.default'=>'pusher','broadcasting.connections.pusher.options.useTLS'=>true]);
            }
        }
    }

    /** Connection probes use only committed configuration; no customer messages. */
    public function test(User $actor,string $service,int $revision): string
    {
        self::authorize($actor,true);
        abort_unless(self::ready()&&isset(self::fields()[$service]),404);
        $row=ServiceIntegration::where('service',$service)->firstOrFail();
        abort_unless($row->revision===$revision,409,'Settings changed. Reload before testing.');
        $v=$this->validated($service,$row->configuration,$row->configuration);
        if($service==='sms')return 'SMS settings format validated. No SMS was sent; provider delivery is not verified.';
        if(!in_array($service,['smtp','pusher','whatsapp','ai'],true))
            return 'Configuration validated; live verification requires the existing login or webhook flow.';
        abort_unless(!app()->environment('testing'),403,'Network probes disabled during automated tests.');
        try{
            if($service==='ai'){
                abort_unless($v['enabled']==='1',409,'Enable AI integration before testing.');
                app(AiProvider::class)->complete($v,['eligible_leads'=>2,'activities'=>3]);
            }elseif($service==='smtp'){
                $transport=new \Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport($v['host'],(int)$v['port'],(int)$v['port']===465);
                $transport->setRequireTls(true);$transport->setUsername($v['username']);$transport->setPassword($v['password']);
                $transport->getStream()->setTimeout(10);
                try{$transport->start();}finally{$transport->stop();}
            }elseif($service==='pusher'){
                $path='/apps/'.$v['app_id'].'/channels';
                $params=['auth_key'=>$v['key'],'auth_timestamp'=>(string)now()->timestamp,'auth_version'=>'1.0'];
                ksort($params);$query=http_build_query($params,'','&',PHP_QUERY_RFC3986);
                $signature=hash_hmac('sha256',"GET\n".$path."\n".$query,$v['secret']);
                $response=\Illuminate\Support\Facades\Http::connectTimeout(3)->timeout(8)->withoutRedirecting()
                    ->get('https://api-'.$v['cluster'].'.pusher.com'.$path.'?'.$query.'&auth_signature='.$signature);
                if(!$response->successful())throw new \RuntimeException();
            }else{
                $response=\Illuminate\Support\Facades\Http::withToken($v['access_token'])->connectTimeout(3)->timeout(8)->withoutRedirecting()
                    ->get('https://graph.facebook.com/'.$v['graph_version'].'/'.$v['phone_number_id'],['fields'=>'id']);
                if(!$response->successful()||(string)$response->json('id')!==$v['phone_number_id'])throw new \RuntimeException();
            }
        }catch(\Throwable){abort(502,'Connection test failed. Verify provider credentials and connectivity.');}
        DB::transaction(function()use($row,$revision,$actor){
            $current=ServiceIntegration::whereKey($row->id)->lockForUpdate()->firstOrFail();
            abort_unless($current->revision===$revision,409,'Settings changed during test.');
            $audit=$current->audit??[];$audit[]=['actor_id'=>(int)$actor->id,'revision'=>$revision,'event'=>'connection_test','at'=>now()->toIso8601String()];
            $current->update(['last_tested_at'=>now(),'audit'=>array_slice($audit,-100)]);
        });
        return $service==='ai'?'AI test passed using synthetic aggregate counts.':'Connection test passed. No message was sent.';
    }
}
