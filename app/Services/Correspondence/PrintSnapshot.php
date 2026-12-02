<?php
namespace App\Services\Correspondence;
use Illuminate\Support\Facades\Storage;
final class PrintSnapshot {
 public static function save(int $project,string $pdf,array $layout,string $html,string $kind='private'):string {
  if($project<1||!str_starts_with($pdf,'%PDF-')||strlen($pdf)>50000000)throw new \InvalidArgumentException('Invalid PDF snapshot.');
  if(!in_array($kind,['private','sample'],true))throw new \InvalidArgumentException('Invalid snapshot kind.');
  $id=bin2hex(random_bytes(16));$base="correspondence/{$project}/{$id}";
  $disk=Storage::disk('local');$meta=json_encode(['kind'=>$kind,'layout'=>PrintLayout::normalize($layout),'html'=>$html,'sha256'=>hash('sha256',$pdf)],JSON_THROW_ON_ERROR);
  try {
   if(!$disk->put($base.'/document.pdf',$pdf)||!$disk->put($base.'/snapshot.json',$meta))throw new \RuntimeException('Snapshot storage failed.');
   return $id;
  } catch(\Throwable $e) {
   try {self::discard($project,$id);} catch(\Throwable $cleanup){report($cleanup);}
   throw $e;
  }
 }
 public static function isSample(int $project,string $id):bool {
  if($project<1||!preg_match('/^[a-f0-9]{32}$/D',$id))return false;
  try{$meta=json_decode(Storage::disk('local')->get("correspondence/{$project}/{$id}/snapshot.json"),true,512,JSON_THROW_ON_ERROR);return ($meta['kind']??null)==='sample';}catch(\Throwable $e){return false;}
 }
 public static function discard(int $project,string $id):void {
  if($project<1||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new \InvalidArgumentException('Invalid snapshot.');
  if(!Storage::disk('local')->deleteDirectory("correspondence/{$project}/{$id}"))throw new \RuntimeException('Snapshot cleanup failed.');
 }
 public static function read(int $project,string $id):string {
  if($project<1||!preg_match('/^[a-f0-9]{32}$/D',$id))throw new \InvalidArgumentException('Invalid snapshot.');
  $base="correspondence/{$project}/{$id}";$disk=Storage::disk('local');
  if(!$disk->exists($base.'/snapshot.json')||!$disk->exists($base.'/document.pdf'))throw new \RuntimeException('Snapshot not found.');
  $meta=json_decode($disk->get($base.'/snapshot.json'),true,512,JSON_THROW_ON_ERROR);$pdf=$disk->get($base.'/document.pdf');
  if(!hash_equals($meta['sha256'],hash('sha256',$pdf)))throw new \RuntimeException('Snapshot checksum mismatch.');return $pdf;
 }
}
