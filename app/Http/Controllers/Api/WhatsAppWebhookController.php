<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Communication\WhatsAppWebhook;
use Illuminate\Http\Request;

final class WhatsAppWebhookController extends Controller
{
    public function verify(Request $request)
    {
        if (config('communication.whatsapp.webhook_enabled') !== true) return response('', 404);
        $query = $request->query();
        // PHP normalizes dotted query keys to underscores on real HTTP requests.
        $mode = $query['hub_mode'] ?? $query['hub.mode'] ?? null;
        $token = $query['hub_verify_token'] ?? $query['hub.verify_token'] ?? null;
        $challenge = $query['hub_challenge'] ?? $query['hub.challenge'] ?? null;
        $expected = config('communication.whatsapp.api.webhook_verify_token');
        if (! is_string($expected) || trim($expected) === '' || ! is_string($token)
            || $mode !== 'subscribe' || ! hash_equals($expected, $token)) return response('', 403);
        if (! is_string($challenge) || ! preg_match('/^[0-9]{1,128}$/D', $challenge)) return response('', 400);
        return response($challenge, 200)->header('Content-Type', 'text/plain')->header('Cache-Control', 'no-store');
    }

    public function receive(Request $request, WhatsAppWebhook $webhook)
    {
        if (config('communication.whatsapp.webhook_enabled') !== true) return response('', 404);
        $body = $request->getContent();
        if (strlen($body) > 1048576) return response('', 413);
        $secret = config('communication.whatsapp.api.app_secret');
        $signature = $request->header('X-Hub-Signature-256');
        if (! is_string($secret) || trim($secret) === '' || ! is_string($signature)
            || ! preg_match('/^sha256=[a-f0-9]{64}$/D', $signature)
            || ! hash_equals('sha256='.hash_hmac('sha256', $body, $secret), $signature)) {
            return response('', 403);
        }
        try {
            $payload = json_decode($body, true, 32, JSON_THROW_ON_ERROR);
            if (! is_array($payload)) return response('', 400);
            $retry = $webhook->apply($payload);
        } catch (\JsonException|\InvalidArgumentException) {
            return response('', 400);
        } catch (\Throwable) {
            // Never log raw body, query bindings, provider error text, phone or credentials.
            return response('', 503);
        }
        return response('', $retry ? 503 : 200)->header('Cache-Control', 'no-store');
    }
}
