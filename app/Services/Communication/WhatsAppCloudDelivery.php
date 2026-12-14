<?php

namespace App\Services\Communication;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Official Cloud API only. Never retry a possibly accepted /messages request. */
final class WhatsAppCloudDelivery
{
    public function deliver(int $projectId, int $id): void
    {
        $release = app(WhatsAppApiRelease::class);
        if (! $release->enabled()) return;
        $lookup = fn () => DB::table('whatsapp_outbox')->where('project_id', $projectId)->where('id', $id);
        $row = $lookup()->first();
        if (! $row || $row->status !== 'queued' || ! $release->released($row)) return;
        // Conservative single request pipeline per configured sending number, with finite lock.
        $lock = Cache::lock('whatsapp-cloud:'.hash('sha256', (string) config('communication.whatsapp.api.phone_number_id')), 120);
        if (! $lock->get()) return;
        try {
            // Shared-cache sandbox pacing: one pipeline start per sender per second.
            // Provider-wide quota management remains a deployment acceptance gate.
            if (! Cache::add('whatsapp-cloud-pace:'.hash('sha256', (string) config('communication.whatsapp.api.phone_number_id')), true, 1)) return;
            $this->send($projectId, $id);
        } finally {
            $lock->release();
        }
    }

    private function send(int $projectId, int $id): void
    {
        $release = app(WhatsAppApiRelease::class);
        $reliability = app(WhatsAppOutboxReliability::class);
        $lookup = fn () => DB::table('whatsapp_outbox')->where('project_id', $projectId)->where('id', $id);
        $row = $lookup()->first();
        if (! $row || ! $release->released($row)) return;
        $token = $reliability->claim($projectId, $id);
        if ($token === null) return;
        $started = false;
        try {
            if($row->source_type===CrmWhatsAppIntents::SOURCE){
                $api=config('communication.whatsapp.api');
                if(!$release->released($row)||!$reliability->beginRequest($projectId,$id,$token,true)){
                    $reliability->retryBeforeRequest($projectId,$id,$token);
                    return;
                }
                $started=true;
                $url='https://graph.facebook.com/'.$api['graph_version'].'/'.$api['phone_number_id'].'/messages';
                $response=Http::withToken($api['access_token'])->acceptJson()->connectTimeout(5)->timeout(20)
                    ->withOptions(['allow_redirects'=>false])->post($url,[
                        'messaging_product'=>'whatsapp','to'=>ltrim($row->recipient_phone,'+'),'type'=>'template',
                        'template'=>['name'=>WhatsAppOutbox::metadata($row)['template'],'language'=>['code'=>CrmWhatsAppIntents::LANGUAGE]],
                    ]);
                $providerId=$response->json('messages.0.id');
                if(!$response->successful()||!is_string($providerId)||!$reliability->accepted($projectId,$id,$token,$providerId))
                    $reliability->uncertain($projectId,$id,$token);
                return;
            }
            // Read and revalidate immutable private bytes under existing project lock.
            [$row, $serial, $pdf] = DB::transaction(function () use ($lookup, $projectId, $token, $release, $reliability) {
                $project = DB::table('projects')->where('id', $projectId)->where('is_active', 1)
                    ->whereNull('deleted_at')->lockForUpdate()->first();
                $row = $lookup()->lockForUpdate()->first();
                if (! $project || ! $row || $row->status !== 'sending' || $row->claim_token !== $token
                    || $row->claimed_until <= now('UTC')->toDateTimeString() || ! $release->released($row)
                    || ! $reliability->eligible($row, $projectId, WhatsAppOutbox::metadata($row))) {
                    throw new \DomainException('WHATSAPP_API_NOT_ELIGIBLE');
                }
                $notice = DB::table('correspondence_letters')->where('project_id', $projectId)
                    ->where('id', $row->source_id)->lockForUpdate()->first();
                return [$row, (string) $notice->serial, app(WhatsAppOutbox::class)->boundPdf($projectId, $notice, $row)];
            }, 3);
            $api = config('communication.whatsapp.api');
            $url = 'https://graph.facebook.com/'.$api['graph_version'].'/'.$api['phone_number_id'];
            // Upload is not a recipient message. A failed upload can be retried within the outbox cap.
            $media = Http::withToken($api['access_token'])->acceptJson()->connectTimeout(5)->timeout(20)
                ->withOptions(['allow_redirects' => false])
                ->attach('file', $pdf, 'notice.pdf', ['Content-Type' => 'application/pdf'])
                ->post($url.'/media', ['messaging_product' => 'whatsapp', 'type' => 'application/pdf']);
            $mediaId = $media->json('id');
            if (! $media->successful() || ! is_string($mediaId) || ! preg_match('/^[0-9]{1,32}$/D', $mediaId)) {
                $reliability->retryBeforeRequest($projectId, $id, $token);
                return;
            }
            if (config('communication.whatsapp.api') !== $api || ! $release->released($row)
                || ! $reliability->beginRequest($projectId, $id, $token, true)) {
                $reliability->retryBeforeRequest($projectId, $id, $token);
                return;
            }
            $started = true;
            $response = Http::withToken($api['access_token'])->acceptJson()->connectTimeout(5)->timeout(20)
                ->withOptions(['allow_redirects' => false])->post($url.'/messages', [
                    'messaging_product' => 'whatsapp', 'to' => ltrim($row->recipient_phone, '+'), 'type' => 'template',
                    'template' => ['name' => WhatsAppService::NOTICE_TEMPLATE, 'language' => ['code' => WhatsAppService::NOTICE_LANGUAGE],
                        'components' => [
                            ['type' => 'header', 'parameters' => [['type' => 'document', 'document' => ['id' => $mediaId, 'filename' => 'notice.pdf']]]],
                            ['type' => 'body', 'parameters' => [['type' => 'text', 'text' => $serial]]],
                        ]],
                ]);
            $providerId = $response->json('messages.0.id');
            if (! $response->successful() || ! is_string($providerId)
                || ! $reliability->accepted($projectId, $id, $token, $providerId)) {
                $reliability->uncertain($projectId, $id, $token);
            }
        } catch (\Throwable) {
            // No raw HTTP exception, response body, PDF, phone or token is persisted/logged.
            if ($started) $reliability->uncertain($projectId, $id, $token);
            else $reliability->retryBeforeRequest($projectId, $id, $token);
        }
    }
}
