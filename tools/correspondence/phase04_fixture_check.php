<?php
require __DIR__.'/../../app/Services/Correspondence/LetterRules.php';
use App\Services\Correspondence\LetterRules as R;
$n=0;
function check($ok,$label){global $n;if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";$n++;}
check(count(R::CATEGORIES)===8,'eight categories');
check(R::serial(2026,1)==='SYS-2026-0001','first serial');
check(R::serial(2026,10000)==='SYS-2026-10000','sequence overflow');
check(R::serial(2027,1)==='SYS-2027-0001','new year');
foreach([['Issued','Printed'],['Printed','Hand Delivered'],['Printed','Couriered'],['Couriered','Revoked'],['Hand Delivered','Revoked'],['Issued','Revoked']] as [$a,$b])check(R::transition($a,$b),"$a to $b");
foreach([['Draft','Printed'],['Issued','Couriered'],['Printed','Draft'],['Revoked','Printed'],['Couriered','Hand Delivered']] as [$a,$b])check(!R::transition($a,$b),"reject $a to $b");
try{R::serial(2026,0);throw new RuntimeException('invalid sequence accepted');}catch(InvalidArgumentException $e){check(true,'reject invalid sequence');}
echo "TOTAL PASS: $n\n";
