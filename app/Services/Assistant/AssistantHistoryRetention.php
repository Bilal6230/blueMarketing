<?php

namespace App\Services\Assistant;

use App\Models\{AiChatMessage,AiChatSession,ServiceIntegration};
use Illuminate\Support\Facades\DB;

/** Bounded expiry of private data with exact historic numerical usage retained. */
final class AssistantHistoryRetention
{
    public function __construct(private AssistantPrivateAssets $assets) {}

    public function run(bool $preview=false,int $batch=200): array
    {
        $r=['schema_ready'=>$this->assets->ready(),'files'=>0,'details'=>0,'usage_rows_compacted'=>0,'sessions'=>0,'failed_files'=>0];
        if (!$r['schema_ready']) return $r;
        $batch=max(1,min(500,$batch));$policy=$this->assets->retention();$cut=now()->subDays($policy['detail_days']);
        $now=now()->timestamp;$today=now('Asia/Karachi')->toDateString();
        $docDays=min($policy['detail_days'],$policy['file_days']);$audioDays=min(7,$docDays);
        // Stale pending reservations and expired successful originals only.
        $files=AiChatMessage::where('type','file')->where(function($q)use($now,$docDays,$audioDays,$policy){
            $q->where(fn($p)=>$p->where('status','pending')->where('created_at','<',now()->subHours(2)))
                ->orWhere(function($s)use($now,$docDays,$audioDays,$policy){
                    $s->where('status','success')->where(function($e)use($now,$docDays,$audioDays,$policy){
                        $e->where('metadata->expires_at','<=',$now)
                            ->orWhere(fn($d)=>$d->where('action','document')->where('created_at','<=',now()->subDays($docDays)))
                            ->orWhere(function($a)use($audioDays,$policy){$a->where('action','audio');if($policy['retain_audio'])$a->where('created_at','<=',now()->subDays($audioDays));});
                    });
                });
        })->oldest('id')->limit($batch)->get();
        foreach($files as $entry){
            if ($entry->status==='success'&&$this->assets->expiry($entry,$policy)>$now&&($entry->action!=='audio'||$policy['retain_audio'])) continue;
            if ($preview||$this->assets->purge($entry)) ++$r['files'];else ++$r['failed_files'];
        }

        // File rows remain until bytes are removed, and retain today's usage.
        $details=AiChatMessage::where('type','<>','provider_call')->where('created_at','<',$cut)
            ->where(fn($q)=>$q->where('type','<>','file')->orWhere(fn($f)=>$f->whereIn('status',['cancelled','failed'])->where('quota_date','<',$today)))
            ->oldest('id')->limit($batch)->get(['id','session_id']);
        $r['details']=$details->count();
        if(!$preview&&$details->isNotEmpty()) DB::transaction(function()use($details){
            // Clear expired history summaries only, never obsolete a recent turn.
            AiChatSession::whereIn('id',$details->pluck('session_id')->filter()->unique())
                ->where('last_message_at','<',now()->subDays($this->assets->retention()['detail_days']))
                ->update(['context_summary'=>null,'workflow_state'=>null]);
            AiChatMessage::whereIn('id',$details->pluck('id'))->where('type','<>','provider_call')->delete();
        },3);

        $this->compact($cut,$today,$batch,$preview,$r);

        // Preserve a session with pending provider calls; finalized numeric
        // history can survive a deleted expired chat through nullable FK.
        $empty=AiChatSession::where(fn($q)=>$q->where('last_message_at','<',$cut)
            ->orWhere(fn($n)=>$n->whereNull('last_message_at')->where('created_at','<',$cut)))
            ->whereNotExists(fn($q)=>$q->selectRaw('1')->from('ai_chat_messages')
                ->whereColumn('ai_chat_messages.session_id','ai_chat_sessions.id')
                ->where(fn($m)=>$m->where('type','<>','provider_call')->orWhere('status','pending')));
        $sessions=(clone $empty)->oldest('last_message_at')->limit($batch)->get(['id']);
        $r['sessions']=$sessions->count();
        if(!$preview&&$sessions->isNotEmpty())$empty->whereIn('id',$sessions->pluck('id'))->delete();
        return $r;
    }

