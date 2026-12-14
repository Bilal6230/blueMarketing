<?php
namespace App\Services\Communication;

use App\Models\PendingUpdate;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

final class CrmWhatsAppMedia
{
    private const MAX=5242880;

    public function download(User $actor,int $project,int $id)
    {
        abort_unless(CrmWhatsAppInbox::enabled()&&config('communication.whatsapp.crm_media_enabled')===true,404);
        $row=PendingUpdate::where('table_name',CrmWhatsAppInbox::TYPE)->where('record_id',$project)->where('status','approved')->findOrFail($id);
        abort_unless(app(CrmWhatsAppInbox::class)->mayReadReceipt($actor,$row,$project),403);
        $v=$row->new_values;
        $api=config('communication.whatsapp.api');
        abort_unless($project===(int)config('communication.whatsapp.crm_inbox_project')
            &&($v['account']??null)===($api['business_account_id']??null)
            &&($v['sender']??null)===($api['phone_number_id']??null)
            &&app(WhatsAppConfiguration::class)->allowsApi($project,$v['account']),403);
        $p=json_decode(Crypt::decryptString($v['payload']),true,32,JSON_THROW_ON_ERROR);
        $media=$p['media_id']??null;
        abort_unless(is_string($media)&&preg_match('/^[0-9]{1,32}$/D',$media),404);
        try{
            $client=fn()=>Http::withToken($api['access_token'])->connectTimeout(5)->timeout(20)->withOptions(['allow_redirects'=>false]);
            $meta=$client()->get('https://graph.facebook.com/'.$api['graph_version'].'/'.$media);
            $url=$meta->json('url');$hash=$meta->json('sha256');$size=$meta->json('file_size');$mime=$meta->json('mime_type');
            $parts=is_string($url)?parse_url($url):false;
            $host=$parts['host']??'';
            if(!$meta->successful()||(string)$meta->json('id')!==$media||!is_array($parts)
                ||($parts['scheme']??null)!=='https'||!in_array($host,['lookaside.fbsbx.com','graph.facebook.com'],true)
                ||isset($parts['user'])||isset($parts['pass'])||isset($parts['port'])
                ||!is_int($size)||$size<1||$size>self::MAX||!is_string($hash)||!preg_match('/^[a-f0-9]{64}$/Di',$hash))
                throw new \DomainException();
            $allowed=match($v['type']){
                'image'=>['image/jpeg'=>'jpg','image/png'=>'png'],
                'document'=>['application/pdf'=>'pdf','application/vnd.openxmlformats-officedocument.wordprocessingml.document'=>'docx',
                    'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'=>'xlsx','application/vnd.openxmlformats-officedocument.presentationml.presentation'=>'pptx'],
                'audio'=>['audio/mpeg'=>'mp3','audio/ogg'=>'ogg','audio/mp4'=>'m4a'],
                'video'=>['video/mp4'=>'mp4'],
                default=>[],
            };
            if(!isset($allowed[$mime]))throw new \DomainException();
            $response=$client()->withOptions(['stream'=>true])->get($url);
            if(!$response->successful())throw new \DomainException();
            $stream=$response->toPsrResponse()->getBody();$bytes='';
            try{
                while(!$stream->eof()){
                    $chunk=$stream->read(65536);
                    if($chunk===''&&!$stream->eof())throw new \DomainException();
                    $bytes.=$chunk;if(strlen($bytes)>self::MAX)throw new \DomainException();
                }
            }finally{$stream->close();}
            if(strlen($bytes)!==$size||!hash_equals(strtolower($hash),hash('sha256',$bytes)))throw new \DomainException();
            $actual=(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
            if($actual!==$mime && !($mime==='audio/ogg'&&$actual==='application/ogg'))throw new \DomainException();
        }catch(\Throwable){abort(503,'Media unavailable or unsupported.');}
        // Re-authorize after network I/O. Never expose signed URLs or render active content.
        abort_unless(app(CrmWhatsAppInbox::class)->mayReadReceipt($actor->fresh(),$row->fresh(),$project),403);
        return response($bytes,200,['Content-Type'=>'application/octet-stream','Content-Disposition'=>'attachment; filename="whatsapp-media.'.$allowed[$mime].'"',
            'X-Content-Type-Options'=>'nosniff','Cache-Control'=>'private, no-store']);
    }
}
