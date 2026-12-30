<?php

namespace App\Services\Communication;

use App\Jobs\DeliverMobileInboxPush;
use App\Models\PersonalAccessToken;
use App\Models\Project;
use App\Models\User;
use App\Support\EmployeeAppBranding;
use App\Support\Crm\ReminderDeliveryBatch;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/** The existing inbox is the only source of notification content and access.
 * Legacy registrations receive a generic wake signal. Channel-v2 devices receive
 * only the bounded, authorized inbox presentation text (PRIVATE visibility).
 */
final class MobilePush
{
    public function enabled(): bool
    {
        return (bool)config('mobile_push.enabled')
            && is_string(config('mobile_push.service_account_file'))
            && is_readable(config('mobile_push.service_account_file'));
    }

    private function available(): bool
    {
        return Schema::hasColumns('personal_access_tokens',['mobile_push_token','mobile_push_token_hash','mobile_push_state']);
    }

    private function binding(User $user): PersonalAccessToken
    {
        $token=$user->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken && $token->tokenable_type === $user->getMorphClass()
            && (int)$token->tokenable_id === (int)$user->id,403,'A mobile access token is required.');
        abort_unless($this->available(),503,'Mobile notification registration migration is required.');
        return $token;
    }

    private function emptyBinding(): array
    {
        return ['mobile_push_token'=>null,'mobile_push_token_hash'=>null,'mobile_push_state'=>null];
    }

    public function register(User $user,string $fcmToken,int $channelVersion = 1,array $soundChannels=[]): void
    {
        $access=$this->binding($user);
        $hash=hash('sha256',$fcmToken);
        $channelVersion=$channelVersion===2?2:1;
        $soundChannels=$channelVersion===2?EmployeeAppBranding::readyChannels($soundChannels):[];
        DB::transaction(function() use($access,$hash,$fcmToken,$channelVersion,$soundChannels){
            // The same installation may switch accounts. A token belongs to only
            // one authenticated session at a time, including archived PAT rows.
            PersonalAccessToken::withTrashed()->where('mobile_push_token_hash',$hash)
                ->where('id','!=',$access->id)->update($this->emptyBinding());
            $current=PersonalAccessToken::query()->lockForUpdate()->findOrFail($access->id);
            if ($current->mobile_push_token_hash === $hash && $current->mobile_push_token) {
                // In-place app upgrades negotiate channels without replaying old inbox rows.
                $state=json_decode((string)$current->mobile_push_state,true);
                if (!is_array($state) || !is_string($state['registered_at']??null)) return;
                if ((int)($state['notification_channel_version']??1)!==$channelVersion
                    || ($state['sound_channels']??[])!==$soundChannels) {
                    $state['notification_channel_version']=$channelVersion;
                    $state['sound_channels']=$soundChannels;
                    $current->forceFill(['mobile_push_state'=>json_encode($state,JSON_THROW_ON_ERROR)])->save();
                }
                return;
            }
            $current->forceFill([
                'mobile_push_token'=>Crypt::encryptString($fcmToken),
                'mobile_push_token_hash'=>$hash,
                'mobile_push_state'=>json_encode(['registered_at'=>now()->utc()->format('Y-m-d\TH:i:s.000000\Z'),'projects'=>[],'notification_channel_version'=>$channelVersion,'sound_channels'=>$soundChannels],JSON_THROW_ON_ERROR),
            ])->save();
        },3);
    }

    public function remove(User $user): void
    {
        $access=$this->binding($user);
        PersonalAccessToken::query()->whereKey($access->id)->update($this->emptyBinding());
    }

    public function changed(User $user): void
    {
        if (!$this->enabled()) return;
        $id=(int)$user->id;
        $dispatch=function()use($id){
            try {
                if ($this->available() && PersonalAccessToken::query()->where('tokenable_type',(new User)->getMorphClass())
                    ->where('tokenable_id',$id)->whereNotNull('mobile_push_token')->exists()) {
                    DeliverMobileInboxPush::dispatch($id);
                }
            } catch (\Throwable) { Log::warning('Mobile push dispatch unavailable.'); }
        };
        if (DB::transactionLevel()>0) DB::afterCommit($dispatch); else $dispatch();
    }

    public function deliver(int $userId): void
    {
        if (!$this->enabled() || !$this->available()) return;
        $user=User::query()->whereKey($userId)->where('status_id',1)->first();
        if (!$user) return;
        $projects=Project::query()->where('is_active',1)->whereNull('deleted_at')
            ->when(!$user->hasAnyRole(['superadmin','super-admin']),fn($q)=>$q->whereKey($user->project_id))
            ->pluck('id');
        $inbox=app(NotificationInbox::class);
        // Recheck access using the exact web inbox, not raw notification records.
        $latest=[];
        foreach ($projects as $id) {
            $row=$inbox->latestPushCandidate($user,(int)$id);
            if ($row) $latest[(string)$id]=$row;
        }
        if (!$latest) return;
        $tokenIds=PersonalAccessToken::query()->where('tokenable_type',$user->getMorphClass())
            ->where('tokenable_id',$userId)->whereNotNull('mobile_push_token')->pluck('id');
        foreach ($tokenIds as $id) {
            foreach ($latest as $project=>$row) {
                DB::transaction(function() use($id,$userId,$project,$row,$inbox) {
                    $access=PersonalAccessToken::query()->whereKey($id)->where('tokenable_id',$userId)->lockForUpdate()->first();
                    if (!$access || !$access->mobile_push_token || ($access->expires_at && $access->expires_at->isPast())
                        || (config('sanctum.expiration') && $access->created_at->lte(now()->subMinutes((int)config('sanctum.expiration'))))) return;
                    $user=User::query()->whereKey($userId)->where('status_id',1)->first();
                    if (!$user || (!$user->hasAnyRole(['superadmin','super-admin']) && (int)$user->project_id!==(int)$project))return;
                    if (!DB::table('projects')->where('id',$project)->where('is_active',1)->whereNull('deleted_at')->exists())return;
                    $state=json_decode((string)$access->mobile_push_state,true);
                    if (!is_array($state)||!is_string($state['registered_at']??null))return;
                    // Match the current authorized row and revision again at delivery.
                    $current=$inbox->latestPushCandidate($user,(int)$project);
                    if (!$current || $current['id']!==$row['id'] || $current['revision']!==$row['revision'])return;
                    $activity=$this->timestamp($current['activity_at']);
                    if ($activity===null || strcmp($activity,$state['registered_at'])<0)return;
                    $key=$activity.'|'.$current['id'].'|'.$current['revision'];
                    $old=$state['projects'][(string)$project]??null;
                    if (is_string($old) && strcmp($key,$old)<=0)return;
                    // One audible scheduled reminder per device per minute,
                    // across projects and both cron jobs. The other obligations
                    // stay unread in the inbox; never replay them later.
                    $scheduled=in_array($current['event']??null,['lead.overdue','task.reminder','task.overdue'],true);
                    $lastReminder=(int)($state['last_scheduled_reminder_push_at']??0);
                    if ($scheduled && $lastReminder>0 && now()->timestamp-$lastReminder<ReminderDeliveryBatch::PUSH_COOLDOWN_SECONDS) {
                        $state['projects'][(string)$project]=$key;
                        $access->forceFill(['mobile_push_state'=>json_encode($state,JSON_THROW_ON_ERROR)])->save();
                        return;
                    }
                    $outcome=$this->send(Crypt::decryptString($access->mobile_push_token),$current,(string)$project,(int)($state['notification_channel_version']??1),(array)($state['sound_channels']??[]));
                    if ($outcome==='unregistered') {
                        $access->forceFill($this->emptyBinding())->save();
                        return;
                    }
                    if ($scheduled) $state['last_scheduled_reminder_push_at']=now()->timestamp;
                    $state['projects'][(string)$project]=$key;
                    $access->forceFill(['mobile_push_state'=>json_encode($state,JSON_THROW_ON_ERROR)])->save();
                });
            }
        }
    }

    private function timestamp(?string $time): ?string
    {
        if (!$time) return null;
        try { return \Carbon\CarbonImmutable::parse($time)->utc()->format('Y-m-d\TH:i:s.u\Z'); }
        catch (\Throwable) { return null; }
    }

    private function serviceAccount(): array
    {
        $data=json_decode((string)file_get_contents(config('mobile_push.service_account_file')),true);
        if (!is_array($data) || !is_string($data['project_id']??null) || !preg_match('/^[a-z0-9-]{1,100}$/D',$data['project_id'])
            || !is_string($data['client_email']??null) || !is_string($data['private_key']??null)) {
            throw new \RuntimeException('Mobile push provider configuration invalid.');
        }
        return $data;
    }

    private function base64Url(string $s): string { return rtrim(strtr(base64_encode($s),'+/','-_'),'='); }

    private function oauth(array $account): string
    {
        return Cache::remember('mobile-fcm-oauth:'.hash('sha256',$account['client_email'].'|'.$account['private_key']),3000,function()use($account){
            $now=now()->timestamp;
            $claims=['iss'=>$account['client_email'],'scope'=>'https://www.googleapis.com/auth/firebase.messaging',
                'aud'=>'https://oauth2.googleapis.com/token','iat'=>$now,'exp'=>$now+3600];
            $unsigned=$this->base64Url(json_encode(['alg'=>'RS256','typ'=>'JWT'],JSON_THROW_ON_ERROR)).'.'.$this->base64Url(json_encode($claims,JSON_THROW_ON_ERROR));
            if (!openssl_sign($unsigned,$signature,$account['private_key'],OPENSSL_ALGO_SHA256)) {
                throw new \RuntimeException('Mobile push provider signature unavailable.');
            }
            $response=Http::asForm()->connectTimeout(2)->timeout(8)->withOptions(['allow_redirects'=>false])
                ->post('https://oauth2.googleapis.com/token',['grant_type'=>'urn:ietf:params:oauth:grant-type:jwt-bearer','assertion'=>$unsigned.'.'.$this->base64Url($signature)]);
            $token=$response->json('access_token');
            if (!$response->successful() || !is_string($token) || $token==='') throw new \RuntimeException('Mobile push provider authentication failed.');
            return $token;
        });
    }

    /** Use only authorized inbox display text, never its raw source data. */
    private function trayText(?string $value, int $limit, string $fallback): string
    {
        $plain=strip_tags(html_entity_decode($value??'',ENT_QUOTES|ENT_HTML5,'UTF-8'));
        $plain=trim(preg_replace('/[\p{Cc}\p{Cf}\p{Z}]+/u',' ',$plain)??'');
        if ($plain==='') return $fallback;

        return mb_strlen($plain)>$limit?mb_substr($plain,0,$limit-1).'…':$plain;
    }

    private function trayFallback(array $row): string
    {
        return match($row['event']??null) {
            'task.assigned'=>'Task assigned', 'task.completed'=>'Task completed',
            'task.updated'=>'Task updated', 'task.rework'=>'Task requires rework',
            'task.reminder'=>'Task deadline reminder', 'task.overdue'=>'Task overdue',
            'lead.overdue'=>'Follow-up overdue', 'lead.request'=>'Lead approval requested',
            'lead.approved'=>'Lead update approved', 'lead.rejected'=>'Lead update rejected',
            'attendance.in'=>'Attendance recorded', 'attendance.out'=>'Attendance recorded',
            'voucher.request','erp.request'=>'Approval requested',
            'voucher.approved','erp.approved'=>'Approval completed',
            'voucher.rejected','erp.rejected'=>'Approval rejected',
            default=>'New notification',
        };
    }

    private function send(string $token,array $row,string $project,int $channelVersion,array $soundChannels=[]): string
    {
        $account=$this->serviceAccount();
        $notification=$row['id'];
        $revision=$row['revision'];
        $priority=in_array($row['priority']??null,['low','medium','high','urgent'],true)?$row['priority']:'medium';
        $group=match($priority) {'high','urgent'=>'high','medium'=>'medium',default=>'normal'};
        $modern=$channelVersion===2;
        $channel=$modern?'smart_developer_erp_priority_'.$group:'smart_developer_erp_alerts';
        $ready=$modern?EmployeeAppBranding::readyChannels($soundChannels):[];
        $custom=isset($ready[$group]);
        if ($custom) $channel=$ready[$group];
        $title=$modern?$this->trayText($row['title']??null,100,$this->trayFallback($row)):config('app.product_name');
        $body=$modern?$this->trayText($row['message']??null,220,$this->trayFallback($row).'. Open Smart ERP for details.'):'You have a new notification.';
        $data=['notification_id'=>$notification,'project_id'=>$project,'revision'=>$revision];
        if ($modern) $data['priority']=$priority;
        try {
            $response=Http::withToken($this->oauth($account))->connectTimeout(2)->timeout(8)->withOptions(['allow_redirects'=>false])
                ->post('https://fcm.googleapis.com/v1/projects/'.$account['project_id'].'/messages:send',[
                    'message'=>['token'=>$token,
                        'notification'=>['title'=>$title,'body'=>$body],
                        'data'=>$data,
                        'android'=>['priority'=>'high','notification'=>[
                            'tag'=>'sde-inbox-'.$notification.'-'.$revision,
                            'channel_id'=>$channel,
                            ...($custom?[]:['sound'=>'default','default_sound'=>true]),
                            'notification_priority'=>'PRIORITY_HIGH',
                            'visibility'=>'PRIVATE',
                        ]],
                    ],
                ]);
            if ($response->successful()) return 'sent';
            foreach ((array)$response->json('error.details',[]) as $detail) {
                if (($detail['errorCode']??null)==='UNREGISTERED') return 'unregistered';
            }
        } catch (\Throwable) {
            // Never expose provider responses, device tokens, signed requests or private keys.
        }
        throw new \RuntimeException('Mobile push delivery unavailable.');
    }
}
