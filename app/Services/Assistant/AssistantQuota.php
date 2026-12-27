<?php

namespace App\Services\Assistant;

use App\Models\ServiceIntegration;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;

/** A durable event for every attempted outbound provider request. */
final class AssistantQuota
{
    public function ready(): bool
    {
        return Schema::hasTable('ai_chat_messages') && Schema::hasTable('ai_chat_sessions');
    }

    public function day(): string
    {
        return now('Asia/Karachi')->format('Y-m-d');
    }

    private function events(string $date): Builder
    {
        $next=\Carbon\CarbonImmutable::parse($date,'Asia/Karachi')->addDay()->toDateString();
        return DB::table('ai_chat_messages')->where('type','provider_call')->where('quota_date','>=',$date)->where('quota_date','<',$next);
    }

    private function aggregate(Builder $query): Builder
    {
        return $query->selectRaw('SUM(request_count) as requests, SUM(reserved_tokens) as tokens,
            SUM(reserved_audio_seconds) as charged_audio, SUM(input_tokens) as input_tokens,
            SUM(output_tokens) as output_tokens, SUM(cached_tokens) as cached_tokens,
            SUM(audio_seconds) as actual_audio, SUM(estimated_cost) as estimated_cost,
            SUM(usage_unknown_count) as unknown_calls,
            SUM(CASE WHEN status = ? THEN request_count ELSE 0 END) as failed_requests,
            SUM(CASE WHEN status = ? THEN request_count ELSE 0 END) as pending_requests,
            SUM(CASE WHEN status = ? THEN request_count ELSE 0 END) as successful_requests,
            SUM(CASE WHEN action = ? AND reserved_audio_seconds = 0 AND audio_seconds IS NULL THEN request_count ELSE 0 END) as unmeasured_audio,
            SUM(CASE WHEN action = ? AND provider = ? AND reserved_tokens = 0 AND input_tokens IS NULL AND output_tokens IS NULL THEN request_count ELSE 0 END) as unmeasured_speech_tokens',
            ['failed','pending','success','speech','speech','openai']);
    }

    private function total(Builder $query): ?object { return $this->aggregate($query)->first(); }

    public function limits(array $v, ?int $userId = null): array
    {
        $keys=['requests'=>'daily_limit','tokens'=>'daily_token_limit','audio_seconds'=>'daily_audio_seconds_limit'];
        $limits=[];
        foreach($keys as $unit=>$key){
            $limits[$unit]=$userId===null?($v[$key]??null):($v['user_limits'][(string)$userId][$key]??$v['default_user_'.$key]??null);
            if($limits[$unit]!==null)$limits[$unit]=max(0,(int)$limits[$unit]);
        }
        return $limits;
    }

    private function view(?object $row, array $limits): array
    {
        $used=['requests'=>(int)($row->requests??0),'tokens'=>(int)($row->tokens??0),'audio_seconds'=>(float)($row->charged_audio??0)];
        $remaining=[];
        foreach($limits as $unit=>$limit)$remaining[$unit]=$limit===null?null:max(0,$limit-$used[$unit]);
        if($limits['audio_seconds']!==null&&($row->unmeasured_audio??0)>0)$remaining['audio_seconds']=0;
        if($limits['tokens']!==null&&($row->unmeasured_speech_tokens??0)>0)$remaining['tokens']=0;
        $actual=[];
        foreach(['input_tokens','output_tokens','cached_tokens'] as $key)$actual[$key]=isset($row->$key)?(int)$row->$key:null;
        $actual['audio_seconds']=isset($row->actual_audio)?(float)$row->actual_audio:null;
        $actual['estimated_cost']=isset($row->estimated_cost)?(string)$row->estimated_cost:null;
        foreach(['failed_requests','pending_requests','successful_requests','unknown_calls'] as $key)$actual[$key]=(int)($row->$key??0);
        return compact('used','limits','remaining','actual');
    }

