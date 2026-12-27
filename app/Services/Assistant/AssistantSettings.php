<?php

namespace App\Services\Assistant;

use App\Models\ServiceIntegration;
use App\Models\User;
use App\Services\Configuration\ServiceIntegrations;
use App\Services\Configuration\AiProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Independent assistant opt-in; never enables CRM monitoring or changes other integrations. */
final class AssistantSettings
{
    public const SERVICE = 'erp_assistant';
    public const PROVIDERS = AiProvider::PROVIDERS;
    public const SPEECH_PROVIDERS = ['groq', 'openai'];
    public const DEFAULTS = [
        'name' => 'Robin', 'mode' => 'disabled', 'provider' => 'groq',
        'model' => 'openai/gpt-oss-20b', 'api_key' => '', 'speech' => 'groq',
        'daily_limit' => 80, 'daily_token_limit'=>null, 'daily_audio_seconds_limit'=>null,
        'default_user_daily_limit'=>null,'default_user_daily_token_limit'=>null,'default_user_daily_audio_seconds_limit'=>null,
        'user_limits'=>[], 'chat_retention_days'=>90, 'file_retention_days'=>30, 'retain_raw_audio'=>false,'knowledge_guidance'=>[],
    ];

    public function row(): ?ServiceIntegration
    {
        return ServiceIntegrations::ready() ? ServiceIntegration::where('service', self::SERVICE)->first() : null;
    }

    public function values(?ServiceIntegration $row = null): array
    {
        $stored = $row?->configuration ?? [];
        $v = array_replace(self::DEFAULTS, array_intersect_key($stored, self::DEFAULTS));
        $v['name'] = $this->safeName($v['name']);
        $v['daily_limit']=max(1,min(10000,(int)$v['daily_limit']));
        foreach(self::OPTIONAL_LIMITS as $limit=>$max) {
            $v[$limit]=$this->safeLimit($v[$limit],$max);
            $v['default_user_'.$limit]=$this->safeLimit($v['default_user_'.$limit],$max);
        }
        $v['default_user_daily_limit']=$this->safeLimit($v['default_user_daily_limit'],10000);
        $v['user_limits']=is_array($v['user_limits'])?$v['user_limits']:[];
        foreach($v['user_limits'] as $id=>$limits){
            if(!is_array($limits)||!ctype_digit((string)$id)||(int)$id<1){unset($v['user_limits'][$id]);continue;}
            $safe=[];
            foreach(['daily_limit'=>10000]+self::OPTIONAL_LIMITS as $k=>$max)$safe[$k]=$this->safeLimit($limits[$k]??null,$max);
            $v['user_limits'][$id]=$safe;
        }
        $v['chat_retention_days']=max(7,min(365,(int)$v['chat_retention_days']));
        $v['file_retention_days']=max(1,min(90,(int)$v['file_retention_days']));
        $v['retain_raw_audio']=$v['retain_raw_audio']===true;
        $v['knowledge_guidance']=is_array($v['knowledge_guidance'])?$v['knowledge_guidance']:[];
        // Keep old configurations safe if speech capability is missing or no longer matches.
        if (!in_array($v['speech'], self::SPEECH_PROVIDERS, true) || $v['speech'] !== $v['provider']) $v['speech'] = 'browser';
        // Legacy settings used mode=disabled as the global off switch.
        $v['enabled'] = array_key_exists('enabled',$stored) ? $stored['enabled'] === true : $v['mode'] !== 'disabled';
        return $v;
    }

    private const OPTIONAL_LIMITS=['daily_token_limit'=>1000000000,'daily_audio_seconds_limit'=>8640000];

    private function safeLimit(mixed $value,int $max): ?int
    {
        if ($value===null||$value==='') return null;
        // Invalid legacy/corrupt limit values must not silently permit spending.
        return (is_int($value)||is_string($value)&&ctype_digit($value))&&$value>=0&&$value<=$max?(int)$value:0;
    }

    private function safeName(mixed $value): string
    {
        $name = is_string($value) ? trim($value) : '';
        return $name !== '' && mb_strlen($name) <= 40
            && preg_match('/^[\pL\pN _-]+$/u', $name) === 1 ? $name : self::DEFAULTS['name'];
    }

    /** Safe display-only name; does not expose provider configuration. */
    public function displayName(): string
    {
        try {
            return $this->values($this->row())['name'];
        } catch (\Throwable) {
            // Ordinary ERP pages still render if integration settings are unavailable.
            return self::DEFAULTS['name'];
        }
    }

