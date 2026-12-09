<?php

namespace App\Services\Communication;

use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/** Prepare authorized individual notice intents atomically; never open chats or send a batch. */
final class WhatsAppNoticeBatch
{
    /** @param list<int> $noticeIds @return array<int,string> */
    public function prepare(int $projectId, array $noticeIds, int $actorId): array
    {
        if (! array_is_list($noticeIds) || ! $noticeIds || count($noticeIds) > 150
            || count(array_unique($noticeIds, SORT_REGULAR)) !== count($noticeIds)) {
            throw new \DomainException('WHATSAPP_NOTICE_SELECTION_INVALID');
        }
        foreach ($noticeIds as $id) {
            if (! is_int($id) || $id < 1) {
                throw new \DomainException('WHATSAPP_NOTICE_SELECTION_INVALID');
            }
        }
        sort($noticeIds, SORT_NUMERIC);
        try {
            return DB::transaction(function () use ($projectId, $noticeIds, $actorId) {
                $project = DB::table('projects')->where('id', $projectId)->where('is_active', 1)
                    ->whereNull('deleted_at')->lockForUpdate()->first();
                $actor = User::query()->whereKey($actorId)->where('project_id', $projectId)
                    ->where('status_id', 1)->whereNull('deleted_at')->lockForUpdate()->first();
                if (! $project || ! $actor || ! $actor->can('correspondence notice dispatch')
                    || ! $actor->can('correspondence notice print')) {
                    throw new AuthorizationException();
                }
                $config = app(WhatsAppConfiguration::class)->status($projectId);
                if (! $config['enabled'] || $config['mode'] !== 'free') {
                    throw new \DomainException('WHATSAPP_MANUAL_NOT_ELIGIBLE');
                }
                $service = app(WhatsAppService::class);
                $result = [];
                foreach ($noticeIds as $noticeId) {
                    $notice = DB::table('correspondence_letters')->where('project_id', $projectId)
                        ->where('id', $noticeId)->whereNotNull('notice_booking_id')->lockForUpdate()->first();
                    if ($service->noticeIdentity($notice) === null) {
                        throw new \DomainException('WHATSAPP_NOTICE_NOT_ISSUED');
                    }
                    $phone = $service->normalizePhone($projectId, (string) $notice->contact);
                    if (! $service->hasNoticeConsent($projectId, $notice, $phone)) {
                        throw new \DomainException('WHATSAPP_MANUAL_NOT_ELIGIBLE');
                    }
                    $id = app(WhatsAppOutboxTransport::class)->prepare($projectId, $noticeId, $actorId);
                    $row = DB::table('whatsapp_outbox')->where('project_id', $projectId)
                        ->where('id', $id)->lockForUpdate()->first();
                    if (! $row || $row->mode !== 'free' || $row->status !== 'prepared') {
                        throw new \DomainException('WHATSAPP_MANUAL_NOT_PREPARED');
                    }
                    $schedule = $row->scheduled_at === null ? null :
                        new \DateTimeImmutable($row->scheduled_at, new \DateTimeZone('UTC'));
                    app(WhatsAppOutbox::class)->configurePrepared($projectId, (int) $id, $actorId, $schedule);
                    $result[$noticeId] = $id;
                }
                return $result;
            }, 3);
        } catch (QueryException) {
            throw new \RuntimeException('WHATSAPP_PERSISTENCE_FAILED');
        }
    }
}