    private function globalView(array $v,string $date): array
    {
        $view=$this->view($this->total($this->events($date)),$this->limits($v));
        $legacy=$date===$this->day()?RateLimiter::attempts('erp-assistant:'.$date):0;
        if($legacy>0){
            $view['used']['requests']+=$legacy;
            $view['remaining']['requests']=max(0,$view['limits']['requests']-$view['used']['requests']);
            $view['actual']['unknown_calls']+=$legacy;
        }
        $view['legacy_requests']=$legacy;
        return $view;
    }

    public function summary(array $v, ?int $userId=null,?string $date=null,?int $projectId=null): array
    {
        $date??=$this->day();
        abort_unless($this->ready(),503,'Run the assistant chat migrations before viewing usage.');
        $global=$this->globalView($v,$date);
        $user=$userId===null?null:$this->view($this->total($this->events($date)->where('user_id',$userId)),$this->limits($v,$userId));
        return ['quota_date'=>$date,'global'=>$global,'user'=>$user]+($projectId===null?[]:[
            'project'=>$this->view($this->total($this->events($date)->where('project_id',$projectId)),array_fill_keys(array_keys($global['limits']),null))
        ]);
    }

    /** Only selected-project identities and scoped metrics are returned. Shared user limits may span projects. */
    public function byUser(array $v,string $date,int $page=1,int $perPage=25,?int $projectId=null): array
    {
        abort_unless($projectId!==null&&$projectId>0,403);
        abort_unless($this->ready(),503,'Run the assistant chat migrations before viewing usage.');
        $page=max(1,$page);$perPage=max(1,min(100,$perPage));
        $users=DB::table('users')->where('project_id',$projectId)->whereNull('deleted_at');
        $total=$users->count();
        $pageUsers=$users->orderBy('id')->forPage($page,$perPage)->get(['id','name','status_id']);
        $ids=$pageUsers->pluck('id')->all();
        $all=$this->aggregate($this->events($date)->whereIn('user_id',$ids))->addSelect('user_id')->groupBy('user_id')->get()->keyBy('user_id');
        $project=$this->aggregate($this->events($date)->where('project_id',$projectId)->whereIn('user_id',$ids))->addSelect('user_id')->groupBy('user_id')->get()->keyBy('user_id');
        $data=[];
        foreach($pageUsers as $u){
            $id=(int)$u->id;
            $view=$this->view($all->get($id),$this->limits($v,$id));
            $scoped=$this->view($project->get($id),array_fill_keys(array_keys($view['limits']),null));
            $data[]=['user_id'=>$id,'name'=>$u->name,'status_id'=>(int)$u->status_id,
                'override'=>array_replace(['daily_limit'=>null,'daily_token_limit'=>null,'daily_audio_seconds_limit'=>null],$v['user_limits'][(string)$id]??[])]
                +$view+['project_used'=>$scoped['used'],'project_actual'=>$scoped['actual']];
        }
        return ['quota_date'=>$date,'data'=>$data,'current_page'=>$page,'per_page'=>$perPage,'total'=>$total,'last_page'=>max(1,(int)ceil($total/$perPage))];
    }

    public function remaining(array $v): int
    {
        if(!$this->ready())return 0;
        $totals=$this->summary($v,$v['_actor_id']??null);
        return min($totals['global']['remaining']['requests']??PHP_INT_MAX,$totals['user']['remaining']['requests']??PHP_INT_MAX);
    }

    /** Conservative byte-based allowance plus configured response-token cap. */
    public function estimateText(array $v,string $instruction,string $prompt): int
    {
        $max=match($v['provider']){'groq','openai'=>850,'gemini'=>4096,default=>1200};
        return strlen($instruction)+strlen($prompt)+512+$max;
    }

    private function deny(string $scope,string $unit,int $remaining): never
    {
        $name=match($unit){'requests'=>'daily request allowance','tokens'=>'daily token allowance',default=>'daily voice allowance'};
        $headers=['X-Assistant-Quota-Scope'=>$scope,'X-Assistant-Quota-Unit'=>$unit];
        if($unit==='requests')$headers['X-Assistant-Remaining']=(string)$remaining;
        abort(429,'ERP assistant '.($scope==='user'?'user ':'').$name.' reached (or insufficient for this request). Clear page and form-opening commands still work.',$headers);
    }

