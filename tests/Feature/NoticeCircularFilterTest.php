<?php
namespace Tests\Feature;

use App\Services\Correspondence\{NoticeBalanceCalculator,NoticeFinancialAudience,NoticeBlockMap};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
use Tests\TestCase;

final class NoticeCircularFilterTest extends TestCase
{
    public function test_upcoming_windows_include_boundary_exclude_today_and_apply_advance():void
    {
        $schedule=[
            ['id'=>1,'due_date'=>'2026-12-02','amount'=>'100.00'],
            ['id'=>2,'due_date'=>'2026-12-09','amount'=>'100.00'],
            ['id'=>3,'due_date'=>'2026-12-12','amount'=>'100.00'],
            ['id'=>4,'due_date'=>'2026-12-13','amount'=>'100.00'],
        ];
        $receipts=[['id'=>1,'amount'=>'150.00','effective_date'=>'2026-12-01','state'=>'verified']];
        $c=new NoticeBalanceCalculator;
        $seven=$c->calculate('400.00',$schedule,$receipts,[],'2026-12-02',7);
        $ten=$c->calculate('400.00',$schedule,$receipts,[],'2026-12-02',10);
        $eleven=$c->calculate('400.00',$schedule,$receipts,[],'2026-12-02',11);
        $this->assertSame(5000,$seven['upcoming_cents']);
        $this->assertSame(15000,$ten['upcoming_cents']);
        $this->assertSame(25000,$eleven['upcoming_cents']);
        $this->assertSame('2026-12-09',$seven['next_unpaid_date']);
        $this->assertSame(0,$seven['short_cents']);
        $this->assertTrue(NoticeFinancialAudience::matches($seven+['evidence_status'=>'Verified'],['mode'=>'upcoming']));
        $this->assertFalse(NoticeFinancialAudience::matches(['evidence_status'=>'Review required','upcoming_cents'=>100],['mode'=>'upcoming']));
        $this->assertFalse(NoticeFinancialAudience::matches(['evidence_status'=>'Verified','upcoming_cents'=>0],['mode'=>'upcoming']));
    }
    public function test_block_map_excludes_foreign_archived_and_invalid_plot_ids():void
    {
        $this->assertSame('sqlite',DB::connection()->getDriverName());
        $this->assertSame(':memory:',DB::connection()->getDatabaseName());
        Schema::create('plots',function(Blueprint $t){$t->id();$t->unsignedInteger('project_id');$t->softDeletes();});
        DB::table('plots')->insert([
            ['id'=>1,'project_id'=>3,'deleted_at'=>null],
            ['id'=>2,'project_id'=>4,'deleted_at'=>null],
            ['id'=>3,'project_id'=>3,'deleted_at'=>'2026-12-01 00:00:00'],
        ]);
        config(['correspondence.block_map'=>[3=>[1=>' A ',2=>'B',3=>'C',99=>'X',0=>'Invalid']]]);
        $this->assertSame([1=>'A'],NoticeBlockMap::read(3));
        $this->assertSame([],NoticeBlockMap::read(4));
    }
}
