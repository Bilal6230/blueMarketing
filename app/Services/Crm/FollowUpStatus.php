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
        $labels=[1=>'Invalid Number',2=>'Interested',3=>'Schedule Later',4=>'Not Interested',
            5=>'Sale Done',6=>'New Lead',7=>'Town Visit',8=>'Outside Meeting'];
        $previous=$labels[$from]??'Unknown';
        return 'Status changed: '.$previous.' ('.($from??'unset').') -> '.$labels[$to].' ('.$to.')';
    }

    public static function isOpen(int $status): bool
    {
        return in_array($status, self::OPEN, true);
    }

    public static function label(int $status, ?CarbonInterface $next): string
    {
        if (!self::isOpen($status)) {
            return 'Completed / Closed';
        }
        if ($next === null) {
            return 'Pending (unscheduled)';
        }
        if ($next->isToday()) {
            return 'Due Today';
        }
        return $next->isPast() ? 'Overdue' : 'Scheduled';
    }
}
