<?php
// Fixed synthetic document only. No user HTML, database, or public endpoint.
if (PHP_SAPI !== 'cli') exit(1);
$browser=$argv[1]??'';
$out=$argv[2]??'';
if (!is_file($browser)||!is_file(__DIR__.'/phase01_pdf_sample.html')||!is_dir($out)||!is_writable($out)) {
 fwrite(STDERR,"Usage: php phase01_pdf_check.php FULL_CHROMIUM_PATH EXISTING_OUTPUT_DIRECTORY\n");exit(1);
}
$out=realpath($out);
$profile=$out.DIRECTORY_SEPARATOR.'chromium-'.bin2hex(random_bytes(8));
if(!mkdir($profile,0700))exit(1);
$pdf=$out.DIRECTORY_SEPARATOR.'phase01-'.bin2hex(random_bytes(8)).'.pdf';
$path=str_replace('\\','/',realpath(__DIR__.'/phase01_pdf_sample.html'));
$url='file://'.(str_starts_with($path,'/')?'':'/').implode('/',array_map('rawurlencode',explode('/',$path)));
$url=preg_replace('~^file:///([A-Za-z])%3A/~','file:///$1:/',$url);
$args=[$browser,'--headless','--disable-gpu','--disable-background-networking','--disable-sync','--no-first-run','--no-default-browser-check','--no-pdf-header-footer','--user-data-dir='.$profile,'--print-to-pdf='.$pdf,$url];
// Explicit isolated test-container escape hatch only; never use for real data.
if(getenv('NOTICE_ISOLATED_ROOT_TEST')==='1')array_splice($args,1,0,['--no-sandbox']);
$log=$profile.DIRECTORY_SEPARATOR.'render.log';
$proc=proc_open($args,[0=>['pipe','r'],1=>['file',$log,'a'],2=>['file',$log,'a']],$pipes,null,null,['bypass_shell'=>true]);
if(!is_resource($proc))exit(2);
fclose($pipes[0]);$start=microtime(true);$timedOut=false;
do{
 $s=proc_get_status($proc);
 if(!$s['running'])break;
 if(microtime(true)-$start>45){proc_terminate($proc,9);$timedOut=true;break;}
 usleep(100000);
}while(true);
$code=proc_close($proc);
if($timedOut||($s['exitcode']!==0&&$code!==0)||!is_file($pdf)||filesize($pdf)<1000||file_get_contents($pdf,false,null,0,5)!=='%PDF-'){
 fwrite(STDERR,"PDF_RENDER_FAILED: $log\n");exit(2);
}
echo "PDF_RENDER_PASS: $pdf\n";
echo "Verify two pages, embedded Noto Nastaliq Urdu, Urdu shaping and margins. Render pass alone does not certify fonts or hosting.\n";
