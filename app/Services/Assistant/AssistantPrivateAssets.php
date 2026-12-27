<?php

namespace App\Services\Assistant;

use App\Models\{AiChatMessage,AiChatSession,ServiceIntegration};
use Illuminate\Http\{Request,UploadedFile};
use Illuminate\Support\Facades\{Crypt,DB,Schema};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Authenticated chat-owned private assets, encrypted before persistence. */
final class AssistantPrivateAssets
{
    private const MAX_BYTES=10485760;
    private const DAILY_BYTES=52428800;
    private const GLOBAL_BYTES=1073741824;
    private const CHUNK_BYTES=65536;

    public function ready(): bool
    {
        return Schema::hasTable('ai_chat_sessions') && Schema::hasTable('ai_chat_messages');
    }

    private function root(): string
    {
        $path=storage_path('app/private/erp-assistant-assets');
        if (!is_dir($path) && !@mkdir($path,0700,true) && !is_dir($path)) throw new \RuntimeException('Storage unavailable.');
        if (is_link($path) || !is_dir($path)) throw new \RuntimeException('Storage unavailable.');
        @chmod($path,0700);
        return $path;
    }

    private function path(string $id,string $kind): string
    {
        if (!Str::isUuid($id)||!in_array($kind,['original','parts'],true)) throw new \RuntimeException('Invalid attachment.');
        $path=$this->root().DIRECTORY_SEPARATOR.strtolower($id).'.'.$kind.'.enc';
        if (is_link($path)) throw new \RuntimeException('Invalid attachment.');
        return $path;
    }

    private function id(AiChatMessage $entry): ?string
    {
        $id=$entry->metadata['asset_id']??null;
        return is_string($id)&&Str::isUuid($id)?$id:null;
    }

    public function retention(?ServiceIntegration $row=null): array
    {
        $settings=app(AssistantSettings::class);
        $row??=$settings->row();
        // Read only fixed retention keys from the encrypted integration config.
        $v=$row?->configuration??[];
        return ['detail_days'=>max(7,min(365,(int)($v['chat_retention_days']??90))),
            'file_days'=>max(1,min(90,(int)($v['file_retention_days']??30))),
            'retain_audio'=>($v['retain_raw_audio']??false)===true];
    }

    public function expiry(AiChatMessage $entry,?array $policy=null): int
    {
        $policy??=$this->retention();
        $days=min($policy['detail_days'],$entry->action==='audio'?min(7,$policy['file_days']):$policy['file_days']);
        return min((int)($entry->metadata['expires_at']??0),$entry->created_at->copy()->addDays($days)->timestamp);
    }

    public function session(Request $request,int $project): ?AiChatSession
    {
        $chat=$request->attributes->get('assistant_chat_session');
        if (!$chat instanceof AiChatSession || !$request->user() || $chat->status!=='active'
            ||(int)$chat->user_id!==(int)$request->user()->id||(int)$chat->project_id!==$project) return null;
        return $chat;
    }

    private function scoped(Request $request,int $project)
    {
        $chat=$this->session($request,$project);
        abort_unless($chat,404,'Chat attachment unavailable.');
        return AiChatMessage::query()->where('session_id',$chat->getKey())->where('user_id',$request->user()->id)
            ->where('project_id',$project)->where('type','file');
    }

    private function fingerprint(Request $request,int $project): string
    {
        return app(AssistantChatHistory::class)->fingerprint($request,$project);
    }

    public function guard(string $text): void
    {
        $key=app(AssistantSettings::class)->values(app(AssistantSettings::class)->row())['api_key']??null;
        app(AssistantKnowledge::class)->secretGuard($text,[],$key);
    }

    private function publicMeta(AiChatMessage $entry): array
    {
        $m=$entry->metadata;
        return ['id'=>$m['asset_id'],'name'=>$m['name'],'extension'=>$m['extension'],'bytes'=>(int)$m['bytes'],
            'expires_at'=>$this->expiry($entry),'parts'=>$m['parts']??[],'downloadable'=>true];
    }

