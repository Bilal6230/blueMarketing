<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;

final class EmployeeAppBranding
{
    public const KEY = 'employee_app_launcher_icon';
    public const TYPE = 'employee_app_branding';
    public const DEFAULT = 'default';
    public const MEDIA = [
        'logo' => 'App Logo',
        'high' => 'High / Urgent Notification Tone',
        'medium' => 'Medium Notification Tone',
        'normal' => 'Normal Notification Tone',
        'error' => 'Error Tone',
    ];
    public const PRIORITIES = ['high', 'medium', 'normal'];
    private const MEDIA_PREFIX = 'employee_app_media_';
    private const DIRECTORY = 'employee-app-branding';
    public const ICONS = [
        'default' => 'Smart ERP (original)',
        'erp_dashboard' => 'ERP Dashboard',
        'smart_buildings' => 'Smart Buildings',
        'erp_network' => 'ERP Network',
    ];

    public static function current(): string
    {
        $value = Setting::query()->where('key', self::KEY)
            ->where('type', self::TYPE)->value('value');

        return is_string($value) && array_key_exists($value, self::ICONS)
            ? $value : self::DEFAULT;
    }

    public static function select(string $icon): void
    {
        if (!array_key_exists($icon, self::ICONS)) {
            throw new \InvalidArgumentException('Unsupported employee app icon.');
        }

        // This is a global installation setting, not a project preference.
        // The unique settings.key prevents concurrent writes from creating duplicates.
        DB::table('settings')->upsert([[
            'key' => self::KEY,
            'value' => $icon,
            'name' => 'Employee App Icon',
            'type' => self::TYPE,
            'category' => 'information',
            'created_at' => now(),
            'updated_at' => now(),
            'deleted_at' => null,
        ]], ['key'], ['value', 'name', 'type', 'category', 'updated_at', 'deleted_at']);
        app(\App\Services\Communication\NotificationRealtime::class)->brandingChanged();
    }

    public static function key(string $slot): string
    {
        if (!array_key_exists($slot, self::MEDIA)) throw new \InvalidArgumentException('Invalid branding slot.');
        return self::MEDIA_PREFIX.$slot;
    }

    public static function protectedKeys(): array
    {
        return array_merge([self::KEY],array_map(self::key(...),array_keys(self::MEDIA)));
    }

    public static function protectedKey(string $key): bool
    {
        return $key === self::KEY || str_starts_with($key, self::MEDIA_PREFIX);
    }

    private static function stored(string $slot): ?array
    {
        $value = Setting::query()->where('key', self::key($slot))->where('type', self::TYPE)->value('value');
        $pattern = $slot === 'logo' ? '/^([a-f0-9]{64})\.(png)$/D' : '/^([a-f0-9]{64})\.(mp3|ogg)$/D';
        if (!is_string($value) || !preg_match($pattern, $value, $matches)) return null;
        $path = self::DIRECTORY.'/'.$slot.'/'.$value;
        if (!Storage::disk('managed-media')->exists($path)) return null;
        return ['sha256'=>$matches[1], 'ext'=>$matches[2], 'path'=>$path];
    }

    private static function channelId(string $slot,string $sha): string
    {
        return 'smart_developer_erp_priority_'.$slot.'_'.substr($sha,0,12);
    }

    public static function descriptor(string $slot): ?array
    {
        $asset=self::stored($slot);
        if (!$asset) return null;
        $sha=$asset['sha256'];
        $data=['url'=>route('mobile.branding.asset',['slot'=>$slot,'sha'=>$sha]),
            'version'=>$sha,'sha256'=>$sha];
        if (in_array($slot,self::PRIORITIES,true)) $data['channel_id']=self::channelId($slot,$sha);
        return $data;
    }

    public static function payload(): array
    {
        $sounds=[];
        foreach (array_merge(self::PRIORITIES,['error']) as $slot) $sounds[$slot]=self::descriptor($slot);
        return ['launcher_icon'=>self::current(),'logo'=>self::descriptor('logo'),'sounds'=>$sounds];
    }

    public static function upload(string $slot,UploadedFile $file): void
    {
        $contents=EmployeeAppMedia::inspect($slot,$file);
        $filename=hash('sha256',$contents['bytes']).'.'.$contents['ext'];
        $path=self::DIRECTORY.'/'.$slot.'/'.$filename;
        // Immutable content-addressed objects are private and accessible only
        // through the MIME-locked public route for the current configuration.
        if (!Storage::disk('managed-media')->exists($path)
            && !Storage::disk('managed-media')->put($path,$contents['bytes'])) {
            throw new \RuntimeException('Branding media storage failed.');
        }
        self::saveMedia($slot,$filename);
    }

    public static function reset(string $slot): void
    {
        self::saveMedia($slot,'');
    }

    private static function saveMedia(string $slot,string $value): void
    {
        DB::table('settings')->upsert([[
            'key'=>self::key($slot),'value'=>$value,'name'=>self::MEDIA[$slot],
            'type'=>self::TYPE,'category'=>'information',
            'created_at'=>now(),'updated_at'=>now(),'deleted_at'=>null,
        ]], ['key'], ['value','name','type','category','updated_at','deleted_at']);
        app(\App\Services\Communication\NotificationRealtime::class)->brandingChanged();
    }

    public static function asset(string $slot,string $sha): ?array
    {
        $asset=self::stored($slot);
        if (!$asset || !hash_equals($asset['sha256'],$sha)) return null;
        return ['path'=>Storage::disk('managed-media')->path($asset['path']),
            'mime'=>match($asset['ext']) {'png'=>'image/png','ogg'=>'audio/ogg',default=>'audio/mpeg'}];
    }

    /** Only a device's confirmed, still-published channel may receive FCM sound. */
    public static function readyChannels(array $channels): array
    {
        $verified=[];
        foreach (self::PRIORITIES as $slot) {
            if (!is_string($channels[$slot]??null)) continue;
            $asset=self::stored($slot);
            if ($asset && hash_equals(self::channelId($slot,$asset['sha256']),$channels[$slot])) {
                $verified[$slot]=$channels[$slot];
            }
        }
        return $verified;
    }

    public static function protectedSetting(?Setting $setting): bool
    {
        return $setting && (self::protectedKey($setting->key) || $setting->type === self::TYPE);
    }
}
