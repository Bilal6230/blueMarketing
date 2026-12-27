<?php

namespace App\Services\Assistant;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Persistent private attachments with legacy local mock-only cache compatibility. */
final class AssistantDocuments
{
    private const TTL = 20; // minutes
    private const MAX_FILES = 3;
    private const MAX_PROMPT_BYTES = 12000;
    private const INDEX = 'erp.assistant.documents';

    public function __construct(private AssistantDocumentExtractor $extractor,private AssistantPrivateAssets $assets) {}

    private function scope(Request $request,int $project): string
    {
        // A random session-only nonce survives normal Laravel session-ID
        // rotation; logout/session invalidation discards it. The actor and
        // selected project are still part of the encrypted cache namespace.
        $nonce=$request->session()->get('erp.assistant.document_nonce');
        if (!is_string($nonce)) {
            $nonce=Str::random(48);
            $request->session()->put('erp.assistant.document_nonce',$nonce);
        }
        return hash_hmac('sha256', $nonce.'|'.$request->user()->id.'|'.$project, (string)config('app.key'));
    }

    private function key(Request $request,int $project,string $id): string
    {
        return 'erp.assistant.document.'.$this->scope($request,$project).'.'.$id;
    }

    /** A different selected project never inherits old document IDs. */
    private function index(Request $request,int $project): array
    {
        $saved=$request->session()->get(self::INDEX,[]);
        if (($saved['scope']??null)!==$this->scope($request,$project)) {
            // Old actor/project data is not reused. Delete the prior scope's
            // session-indexed encrypted entries immediately where possible.
            $oldScope=$saved['scope']??null;
            if (is_string($oldScope)&&preg_match('/^[a-f0-9]{64}$/D',$oldScope)) {
                foreach(array_keys($saved['documents']??[]) as $oldId) {
                    if (is_string($oldId)&&Str::isUuid($oldId)) Cache::forget('erp.assistant.document.'.$oldScope.'.'.$oldId);
                }
            }
            $request->session()->forget(self::INDEX);
            return [];
        }
        $docs=$saved['documents']??[];
        foreach ($docs as $id=>$meta) {
            if (($meta['expires_at']??0)<=now()->timestamp||!Cache::has($this->key($request,$project,$id))) unset($docs[$id]);
        }
        if ($docs!==($saved['documents']??[])) $this->saveIndex($request,$project,$docs);
        return $docs;
    }

    private function saveIndex(Request $request,int $project,array $docs): void
    {
        $request->session()->put(self::INDEX,['scope'=>$this->scope($request,$project),'documents'=>$docs]);
    }

    public function list(Request $request,int $project): array
    {
        if ($this->assets->ready()) return $this->assets->listDocuments($request,$project);
        return array_values($this->index($request,$project));
    }

    public function upload(Request $request,int $project,UploadedFile $file): array
    {
        if ($this->assets->ready()) return $this->assets->upload($request,$project,$file,$this->extractor->extract($file));
        abort_unless(app()->environment('local','testing'),503,'Run the AI chat migrations first.');
        $index=$this->index($request,$project);
        if (count($index)>=self::MAX_FILES) throw ValidationException::withMessages(['document'=>'Remove a previous attachment before uploading another (maximum 3).']);
        $data=$this->extractor->extract($file);
        $id=(string)Str::uuid();$expires=now()->addMinutes(self::TTL);
        $parts=$data['parts'];unset($data['parts']);
        $meta=['id'=>$id]+$data+['expires_at'=>$expires->timestamp,
            'parts'=>array_map(fn($p,$i)=>['number'=>$i+1,'label'=>$p['label'],'bytes'=>strlen($p['text'])],$parts,array_keys($parts))];
        $stored=Crypt::encryptString(json_encode(['meta'=>$meta,'parts'=>$parts],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
        if (!Cache::put($this->key($request,$project,$id),$stored,$expires)) abort(503,'Temporary document storage unavailable.');
        $index[$id]=$meta;$this->saveIndex($request,$project,$index);
        return $meta;
    }

    private function document(Request $request,int $project,string $id): array
    {
        $index=$this->index($request,$project);
        abort_unless(Str::isUuid($id)&&isset($index[$id]),404,'Document expired or unavailable in the selected project. Upload it again.');
        $encrypted=Cache::get($this->key($request,$project,$id));
        abort_unless(is_string($encrypted),404,'Document expired. Upload it again.');
        try {
            $data=json_decode(Crypt::decryptString($encrypted),true,64,JSON_THROW_ON_ERROR);
            if (($data['meta']['id']??null)!==$id || !is_array($data['parts']??null)) throw new \RuntimeException();
            return $data;
        } catch (\Throwable) { abort(409,'Document could not be read. Upload it again.'); }
    }

    public function preview(Request $request,int $project,string $id,int $part): array
    {
        if ($this->assets->ready()) return $this->assets->preview($request,$project,$id,$part);
        abort_unless(app()->environment('local','testing'),503);
        $document=$this->document($request,$project,$id);
        $section=$document['parts'][$part-1]??null;
        abort_unless($part>0&&is_array($section),422,'Select an available document part.');
        return ['document'=>$document['meta']['name'],'part'=>$part,'label'=>$section['label'],'text'=>$section['text']];
    }

    public function context(Request $request,int $project,array $refs): array
    {
        $context=[];$size=0;
        foreach($refs as $ref){
            $section=$this->preview($request,$project,$ref['id'],(int)$ref['part']);
            if (class_exists(AssistantKnowledge::class)) $this->assets->guard($section['text']);
            $size+=strlen($section['text']);
            if ($size>self::MAX_PROMPT_BYTES) throw ValidationException::withMessages(['document_refs'=>'Selected document parts exceed 12 KB of extracted text. Select fewer parts to limit AI usage.']);
            $context[]=$section;
        }
        return $context;
    }

    public function remove(Request $request,int $project,string $id): array
    {
        if ($this->assets->ready()) return $this->assets->remove($request,$project,$id);
        abort_unless(app()->environment('local','testing'),503);
        $docs=$this->index($request,$project);
        if (isset($docs[$id])) {
            Cache::forget($this->key($request,$project,$id));unset($docs[$id]);$this->saveIndex($request,$project,$docs);
        }
        return array_values($docs);
    }

    public function retainAudio(Request $request,int $project,UploadedFile $audio): ?array
    {
        return $this->assets->retainAudio($request,$project,$audio);
    }

    public function clear(Request $request,int $project): void
    {
        foreach ($this->index($request,$project) as $id=>$unused) Cache::forget($this->key($request,$project,$id));
        $request->session()->forget(self::INDEX);
    }
}
