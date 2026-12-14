<?php
namespace App\Support\Crm;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class SlaCalendar
{
    public static function validate(array $policy): void
    {
        if (!is_string($policy['timezone']??null) || !in_array($policy['timezone'],DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC),true))
            throw new InvalidArgumentException('Invalid SLA timezone.');
        $days=$policy['days']??null;
        if (!is_array($days)||!$days||array_diff($days,[1,2,3,4,5,6,7])||count($days)!==count(array_unique($days)))
            throw new InvalidArgumentException('Invalid SLA weekdays.');
        foreach (['opens','closes'] as $key)
            if (!is_string($policy[$key]??null)||!preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/D',$policy[$key]))
                throw new InvalidArgumentException('Invalid SLA working hours.');
        if ($policy['opens'] >= $policy['closes']) throw new InvalidArgumentException('SLA shift must end on the same day.');
        $response=$policy['response_minutes']??null;$warning=$policy['warning_minutes']??null;
        if (!is_int($response)||$response<1||$response>10080||!is_int($warning)||$warning<0||$warning>=$response)
            throw new InvalidArgumentException('Invalid SLA response or warning minutes.');
        $leave=$policy['leave']??[];
        if(!is_array($leave))throw new InvalidArgumentException('Invalid SLA leave exceptions.');
        foreach(array_merge([$policy['holidays']??[]],array_values($leave)) as $dates){
            if(!is_array($dates)||count($dates)>366)throw new InvalidArgumentException('Invalid SLA exception dates.');
            foreach($dates as $date){
                if(!is_string($date)||!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D',$date,$m)||!checkdate((int)$m[2],(int)$m[3],(int)$m[1]))
                    throw new InvalidArgumentException('Invalid SLA exception date.');
            }
        }
    }

    // Timestamp arithmetic counts actual elapsed working seconds, including timezone offset changes.
    public static function deadline(int $start,int $minutes,array $policy,int $owner): int
    {
        self::validate($policy);
        if($minutes<0||$minutes>10080)throw new InvalidArgumentException('Invalid SLA duration.');
        if($minutes===0)return $start;
        $zone=new DateTimeZone($policy['timezone']);
        $cursor=(new DateTimeImmutable('@'.$start))->setTimezone($zone);
        $exceptions=array_merge($policy['holidays']??[],$policy['leave'][$owner]??[]);
        $remaining=$minutes*60;
        for($i=0;$i<3660;$i++){
            $day=$cursor->format('Y-m-d');
            if(in_array((int)$cursor->format('N'),$policy['days'])&&!in_array($day,$exceptions,true)){
                $open=new DateTimeImmutable($day.' '.$policy['opens'],$zone);
                $close=new DateTimeImmutable($day.' '.$policy['closes'],$zone);
                $from=max($cursor->getTimestamp(),$open->getTimestamp());
                $available=max(0,$close->getTimestamp()-$from);
                if($available>0&&$remaining<=$available)return $from+$remaining;
                $remaining-=$available;
            }
            $cursor=$cursor->modify('+1 day')->setTime(0,0);
        }
        throw new InvalidArgumentException('SLA calendar has insufficient working time.');
    }
}