    public function listDocuments(Request $request,int $project): array
    {
        if (!$this->session($request,$project)) return [];
        $policy=$this->retention();
        return $this->scoped($request,$project)->where('status','success')->where('action','document')
            ->where('metadata->permissions',$this->fingerprint($request,$project))
            ->where('created_at','>=',now()->subDays($policy['file_days']))->orderBy('id')->limit(100)
            ->get()->filter(fn($entry)=>$this->expiry($entry,$policy)>now()->timestamp)
            ->map(fn($entry)=>$this->publicMeta($entry))->values()->all();
    }

    private function reserve(Request $request,int $project,array $meta,string $kind,int $extractBytes): AiChatMessage
    {
        $chat=$this->session($request,$project);
        abort_unless($chat,404,'Chat attachment unavailable.');
        $meta['permissions']=$this->fingerprint($request,$project);
        return DB::transaction(function()use($request,$project,$chat,$meta,$kind,$extractBytes){
            // The existing integration row provides a short global mutex with quota
            // reservations and other file uploads. No file I/O while locked.
            $row=ServiceIntegration::where('service',AssistantSettings::SERVICE)->lockForUpdate()->first();
            abort_unless($row,503,'Private attachment storage unavailable.');
            $policy=$this->retention($row);
            if ($kind==='audio'&&!$policy['retain_audio']) abort(409,'Audio retention is disabled.');
            abort_unless(AiChatSession::whereKey($chat->getKey())->where('user_id',$request->user()->id)
                ->where('project_id',$project)->where('status','active')->exists(),404);
            if ($kind==='document') {
                $count=$this->scoped($request,$project)->where('action','document')->whereIn('status',['pending','success'])
                    ->where('metadata->permissions',$meta['permissions'])->where('created_at','>=',now()->subDays($policy['file_days']))
                    ->get(['id','metadata','created_at','action','status'])
                    ->filter(fn($a)=>$a->status==='pending'||$this->expiry($a,$policy)>now()->timestamp)->count();
                if ($count>=3) throw ValidationException::withMessages(['document'=>'Remove an attachment before adding another (maximum 3).']);
            }
            $date=now('Asia/Karachi')->toDateString();$tomorrow=now('Asia/Karachi')->addDay()->toDateString();
            $daily=AiChatMessage::where('type','file')->where('user_id',$request->user()->id)
                ->where('quota_date','>=',$date)->where('quota_date','<',$tomorrow);
            $total=AiChatMessage::where('type','file')->whereIn('status',['pending','success']);
            $reserve=(int)$meta['bytes']*2+$extractBytes*3+8192;
            if ((clone $daily)->count()>=60 || (int)(clone $daily)->sum('metadata->bytes')+$meta['bytes']>self::DAILY_BYTES
                ||(clone $total)->count()>=5000 || (int)(clone $total)->sum('metadata->reserved_disk_bytes')+$reserve>self::GLOBAL_BYTES) {
                throw ValidationException::withMessages(['document'=>'Private attachment storage limit reached. Remove old attachments or try tomorrow.']);
            }
            $days=min($policy['detail_days'],$kind==='audio'?min(7,$policy['file_days']):$policy['file_days']);
            $meta['expires_at']=now()->addDays($days)->timestamp;$meta['reserved_disk_bytes']=$reserve;
            return AiChatMessage::create(['session_id'=>$chat->getKey(),'user_id'=>$request->user()->id,'project_id'=>$project,
                'type'=>'file','action'=>$kind,'input_type'=>$kind==='audio'?'voice':'file','status'=>'pending',
                'metadata'=>$meta,'quota_date'=>$date,'request_count'=>0]);
        },3);
    }

    /** Encrypt each bounded chunk and authenticate order, length, and terminal hash. */
    private function writeOriginal(string $id,UploadedFile $upload): void
    {
        $path=$this->path($id,'original');$in=fopen($upload->getRealPath(),'rb');
        if (!$in) throw new \RuntimeException('Attachment unavailable.');
        $out=@fopen($path,'xb');
        if (!$out) {fclose($in);throw new \RuntimeException('Storage unavailable.');}
        @chmod($path,0600);
        $hash=hash_init('sha256');$i=0;$bytes=0;
        try {
            while (!feof($in)) {
                $part=fread($in,self::CHUNK_BYTES);
                if ($part===false) throw new \RuntimeException('Attachment unavailable.');
                if ($part==='') break;
                $bytes+=strlen($part);
                if ($bytes>self::MAX_BYTES) throw new \RuntimeException('Upload too large.');
                hash_update($hash,$part);
                $record=Crypt::encryptString($id.'|'.$i.'|'.$part)."\n";
                if (fwrite($out,$record)!==strlen($record)) throw new \RuntimeException('Storage unavailable.');
                ++$i;
            }
            $record=Crypt::encryptString($id.'|end|'.$i.'|'.$bytes.'|'.hash_final($hash))."\n";
            if (fwrite($out,$record)!==strlen($record)||$bytes!==(int)$upload->getSize()) throw new \RuntimeException('Storage unavailable.');
        } finally {fclose($in);fclose($out);}
    }

