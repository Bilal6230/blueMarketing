<?php
namespace App\Services\Correspondence;
use Symfony\Component\Process\Process;
final class PrintQr {
 public static function png(string $url):string {
  $python=config('correspondence.python');
  if(!$python||!is_file($python))throw new \RuntimeException('Configure the correspondence Python renderer.');
  if(strlen($url)>500||!filter_var($url,FILTER_VALIDATE_URL)||!in_array(parse_url($url,PHP_URL_SCHEME),['http','https'],true))throw new \InvalidArgumentException('Invalid verification URL.');
  $path=storage_path('app/qr-'.bin2hex(random_bytes(16)).'.png');
  try{$p=new Process([$python,base_path('tools/correspondence/render_qr.py'),$url,$path]);$p->setTimeout(15);$p->mustRun();$png=file_get_contents($path);if(!$png||strlen($png)>75000)throw new \RuntimeException('QR generation failed.');return base64_encode($png);}
  finally{if(is_file($path))unlink($path);}
 }
 public static function token():string{return bin2hex(random_bytes(32));}
 public static function digest(string $token):string{return hash('sha256',$token);}
}
