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

    /** Schedule only after successful outer transaction; rollback emits nothing. */
    public function changed(User $user): void
    {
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
