<?php

namespace App\Services\Communication;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/** Pusher Channels transport for opaque inbox invalidation only. */
final class NotificationRealtime
{
    public function configuration(): ?array
    {
        if (config('broadcasting.default') !== 'pusher') return null;
        $c = config('broadcasting.connections.pusher');
        if (! is_array($c)) return null;
        foreach (['key','secret','app_id'] as $field) {
            if (! is_string($c[$field] ?? null) || ! preg_match('/^[A-Za-z0-9_-]{1,128}$/D', $c[$field])) return null;
        }
        $cluster = $c['options']['cluster'] ?? null;
        if (! is_string($cluster) || ! preg_match('/^[a-z][a-z0-9]{0,15}$/D', $cluster)
            || ! preg_match('/^[0-9]{1,20}$/D', $c['app_id'])) return null;
        return $c;
    }

    private function channel(User $user, array $c): string
    {
        return 'private-inbox-'.hash_hmac('sha256', 'bluemarketing:inbox:'.$user->getKey(), $c['secret']);
    }

    public function bootstrap(User $user, int $project): array
    {
        app(NotificationInbox::class)->authorize($user, $project);
        $c = $this->configuration();
        if ($c === null) return ['enabled'=>false];
        return ['enabled'=>true, 'key'=>$c['key'], 'cluster'=>$c['options']['cluster'],
            'channel'=>$this->channel($user,$c), 'event'=>'inbox.changed'];
    }

    public function authorizeChannel(User $user, int $project, string $socket, string $channel): array
    {
        app(NotificationInbox::class)->authorize($user,$project);
        $c = $this->configuration();
        abort_unless($c !== null, 503);
        abort_unless(preg_match('/^[0-9]{1,32}\.[0-9]{1,32}$/D',$socket)
            && hash_equals($this->channel($user,$c),$channel),403);
        return ['auth'=>$c['key'].':'.hash_hmac('sha256',$socket.':'.$channel,$c['secret'])];
    }

    /** Module invalidation is independent of inbox delivery. No business payload
     * or project identifier is published. Existing authorized reads remain mandatory.
     * Bound each provider request to its documented 100-channel limit.
     */
    public function voucherChanged(int $project): void
    {
        if ($this->configuration() === null || $project <= 0) return;
        $publish = function () use ($project): void {
            try {
                $c = $this->configuration();
                if ($c === null) return;
                $channels = [];
                foreach (User::query()->where('status_id',1)->whereNull('deleted_at')->lazyById(100) as $user) {
                    $super = \App\Services\Finance\VoucherApproverAccess::isSuperAdmin($user);
                    if (!$super && (int)$user->project_id !== $project) continue;
                    if (!$super && !$user->can('finance directory view')
                        && !\App\Services\Finance\VoucherApproverAccess::mayApprove($user)) continue;
                    $channels[] = $this->channel($user,$c);
                    if (count($channels) === 100) {
                        $this->publishModule($c,$channels);
                        $channels = [];
                    }
                }
                if ($channels) $this->publishModule($c,$channels);
            } catch (\Throwable) {
                Log::warning('Voucher realtime invalidation unavailable.');
            }
        };
        $connection = (new User)->getConnection();
        if ($connection->transactionLevel() > 0) $connection->afterCommit($publish);
        else $publish();
    }

    /** Same private transport for attendance readers, independent of inbox inserts. */
    public function attendanceChanged(int $project, ?int $owner): void
    {
        if ($this->configuration() === null || $project <= 0) return;
        $publish = function () use ($project,$owner): void {
            try {
                $c = $this->configuration();
                if (!$c) return;
                $channels = [];
                foreach (User::query()->where('status_id',1)->whereNull('deleted_at')->lazyById(100) as $user) {
                    if (!AttendanceNotifications::mayRead($user,$project,$owner)) continue;
                    $channels[] = $this->channel($user,$c);
                    if (count($channels) === 100) {
                        $this->publishModule($c,$channels);
                        $channels = [];
                    }
                }
                if ($channels) $this->publishModule($c,$channels);
            } catch (\Throwable) {
                Log::warning('Attendance realtime invalidation unavailable.');
            }
        };
        $connection = (new User)->getConnection();
        if ($connection->transactionLevel() > 0) $connection->afterCommit($publish);
        else $publish();
    }