    public function publicValues(): array
    {
        $row = $this->row();
        $v = $this->values($row);
        $v['has_key'] = !empty($v['api_key']);
        try {
            $v['knowledge_guidance']=app(AssistantKnowledge::class)->validateGuidance($v['knowledge_guidance']);
            if($v['api_key']!==''&&str_contains(json_encode($v['knowledge_guidance'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$v['api_key']))$v['knowledge_guidance']=[];
        }catch(\Throwable){$v['knowledge_guidance']=[];}
        unset($v['api_key'],$v['user_limits']);
        return $v + ['revision' => $row?->revision ?? 0, 'mock_allowed' => app()->environment('local', 'testing')];
    }

    public function active(): ?array
    {
        $row = $this->row();
        if (!$row) return null;
        $v = $this->values($row);
        if (!$v['enabled']) return null;
        $v['_global_revision'] = (int)$row->revision;
        if ($v['mode'] === 'mock' && app()->environment('local', 'testing')) return $v;
        if ($v['mode'] === 'live' && isset(self::PROVIDERS[$v['provider']]) && !empty($v['api_key'])) return $v;
        return null;
    }

    /** No provider call or assistant action unless all three independent gates pass. */
    public function activeFor(User $actor): ?array
    {
        try {
            $v = $this->active();
            $access = app(AssistantAccess::class);
            if (!$v || !$access->hasRoleGrant($actor)) return null;
            $state = $access->userState($actor);
            if (!$state['enabled']) return null;
            $v['_actor_id']=(int)$actor->id;
            $v['_access_stamp'] = $actor->id.':'.(int)getSelectedTown().':'.$v['_global_revision'].':'.$state['revision'];
            return $v;
        } catch (\Throwable) {
            // Broken or missing configuration/permission storage must not
            // crash ordinary ERP pages or accidentally enable the assistant.
            return null;
        }
    }

    public function save(User $actor, array $input): void
    {
        ServiceIntegrations::authorize($actor, true);
        abort_unless(ServiceIntegrations::ready(), 503, 'Run the existing service integrations migration.');
        $data = validator($input, [
            'revision' => ['required', 'integer', 'min:0'],
            'name' => ['required', 'string', 'max:40', 'regex:/^[\pL\pN _-]+$/u'],
            'mode' => ['required', Rule::in(['disabled', 'mock', 'live'])],
            'enabled' => ['sometimes', 'boolean'],
            'provider' => ['required', Rule::in(array_keys(self::PROVIDERS))],
            'model' => ['required', 'regex:'.AiProvider::MODEL_PATTERN],
            'api_key' => ['nullable', 'string', 'max:512', 'regex:/^\S+$/D'],
            'speech' => ['required', Rule::in(['browser', 'groq', 'openai'])],
            'daily_limit' => ['required', 'integer', 'between:1,10000'],
            'daily_token_limit'=>['sometimes','nullable','integer','between:0,1000000000'],
            'daily_audio_seconds_limit'=>['sometimes','nullable','integer','between:0,8640000'],
            'default_user_daily_limit'=>['sometimes','nullable','integer','between:0,10000'],
            'default_user_daily_token_limit'=>['sometimes','nullable','integer','between:0,1000000000'],
            'default_user_daily_audio_seconds_limit'=>['sometimes','nullable','integer','between:0,8640000'],
            'chat_retention_days'=>['sometimes','integer','between:7,365'],
            'file_retention_days'=>['sometimes','integer','between:1,90'],
            'retain_raw_audio'=>['sometimes','boolean'],
            'knowledge_guidance'=>['sometimes','array','max:12'],
        ])->validate();
        if ($data['provider'] === 'gemini') {
            $data['model'] = preg_replace('/^models\//', '', $data['model']);
            if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,127}$/D', $data['model'])) {
                throw ValidationException::withMessages(['model' => 'Enter a Gemini model ID, not a URL or project path.']);
            }
        }
        $data['enabled'] = $data['mode'] !== 'disabled' && (bool)($data['enabled'] ?? true);
        if ($data['mode'] === 'mock' && !app()->environment('local', 'testing')) {
            throw ValidationException::withMessages(['mode' => 'Mock mode is available only in local/test environments.']);
        }
        if ($data['speech'] !== 'browser' && (!in_array($data['speech'], self::SPEECH_PROVIDERS, true) || $data['speech'] !== $data['provider'])) {
            throw ValidationException::withMessages(['speech' => 'Choose browser speech or a supported speech option for the selected AI provider.']);
        }
        DB::transaction(function () use ($actor, $data) {
            $locked = User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            ServiceIntegrations::authorize($locked, true);
            $row = ServiceIntegration::where('service', self::SERVICE)->lockForUpdate()->first();
            abort_unless(($row?->revision ?? 0) === (int)$data['revision'], 409, 'Settings changed. Reload before saving.');
            $old = $this->values($row);
            $key = $data['api_key'] ?? '';
            if ($key === '' && $old['provider'] === $data['provider']) $key = $old['api_key'];
            if ($data['enabled'] && $data['mode'] === 'live' && $key === '') {
                throw ValidationException::withMessages(['api_key' => 'A key for the selected provider is required.']);
            }
            $v = array_replace($old,array_intersect_key($data, self::DEFAULTS));
            if(array_key_exists('knowledge_guidance',$data)){
                $v['knowledge_guidance']=app(AssistantKnowledge::class)->validateGuidance($data['knowledge_guidance']);
                if($key!=='' && str_contains(json_encode($v['knowledge_guidance'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$key))
                    throw ValidationException::withMessages(['knowledge_guidance'=>'Approved guidance cannot contain credentials.']);
            }
            // If a newly configured credential matches existing guidance, reject it rather than persist a disclosure.
            if($key!=='' && str_contains(json_encode($v['knowledge_guidance'],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$key))
                throw ValidationException::withMessages(['knowledge_guidance'=>'Approved guidance cannot contain credentials.']);
            foreach(['daily_limit'=>10000]+self::OPTIONAL_LIMITS as $limit=>$max){
                if($limit!=='daily_limit')$v[$limit]=$this->safeLimit($v[$limit]??null,$max);
                $v['default_user_'.$limit]=$this->safeLimit($v['default_user_'.$limit]??null,$max);
            }
            $v['retain_raw_audio']=(bool)$v['retain_raw_audio'];
            $v['chat_retention_days']=(int)$v['chat_retention_days'];$v['file_retention_days']=(int)$v['file_retention_days'];
            $v['api_key'] = $key;
            $v['enabled'] = $data['enabled'];
            $v['daily_limit'] = (int)$v['daily_limit'];
            $revision = ($row?->revision ?? 0) + 1;
            $audit = $row?->audit ?? [];
            $audit[] = ['event'=>'saved','actor_id'=>(int)$actor->id,'revision'=>$revision,'enabled'=>$v['enabled'],'at'=>now()->toIso8601String()];
            $payload = ['configuration'=>$v,'revision'=>$revision,'updated_by'=>$actor->id,'last_tested_at'=>null,'audit'=>array_slice($audit,-100)];
            if ($row) $row->update($payload);
            else ServiceIntegration::create($payload + ['service'=>self::SERVICE,'created_by'=>$actor->id]);
        }, 3);
    }

    public function saveUserLimits(User $actor,int $targetId,array $override,int $revision): array
    {
        ServiceIntegrations::authorize($actor,true);
        abort_unless($actor->can('read user')&&$actor->can('update user'),403);
        $project=app(ErpModuleCatalog::class)->project($actor);
        $data=validator($override,[
            'daily_limit'=>['present','nullable','integer','between:0,10000'],
            'daily_token_limit'=>['present','nullable','integer','between:0,1000000000'],
            'daily_audio_seconds_limit'=>['present','nullable','integer','between:0,8640000'],
        ])->validate();
        return DB::transaction(function()use($actor,$targetId,$data,$revision,$project){
            $locked=User::whereKey($actor->id)->lockForUpdate()->firstOrFail();
            ServiceIntegrations::authorize($locked,true);
            abort_unless($locked->can('read user')&&$locked->can('update user')&&app(ErpModuleCatalog::class)->project($locked)===$project,403);
            $target=User::whereKey($targetId)->where('project_id',$project)->whereNull('deleted_at')->firstOrFail();
            $row=ServiceIntegration::where('service',self::SERVICE)->lockForUpdate()->first();
            abort_unless($row&&$row->revision===$revision,409,'Settings changed. Reload before saving.');
            $v=$this->values($row);$map=$v['user_limits'];
            if(count(array_filter($data,fn($x)=>$x!==null))===0)unset($map[(string)$target->id]);
            else{
                foreach($data as $k=>$x)$data[$k]=$x===null?null:(int)$x;
                $map[(string)$target->id]=$data;
            }
            $v['user_limits']=$map;
            $audit=$row->audit??[];
            $audit[]=['event'=>'assistant_user_limits_saved','actor_id'=>(int)$actor->id,'user_id'=>(int)$target->id,
                'project_id'=>$project,'revision'=>$revision+1,'at'=>now()->toIso8601String()];
            $row->update(['configuration'=>$v,'revision'=>$revision+1,'updated_by'=>$actor->id,'audit'=>array_slice($audit,-100)]);
            return ['revision'=>$revision+1];
        },3);
    }

    public function remaining(array $v): ?int
    {
        return $v['mode']==='mock'?null:app(AssistantQuota::class)->remaining($v);
    }
}
