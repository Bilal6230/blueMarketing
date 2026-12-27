<?php

namespace App\Services\Assistant;

use App\Models\{AiChatSession,AiChatMessage,User};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Schema,DB};
use Illuminate\Support\Str;

final class AssistantChatHistory
{
    private const KEY='erp.assistant.chat_session';
    private const TRANSIENT=['erp.assistant.draft','erp.assistant.handoff','erp.assistant.clarification'];
    private const VISIBLE=['user','assistant','action'];

    public static function ready(): bool
    {
        return Schema::hasTable('ai_chat_sessions')&&Schema::hasTable('ai_chat_messages');
    }
    public static function containsCredentials(string $text): bool
    {
        return class_exists(AssistantKnowledge::class)
            ? AssistantKnowledge::containsCredential($text)
            : (bool)preg_match('/(?:gsk_[a-z0-9]{15,}|sk-[a-z0-9_-]{15,}|password\s*[:=]|api[_ -]?key\s*[:=]|BEGIN PRIVATE KEY)/i',$text);
    }
    public static function rejectCredentials(string $text,?string $configuredKey=null): void
    {
        if(class_exists(AssistantKnowledge::class)) app(AssistantKnowledge::class)->secretGuard($text,[],$configuredKey);
        else abort_if(self::containsCredentials($text)||($configuredKey&&str_contains($text,$configuredKey)),422,'Remove sensitive credentials before continuing.');
    }
    public static function safeText(?string $text,int $max=2000): ?string
    {
        if($text===null)return null;
        if(self::containsCredentials($text))return '[Sensitive credentials removed]';
        return mb_substr(preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u','',$text)??'',0,$max);
    }
    private function ownership(Request $r,int $p)
    {
        return AiChatSession::query()->where('user_id',(int)$r->user()->id)->where('project_id',$p);
    }
    public function fingerprint(Request $r,int $p,bool $refresh=false): string
    {
        $u=$r->user();$key='assistant_permission_fingerprint.'.(int)$u->id.'.'.$p;
        if(!$refresh&&is_string($stamp=$r->attributes->get($key)))return $stamp;
        $roles=$u->roles()->where('guard_name','web')->orderBy('roles.id')->get(['roles.id','roles.name']);
        $tables=config('permission.table_names');
        $ids=DB::table($tables['role_has_permissions'])->whereIn('role_id',$roles->pluck('id'))->pluck('permission_id');
        $direct=DB::table($tables['model_has_permissions'])->where('model_type',$u->getMorphClass())->where('model_id',$u->id)->pluck('permission_id');
        $permissions=DB::table($tables['permissions'])->where('guard_name','web')->whereIn('id',$ids->merge($direct)->unique())->orderBy('id')->get(['id','name']);
        $stamp=hash('sha256',json_encode([(int)$u->id,$p,$roles->toArray(),$permissions->all()],JSON_THROW_ON_ERROR));
        $r->attributes->set($key,$stamp);return $stamp;
    }
    private function attach(Request $r,?AiChatSession $chat): ?AiChatSession
    {
        if($chat){
            $stamp=$this->fingerprint($r,(int)$chat->project_id);
            if($r->session()->get('erp.assistant.chat_permission_stamp')!==$stamp){
                $r->session()->forget(self::TRANSIENT);
                $r->session()->put('erp.assistant.chat_permission_stamp',$stamp);
            }
            $r->attributes->set('assistant_chat_session',$chat);
            $r->attributes->set('assistant_session_id',$chat->id);
        }
        return $chat;
    }
    public function current(Request $r,int $p,bool $create=false): ?AiChatSession
    {
        if(!self::ready())return null;
        $explicit=$r->input('chat_session_id');
        if($explicit!==null&&$explicit!=='')abort_unless(is_string($explicit)&&Str::isUuid($explicit),422,'Invalid chat session.');
        $active=$r->session()->get(self::KEY);
        $chat=is_string($active)&&Str::isUuid($active)?$this->ownership($r,$p)->whereKey($active)->where('status','active')->first():null;
        if($explicit){
            $candidate=$this->ownership($r,$p)->whereKey($explicit)->where('status','active')->firstOrFail();
            abort_unless($chat&&$candidate->id===$chat->id,409,'Chat selection changed. Reopen the chat before continuing.');
        }
        if(!$chat){
            $r->session()->forget([...self::TRANSIENT,self::KEY]);
            $chat=$this->ownership($r,$p)->where('status','active')->orderByDesc('last_message_at')->orderByDesc('created_at')->first();
            if(!$chat&&$create)$chat=$this->make($r,$p);
            if($chat)$r->session()->put(self::KEY,$chat->id);
        }
        return $this->attach($r,$chat);
    }
    private function make(Request $r,int $p): AiChatSession
    {
        return DB::transaction(function()use($r,$p){
            User::whereKey($r->user()->id)->lockForUpdate()->firstOrFail();
            $base=$this->ownership($r,$p)->where('status','active');
            $empty=(clone $base)->where('title','New chat')->whereNotExists(fn($q)=>$q->selectRaw('1')->from('ai_chat_messages')->whereColumn('session_id','ai_chat_sessions.id'))->first();
            if($empty)return $empty;
            abort_if((clone $base)->count()>=100,422,'Archive a previous chat before creating another (maximum 100 active chats).');
            return AiChatSession::create(['user_id'=>(int)$r->user()->id,'project_id'=>$p,'title'=>'New chat','status'=>'active','last_message_at'=>now()]);
        },3);
    }
    public function start(Request $r,int $p): AiChatSession
    {
        abort_unless(self::ready(),503,'Run the AI chat history migrations.');
        $r->session()->forget(self::TRANSIENT);
        $chat=$this->make($r,$p);$r->session()->put(self::KEY,$chat->id);
        return $this->attach($r,$chat);
    }
    public function select(Request $r,int $p,string $id): AiChatSession
    {
        abort_unless(self::ready(),503,'Run the AI chat history migrations.');
        $chat=$this->ownership($r,$p)->whereKey($id)->where('status','active')->firstOrFail();
        $r->session()->forget(self::TRANSIENT);
        $r->session()->put(self::KEY,$chat->id);return $this->attach($r,$chat);
    }
    public function archive(Request $r,int $p,string $id): void
    {
        abort_unless(self::ready(),503,'Run the AI chat history migrations.');
        $this->ownership($r,$p)->whereKey($id)->firstOrFail()->forceFill(['status'=>'archived','workflow_state'=>null])->save();
        if($r->session()->get(self::KEY)===$id)$r->session()->forget([...self::TRANSIENT,self::KEY]);
    }
    public function describe(?AiChatSession $chat): ?array
    {
        return $chat?['id'=>$chat->id,'title'=>$chat->title,'status'=>$chat->status,'last_message_at'=>$chat->last_message_at?->toIso8601String()]:null;
    }
    public function all(Request $r,int $p,int $page): array
    {
        abort_unless(self::ready(),503);
        $rows=$this->ownership($r,$p)->where('status','active')->orderByDesc('last_message_at')->orderByDesc('created_at')
            ->simplePaginate(20,['id','title','status','last_message_at','created_at'],'page',$page);
        return ['chats'=>$rows->getCollection()->map(fn($c)=>$this->describe($c))->values()->all(),'next_page'=>$rows->hasMorePages()?$page+1:null];
    }
    public function messages(Request $r,int $p,string $id,?int $before): array
    {
        abort_unless(self::ready(),503);
        $chat=$this->ownership($r,$p)->whereKey($id)->firstOrFail();$stamp=$this->fingerprint($r,$p);
        $rows=AiChatMessage::where('session_id',$id)->where('user_id',$chat->user_id)->where('project_id',$p)
            ->where(fn($q)=>$q->whereIn('type',self::VISIBLE)->whereNotNull('content')->orWhere('type','file'))
            ->when($before,fn($q)=>$q->where('id','<',$before))->orderByDesc('id')->limit(21)->get();
        $shown=$rows->take(20)->reverse()->values();
        $items=$shown->map(function($m)use($stamp,$r,$p){
            $same=($m->metadata['permissions']??null)===$stamp;
            if($m->type==='file'){
                $asset=$same&&class_exists(AssistantPrivateAssets::class)?app(AssistantPrivateAssets::class)->visibleAttachment($r,$p,$m):null;
                return $asset?['id'=>$m->id,'type'=>'file','content'=>'Attachment: '.$asset['name'],'attachment'=>$asset,'feedback_allowed'=>false,'created_at'=>$m->created_at?->toIso8601String()]:null;
            }
            $content='[Previous message unavailable after permissions changed]';
            if($same)try{$content=self::safeText($m->content,2500);}catch(\Illuminate\Contracts\Encryption\DecryptException){$content='[Previous message unavailable]';}
            return ['id'=>$m->id,'type'=>$m->type,'content'=>$content,'feedback'=>$same?$m->feedback:null,'feedback_allowed'=>$same&&$m->type==='assistant','created_at'=>$m->created_at?->toIso8601String()];
        })->filter()->values();
        return ['messages'=>$items->all(),'before'=>$rows->count()>20?$shown->first()->id:null,'chat'=>$this->describe($chat)];
    }
    public function begin(Request $r,int $p,string $message,bool $voice,?string $language): void
    {
        self::rejectCredentials($message);
        $chat=$this->current($r,$p,true);if(!$chat)return;
        $stamp=$this->fingerprint($r,$p);
        $r->attributes->set('assistant_chat_permissions',$stamp);
        $parent=AiChatMessage::create(['session_id'=>$chat->id,'user_id'=>$chat->user_id,'project_id'=>$p,'type'=>'user','content'=>self::safeText($message),'input_type'=>$voice?'voice':'text','language'=>$language,'status'=>'success','metadata'=>['permissions'=>$stamp]]);
        $r->attributes->set('assistant_chat_prompt',$parent);$r->attributes->set('assistant_parent_message_id',$parent->id);
        $chat->forceFill(['last_message_at'=>now(),'title'=>$chat->title==='New chat'?'Conversation '.$chat->created_at->format('d M, H:i'):$chat->title])->save();
    }
    public function assertCurrentPermissions(Request $r,int $p): void
    {
        $before=$r->attributes->get('assistant_chat_permissions');
        if(is_string($before))abort_unless(hash_equals($before,$this->fingerprint($r,$p,true)),403,'ERP permissions changed. Reopen the assistant before continuing.');
    }
    public function finish(Request $r,int $p,array $body): array
    {
        $chat=$r->attributes->get('assistant_chat_session');$parent=$r->attributes->get('assistant_chat_prompt');
        if(!$chat instanceof AiChatSession||!$parent instanceof AiChatMessage)return $body;
        $this->assertCurrentPermissions($r,$p);$stamp=$this->fingerprint($r,$p);
        $plan=$body['plan']??[];
        $reply=self::safeText(is_string($body['message']??null)?$body['message']:null,2500);
        // Do not permanently cache native record labels, account names, amounts or IDs from plan resolution.
        if($plan)$reply='ERP action prepared. Open the authorized native module to view current details.';
        $reply=$reply?:($body['end_voice']??false?'Voice session ended.':(isset($body['review_draft_id'])?'Review the current form before confirming.':null));
        if($reply){
            $row=AiChatMessage::create(['session_id'=>$chat->id,'parent_message_id'=>$parent->id,'user_id'=>$chat->user_id,'project_id'=>$p,'type'=>'assistant','content'=>$reply,'language'=>$body['language']??null,'status'=>($body['outcome']??null)==='error'?'failed':'success','metadata'=>['permissions'=>$stamp]]);
            $body['history_message_id']=$row->id;
        }
        if($plan||isset($body['submit_draft_id'])||isset($body['review_draft_id'])){
            AiChatMessage::create(['session_id'=>$chat->id,'parent_message_id'=>$parent->id,'user_id'=>$chat->user_id,'project_id'=>$p,'type'=>'action','action'=>mb_substr((string)($plan['operation']??$plan['intent']??'review'),0,150),'status'=>'prepared',
                'metadata'=>['permissions'=>$stamp,'draft_id'=>$plan['draft_id']??$body['submit_draft_id']??$body['review_draft_id']??null]]);
        }
        $state=$r->session()->get('erp.assistant.draft')['draft']??null;
        $read=is_array($state)&&in_array($state['intent']??null,['module_query','module_report','navigate_module'],true)&&!self::containsCredentials(json_encode($state,JSON_THROW_ON_ERROR));
        $update=['last_message_at'=>now(),'workflow_state'=>$read?['permissions'=>$stamp,'draft'=>$state,'stamp'=>$r->session()->get('erp.assistant.access_stamp')]:null];
        if($read)$update['context_summary']='Last read-only action: '.($state['action']??$state['module']??'navigation');
        elseif($body['reset']??false)$update['context_summary']=null;
        $chat->forceFill($update)->save();
        return $body+['chat'=>$this->describe($chat)];
    }
    public function error(Request $r,int $p,\Throwable $e): void
    {
        $chat=$r->attributes->get('assistant_chat_session');$parent=$r->attributes->get('assistant_chat_prompt');
        if(!$chat instanceof AiChatSession||!$parent instanceof AiChatMessage)return;
        $status=$e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface?$e->getStatusCode():($e instanceof \Illuminate\Validation\ValidationException?422:500);
        $message=match($status){403=>'Request denied by ERP permissions.',404=>'Requested record or module unavailable.',409=>'Request conflicted with current state.',422=>'Request validation failed.',429=>'AI usage limit reached.',default=>'Assistant request failed.'};
        try{
            $stamp=$this->fingerprint($r,$p,true);
            AiChatMessage::create(['session_id'=>$chat->id,'parent_message_id'=>$parent->id,'user_id'=>$chat->user_id,'project_id'=>$p,'type'=>'assistant','content'=>$message,'status'=>'failed','error_code'=>'HTTP_'.$status,'metadata'=>['permissions'=>$stamp]]);
            if($r->attributes->get('assistant_chat_permissions')!==$stamp){$r->session()->forget(self::TRANSIENT);$chat->forceFill(['workflow_state'=>null])->save();}
        }catch(\Throwable){}
    }
    public function memory(Request $r,int $p): array
    {
        $chat=$r->attributes->get('assistant_chat_session');$parent=$r->attributes->get('assistant_chat_prompt');
        if(!$chat instanceof AiChatSession||!$parent instanceof AiChatMessage)return [];
        $stamp=$this->fingerprint($r,$p);
        return AiChatMessage::where('session_id',$chat->id)->where('user_id',$chat->user_id)->where('project_id',$p)->where('type','user')->where('id','<',$parent->id)->orderByDesc('id')->limit(6)->get()
            ->filter(fn($m)=>($m->metadata['permissions']??null)===$stamp)->reverse()->map(function($m){try{return ['role'=>'user','text'=>self::safeText($m->content,350)];}catch(\Throwable){return null;}})->filter()->values()->all();
    }
    public function restoreReadOnly(Request $r,int $p,?AiChatSession $chat): ?array
    {
        if(!$chat||$r->session()->has('erp.assistant.draft'))return null;
        try{$state=$chat->workflow_state;}catch(\Throwable){return null;}
        if(($state['permissions']??null)!==$this->fingerprint($r,$p)||($state['stamp']??null)!==$r->session()->get('erp.assistant.access_stamp'))return null;
        $draft=$state['draft']??null;
        if(!is_array($draft)||!in_array($draft['intent']??null,['module_query','module_report','navigate_module'],true))return null;
        $draft['id']=(string)Str::uuid();return $draft;
    }
    public function feedback(Request $r,int $p,string $id,int $message,string $feedback): void
    {
        $chat=$this->ownership($r,$p)->whereKey($id)->firstOrFail();
        $row=AiChatMessage::where('session_id',$id)->where('user_id',$chat->user_id)->where('project_id',$p)->where('type','assistant')->findOrFail($message);
        abort_unless(($row->metadata['permissions']??null)===$this->fingerprint($r,$p),403);
        $row->forceFill(['feedback'=>$feedback])->save();
    }
    public function reportedResult(Request $r,int $p,string $draft,string $outcome): void
    {
        $chat=$this->current($r,$p,false);abort_unless($chat,404);$stamp=$this->fingerprint($r,$p);
        $plan=AiChatMessage::where('session_id',$chat->id)->where('user_id',$chat->user_id)->where('project_id',$p)->where('type','action')->where('status','prepared')->orderByDesc('id')->limit(12)->get()
            ->first(fn($m)=>($m->metadata['draft_id']??null)===$draft&&($m->metadata['permissions']??null)===$stamp);
        abort_unless($plan,404);
        $label=match($outcome){'success'=>'Browser reported that the existing ERP action succeeded.','failed'=>'Browser reported the existing ERP action failed.',default=>'Browser could not confirm the existing ERP action result.'};
        $plan->forceFill(['status'=>'reported_'.$outcome,'content'=>$label])->save();
        if($outcome==='success')$r->session()->forget(self::TRANSIENT);
    }
}
