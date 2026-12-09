<?php
namespace Tests\Feature;

use App\Services\Correspondence\{NoticeRequest,PrintSnapshot,NoticeDispatch};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema,Storage};
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class CorrespondenceIntegrityTest extends TestCase
{
    protected function setUp():void
    {
        parent::setUp();
        $this->assertSame('sqlite',DB::connection()->getDriverName());
        $this->assertSame(':memory:',DB::connection()->getDatabaseName());
        Schema::create('projects',function(Blueprint $t){$t->id();$t->boolean('is_active');});
        (require database_path('migrations/2026_12_02_120000_create_correspondence_letters.php'))->up();
        (require database_path('migrations/2026_12_02_160000_add_notice_identity_to_correspondence_letters.php'))->up();
        DB::table('projects')->insert([['id'=>1,'is_active'=>1],['id'=>2,'is_active'=>1]]);
        Storage::fake('local');
    }

    private function layout():array{return ['size'=>'a4','top'=>25,'right'=>20,'bottom'=>25,'left'=>20];}

    private function notice(int $project,int $booking,string $uuid,int $sequence,string $hash='original'):int
    {
        return DB::table('correspondence_letters')->insertGetId([
            'project_id'=>$project,'notice_booking_id'=>$booking,
            'notice_request_key'=>NoticeRequest::keys($uuid,[$booking])[0],
            'notice_data'=>json_encode(['request_uuid'=>$uuid,'request_hash'=>$hash,'financial'=>['plot_id'=>10]]),
            'category'=>'General Circular','recipient'=>'Fixture','subject'=>'Original',
            'issue_date'=>'2026-12-02','body_html'=>'<p>Original '.$booking.'</p>',
            'layout'=>json_encode($this->layout()),'events'=>'[]',
            'serial'=>'NTC-2026-'.str_pad((string)$sequence,4,'0',STR_PAD_LEFT),
            'serial_year'=>2026,'serial_sequence'=>$sequence,'status'=>'Generated','created_by'=>42,'updated_by'=>42,
        ]);
    }

    public function test_replay_returns_original_records_in_recipient_order():void
    {
        $uuid='fixture-batch';
        $a=$this->notice(1,10,$uuid,1);$b=$this->notice(1,20,$uuid,2);
        $result=DB::transaction(function()use($uuid){
            NoticeRequest::lockSequence();
            return NoticeRequest::replay(1,$uuid,[20,10],'original');
        });
        $this->assertSame([$b,$a],array_column($result,'id'));
        $this->assertSame('<p>Original 20</p>',$result[0]['html']);
        $this->assertSame(2,DB::table('correspondence_letters')->count());
        $this->assertNull(NoticeRequest::replay(2,$uuid,[20,10],'original'));
    }

    public function test_changed_payload_partial_and_disjoint_batches_conflict():void
    {
        $uuid='fixture-batch';$this->notice(1,10,$uuid,1);$this->notice(1,20,$uuid,2);
        foreach([[[10,20],'changed'],[[10],'original'],[[30,40],'original'],[[10,30],'original']] as [$ids,$hash]){
            try{NoticeRequest::replay(1,$uuid,$ids,$hash);$this->fail('Conflicting replay accepted');}
            catch(HttpExceptionInterface $e){$this->assertSame(409,$e->getStatusCode());}
        }
        $this->assertSame(2,DB::table('correspondence_letters')->count());
    }

    public function test_notice_categories_preserve_financial_mode_and_replay_identity():void
    {
        $this->assertSame('Payment Notice', NoticeRequest::category('all', null));
        $this->assertSame('General Circular', NoticeRequest::category('general', null));
        foreach (['all','upcoming'] as $mode) {
            foreach (NoticeRequest::FINANCIAL_CATEGORIES as $category) {
                $this->assertSame($category, NoticeRequest::category($mode, $category));
            }
        }
        foreach ([['general','First Notice'],['general','Payment Notice'],['general','Final Warning'],['all','General Circular'],['all','Unknown']] as [$mode,$category]) {
            try { NoticeRequest::category($mode,$category); $this->fail('Invalid category accepted'); }
            catch (\Illuminate\Validation\ValidationException $e) { $this->assertArrayHasKey('category',$e->errors()); }
        }
        $args = [1,'all',[10],'<p>Original</p>','Subject',null];
        $old = hash('sha256',json_encode($args,JSON_THROW_ON_ERROR));
        $this->assertSame($old,NoticeRequest::payloadHash(...[...$args,'Payment Notice']));
        $first = NoticeRequest::payloadHash(...[...$args,'First Notice']);
        $final = NoticeRequest::payloadHash(...[...$args,'Final Warning']);
        $this->assertNotSame($first,$final);
        $this->assertNotSame($old,$first);
        $this->notice(1,10,'category-batch',1,$first);
        $this->assertNotNull(NoticeRequest::replay(1,'category-batch',[10],$first));
        try { NoticeRequest::replay(1,'category-batch',[10],$final); $this->fail('Category replay conflict accepted'); }
        catch (HttpExceptionInterface $e) { $this->assertSame(409,$e->getStatusCode()); }
        $this->assertSame(1,DB::table('correspondence_letters')->count());
    }

    public function test_sequence_is_global_and_year_specific():void
    {
        $this->notice(1,10,'a',1);$this->notice(2,20,'b',2);
        DB::transaction(function(){
            NoticeRequest::lockSequence();
            $this->assertSame(2,NoticeRequest::lastSequence(2026));
            $this->assertSame(0,NoticeRequest::lastSequence(2027));
        });
    }

    public function test_private_or_legacy_snapshot_not_a_sample():void
    {
        $pdf="%PDF-1.4\nfixture\n%%EOF";
        $private=PrintSnapshot::save(1,$pdf,$this->layout(),'Private');
        $sample=PrintSnapshot::save(1,$pdf,$this->layout(),'Sample','sample');
        $this->assertFalse(PrintSnapshot::isSample(1,$private));
        $this->assertTrue(PrintSnapshot::isSample(1,$sample));
        $this->assertFalse(PrintSnapshot::isSample(2,$sample));
        $path="correspondence/1/$sample/snapshot.json";
        $meta=json_decode(Storage::disk('local')->get($path),true);
        unset($meta['kind']);Storage::disk('local')->put($path,json_encode($meta));
        $this->assertFalse(PrintSnapshot::isSample(1,$sample));
        $this->assertSame($pdf,PrintSnapshot::read(1,$sample));
    }

    public function test_duplicate_status_request_does_not_append_event_or_change_content():void
    {
        $id=$this->notice(1,10,'a',1);
        NoticeDispatch::change(1,$id,['status'=>'Printed'],42);
        $before=DB::table('correspondence_letters')->find($id);
        try{NoticeDispatch::change(1,$id,['status'=>'Printed'],42);$this->fail('Duplicate status accepted');}
        catch(HttpExceptionInterface $e){$this->assertSame(409,$e->getStatusCode());}
        $after=DB::table('correspondence_letters')->find($id);
        $this->assertSame($before->events,$after->events);
        $this->assertSame($before->body_html,$after->body_html);
        $this->assertSame($before->notice_data,$after->notice_data);
        $this->assertSame($before->serial,$after->serial);
    }
}
