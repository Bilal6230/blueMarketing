<?php
namespace App\Services\Correspondence;
use Symfony\Component\Process\Process;
final class PdfRenderer {
 public function render(string $html):string {
  $python=config('correspondence.python');$browser=config('correspondence.chromium');
  if(!$python||!is_file($python))throw new \RuntimeException('PDF_CONFIG_PYTHON: configured Python executable is missing on this machine.');
  if(!$browser||!is_file($browser))throw new \RuntimeException('PDF_CONFIG_CHROMIUM: configured Chromium executable is missing on this machine.');
  $dir=storage_path('app/correspondence-render-'.bin2hex(random_bytes(16)));
  if(!mkdir($dir,0700,true))throw new \RuntimeException('Cannot create render workspace.');
  try{
   $input=$dir.'/input.html';$output=$dir.'/output.pdf';
   if(file_put_contents($input,$html)===false)throw new \RuntimeException('Cannot write render input.');
   $process=new Process([$python,base_path('tools/correspondence/render_pdf.py'),'--browser',$browser,'--input',$input,'--output',$output]);
   $process->setTimeout(120);
   try{$process->run();}catch(\RuntimeException $e){throw new \RuntimeException('PDF_PROCESS_START: renderer could not start or timed out.',0,$e);}
   if(!$process->isSuccessful()){
    $diagnostic=$process->getErrorOutput();
    $stage=str_contains($diagnostic,'PDF_STAGE_LAUNCH')?'PDF_STAGE_LAUNCH':(str_contains($diagnostic,'PDF_STAGE_RENDER')?'PDF_STAGE_RENDER':'PDF_PROCESS_EXIT');
    throw new \RuntimeException($stage.': renderer exit '.$process->getExitCode(),0,new \RuntimeException(substr($diagnostic,0,4000)));
   }
   if(!is_file($output)||filesize($output)>50000000)throw new \RuntimeException('Invalid render output.');
   $pdf=file_get_contents($output);if(!str_starts_with($pdf,'%PDF-'))throw new \RuntimeException('Invalid render output.');return $pdf;
  }finally{foreach(glob($dir.'/*')?:[] as $file)if(is_file($file))unlink($file);rmdir($dir);}
 }
}