    /** Short DB transaction locks the shared integration profile, not the network call. */
    public function reserve(array $v,string $kind,int $tokens,?float $audioSeconds=null): int
    {
        abort_unless($this->ready(),503,'Run the assistant chat migrations before using the live provider.');
        $actor=request()->user();
        abort_unless($actor instanceof User,403);
        $project=app(ErpModuleCatalog::class)->project($actor);
        return DB::transaction(function()use($v,$kind,$tokens,$audioSeconds,$actor,$project){
            $row=ServiceIntegration::where('service',AssistantSettings::SERVICE)->lockForUpdate()->first();
            $settings=app(AssistantSettings::class);
            $active=$settings->activeFor($actor->fresh());
            abort_unless($row&&$active&&$active['mode']==='live'&&($active['_access_stamp']??null)===($v['_access_stamp']??null)
                &&(int)$row->revision===($v['_global_revision']??-1)
                &&app(ErpModuleCatalog::class)->project($actor)===$project,403,'Assistant access or configuration changed.');
            $date=$this->day();
            $summary=$this->summary($active,(int)$actor->id,$date);
            foreach(['global','user'] as $scope){
                $view=$summary[$scope];
                if($kind==='speech'&&$audioSeconds===null&&($view['limits']['audio_seconds']!==null||($active['speech']==='openai'&&$view['limits']['tokens']!==null))){
                    abort(422,'Recording duration could not be verified for the configured limit. Use browser speech or a short WAV recording.');
                }
                $need=['requests'=>1,'tokens'=>$tokens,'audio_seconds'=>$audioSeconds??0];
                foreach($need as $unit=>$cost)
                    if($cost>0&&$view['remaining'][$unit]!==null&&$cost>$view['remaining'][$unit])$this->deny($scope,$unit,(int)$view['remaining'][$unit]);
            }
            $sid=request()->attributes->get('assistant_session_id');
            if(!is_string($sid)||!DB::table('ai_chat_sessions')->where('id',$sid)->where('user_id',$actor->id)->where('project_id',$project)->exists())$sid=null;
            $parent=request()->attributes->get('assistant_parent_message_id');
            if(!$sid||!is_int($parent)||!DB::table('ai_chat_messages')->where('id',$parent)->where('session_id',$sid)->where('user_id',$actor->id)->where('project_id',$project)->exists())$parent=null;
            return (int)DB::table('ai_chat_messages')->insertGetId([
                'session_id'=>$sid,'user_id'=>$actor->id,'project_id'=>$project,'parent_message_id'=>$parent,
                'type'=>'provider_call','action'=>$kind,'provider'=>$active['provider'],
                'model_id'=>$kind==='text'?$active['model']:($active['speech']==='groq'?'whisper-large-v3':'gpt-transcribe'),
                'status'=>'pending','quota_date'=>$date,'request_count'=>1,'reserved_tokens'=>$tokens,
                'reserved_audio_seconds'=>$audioSeconds??0,'audio_seconds'=>$audioSeconds,'usage_unknown_count'=>1,
                'created_at'=>now(),'updated_at'=>now(),
            ]);
        },3);
    }

