<?php
namespace Tests\Feature\Correspondence;
use App\Services\Correspondence\PrintSnapshot;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
final class PrintSnapshotTest extends TestCase {
 private function layout():array{return ['size'=>'a4','top'=>35,'right'=>20,'bottom'=>25,'left'=>20];}
 public function test_original_bytes_survive_profile_and_content_changes():void{
  Storage::fake('local');$pdf="%PDF-1.7\nsample bytes";
  $id=PrintSnapshot::save(3,$pdf,$this->layout(),'<p>Original</p>');
  $layout=$this->layout();$layout['top']=55;
  $next=PrintSnapshot::save(3,"%PDF-1.7\nnew bytes",$layout,'<p>Edited</p>');
  $this->assertNotSame($id,$next);$this->assertSame($pdf,PrintSnapshot::read(3,$id));
  $this->assertSame("%PDF-1.7\nnew bytes",PrintSnapshot::read(3,$next));
 }
 public function test_cross_project_snapshot_is_not_available():void{
  Storage::fake('local');$id=PrintSnapshot::save(3,"%PDF-1.7\nsample",$this->layout(),'<p>Original</p>');
  $this->expectException(\RuntimeException::class);PrintSnapshot::read(2,$id);
 }
 public function test_tampered_snapshot_is_rejected():void{
  Storage::fake('local');$id=PrintSnapshot::save(3,"%PDF-1.7\nsample",$this->layout(),'<p>Original</p>');
  Storage::disk('local')->put("correspondence/3/$id/document.pdf","%PDF-1.7\nchanged");
  $this->expectException(\RuntimeException::class);PrintSnapshot::read(3,$id);
 }
 public function test_invalid_snapshot_identifier_rejected():void{
  Storage::fake('local');$this->expectException(\InvalidArgumentException::class);PrintSnapshot::read(3,'../public');
 }
}
