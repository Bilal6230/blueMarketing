<?php
require __DIR__.'/../../app/Services/Correspondence/TemplateContent.php';
use App\Services\Correspondence\TemplateContent as C;
$count=0;
function check($ok,$name){global $count;if(!$ok)throw new RuntimeException($name);echo "PASS $name\n";$count++;}
$html='<p dir="rtl" lang="ur" style="font-size:24px;text-align:right" onclick="alert(1)">محترم {Customer_Name}</p><table><tr><td colspan="2">Data</td></tr></table><ul><li><b>Bold</b></li></ul><script>alert(1)</script><img src=x onerror=alert(1)><iframe src=x></iframe><span style="color:red;background-color:url(x)">safe</span>';
$s=C::sanitize($html);
check(!preg_match('/<script|<img|<iframe|onclick|onerror|url\(/i',$s),'active content removed');
check(str_contains($s,'dir="rtl"')&&str_contains($s,'lang="ur"'),'RTL retained');
check(str_contains($s,'font-size:24px')&&str_contains($s,'text-align:right'),'formatting retained');
check(str_contains($s,'<table>')&&str_contains($s,'colspan="2"'),'table retained');
check(str_contains($s,'<ul>')&&str_contains($s,'<b>Bold</b>'),'lists and bold retained');
check(str_contains(html_entity_decode($s,ENT_QUOTES|ENT_HTML5,'UTF-8'),'محترم'),'Urdu round trip');
check(C::sanitize($s)===$s,'sanitizer idempotent');
check(count(C::TAGS)===15,'all 15 requested variables');
$tags=implode(' ',array_map(fn($t)=>'{'.$t.'}',C::TAGS));
check(!str_contains(C::preview('<p>'.$tags.'</p>'),'{'),'all sample variables resolved');
foreach(['{Unknown}','{Customer_<b>Name</b>}','{Notice_No'] as $bad){
 try{C::preview('<p>'.$bad.'</p>');throw new RuntimeException('Invalid tag accepted');}
 catch(InvalidArgumentException $e){check(true,'invalid tag rejected: '.$bad);}
}
foreach(C::defaults() as $key=>$data){
 C::validateTags(C::sanitize($data['body_html']));
 check(str_contains(C::preview($data['body_html']),'150,000'),'default '.$key.' preview');
}
echo "TOTAL PASS: $count\n";
