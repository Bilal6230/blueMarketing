<?php

namespace App\Services\Assistant;

use DOMDocument;
use DOMElement;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use ZipArchive;

/**
 * Extract bounded document text without evaluating spreadsheets, running
 * uploaded content, loading remote XML relationships or preserving raw files.
 */
final class AssistantDocumentExtractor
{
    public const EXTENSIONS = ['txt','md','log','csv','tsv','json','xlsx','docx','pdf','jpg','jpeg','png','webp'];
    public const PART_BYTES = 5500;
    private const MAX_BYTES = 120000;
    private const MAX_ROWS = 1000;
    private const XML_BYTES = 6000000;
    private const MAX_PAGES = 30;

    public function extract(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        $path = $file->getRealPath();
        if (!$path || !is_file($path) || !in_array($extension, self::EXTENSIONS, true)) {
            $this->reject('Unsupported file type. Upload CSV, TSV, Excel (.xlsx), Word (.docx), PDF, text, JSON or a JPG/PNG/WebP image.');
        }
        if ($file->getSize() > 10 * 1024 * 1024) $this->reject('Maximum file size is 10 MB.');
        $parts = match ($extension) {
            'csv','tsv' => $this->delimited($path, $extension),
            'xlsx','docx' => $this->office($path, $extension),
            'pdf' => $this->pdf($path),
            'jpg','jpeg','png','webp' => $this->image($path, $extension),
            default => $this->text($path, $extension),
        };
        $total = array_sum(array_map(fn ($p) => strlen($p['text']), $parts));
        if (!$parts || $total === 0) $this->reject('No readable text was found. Try a clearer scan or a text-based document.');
        if ($total > self::MAX_BYTES || count($parts) > 30) {
            $this->reject('The extracted document is too large. Split it into smaller files; nothing was silently omitted.');
        }
        $name = str_replace(['/', '\\'], '_', $file->getClientOriginalName());
        $name = preg_replace('/[\x00-\x1f\x7f]/u','',mb_scrub($name, 'UTF-8')) ?? 'Document';
        return ['name'=>mb_strcut($name,0,180,'UTF-8'), 'extension'=>$extension,
            'bytes'=>(int)$file->getSize(), 'parts'=>$parts];
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['document'=>[$message]]);
    }

    private function utf8(string $raw): string
    {
        if (str_starts_with($raw,"\xFF\xFE")) $raw=mb_convert_encoding(substr($raw,2),'UTF-8','UTF-16LE');
        elseif (str_starts_with($raw,"\xFE\xFF")) $raw=mb_convert_encoding(substr($raw,2),'UTF-8','UTF-16BE');
        elseif (str_starts_with($raw,"\xEF\xBB\xBF")) $raw=substr($raw,3);
        if (!mb_check_encoding($raw,'UTF-8') || preg_match('/[\x00-\x08\x0b\x0e-\x1f]/',$raw)) {
            $this->reject('The file is not readable UTF-8/UTF-16 text. Save it as UTF-8 or use a supported document format.');
        }
        return str_replace(["\r\n","\r"],"\n",$raw);
    }

    private function readText(string $path): string
    {
        $raw=file_get_contents($path);
        if ($raw===false) $this->reject('The uploaded file could not be read.');
        return $this->utf8($raw);
    }

    private function text(string $path,string $extension): array
    {
        $raw=$this->readText($path);
        if (strlen($raw)>self::MAX_BYTES) $this->reject('The document text exceeds the extraction limit. Split it into smaller parts.');
        if ($extension==='json') {
            try { json_decode($raw,true,64,JSON_THROW_ON_ERROR|JSON_BIGINT_AS_STRING); }
            catch (\JsonException) { $this->reject('The uploaded JSON is invalid.'); }
        }
        return $this->chunkText($raw,'Text');
    }

    private function chunkText(string $raw,string $label): array
    {
        if (strlen($raw)>self::MAX_BYTES) $this->reject('The document text exceeds the extraction limit. Split it into smaller parts.');
        $parts=[];$line=1;
        foreach (preg_split('/(?<=\n)/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $value) {
            // Split only at valid UTF-8 boundaries. Preserve a source line
            // reference even when an unusually long line spans two parts.
            $offset=0;
            while ($offset<strlen($value)) {
                $piece=mb_strcut($value,$offset,self::PART_BYTES-100,'UTF-8');
                if ($piece==='') $this->reject('Unable to safely segment document text.');
                $text='[Line '.$line.'] '.$piece;
                $last=count($parts)-1;
                if ($last>=0 && strlen($parts[$last]['text'])+strlen($text)+1<=self::PART_BYTES) {
                    $parts[$last]['text'].="\n".$text;
                    $parts[$last]['label']=$label.' lines '.$parts[$last]['first'].'–'.$line;
                } else $parts[]=['label'=>$label.' line '.$line,'first'=>$line,'text'=>$text];
                $offset+=strlen($piece);
            }
            ++$line;
        }
        return array_map(fn($p)=>['label'=>$p['label'],'text'=>$p['text']], $parts);
    }

    private function delimited(string $path,string $extension): array
    {
        $raw=$this->readText($path);
        if (strlen($raw)>self::MAX_BYTES) $this->reject('Spreadsheet data exceeds the extraction limit. Split it into smaller files.');
        $first=explode("\n",$raw,2)[0];
        $delimiter="\t";
        if ($extension==='csv') {
            $scores=[];
            foreach ([',',';', "\t"] as $d) $scores[$d]=count(str_getcsv($first,$d,'"',''));
            arsort($scores);
            $delimiter=array_key_first($scores);
        }
        $stream=fopen('php://temp/maxmemory:2097152','w+');
        fwrite($stream,$raw);rewind($stream);$rows=[];$row=0;
        try {
            while (($cells=fgetcsv($stream,null,$delimiter,'"',''))!==false) {
                ++$row;
                if ($row>self::MAX_ROWS) $this->reject('Maximum 1,000 spreadsheet rows per upload. Split the file into smaller batches.');
                if (count($cells)>100) $this->reject('Maximum 100 columns per row. Select only the relevant columns.');
                if ($cells===[null]) continue;
                $rows[]=[$row,json_encode(array_map(fn($v)=>$v??'', $cells),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)];
            }
        } finally { fclose($stream); }
        return $this->packRows($rows,'Spreadsheet',true);
    }

    private function packRows(array $rows,string $label,bool $repeatHeader): array
    {
        if (!$rows) return [];
        $header=$repeatHeader?'First non-empty row (column names if applicable): '.$rows[0][1]."\n":'';
        if (strlen($header)>2000) $this->reject('The spreadsheet header is too long. Select only relevant columns.');
        $parts=[];$text=$header;$first=$last=null;
        foreach ($rows as [$number,$value]) {
            $line='[Row '.$number.'] '.$value."\n";
            if (strlen($header)+strlen($line)>self::PART_BYTES) $this->reject('One spreadsheet row is too large. Reduce its cell text or columns.');
            if ($first!==null&&strlen($text)+strlen($line)>self::PART_BYTES) {
                $parts[]=['label'=>$label.' rows '.$first.'–'.$last,'text'=>rtrim($text)];
                $text=$header;$first=null;
            }
            $first??=$number;$last=$number;$text.=$line;
        }
        if ($first!==null) $parts[]=['label'=>$label.' rows '.$first.'–'.$last,'text'=>rtrim($text)];
        return $parts;
    }

    private function xml(ZipArchive $zip,string $entry,bool $required=true): ?DOMDocument
    {
        $info=$zip->statName($entry);
        if (!$info) {
            if ($required) $this->reject('The Office document is incomplete or unsupported.');
            return null;
        }
        if ($info['size']>self::XML_BYTES) $this->reject('An Office document section is too large to read safely.');
        $data=$zip->getFromName($entry);
        if ($data===false || !mb_check_encoding($data,'UTF-8') || str_contains($data,"\0")
            || preg_match('/<!\s*(?:DOCTYPE|ENTITY)/i',$data)) $this->reject('The Office document contains unsupported XML.');
        $doc=new DOMDocument();
        if (!$doc->loadXML($data,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING)) $this->reject('The Office document XML is invalid.');
        return $doc;
    }

    private function office(string $path,string $extension): array
    {
        if (!class_exists(ZipArchive::class)) $this->reject('Office file extraction requires the PHP zip extension. Ask the administrator to enable it.');
        $zip=new ZipArchive();
        if ($zip->open($path,ZipArchive::RDONLY)!==true) $this->reject('The uploaded Office file is not a valid document.');
        try {
            if ($zip->numFiles>2000) $this->reject('The Office archive contains too many entries.');
            if ($extension==='xlsx') return $this->xlsx($zip);
            $doc=$this->xml($zip,'word/document.xml');$content=[];$number=0;$table=0;
            $textOf=static function(DOMElement $node): string {
                $text='';foreach($node->getElementsByTagNameNS('*','t') as $t)$text.=$t->textContent;
                return $text;
            };
            $walk=function(DOMElement $node)use(&$walk,&$content,&$number,&$table,$textOf):void{
                if($node->localName==='p'){
                    $text=$textOf($node);if(trim($text)!=='')$content[]=sprintf('[Paragraph %d] %s',++$number,$text);
                    return;
                }
                if($node->localName==='tbl'){
                    ++$table;$row=0;
                    foreach($node->childNodes as $r){
                        if(!$r instanceof DOMElement||$r->localName!=='tr')continue;
                        $cells=[];foreach($r->childNodes as $c)if($c instanceof DOMElement&&$c->localName==='tc')$cells[]=$textOf($c);
                        $content[]='[Table '.$table.' row '.(++$row).'] '.json_encode($cells,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
                    }
                    return;
                }
                foreach($node->childNodes as $child)if($child instanceof DOMElement)$walk($child);
            };
            $walk($doc->documentElement);
            return $this->chunkText(implode("\n",$content),'Word main document (paragraphs and table rows)');
        } finally { $zip->close(); }
    }

    private function xlsx(ZipArchive $zip): array
    {
        $workbook=$this->xml($zip,'xl/workbook.xml');
        $relations=$this->xml($zip,'xl/_rels/workbook.xml.rels');
        $targets=[];
        foreach ($relations->getElementsByTagNameNS('*','Relationship') as $rel) {
            $target=ltrim($rel->getAttribute('Target'),'/');
            if (!str_starts_with($target,'xl/')) $target='xl/'.$target;
            if ($rel->getAttribute('TargetMode')!=='External' && preg_match('~^xl/worksheets/[A-Za-z0-9_-]+\.xml$~D',$target)) {
                $targets[$rel->getAttribute('Id')]=$target;
            }
        }
        $shared=$this->xml($zip,'xl/sharedStrings.xml',false);$strings=[];
        if ($shared) foreach ($shared->getElementsByTagNameNS('*','si') as $si) {
            $value='';foreach ($si->getElementsByTagNameNS('*','t') as $t) $value.=$t->textContent;
            $strings[]=$value;
            if (count($strings)>100000) $this->reject('Too many shared spreadsheet strings.');
        }
        $styles=$this->xml($zip,'xl/styles.xml',false);$dateStyles=[];$custom=[];
        if ($styles) {
            foreach ($styles->getElementsByTagNameNS('*','numFmt') as $fmt) $custom[(int)$fmt->getAttribute('numFmtId')]=$fmt->getAttribute('formatCode');
            $xfs=$styles->getElementsByTagNameNS('*','cellXfs')->item(0);
            if ($xfs) foreach ($xfs->getElementsByTagNameNS('*','xf') as $index=>$xf) {
                $fmt=(int)$xf->getAttribute('numFmtId');
                $format=preg_replace('/"[^"]*"|\\\\.|\[[^\]]*\]/','',$custom[$fmt]??'');
                if (in_array($fmt,[14,15,16,17,22],true)||preg_match('/[yd]/i',$format??'')) $dateStyles[$index]=true;
            }
        }
        $date1904=in_array($workbook->getElementsByTagNameNS('*','workbookPr')->item(0)?->getAttribute('date1904'),['1','true'],true);
        $parts=[];$count=0;$bytes=0;
        foreach ($workbook->getElementsByTagNameNS('*','sheet') as $sheet) {
            $relation=$sheet->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships','id') ?: $sheet->getAttribute('r:id');
            if (!isset($targets[$relation])) $this->reject('The workbook contains an unsupported or external worksheet. Save it as a standard Excel .xlsx file.');
            $doc=$this->xml($zip,$targets[$relation]);$rows=[];$sequence=0;
            foreach ($doc->getElementsByTagNameNS('*','row') as $r) {
                ++$sequence;
                $number=(int)$r->getAttribute('r') ?: $sequence;
                $row=[];
                foreach ($r->getElementsByTagNameNS('*','c') as $cell) {
                    if (++$bytes>100000) $this->reject('The workbook has too many cells. Split it into smaller files.');
                    $reference=$cell->getAttribute('r');
                    if (!preg_match('/^([A-Z]{1,3})[1-9][0-9]*$/D',$reference,$match)) $this->reject('The workbook has an invalid cell reference.');
                    $type=$cell->getAttribute('t');
                    $value=$cell->getElementsByTagNameNS('*','v')->item(0)?->textContent;
                    $formula=$cell->getElementsByTagNameNS('*','f')->length>0;
                    if ($type==='s') {
                        if ($value===null||!ctype_digit($value)||!array_key_exists((int)$value,$strings)) $this->reject('A shared spreadsheet value is missing.');
                        $value=$strings[(int)$value];
                    } elseif ($type==='inlineStr') {
                        $value='';foreach ($cell->getElementsByTagNameNS('*','t') as $t)$value.=$t->textContent;
                    } elseif ($type==='b') $value=$value==='1'?'true':'false';
                    elseif ($value!==null&&isset($dateStyles[(int)$cell->getAttribute('s')])&&is_numeric($value)) {
                        $numberValue=(float)$value;
                        if ($numberValue>=0&&$numberValue<=2958465&&($date1904||floor($numberValue)!==60.0)) {
                            $day=(int)floor($numberValue);$seconds=(int)round(($numberValue-$day)*86400);
                            $base=new \DateTimeImmutable($date1904?'1904-01-01':'1899-12-31',new \DateTimeZone('UTC'));
                            if (!$date1904&&$day>=60) $day--;
                            $date=$base->modify('+'.$day.' days')->modify('+'.$seconds.' seconds');
                            $value=$date->format($seconds?'Y-m-d H:i:s':'Y-m-d');
                        } else $value.=' [Excel date serial; review]';
                    }
                    if ($formula) $value=$value===null?'[Formula has no cached value; review]':$value.' [cached formula value]';
                    if ($value!==null&&$value!=='') $row[$match[1]]=$value;
                }
                if (!$row) continue;
                if (++$count>self::MAX_ROWS||count($row)>100) $this->reject('Maximum 1,000 non-empty rows and 100 populated columns per upload.');
                $rows[]=[$number,json_encode($row,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR)];
            }
            array_push($parts,...$this->packRows($rows,'Sheet '.$sheet->getAttribute('name'),true));
            if (array_sum(array_map(fn($p)=>strlen($p['text']),$parts))>self::MAX_BYTES) $this->reject('Workbook text exceeds the extraction limit. Split into smaller files.');
        }
        return $parts;
    }

    private function executable(string $name): string
    {
        $binary=(new ExecutableFinder())->find($name);
        if (!$binary||!function_exists('proc_open')) {
            $this->reject('This server needs '.$name.' installed on its PATH for PDF/image extraction. Convert the file to text until the administrator enables it.');
        }
        return $binary;
    }

    private function run(array $arguments,int $seconds=15): string
    {
        $process=new Process($arguments,null,['LC_ALL'=>'C']);$process->setTimeout($seconds);$output='';
        try {
            $process->run(function($type,$buffer)use(&$output){
                if ($type===Process::OUT) $output.=$buffer;
                if (strlen($output)>self::MAX_BYTES*2) $this->reject('Extracted document exceeds the text limit.');
            });
        } catch (ValidationException $e) { throw $e; }
        catch (\Throwable) { $this->reject('Document extraction timed out or the file could not be processed. Try a smaller, readable file.'); }
        finally { if ($process->isRunning()) $process->stop(0); }
        if (!$process->isSuccessful()) $this->reject('The document is unreadable, encrypted, damaged or unsupported.');
        return $output;
    }

    private function pdf(string $path): array
    {
        if (file_get_contents($path,false,null,0,5)!=='%PDF-') $this->reject('The uploaded PDF has an invalid file signature.');
        $info=$this->run([$this->executable('pdfinfo'),$path],8);
        if (!preg_match('/^Pages:\s+(\d+)/m',$info,$match)||($pages=(int)$match[1])<1||$pages>self::MAX_PAGES) {
            $this->reject('PDF must contain between 1 and 30 readable pages. Split longer PDFs.');
        }
        $raw=$this->run([$this->executable('pdftotext'),'-layout','-enc','UTF-8',$path,'-']);
        $pageText=explode("\f",$raw);$parts=[];$empty=[];$ocrDeadline=microtime(true)+25;
        for($page=1;$page<=$pages;$page++){
            $text=trim($pageText[$page-1]??'');
            if ($text==='') $empty[]=$page;
            else array_push($parts,...$this->chunkText($this->utf8($text),'PDF page '.$page));
        }
        if ($empty) {
            if (count($empty)>5) $this->reject('This PDF has more than five image-only/empty pages. Split scans into smaller files for OCR.');
            $dir=sys_get_temp_dir().DIRECTORY_SEPARATOR.'erp-doc-'.bin2hex(random_bytes(12));
            if (!mkdir($dir,0700)) $this->reject('Unable to create temporary OCR storage.');
            try {
                foreach ($empty as $page) {
                    if(microtime(true)>$ocrDeadline)$this->reject('OCR could not finish safely. Split scanned pages into separate smaller PDFs.');
                    $prefix=$dir.DIRECTORY_SEPARATOR.'page-'.$page;
                    $this->run([$this->executable('pdftoppm'),'-f',(string)$page,'-l',(string)$page,'-r','200','-scale-to','2400','-singlefile','-png',$path,$prefix],10);
                    $scan=$prefix.'.png';
                    if (!is_file($scan)) $this->reject('A scanned PDF page could not be read.');
                    $text=trim($this->ocr($scan));
                    if ($text==='') $parts[]=['label'=>'PDF page '.$page,'text'=>'[No readable text on this page]'];
                    else array_push($parts,...$this->chunkText($this->utf8($text),'PDF OCR page '.$page));
                }
            } finally {
                foreach (glob($dir.DIRECTORY_SEPARATOR.'*')?:[] as $temporary) @unlink($temporary);
                @rmdir($dir);
            }
        }
        if (!$parts || !array_filter($parts,fn($p)=>$p['text']!=='[No readable text on this page]')) $this->reject('No readable PDF text. Try a clearer scan.');
        return $parts;
    }

    private function image(string $path,string $extension): array
    {
        $info=@getimagesize($path);
        $mime=match($extension){'jpg','jpeg'=>'image/jpeg','png'=>'image/png','webp'=>'image/webp'};
        if (!$info||($info['mime']??null)!==$mime||$info[0]<1||$info[1]<1||$info[0]*$info[1]>20000000) {
            $this->reject('Invalid or oversized image. Use JPG, PNG or WebP under 20 megapixels.');
        }
        return $this->chunkText($this->utf8(trim($this->ocr($path))),'Image OCR (review extracted text)');
    }

    private function ocr(string $path): string
    {
        $binary=$this->executable('tesseract');
        $languages=$this->run([$binary,'--list-langs'],5);
        $language=preg_match('/^urd$/m',$languages)?'eng+urd':'eng';
        return $this->run([$binary,$path,'stdout','-l',$language],12);
    }
}
