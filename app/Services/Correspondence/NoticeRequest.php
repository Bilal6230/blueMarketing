<?php
namespace App\Services\Correspondence;

use Illuminate\Support\Facades\DB;

final class NoticeRequest
{
    public const FINANCIAL_CATEGORIES = ['Payment Notice', 'First Notice', 'Second Reminder', 'Final Warning'];

    public static function category(string $mode, ?string $category): string
    {
        $allowed = $mode === 'general' ? ['General Circular','Possession Notice','Development Charges Notice'] : self::FINANCIAL_CATEGORIES;
        $category ??= $allowed[0];
        if (!in_array($category, $allowed, true)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'category' => 'Select a notice type applicable to the selected audience.',
            ]);
        }
        return $category;
    }

    /** Preserve hashes for historical default-category requests; bind new types to replay identity. */
    public static function payloadHash(int $project, string $mode, array $ids, string $body, string $subject, ?string $deadline, string $category): string
    {
        $payload = [$project, $mode, array_map('intval', $ids), $body, $subject, $deadline];
        if ($category !== self::category($mode, null)) {
            $payload[] = $category;
        }
        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }

    public static function lockSequence():void
    {
        DB::table('projects')->orderBy('id')->lockForUpdate()->firstOrFail();
    }

    public static function lastSequence(int $year):int
    {
        return (int)(DB::table('correspondence_letters')->where('serial_year',$year)
            ->orderByDesc('serial_sequence')->lockForUpdate()->first()->serial_sequence??0);
    }

    public static function keys(string $uuid,array $ids):array
    {
        return array_map(fn($id)=>hash('sha256',$uuid.':'.(int)$id),$ids);
    }

    public static function replay(int $project,string $uuid,array $ids,string $hash):?array
    {
        $keys=self::keys($uuid,$ids);
        // New records include the batch UUID, so disjoint recipient changes conflict too.
        $existing=DB::table('correspondence_letters')->where('project_id',$project)
            ->whereNotNull('notice_booking_id')->where(function($q)use($keys,$uuid){
                $q->whereIn('notice_request_key',$keys)->orWhere('notice_data->request_uuid',$uuid);
            })->lockForUpdate()->get();
        if($existing->isEmpty())return null;
        abort_unless($existing->count()===count($ids)&&$existing->every(fn($r)=>
            in_array($r->notice_request_key,$keys,true)&&
            (json_decode($r->notice_data,true,512,JSON_THROW_ON_ERROR)['request_hash']??null)===$hash
        ),409,'Request key conflict.');
        $byBooking=$existing->keyBy('notice_booking_id');
        return array_map(function($id)use($byBooking){
            $r=$byBooking->get($id);
            abort_unless($r,409,'Request key conflict.');
            return ['id'=>$r->id,'serial'=>$r->serial,'booking_id'=>$r->notice_booking_id,'html'=>$r->body_html];
        },$ids);
    }
}
