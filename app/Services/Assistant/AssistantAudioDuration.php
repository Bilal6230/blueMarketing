<?php

namespace App\Services\Assistant;

use Illuminate\Http\UploadedFile;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/** Verify actual duration locally. Never trust browser-provided duration. */
final class AssistantAudioDuration
{
    public function measure(UploadedFile $audio): ?float
    {
        $path=$audio->getRealPath();
        if(!is_string($path)||!is_file($path)||filesize($path)===0)return null;
        if(($duration=$this->wave($path))!==null)return $duration;
        try{
            $ffprobe=(new ExecutableFinder)->find('ffprobe');
            if(!$ffprobe)return null;
            $p=new Process([$ffprobe,'-v','error','-protocol_whitelist','file',
                '-format_whitelist','wav,matroska,webm,ogg,mov,mp4,m4a,3gp,3g2,mj2,mp3',
                '-select_streams','a:0','-show_packets','-show_entries','packet=pts_time,duration_time','-of','csv=p=0',$path],null,null,null,4);
            $output='';$overflow=false;$error=false;
            $p->disableOutput();
            $p->run(function(string $type,string $bytes)use(&$output,&$overflow,&$error):void{
                if($type===Process::ERR){if(trim($bytes)!=='')$error=true;return;}
                if(strlen($output)+strlen($bytes)>1048576){$overflow=true;return;}
                if(!$overflow)$output.=$bytes;
            });
            if(!$p->isSuccessful()||$overflow||$error||trim($output)==='')return null;
            $min=null;$max=null;$sum=0.0;
            foreach(explode("\n",trim($output)) as $line){
                if(trim($line)==='')continue;
                $parts=explode(',',trim($line));
                if(!isset($parts[0],$parts[1])||!is_numeric($parts[0])||!is_numeric($parts[1]))return null;
                $start=(float)$parts[0];$length=(float)$parts[1];
                if(!is_finite($start)||!is_finite($length)||$length<=0)return null;
                $min=$min===null?$start:min($min,$start);$max=$max===null?$start+$length:max($max,$start+$length);$sum+=$length;
            }
            return $min!==null&&$max>$min?ceil(max($sum,$max-$min)*1000)/1000:null;
        }catch(\Throwable){return null;}
    }

    private function wave(string $path): ?float
    {
        $f=@fopen($path,'rb');if(!$f)return null;
        try{
            $head=fread($f,12);if(strlen($head)!==12||substr($head,0,4)!=='RIFF'||substr($head,8,4)!=='WAVE')return null;
            $bytes=filesize($path);$rate=null;$size=null;
            if(unpack('V',substr($head,4,4))[1]!==$bytes-8)return null;
            while(ftell($f)+8<=$bytes){
                $chunk=fread($f,8);$length=unpack('V',substr($chunk,4,4))[1];$position=ftell($f);if($position+$length>$bytes)return null;
                if(substr($chunk,0,4)==='fmt '&&$length>=16){
                    if($rate!==null)return null;
                    $a=unpack('vtype/vchannels/Vsample/Vrate/valign/vbits',fread($f,16));
                    if(!in_array($a['type'],[1,3],true)||$a['channels']<1||$a['sample']<1||$a['bits']<1||$a['rate']<1||
                        $a['align']!==$a['channels']*$a['bits']/8||$a['rate']!==$a['sample']*$a['align'])return null;
                    $rate=$a['rate'];
                }
                if(substr($chunk,0,4)==='data')$size=($size??0)+$length;
                if(fseek($f,$position+$length+($length%2))!==0)break;
            }
            return $rate&&$size?ceil($size/$rate*1000)/1000:null;
        }finally{fclose($f);}
    }
}