    /** Former assignees also need invalidation to remove reassigned/archived rows. */
    public function taskChanged(int $project, array $owners): void
    {
        if ($this->configuration() === null || $project <= 0) return;
        $publish = function () use ($project,$owners): void {
            try {
                $c=$this->configuration();
                if (!$c) return;
                $channels=[];
                foreach (User::query()->where('status_id',1)->whereNull('deleted_at')->lazyById(100) as $user) {
                    $super=\App\Services\Finance\VoucherApproverAccess::isSuperAdmin($user);
                    if (!$super && (int)$user->project_id !== $project) continue;
                    if (!$user->can('read employee task')) continue;
                    if (!$super && !$user->can('create employee task') && !$user->can('update employee task')
                        && !$user->can('delete employee task') && !in_array((int)$user->id,$owners,true)) continue;
                    $channels[]=$this->channel($user,$c);
                    if (count($channels)===100) {
                        $this->publishModule($c,$channels);
                        $channels=[];
                    }
                }
                if ($channels) $this->publishModule($c,$channels);
            } catch (\Throwable) {
                Log::warning('Task realtime invalidation unavailable.');
            }
        };
        $connection=(new User)->getConnection();
        if ($connection->transactionLevel()>0) $connection->afterCommit($publish);
        else $publish();
    }

    public function leadChanged(int $project, array $owners): void
    {
        if ($this->configuration() === null || $project <= 0) return;
        $publish=function() use ($project,$owners): void {
            try {
                $c=$this->configuration();
                if (!$c) return;
                $channels=[];
                foreach (User::query()->where('status_id',1)->whereNull('deleted_at')->lazyById(100) as $user) {
                    if (!LeadApprovalNotifications::projectAccess($user,$project)) continue;
                    if (!LeadApprovalNotifications::mayApprove($user,$project)
                        && !($user->can('read lead') && ($user->hasRole('superadmin') || in_array((int)$user->id,$owners,true)))
                        && !($user->can('lead search') && in_array((int)$user->id,$owners,true))
                        && !(\Illuminate\Support\Facades\Schema::hasTable('pending_updates') && $user->can('read lead') && \App\Support\Crm\ManagerObservation::grants($user,$project)->exists())) continue;
                    $channels[]=$this->channel($user,$c);
                    if (count($channels)===100) {
                        $this->publishModule($c,$channels);
                        $channels=[];
                    }
                }
                if ($channels) $this->publishModule($c,$channels);
            } catch (\Throwable) {
                Log::warning('Lead realtime invalidation unavailable.');
            }
        };
        $connection=(new User)->getConnection();
        if ($connection->transactionLevel()>0) $connection->afterCommit($publish);
        else $publish();
    }

    public function campaignChanged(int $project): void
    {
        if ($this->configuration()===null || $project<=0) return;
        $publish=function()use($project): void {
            try {
                $c=$this->configuration();if(!$c)return;
                $channels=[];
                foreach(User::query()->where('status_id',1)->whereNull('deleted_at')->lazyById(100) as $user){
                    if(!LeadApprovalNotifications::projectAccess($user,$project)||!$user->can('read lead'))continue;
                    $channels[]=$this->channel($user,$c);
                    if(count($channels)===100){$this->publishModule($c,$channels);$channels=[];}
                }
                if($channels)$this->publishModule($c,$channels);
            }catch(\Throwable){Log::warning('Campaign realtime invalidation unavailable.');}
        };
        $connection=(new User)->getConnection();
        if($connection->transactionLevel()>0)$connection->afterCommit($publish);else $publish();
    }

    public function ticketChanged(int $project,array $owners): void
    {
        if ($this->configuration()===null || $project<=0) return;
        $publish=function()use($project,$owners): void {
            try {
                $c=$this->configuration();if(!$c)return;
                $channels=[];
                foreach(User::query()->where('status_id',1)->whereNull('deleted_at')->lazyById(100) as $user){
                    if(!LeadApprovalNotifications::projectAccess($user,$project)||!$user->can('read lead'))continue;
                    if(!in_array((int)$user->id,$owners,true)&&!app(\App\Support\Crm\Tickets::class)->manager($user,$project))continue;
                    $channels[]=$this->channel($user,$c);
                    if(count($channels)===100){$this->publishModule($c,$channels);$channels=[];}
                }
                if($channels)$this->publishModule($c,$channels);
            }catch(\Throwable){Log::warning('Ticket realtime invalidation unavailable.');}
        };
        $connection=(new User)->getConnection();
        if($connection->transactionLevel()>0)$connection->afterCommit($publish);else $publish();
    }

