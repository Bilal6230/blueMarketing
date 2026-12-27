<?php
namespace App\Services\Correspondence;
final class LetterRules {
 public const CATEGORIES=['Job / Appointment Letter','Warning / Show Cause','Experience Letter','Quotation','Billing / Invoice Letter','General Information / Circular','Reminder','Office Order'];
 public static function serial(int $year,int $sequence):string {if($year<2000||$year>2100||$sequence<1)throw new \InvalidArgumentException('Invalid serial');return sprintf('SYS-%04d-%04d',$year,$sequence);}
 public static function transition(string $from,string $to):bool{return in_array($to,match($from){'Issued'=>['Printed','Revoked'],'Printed'=>['Hand Delivered','Couriered','Revoked'],'Couriered'=>['Delivered','Revoked'],'Hand Delivered','Delivered'=>['Revoked'],default=>[]},true);}
}
