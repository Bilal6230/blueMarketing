<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** Validate a short audio file without relying on ffmpeg binaries on shared hosting. */
final class EmployeeAppMedia
{
    public const MAX_AUDIO = 1024 * 1024;
    public const MAX_LOGO = 2 * 1024 * 1024;
    private const MAX_SECONDS = 15;

    public static function inspect(string $slot, UploadedFile $file): array
    {
        $max = $slot === 'logo' ? self::MAX_LOGO : self::MAX_AUDIO;
        $size = $file->getSize();
        if ($size === false || $size < 1 || $size > $max) self::invalid($slot);
        $bytes = file_get_contents($file->getPathname(), false, null, 0, $max + 1);
        if (!is_string($bytes) || strlen($bytes) !== $size) self::invalid($slot);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if ($slot === 'logo') {
            $image = @getimagesizefromstring($bytes);
            if ($mime !== 'image/png' || !$image || $image[2] !== IMAGETYPE_PNG
                || $image[0] < 1 || $image[1] < 1 || $image[0] > 2048 || $image[1] > 2048
                || !str_ends_with($bytes, "\0\0\0\0IEND\xAE\x42\x60\x82")) self::invalid($slot);
            if (function_exists('imagecreatefromstring') && !@imagecreatefromstring($bytes)) self::invalid($slot);
            return ['bytes' => $bytes, 'ext' => 'png'];
        }
        if (in_array($mime, ['audio/mpeg','audio/mp3','audio/x-mpeg'], true) && self::mp3($bytes)) {
            return ['bytes' => $bytes, 'ext' => 'mp3'];
        }
        if (in_array($mime, ['audio/ogg','application/ogg','audio/vorbis','audio/opus'], true) && self::ogg($bytes)) {
            return ['bytes' => $bytes, 'ext' => 'ogg'];
        }
        self::invalid($slot);
    }

    private static function invalid(string $slot): never
    {
        throw ValidationException::withMessages(['media' => [$slot === 'logo'
            ? 'Upload a valid PNG image, maximum 2 MB and 2048 × 2048 pixels.'
            : 'Upload a valid MP3 or OGG (Vorbis/Opus) tone, maximum 1 MB and 15 seconds.']]);
    }

    private static function mp3(string $bytes): bool
    {
        $end = strlen($bytes);
        $offset = 0;
        if (str_starts_with($bytes, 'ID3')) {
            if ($end < 10) return false;
            $size = 0;
            for ($i=6;$i<10;$i++) {
                $part = ord($bytes[$i]);
                if ($part > 127) return false;
                $size = ($size << 7) + $part;
            }
            $offset = 10 + $size + ((ord($bytes[3]) === 4 && (ord($bytes[5]) & 16)) ? 10 : 0);
        }
        if ($end - $offset >= 128 && substr($bytes, -128, 3) === 'TAG') $end -= 128;
        $seconds = 0.0; $frames = 0;
        $rates = [44100,48000,32000];
        $v1 = [0,32,40,48,56,64,80,96,112,128,160,192,224,256,320];
        $v2 = [0,8,16,24,32,40,48,56,64,80,96,112,128,144,160];
        while ($offset + 4 <= $end) {
            $a=ord($bytes[$offset]); $b=ord($bytes[$offset+1]); $c=ord($bytes[$offset+2]);
            $version=($b>>3)&3; $layer=($b>>1)&3; $index=$c>>4; $rateIndex=($c>>2)&3;
            if ($a!==255 || ($b&224)!==224 || $version===1 || $layer!==1 || $index===0 || $index===15 || $rateIndex===3) return false;
            $rate=$rates[$rateIndex] / match($version) {3=>1,2=>2,default=>4};
            $bitrate=($version===3?$v1:$v2)[$index];
            $frameLength=(int)floor(($version===3?144000:72000)*$bitrate/$rate)+(($c>>1)&1);
            if ($frameLength<5 || $offset+$frameLength>$end) return false;
            $seconds+=($version===3?1152:576)/$rate;
            if ($seconds>self::MAX_SECONDS) return false;
            $frames++; $offset+=$frameLength;
        }
        return $frames>1 && $offset===$end;
    }

    private static function ogg(string $bytes): bool
    {
        $offset=0; $length=strlen($bytes); $serial=null; $seq=0;
        $rate=0; $preSkip=0; $lastGranule=0; $finished=false;
        while ($offset+27<=$length && !$finished) {
            if (substr($bytes,$offset,5)!=="OggS\0") return false;
            $flags=ord($bytes[$offset+5]);
            $info=unpack('VgranuleLo/VgranuleHi/Vserial/Vsequence',substr($bytes,$offset+6,16));
            $n=ord($bytes[$offset+26]);
            if (!$n || $offset+27+$n>$length) return false;
            $segments=unpack('C*',substr($bytes,$offset+27,$n));
            $bodyStart=$offset+27+$n; $bodyLength=array_sum($segments);
            if ($bodyStart+$bodyLength>$length || $info['sequence']!==$seq) return false;
            if ($seq===0) {
                if (($flags&2)===0 || ($flags&1)!==0 || $segments[1]>=255) return false;
                $serial=$info['serial'];
                $head=substr($bytes,$bodyStart,$segments[1]);
                if (str_starts_with($head,'OpusHead') && strlen($head)>=19) {
                    $rate=48000;
                    $preSkip=unpack('v',substr($head,10,2))[1];
                } elseif (str_starts_with($head,"\x01vorbis") && strlen($head)>=30) {
                    $rate=unpack('V',substr($head,12,4))[1];
                    if ($rate<8000 || $rate>192000) return false;
                } else return false;
            } elseif ($info['serial']!==$serial || ($flags&2)!==0) return false;
            // Granule -1 is the legal marker for a page with no complete packet.
            if ($info['granuleHi']===0) {
                if ($info['granuleLo']<$lastGranule || $info['granuleLo']>$rate*self::MAX_SECONDS+$preSkip) return false;
                $lastGranule=$info['granuleLo'];
            } elseif ($info['granuleHi']!==0xFFFFFFFF || $info['granuleLo']!==0xFFFFFFFF) return false;
            $finished=($flags&4)!==0;
            $offset=$bodyStart+$bodyLength; $seq++;
        }
        return $finished && $seq>1 && $offset===$length && $lastGranule>$preSkip;
    }
}
