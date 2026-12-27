<?php

namespace App\Services\Assistant;

use App\Models\ServiceIntegration;
use App\Models\User;
use App\Services\Configuration\ServiceIntegrations;
use App\Services\Configuration\AiProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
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
        'daily_limit' => 80,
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
        // Keep old configurations safe if speech capability is missing or no longer matches.
        if (!in_array($v['speech'], self::SPEECH_PROVIDERS, true) || $v['speech'] !== $v['provider']) $v['speech'] = 'browser';
        // Legacy settings used mode=disabled as the global off switch.
        $v['enabled'] = array_key_exists('enabled',$stored) ? $stored['enabled'] === true : $v['mode'] !== 'disabled';
        return $v;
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
        unset($v['api_key']);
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
            $v = array_intersect_key($data, self::DEFAULTS);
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

    private function usageKey(): string
    {
        return 'erp-assistant:'.now('Asia/Karachi')->format('Y-m-d');
    }

    public function remaining(array $v): ?int
    {
        return $v['mode'] === 'mock' ? null : max(0, (int)$v['daily_limit'] - RateLimiter::attempts($this->usageKey()));
    }

    /** Count every attempted outbound call (including failures). No automatic paid fallback or retry. */
    public function consume(array $v): void
    {
        if ($v['mode'] === 'mock') return;
        $key = $this->usageKey();
        if (RateLimiter::tooManyAttempts($key, (int)$v['daily_limit'])) abort(429, 'ERP assistant daily request allowance reached. Clear page and form-opening commands still work.', ['X-Assistant-Remaining'=>'0']);
        if (RateLimiter::increment($key, 86400) > (int)$v['daily_limit']) abort(429, 'ERP assistant daily request allowance reached. Clear page and form-opening commands still work.', ['X-Assistant-Remaining'=>'0']);
    }
}
