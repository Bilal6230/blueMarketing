<?php
require __DIR__.'/../../app/Services/Correspondence/TemplateContent.php';
require __DIR__.'/../../app/Services/Correspondence/PrintLayout.php';
use App\Services\Correspondence\PrintLayout as L;
$base=['top'=>35,'right'=>20,'bottom'=>25,'left'=>20,'font'=>12,'line'=>1.6];
$n=0;
function check($ok,$label){global $n;if(!$ok)throw new RuntimeException($label);echo "PASS $label\n";$n++;}
foreach(L::SIZES as $size=>$dimensions){$s=L::normalize($base+['size'=>$size]);check([$s['w'],$s['h']]===$dimensions,$size.' dimensions');}
$s=L::normalize($base+['size'=>'custom','w'=>180,'h'=>250]);check($s['w']===180.0&&$s['h']===250.0,'custom dimensions');
foreach([['size'=>'bad'],['top'=>-1],['font'=>99],['size'=>'custom','w'=>100,'h'=>100,'left'=>50,'right'=>50]] as $bad){
 try{L::normalize(array_replace($base,$bad));throw new RuntimeException('Invalid layout accepted');}catch(InvalidArgumentException $e){check(true,'invalid layout rejected');}
}
$doc=['html'=>'<p dir="rtl" lang="ur">نمونہ</p><table><tr><td>Example</td></tr></table>','serial'=>'SAMPLE-0001','date'=>'2026-12-01'];
$html=L::html($base+['serial'=>true,'date'=>true],array_fill(0,100,$doc));
check(substr_count($html,'<section>')===100,'100 recipient sections');
check(str_contains($html,'break-before:page'),'recipient page breaks');
check(str_contains($html,'35mm 20mm 25mm 20mm'),'page margins');
check(str_contains($html,'SAMPLE-0001')&&str_contains($html,'2026-12-01'),'serial and date enabled');
check(!str_contains(L::html($base,[$doc]),'SAMPLE-0001'),'serial disabled');
check(str_contains($html,'dir="rtl"')&&str_contains($html,'<table>'),'Urdu and table preserved');
try{L::html($base,array_fill(0,151,$doc));throw new RuntimeException('Invalid batch accepted');}catch(InvalidArgumentException $e){check(true,'batch limit');}
if(isset($argv[1]))file_put_contents($argv[1],$html);
echo "TOTAL PASS: $n\n";
