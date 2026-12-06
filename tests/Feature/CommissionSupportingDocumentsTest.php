<?php
namespace Tests\Feature;

use App\Services\Finance\CommissionSupportingDocuments;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB,Schema,Storage};
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class CommissionSupportingDocumentsTest extends TestCase
{
    protected function setUp():void
    {
        parent::setUp();
        config()->set('database.default','sqlite');
        config()->set('database.connections.sqlite.database',':memory:');
        DB::purge('sqlite');DB::setDefaultConnection('sqlite');
        Schema::create('commision_vouchers',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->string('status');$t->softDeletes();
        });
        (require database_path('migrations/2026_12_06_200000_add_supporting_documents_to_commision_vouchers.php'))->up();
        DB::table('commision_vouchers')->insert([
            ['id'=>1,'project_id'=>1,'status'=>'draft'],
            ['id'=>2,'project_id'=>2,'status'=>'draft'],
        ]);
        Storage::fake('local');
    }

    private function pdf(string $name):UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name,"%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n");
    }

    public function test_private_documents_append_and_remain_available_after_approval():void
    {
        $service=app(CommissionSupportingDocuments::class);
        self::assertNull($service->stage(1,null));
        $first=$service->stage(1,$this->pdf('agreement.pdf'));
        $second=$service->stage(1,$this->pdf('calculation.pdf'));
        DB::transaction(fn()=>$service->append(1,1,$first));
        DB::transaction(fn()=>$service->append(1,1,$second));
        $docs=$service->list(DB::table('commision_vouchers')->find(1));
        self::assertSame([$first['id'],$second['id']],array_column($docs,'id'));
        Storage::disk('local')->assertExists([$first['path'],$second['path']]);
        DB::table('commision_vouchers')->where('id',1)->update(['status'=>'approved']);
        self::assertSame(200,$service->download(1,1,$first['id'])->getStatusCode());
        foreach([[2,1],[1,2]] as [$project,$voucher]){
            try{$service->download($project,$voucher,$first['id']);self::fail('Foreign document exposed');}
            catch(HttpException $e){self::assertSame(404,$e->getStatusCode());}
        }
        try{DB::transaction(fn()=>$service->append(1,1,$first));self::fail('Posted evidence changed');}
        catch(HttpException $e){self::assertSame(409,$e->getStatusCode());}
        self::assertCount(2,$service->list(DB::table('commision_vouchers')->find(1)));
    }

    public function test_rollback_and_cleanup_leave_existing_evidence_unchanged():void
    {
        $service=app(CommissionSupportingDocuments::class);
        $first=$service->stage(1,$this->pdf('original.pdf'));
        DB::transaction(fn()=>$service->append(1,1,$first));
        $next=$service->stage(1,$this->pdf('failed.pdf'));
        try{
            DB::transaction(function()use($service,$next){
                $service->append(1,1,$next);
                throw new \DomainException('Simulated voucher failure');
            });
            self::fail('Expected rollback');
        }catch(\DomainException $e){$service->discard($next);}
        Storage::disk('local')->assertMissing($next['path']);
        Storage::disk('local')->assertExists($first['path']);
        self::assertSame([$first['id']],array_column($service->list(DB::table('commision_vouchers')->find(1)),'id'));
    }

    public function test_invalid_and_oversize_uploads_are_rejected():void
    {
        $service=app(CommissionSupportingDocuments::class);
        foreach([UploadedFile::fake()->createWithContent('bad.txt','plain text'),
            $this->pdf('large.pdf')->size(10241)] as $file){
            try{$service->stage(1,$file);self::fail('Invalid file accepted');}
            catch(ValidationException $e){self::assertArrayHasKey('attachment',$e->errors());}
        }
        self::assertSame([],Storage::disk('local')->allFiles());
    }
}
