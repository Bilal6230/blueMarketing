<?php

namespace Tests\Feature;

use App\Services\Assistant\AssistantDocumentExtractor;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\ExecutableFinder;
use Tests\TestCase;
use ZipArchive;

final class AssistantDocumentExtractorTest extends TestCase
{
    private array $paths=[];
    protected function tearDown(): void
    {
        foreach ($this->paths as $path) @unlink($path);
        parent::tearDown();
    }

    private function zip(string $name,array $entries): UploadedFile
    {
        if (!class_exists(ZipArchive::class)) self::markTestSkipped('PHP zip unavailable');
        $path=tempnam(sys_get_temp_dir(),'assistant-test-');$this->paths[]=$path;
        $zip=new ZipArchive();$zip->open($path,ZipArchive::CREATE|ZipArchive::OVERWRITE);
        foreach ($entries as $filename=>$data) $zip->addFromString($filename,$data);
        $zip->close();
        return new UploadedFile($path,$name,null,null,true);
    }

    public function test_csv_preserves_rows_exact_values_and_multiple_parts(): void
    {
        $data="Name,Phone,Amount,Note\n\"Ali, Khan\",03001234567,1234.56,\"Line 1\nLine 2\"\n";
        for ($i=1;$i<90;$i++) $data.="User $i,000$i,42.00,".str_repeat('x',100)."\n";
        $parsed=app(AssistantDocumentExtractor::class)->extract(UploadedFile::fake()->createWithContent('customers.csv',$data));
        self::assertGreaterThan(1,count($parsed['parts']));
        self::assertStringContainsString('03001234567',$parsed['parts'][0]['text']);
        self::assertStringContainsString('1234.56',$parsed['parts'][0]['text']);
        self::assertStringContainsString('Ali, Khan',$parsed['parts'][0]['text']);
        self::assertStringContainsString('Line 1\\nLine 2',$parsed['parts'][0]['text']);
        self::assertStringContainsString('[Row 2]',$parsed['parts'][0]['text']);
        foreach($parsed['parts'] as $part){
            self::assertLessThanOrEqual(AssistantDocumentExtractor::PART_BYTES,strlen($part['text']));
            self::assertStringContainsString('First non-empty row',$part['text']);
        }
    }

    public function test_docx_xlsx_text_and_cached_formula_are_read_without_execution(): void
    {
        $xlsx=$this->zip('records.xlsx',[
            'xl/workbook.xml'=>'<workbook xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Customers" sheetId="1" r:id="rId1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels'=>'<Relationships><Relationship Id="rId1" Target="worksheets/sheet1.xml"/></Relationships>',
            'xl/sharedStrings.xml'=>'<sst><si><t>Name</t></si><si><t>Phone</t></si><si><t>Ali Khan</t></si><si><t>03001234567</t></si></sst>',
            'xl/styles.xml'=>'<styleSheet><cellXfs><xf numFmtId="0"/><xf numFmtId="14"/></cellXfs></styleSheet>',
            'xl/worksheets/sheet1.xml'=>'<worksheet><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c></row><row r="2"><c r="A2" t="s"><v>2</v></c><c r="B2" t="s"><v>3</v></c><c r="C2" s="1"><v>45292</v></c><c r="D2"><f>1+1</f><v>2</v></c></row></sheetData></worksheet>',
        ]);
        $result=app(AssistantDocumentExtractor::class)->extract($xlsx);
        self::assertStringContainsString('Sheet Customers',$result['parts'][0]['label']);
        self::assertStringContainsString('"B":"03001234567"',$result['parts'][0]['text']);
        self::assertStringContainsString('"C":"2024-01-01"',$result['parts'][0]['text']);
        self::assertStringContainsString('"D":"2 [cached formula value]"',$result['parts'][0]['text']);
        $docx=$this->zip('memo.docx',['word/document.xml'=>'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>QA title</w:t></w:r></w:p><w:tbl><w:tr><w:tc><w:p><w:r><w:t>1234.56 PKR</w:t></w:r></w:p></w:tc></w:tr></w:tbl></w:body></w:document>']);
        $word=app(AssistantDocumentExtractor::class)->extract($docx);
        self::assertStringContainsString('QA title',$word['parts'][0]['text']);
        self::assertStringContainsString('1234.56 PKR',$word['parts'][0]['text']);
        $utf16="\xFF\xFE".mb_convert_encoding('Roman Urdu: 123','UTF-16LE','UTF-8');
        $text=app(AssistantDocumentExtractor::class)->extract(UploadedFile::fake()->createWithContent('notes.txt',$utf16));
        self::assertStringContainsString('Roman Urdu: 123',$text['parts'][0]['text']);
    }

