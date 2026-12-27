<?php

namespace App\Services\Crm;

use Carbon\CarbonInterface;

final class FollowUpStatus
{
    /** Interested, Schedule Later, New Lead, Town Visit, Outside Meeting. */
    public const OPEN = [2, 3, 6, 7, 8];

    public const VALUES = [1,2,3,4,5,6,7,8];
    public const CALL_OUTCOMES = [1,2,3,4,5,7];

    // Keep legacy status codes and meanings. A history entry describes the
    // actual transition; an unknown prior legacy value is not rewritten.
    public static function transition(int|string|null $from,int $to): string
    {
        $previous=self::name($from);
        return 'Status changed: '.$previous.' -> '.self::name($to);
    }

    public static function timelineLabel(?string $comment,?string $actorName=null,?int $actorId=null): string
    {
        $comment=$comment??'';
        if(preg_match('/^Status changed: (.+) \((?:[0-9]+|unset)\) -> (.+) \([0-9]+\)$/D',$comment,$matches))
            return 'Status changed: '.$matches[1].' -> '.$matches[2];
        if($actorName && $actorId!==null && str_contains($comment,' | Identity review #')
            && str_ends_with($comment,' approved by user #'.$actorId))
            return substr($comment,0,-strlen('user #'.$actorId)).$actorName;
        return $comment;
    }

    public static function name(int|string|null $status): string
    {
        $labels=[1=>'Invalid Number',2=>'Interested',3=>'Schedule Later',4=>'Not Interested',
            5=>'Sale Done',6=>'New Lead',7=>'Town Visit',8=>'Outside Meeting'];
        return $labels[$status]??'Unknown';
    }

    public static function isOpen(int $status): bool
    {
        return in_array($status, self::OPEN, true);
    }

    public static function display($value): string
    {
        if (!$value) return '';
        $date = $value instanceof CarbonInterface
            ? $value->copy()->setTimezone('Asia/Karachi')
            : \Carbon\Carbon::parse($value, 'Asia/Karachi')->setTimezone('Asia/Karachi');
        return $date->format('d-M-Y h:i a').' PKT';
    }

    public static function lateDays(CarbonInterface $next, ?CarbonInterface $reference = null): int
    {
        $now = ($reference ?? now())->copy()->setTimezone('Asia/Karachi');
        $due = $next->copy()->setTimezone('Asia/Karachi');
        return max(0, (int)$due->startOfDay()->diffInDays($now->startOfDay(), false));
    }

    public static function label(int $status, ?CarbonInterface $next): string
    {
        if (!self::isOpen($status)) {
            return 'Completed / Closed';
        }
        if ($next === null) {
            return 'Pending (unscheduled)';
        }
        if ($next->isPast()) return 'Overdue';
        if ($next->isToday()) {
            return 'Due Today';
        }
        return 'Scheduled';
    }
}