    private function persist(Request $request,int $project,UploadedFile $file,array $meta,array $parts,string $kind): array
    {
        $id=(string)Str::uuid();$meta['asset_id']=$id;
        $json=json_encode($parts,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $entry=$this->reserve($request,$project,$meta,$kind,strlen($json));
        try {
            $this->writeOriginal($id,$file);
            if ($kind==='document') {
                $path=$this->path($id,'parts');$enc=Crypt::encryptString($id.'|'.$json);
                $out=@fopen($path,'xb');
                if (!$out) throw new \RuntimeException('Storage unavailable.');
                try {
                    @chmod($path,0600);
                    if (fwrite($out,$enc)!==strlen($enc)) throw new \RuntimeException('Storage unavailable.');
                } finally {fclose($out);}
            }
            $entry->forceFill(['status'=>'success'])->save();
            return $this->publicMeta($entry);
        } catch (\Throwable) {
            // A failed write must not leave unreadable data presented as available.
            // Retain a reservation if cleanup itself fails; the scheduler retries.
            $this->purge($entry);
            abort(503,'Private attachment storage unavailable. Try again.');
        }
    }

    public function upload(Request $request,int $project,UploadedFile $file,array $data): array
    {
        $parts=$data['parts'];unset($data['parts']);
        $this->guard($data['name']);
        foreach($parts as $part){$this->guard($part['label']);$this->guard($part['text']);}
        $data['parts']=array_map(fn($p,$i)=>['number'=>$i+1,'label'=>$p['label'],'bytes'=>strlen($p['text'])],$parts,array_keys($parts));
        return $this->persist($request,$project,$file,$data,$parts,'document');
    }

    public function retainAudio(Request $request,int $project,UploadedFile $audio): ?array
    {
        if (!$this->ready()||!$this->session($request,$project)||!$this->retention()['retain_audio']) return null;
        // The actual audio upload has been MIME/size validated by the controller.
        $extension=match($audio->getMimeType()){
            'audio/wav','audio/x-wav'=>'wav','audio/ogg','application/ogg'=>'ogg',
            'audio/mp4','video/mp4','audio/x-m4a'=>'m4a','audio/mpeg'=>'mp3',default=>'webm'};
        return $this->persist($request,$project,$audio,['name'=>'Voice recording.'.$extension,'extension'=>$extension,
            'bytes'=>(int)$audio->getSize(),'parts'=>[]],[],'audio');
    }

    private function find(Request $request,int $project,string $id,?string $kind=null,bool $delete=false): AiChatMessage
    {
        abort_unless(Str::isUuid($id),404);
        $query=$this->scoped($request,$project)->where('metadata->asset_id',$id)->where('status','success');
        if ($kind) $query->where('action',$kind);
        if (!$delete) $query->where('metadata->permissions',$this->fingerprint($request,$project));
        $entry=$query->firstOrFail();
        if (!$delete) {
            $policy=$this->retention();
            abort_unless($this->expiry($entry,$policy)>now()->timestamp&&($entry->action!=='audio'||$policy['retain_audio']),404,'Attachment expired.');
        }
        return $entry;
    }

    public function preview(Request $request,int $project,string $id,int $part): array
    {
        $entry=$this->find($request,$project,$id,'document');
        try {
            $path=$this->path($id,'parts');
            if (!is_file($path)||filesize($path)>524288) throw new \RuntimeException();
            $plain=Crypt::decryptString(file_get_contents($path));
            if (!str_starts_with($plain,$id.'|')) throw new \RuntimeException();
            $parts=json_decode(substr($plain,strlen($id)+1),true,64,JSON_THROW_ON_ERROR);
        } catch (\Throwable) {abort(409,'Attachment could not be read.');}
        $section=$parts[$part-1]??null;
        abort_unless($part>0&&is_array($section),422,'Select an available document part.');
        $this->guard($section['text']);
        return ['document'=>$entry->metadata['name'],'part'=>$part,'label'=>$section['label'],'text'=>$section['text']];
    }

    public function remove(Request $request,int $project,string $id): array
    {
        if (!$this->session($request,$project)) return [];
        $entry=$this->find($request,$project,$id,'document',true);
        abort_unless($this->purge($entry),503,'Attachment could not be removed. Try again.');
        return $this->listDocuments($request,$project);
    }

    /** Scope is checked again even when the caller already selected a visible chat. */
    public function visibleAttachment(Request $request,int $project,AiChatMessage $entry): ?array
    {
        $chat=$this->session($request,$project);
        if (!$chat||$entry->session_id!==$chat->getKey()||(int)$entry->user_id!==(int)$request->user()->id
            ||(int)$entry->project_id!==$project||$entry->status!=='success'||$entry->type!=='file'
            ||($entry->metadata['permissions']??null)!==$this->fingerprint($request,$project)
            ||!$this->id($entry)) return null;
        $policy=$this->retention();
        if ($this->expiry($entry,$policy)<=now()->timestamp||($entry->action==='audio'&&!$policy['retain_audio'])) return null;
        return $this->publicMeta($entry);
    }

    public function download(Request $request,int $project,string $id): StreamedResponse
    {
        $entry=$this->find($request,$project,$id);
        // Verify the entire authenticated original before responding, so a
        // truncated/tampered file is never partially downloaded.
        $tmp=fopen('php://temp/maxmemory:2097152','w+b');$in=null;
        if (!$tmp) abort(503);
        try {
            $in=@fopen($this->path($id,'original'),'rb');if (!$in) throw new \RuntimeException();
            $i=0;$bytes=0;$hash=hash_init('sha256');$done=false;
            while (($line=fgets($in,262144))!==false) {
                if (!str_ends_with($line,"\n")) throw new \RuntimeException();
                $record=Crypt::decryptString(rtrim($line,"\n"));
                if (str_starts_with($record,$id.'|end|')) {
                    if ($record!==$id.'|end|'.$i.'|'.$bytes.'|'.hash_final($hash)||fgets($in)!==false) throw new \RuntimeException();
                    $done=true;break;
                }
                $prefix=$id.'|'.$i.'|';if(!str_starts_with($record,$prefix)) throw new \RuntimeException();
                $part=substr($record,strlen($prefix));$bytes+=strlen($part);
                if ($bytes>self::MAX_BYTES||strlen($part)>self::CHUNK_BYTES||fwrite($tmp,$part)!==strlen($part)) throw new \RuntimeException();
                hash_update($hash,$part);++$i;
            }
            if (!$done||$bytes!==(int)$entry->metadata['bytes']) throw new \RuntimeException();
            rewind($tmp);
        } catch(\Throwable) {
            fclose($tmp);abort(409,'Attachment could not be read.');
        } finally {if (is_resource($in)) fclose($in);}
        return response()->streamDownload(static function()use($tmp){try{fpassthru($tmp);}finally{fclose($tmp);}},
            $entry->metadata['name'],['Content-Type'=>'application/octet-stream','Cache-Control'=>'private, no-store',
                'X-Content-Type-Options'=>'nosniff','Content-Length'=>(string)$bytes]);
    }

    /** Delete bytes first; retain numeric daily allocation evidence until retention. */
    public function purge(AiChatMessage $entry): bool
    {
        $id=$this->id($entry);if (!$id||$entry->type!=='file') return false;
        try {
            foreach(['original','parts'] as $kind){$path=$this->path($id,$kind);if (is_file($path)&&!@unlink($path)) return false;}
            $meta=$entry->metadata;
            $entry->forceFill(['status'=>'cancelled','metadata'=>['asset_id'=>$id,'bytes'=>(int)($meta['bytes']??0),
                'expires_at'=>(int)($meta['expires_at']??0),'reserved_disk_bytes'=>0]])->save();
            return true;
        } catch(\Throwable){return false;}
    }
}