    public function erpChanged(int $project,string $permission): void
    {
        if ($this->configuration()===null || !in_array($permission,['read booking','read booking proposal','read dealer agreement revision','read payroll','finance directory approve'],true)) return;
        $publish=function() use ($project,$permission): void {
            try {
                $c=$this->configuration();
                if (!$c) return;
                $channels=[];
                foreach (User::query()->where('status_id',1)->whereNull('deleted_at')->lazyById(100) as $user) {
                    if (!LeadApprovalNotifications::projectAccess($user,$project) || !$user->can($permission)) continue;
                    $channels[]=$this->channel($user,$c);
                    if (count($channels)===100) {
                        $this->publishModule($c,$channels);
                        $channels=[];
                    }
                }
                if ($channels) $this->publishModule($c,$channels);
            } catch (\Throwable) {
                Log::warning('ERP realtime invalidation unavailable.');
            }
        };
        if (\Illuminate\Support\Facades\DB::transactionLevel()>0) \Illuminate\Support\Facades\DB::afterCommit($publish);
        else $publish();
    }

    private function publishModule(array $c, array $channels): void
    {
        $path = '/apps/'.$c['app_id'].'/events';
        $body = json_encode(['name'=>'module.changed','channels'=>$channels,'data'=>'{}'],JSON_THROW_ON_ERROR);
        $params = ['auth_key'=>$c['key'],'auth_timestamp'=>(string)now()->timestamp,
            'auth_version'=>'1.0','body_md5'=>md5($body)];
        ksort($params);
        $query = http_build_query($params,'','&',PHP_QUERY_RFC3986);
        $signature = hash_hmac('sha256',"POST\n".$path."\n".$query,$c['secret']);
        $response = Http::connectTimeout(1)->timeout(2)->withOptions(['allow_redirects'=>false])
            ->withBody($body,'application/json')
            ->post('https://api-'.$c['options']['cluster'].'.pusher.com'.$path.'?'.$query.'&auth_signature='.$signature);
        if (!$response->successful()) Log::warning('Voucher realtime invalidation unavailable.');
    }

    /** Schedule only after successful outer transaction; rollback emits nothing. */
    public function changed(User $user, bool $push = true): void
    {
        if ($push) app(MobilePush::class)->changed($user);
        if ($this->configuration() === null) return;
        $id = $user->getKey();
        $connection = $user->getConnection();
        $publish = function () use ($id): void {
            try {
                $c = $this->configuration();
                if ($c === null) return;
                $recipient = User::query()->whereKey($id)->where('status_id',1)->whereNull('deleted_at')->first();
                if (! $recipient) return;
                $path = '/apps/'.$c['app_id'].'/events';
                $body = json_encode(['name'=>'inbox.changed','channels'=>[$this->channel($recipient,$c)],
                    'data'=>'{}'],JSON_THROW_ON_ERROR);
                $params = ['auth_key'=>$c['key'],'auth_timestamp'=>(string)now()->timestamp,
                    'auth_version'=>'1.0','body_md5'=>md5($body)];
                ksort($params);
                $query = http_build_query($params,'','&',PHP_QUERY_RFC3986);
                $signature = hash_hmac('sha256',"POST\n".$path."\n".$query,$c['secret']);
                $response = Http::connectTimeout(1)->timeout(2)->withOptions(['allow_redirects'=>false])
                    ->withBody($body,'application/json')
                    ->post('https://api-'.$c['options']['cluster'].'.pusher.com'.$path.'?'.$query.'&auth_signature='.$signature);
                if (! $response->successful()) Log::warning('Notification realtime signal unavailable.');
            } catch (\Throwable) {
                // No provider response, signed URL, secret, user ID or notification payload in logs.
                Log::warning('Notification realtime signal unavailable.');
            }
        };
        if ($connection->transactionLevel() > 0) $connection->afterCommit($publish);
        else $publish();
    }
}
