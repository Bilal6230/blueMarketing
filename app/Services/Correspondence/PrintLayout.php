<?php
namespace App\Services\Correspondence;
final class PrintLayout {
 public const SIZES=['a4'=>[210,297],'legal'=>[215.9,355.6],'letter'=>[215.9,279.4],'executive'=>[184.15,266.7]];
 public static function normalize(array $input):array {
  $size=$input['size']??'a4';if(!is_string($size)||(!isset(self::SIZES[$size])&&$size!=='custom'))throw new \InvalidArgumentException('Invalid paper size.');
  $num=static function($v,$min,$max){if(!is_numeric($v)||!is_finite((float)$v)||(float)$v<$min||(float)$v>$max)throw new \InvalidArgumentException('Invalid layout measurement.');return round((float)$v,3);};
  [$w,$h]=self::SIZES[$size]??[$num($input['w']??null,100,500),$num($input['h']??null,100,500)];
  $out=['size'=>$size,'w'=>$w,'h'=>$h];foreach(['top','right','bottom','left'] as $k)$out[$k]=$num($input[$k]??null,0,100);
  if($w-$out['left']-$out['right']<30||$h-$out['top']-$out['bottom']<30)throw new \InvalidArgumentException('Insufficient printable area.');
  $out['font']=$num($input['font']??12,8,36);$out['line']=$num($input['line']??1.6,1,3);
  foreach(['serial','date','qr'] as $key)$out[$key]=filter_var($input[$key]??false,FILTER_VALIDATE_BOOLEAN);
  return $out;
 }
 public static function html(array $layout,array $documents):string {
  $s=self::normalize($layout);if(count($documents)<1||count($documents)>150)throw new \InvalidArgumentException('Select 1–150 documents.');
  $margin=implode('mm ',[$s['top'],$s['right'],$s['bottom'],$s['left']]).'mm';
  $html='<!doctype html><html><head><meta charset="utf-8"><meta http-equiv="Content-Security-Policy" content="default-src &apos;none&apos;; style-src &apos;unsafe-inline&apos;; img-src data:"><style>@page{size:'.$s['w'].'mm '.$s['h'].'mm;margin:'.$margin.'}body{font:'.$s['font'].'pt/'.$s['line'].' Arial,sans-serif;color:#222;margin:0}section+section{break-before:page}section{overflow-wrap:anywhere}table{border-collapse:collapse;width:100%;max-width:100%}td,th{border:1px solid #888;padding:6px}thead{display:table-header-group}tr{break-inside:avoid}[lang=ur]{font-family:Noto Nastaliq Urdu,Jameel Noori Nastaleeq,serif}.meta{display:flex;justify-content:space-between;font:10pt Arial;margin-bottom:8px}.qr{width:22mm;height:22mm;display:block;margin:0 0 6mm auto}@media screen{body{background:#e9eef5}section{box-sizing:border-box;background:white;width:'.$s['w'].'mm;min-height:'.$s['h'].'mm;padding:'.$margin.';margin:12px auto;box-shadow:0 2px 8px #0002}}@media print{section{margin:0;padding:0;width:auto;min-height:0}}</style></head><body>';
  $bytes=0;
  foreach($documents as $d){$body=TemplateContent::sanitize($d['html']??'');$bytes+=strlen($body);if($bytes>8000000)throw new \InvalidArgumentException('Batch content exceeds limit.');
   $html.='<section><div class="meta"><span>'.($s['serial']?htmlspecialchars($d['serial']??'SAMPLE',ENT_QUOTES,'UTF-8'):'').'</span><span>'.($s['date']?htmlspecialchars($d['date']??'',ENT_QUOTES,'UTF-8'):'').'</span></div>';
   if($s['qr']&&isset($d['qr_png'])){if(!preg_match('~^[A-Za-z0-9+/=]+$~D',$d['qr_png'])||strlen($d['qr_png'])>100000||!str_starts_with(base64_decode($d['qr_png'],true)?:'', "\x89PNG\r\n\x1a\n"))throw new \InvalidArgumentException('Invalid QR image.');$html.='<img class="qr" alt="Verification QR" src="data:image/png;base64,'.$d['qr_png'].'">';}
   $html.=$body.'</section>';
  }return $html.'</body></html>';
 }
}
