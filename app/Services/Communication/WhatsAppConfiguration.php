<?php

namespace App\Services\Communication;

/** Server-managed configuration; never serialize the raw Laravel config to clients. */
final class WhatsAppConfiguration
{
    /** Safe readiness summary only; project identity must be resolved by the caller. */
    public function status(int $projectId): array
    {
        $disabled = [
            'configuration_valid' => false, 'enabled' => false, 'mode' => 'free',
            'default_country_code' => null, 'api_ready' => false,
        ];
        $settings = config('communication.whatsapp');
        if ($projectId < 1 || ! is_array($settings)
            || ! is_bool($settings['enabled'] ?? null)
            || ! is_bool($settings['api_enabled'] ?? null)
            || ! $this->validMode($settings['mode'] ?? null)
            || ! $this->validCountryCode($settings['default_country_code'] ?? null)) {
            return $disabled;
        }

        $overrides = $this->overrides($settings['project_overrides'] ?? null);
        if ($overrides === null) {
            return $disabled;
        }
        $project = $overrides[$projectId] ?? [];
        // A project cannot override the deployment master kill switch.
        $enabled = $settings['enabled'] && ($project['enabled'] ?? true);
        $mode = $project['mode'] ?? $settings['mode'];
        return [
            'configuration_valid' => true,
            'enabled' => $enabled,
            'mode' => $mode,
            'default_country_code' => $project['default_country_code'] ?? $settings['default_country_code'],
            'api_ready' => $enabled && $mode === 'api' && $settings['api_enabled']
                && ($project['allow_api'] ?? false) && $this->credentialsReady($settings['api'] ?? null),
        ];
    }

    /** Prepared intents are blocked drafts, not a grant to deliver. */
    public function preparationMode(int $projectId): string
    {
        $status = $this->status($projectId);
        return $status['enabled'] ? $status['mode'] : 'free';
    }

    /** Reject stale or foreign provider account bindings, including after a config change. */
    public function allowsApi(int $projectId, mixed $accountId): bool
    {
        if (! is_string($accountId) || ! $this->status($projectId)['api_ready']) {
            return false;
        }
        $configured = config('communication.whatsapp.api.business_account_id');
        return is_string($configured) && hash_equals($configured, $accountId);
    }

    private function overrides(mixed $raw): ?array
    {
        if (! is_string($raw)) {
            return null;
        }
        try {
            $decoded = json_decode($raw, false, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            // Never include raw configuration (which may contain secrets) in errors.
            return null;
        }
        if (! $decoded instanceof \stdClass) {
            return null;
        }
        $result = [];
        foreach (get_object_vars($decoded) as $id => $value) {
            $key = (string) $id;
            if (! preg_match('/^[1-9][0-9]*$/D', $key) || (string) (int) $key !== $key
                || ! $value instanceof \stdClass) {
                return null;
            }
            $options = get_object_vars($value);
            foreach ($options as $name => $option) {
                $valid = match ($name) {
                    'enabled', 'allow_api' => is_bool($option),
                    'mode' => $this->validMode($option),
                    'default_country_code' => $this->validCountryCode($option),
                    default => false,
                };
                if (! $valid) {
                    return null;
                }
            }
            $result[(int) $id] = $options;
        }
        return $result;
    }

    private function validMode(mixed $mode): bool
    {
        return in_array($mode, ['free', 'api'], true);
    }

    private function validCountryCode(mixed $code): bool
    {
        return is_string($code) && preg_match('/^\+[1-9][0-9]{0,2}$/D', $code) === 1;
    }

    private function credentialsReady(mixed $credentials): bool
    {
        if (! is_array($credentials)) {
            return false;
        }
        foreach (['business_account_id', 'phone_number_id'] as $key) {
            if (! is_string($credentials[$key] ?? null)
                || ! preg_match('/^[1-9][0-9]{0,31}$/D', $credentials[$key])) {
                return false;
            }
        }
        if (! is_string($credentials['graph_version'] ?? null)
            || ! preg_match('/^v[1-9][0-9]*\.[0-9]+$/D', $credentials['graph_version'])) {
            return false;
        }
        foreach (['access_token', 'app_secret', 'webhook_verify_token'] as $key) {
            $secret = $credentials[$key] ?? null;
            if (! is_string($secret) || $secret === '' || preg_match('/\s|[\x00-\x1f\x7f]/', $secret)) {
                return false;
            }
        }
        return true;
    }
}