    public function test_unsupported_and_hostile_documents_fail_closed(): void
    {
        $files=[
            UploadedFile::fake()->createWithContent('script.php','<?php exit;'),
            UploadedFile::fake()->createWithContent('binary.txt',"ABC\x00DEF"),
            UploadedFile::fake()->createWithContent('bad.json','{"broken":'),
            UploadedFile::fake()->createWithContent('fake.pdf','not a PDF'),
            UploadedFile::fake()->createWithContent('long.txt',str_repeat('x',120001)),
        ];
        if(class_exists(ZipArchive::class)) $files[]=$this->zip('hostile.docx',['word/document.xml'=>'<!DOCTYPE x [<!ENTITY y SYSTEM "file:///etc/passwd">]><x>&y;</x>']);
        foreach($files as $file){
            try {app(AssistantDocumentExtractor::class)->extract($file);self::fail('Unsafe document accepted.');}
            catch (ValidationException $error) {self::assertArrayHasKey('document',$error->errors());}
        }
    }

    /** Only run actual PDF integration where the server tools are installed. */
    public function test_pdf_readable_text_extraction(): void
    {
        $finder=new ExecutableFinder();
        if (!$finder->find('pdfinfo')||!$finder->find('pdftotext')||!function_exists('proc_open')) self::markTestSkipped('PDF extraction tools unavailable');
        $stream="BT /F1 18 Tf 50 750 Td (Customer Invoice 1234.56) Tj ET";
        $objects=[
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
            '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream",
        ];
        $pdf="%PDF-1.4\n";$offsets=[];
        foreach($objects as $i=>$object){$offsets[]=strlen($pdf);$pdf.=($i+1)." 0 obj\n".$object."\nendobj\n";}
        $xref=strlen($pdf);$pdf.="xref\n0 6\n0000000000 65535 f \n";
        foreach($offsets as $offset)$pdf.=sprintf("%010d 00000 n \n",$offset);
        $pdf.="trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
        $out=app(AssistantDocumentExtractor::class)->extract(UploadedFile::fake()->createWithContent('invoice.pdf',$pdf));
        self::assertStringContainsString('Customer Invoice 1234.56',$out['parts'][0]['text']);
    }
    public function test_image_ocr_uses_local_tool_without_provider(): void
    {
        if (!function_exists('imagecreatetruecolor') || !(new ExecutableFinder())->find('tesseract') || !function_exists('proc_open')) {
            self::markTestSkipped('Local OCR tools unavailable');
        }
        $path=tempnam(sys_get_temp_dir(),'assistant-image-');$this->paths[]=$path;
        $image=imagecreatetruecolor(170,45);
        imagefill($image,0,0,imagecolorallocate($image,255,255,255));
        imagestring($image,5,8,12,'INVOICE 123456',imagecolorallocate($image,0,0,0));
        $scaled=imagescale($image,680,180,IMG_NEAREST_NEIGHBOUR);
        imagepng($scaled,$path);
        $out=app(AssistantDocumentExtractor::class)->extract(new UploadedFile($path,'invoice.png',null,null,true));
        self::assertStringContainsString('123456',$out['parts'][0]['text']);
    }

    public function test_scanned_pdf_uses_private_page_ocr_when_tools_exist(): void
    {
        $finder=new ExecutableFinder();
        foreach(['pdfinfo','pdftotext','pdftoppm','tesseract'] as $tool)if(!$finder->find($tool))self::markTestSkipped('Scanned PDF OCR tools unavailable');
        if (!function_exists('imagecreatetruecolor') || !function_exists('proc_open')) self::markTestSkipped('GD/process unavailable');
        $fonts=['/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf','/usr/share/fonts/truetype/liberation2/LiberationSans-Regular.ttf','C:/Windows/Fonts/arial.ttf'];
        $font=collect($fonts)->first(fn($p)=>is_file($p));
        if(!$font||!function_exists('imagettftext'))self::markTestSkipped('A clean OCR test font is unavailable');
        $image=imagecreatetruecolor(1200,300);
        imagefill($image,0,0,imagecolorallocate($image,255,255,255));
        imagettftext($image,64,0,40,190,imagecolorallocate($image,0,0,0),$font,'INVOICE 987654');
        ob_start();imagejpeg($image,null,98);$jpeg=ob_get_clean();
        $stream="q 510 0 0 135 50 600 cm /Im1 Do Q";
        $objects=[
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /XObject << /Im1 4 0 R >> >> /Contents 5 0 R >>',
            '<< /Type /XObject /Subtype /Image /Width 1200 /Height 300 /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '.strlen($jpeg)." >>\nstream\n".$jpeg."\nendstream",
            '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream",
        ];
        $pdf="%PDF-1.4\n";$offsets=[];
        foreach($objects as $i=>$object){$offsets[]=strlen($pdf);$pdf.=($i+1)." 0 obj\n".$object."\nendobj\n";}
        $xref=strlen($pdf);$pdf.="xref\n0 6\n0000000000 65535 f \n";
        foreach($offsets as $offset)$pdf.=sprintf("%010d 00000 n \n",$offset);
        $pdf.="trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n".$xref."\n%%EOF\n";
        $out=app(AssistantDocumentExtractor::class)->extract(UploadedFile::fake()->createWithContent('scan.pdf',$pdf));
        self::assertStringContainsString('PDF OCR page 1',$out['parts'][0]['label']);
        self::assertStringContainsString('987654',$out['parts'][0]['text']);
    }

}