    /** Provider-specific sanitized counters. No payload/header/body or credential persisted. */
    public function usage(string $provider,?Response $r): array
    {
        $integer=static function(mixed $value): ?int {
            return (is_int($value)||is_string($value)&&ctype_digit($value)&&strlen($value)<=12)&&$value>=0&&$value<=1000000000?(int)$value:null;
        };
        if(!$r)return ['input_tokens'=>null,'output_tokens'=>null,'cached_tokens'=>null,'audio_seconds'=>null];
        if($provider==='gemini'){
            $input=$integer($r->json('usageMetadata.promptTokenCount'));$output=$integer($r->json('usageMetadata.candidatesTokenCount'));
            $thoughts=$integer($r->json('usageMetadata.thoughtsTokenCount'))??0;
            $total=$integer($r->json('usageMetadata.totalTokenCount'));
            $output=$input!==null&&$total!==null&&$total>=$input?$total-$input:($output===null?null:$output+$thoughts);
            $cached=$integer($r->json('usageMetadata.cachedContentTokenCount'));
        } elseif($provider==='anthropic'){
            $input=$integer($r->json('usage.input_tokens'));$output=$integer($r->json('usage.output_tokens'));
            $cached=$integer($r->json('usage.cache_read_input_tokens'));$created=$integer($r->json('usage.cache_creation_input_tokens'));
            if($input!==null)$input+=($cached??0)+($created??0);
        }else{
            $input=$integer($r->json('usage.input_tokens'))??$integer($r->json('usage.prompt_tokens'));
            $output=$integer($r->json('usage.output_tokens'))??$integer($r->json('usage.completion_tokens'));
            $cached=$integer($r->json('usage.input_tokens_details.cached_tokens'))??$integer($r->json('usage.prompt_tokens_details.cached_tokens'))??$integer($r->json('usage.prompt_cache_hit_tokens'));
        }
        $duration=$r->json('duration')??$r->json('usage.seconds')??$r->json('usage.audio_seconds');
        $duration=is_numeric($duration)&&is_finite((float)$duration)&&$duration>=0&&$duration<=86400?ceil((float)$duration*1000)/1000:null;
        return ['input_tokens'=>$input,'output_tokens'=>$output,'cached_tokens'=>$cached,'audio_seconds'=>$duration];
    }

    public function settle(?int $id,?Response $response,bool $success,int $started): void
    {
        if(!$id)return;
        try {
            DB::transaction(function()use($id,$response,$success,$started){
                // Same lock as quota reserve and history compaction.
                ServiceIntegration::where('service',AssistantSettings::SERVICE)->lockForUpdate()->first();
                $row=DB::table('ai_chat_messages')->where('id',$id)->where('type','provider_call')->where('status','pending')->lockForUpdate()->first();
                if(!$row)return;
                $usage=$this->usage($row->provider,$response);
                $both=$usage['input_tokens']!==null&&$usage['output_tokens']!==null;
                $tokens=$both?$usage['input_tokens']+$usage['output_tokens']:max((int)$row->reserved_tokens,($usage['input_tokens']??0)+($usage['output_tokens']??0));
                $audio=$row->action==='speech'?($usage['audio_seconds']??($row->audio_seconds===null?null:(float)$row->audio_seconds)):null;
                $chargedAudio=$audio===null?(float)$row->reserved_audio_seconds:max((float)$row->reserved_audio_seconds,$audio);
                $unknown=$row->action==='speech'?($audio===null||($row->provider==='openai'&&!$both)):!$both;
                DB::table('ai_chat_messages')->where('id',$id)->where('status','pending')->update([
                    'status'=>$success?'success':'failed','input_tokens'=>$usage['input_tokens'],'output_tokens'=>$usage['output_tokens'],
                    'cached_tokens'=>$usage['cached_tokens'],'audio_seconds'=>$audio,'reserved_tokens'=>$tokens,
                    'reserved_audio_seconds'=>$chargedAudio,'usage_unknown_count'=>$unknown?1:0,
                    'response_time_ms'=>max(0,(int)((hrtime(true)-$started)/1000000)),
                    'error_code'=>$success?null:($response instanceof Response?($response->successful()?'UNUSABLE_PROVIDER_RESPONSE':'HTTP_'.$response->status()):'PROVIDER_UNAVAILABLE'),
                    'updated_at'=>now(),
                ]);
            },3);
        }catch(\Throwable $e){
            // Pending reservation remains charged; never leak a provider response or retry.
            Log::warning('Assistant usage settlement unavailable',['exception'=>get_class($e)]);
        }
    }
}