    private const GROUP_FIELDS=['user_id','project_id','quota_date','provider','model_id','action','status','error_code'];
    private const INTEGER_FIELDS=['input_tokens','output_tokens','cached_tokens','request_count','reserved_tokens','usage_unknown_count','response_time_ms'];
    private const DECIMAL_FIELDS=['audio_seconds'=>3,'reserved_audio_seconds'=>3,'estimated_cost'=>8];

    private function mask(AiChatMessage $row): string
    {
        // Separate unknown measurements from known zero or known numerics.
        return implode('',array_map(fn($field)=>$row->getRawOriginal($field)===null?'0':'1',
            [...self::INTEGER_FIELDS,...array_keys(self::DECIMAL_FIELDS)]));
    }

    private function compact($cut,string $today,int $batch,bool $preview,array &$r): void
    {
        $eligible=AiChatMessage::where('type','provider_call')->whereIn('status',['success','failed','cancelled'])
            ->where('created_at','<',$cut)->where('quota_date','<',$today)
            ->where(fn($q)=>$q->whereNull('metadata->aggregated')->orWhere('metadata->aggregated',false));
        $rows=(clone $eligible)->oldest('id')->limit($batch)->get();
        $groups=$rows->groupBy(fn($m)=>json_encode([...array_map(fn($f)=>$m->getRawOriginal($f),self::GROUP_FIELDS),$this->mask($m)],JSON_THROW_ON_ERROR));
        foreach($groups as $group){
            if($preview){$r['usage_rows_compacted']+=$group->count();continue;}
            DB::transaction(function()use($eligible,$group,&$r){
                $lock=ServiceIntegration::where('service',AssistantSettings::SERVICE)->lockForUpdate()->first();
                if(!$lock)return;
                $fresh=(clone $eligible)->whereIn('id',$group->pluck('id'))->lockForUpdate()->get();
                if($fresh->isEmpty())return;
                $first=$fresh->first();$mask=$this->mask($first);
                $same=AiChatMessage::where('type','provider_call')->where('metadata->aggregated',true)->where('metadata->measurement_mask',$mask);
                $identity=[];
                foreach(self::GROUP_FIELDS as $f){$value=$first->getRawOriginal($f);$identity[$f]=$value;$same->where($f,$value);}
                $summary=$same->lockForUpdate()->first();
                $all=$summary?$fresh->concat([$summary]):$fresh;
                $payload=$identity+['session_id'=>null,'parent_message_id'=>null,'type'=>'provider_call','content'=>null,
                    'input_type'=>null,'language'=>null,'module'=>null,'feedback'=>null,
                    'metadata'=>['aggregated'=>true,'measurement_mask'=>$mask,
                        'sample_count'=>$all->sum(fn($r)=>(int)($r->metadata['sample_count']??1))],
                    'created_at'=>$first->created_at,'updated_at'=>now()];
                foreach(self::INTEGER_FIELDS as $f){
                    $values=$all->pluck($f)->filter(fn($v)=>$v!==null);
                    $payload[$f]=$values->isEmpty()?null:$values->sum(fn($v)=>(int)$v);
                }
                foreach(self::DECIMAL_FIELDS as $f=>$scale){
                    $values=$all->pluck($f)->filter(fn($v)=>$v!==null);
                    // Do not use binary floats for monetary/token accounting.
                    $payload[$f]=$values->isEmpty()?null:$values->reduce(fn($sum,$v)=>bcadd($sum,(string)$v,$scale),'0');
                }
                if($summary)$summary->forceFill($payload)->save();else AiChatMessage::create($payload);
                AiChatMessage::whereIn('id',$fresh->pluck('id'))->where('type','provider_call')->whereIn('status',['success','failed','cancelled'])->delete();
                $r['usage_rows_compacted']+=$fresh->count();
            },3);
        }
    }
}
