<?php

namespace Tests\Feature;

use App\Models\Dealer;
use App\Services\Numbering\ProjectDocumentSequence;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class ProjectDocumentSequenceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        self::assertSame(':memory:',DB::connection()->getDatabaseName());
        Schema::dropAllTables();
        foreach ([
            'stock_entries'=>['slip_no'], 'stock_bills'=>['bill_no'],
            'bookings'=>['draft_number','final_booking_number'], 'sites'=>['site_code'],
            'dealers'=>[],
        ] as $table=>$columns) {
            Schema::create($table,function (Blueprint $t) use ($columns) {
                $t->id(); $t->unsignedBigInteger('project_id');
                foreach ($columns as $column) $t->string($column)->nullable()->unique();
            });
        }
        (require database_path('migrations/2026_12_24_110000_create_project_document_sequences.php'))->up();
    }

    public function test_new_project_uses_one_for_every_series_while_historical_numbers_remain_unchanged(): void
    {
        DB::table('stock_entries')->insert(['project_id'=>8,'slip_no'=>'99']);
        DB::table('stock_bills')->insert(['project_id'=>8,'bill_no'=>'B-00018']);
        DB::table('bookings')->insert(['project_id'=>8,'draft_number'=>'DRF-8-00000262','final_booking_number'=>'BK-8-00000262']);
        DB::table('sites')->insert(['project_id'=>8,'site_code'=>'SITE-8-000009']);
        DB::table('dealers')->insert(['id'=>7,'project_id'=>8]);

        $allocator=app(ProjectDocumentSequence::class);
        foreach ([
            'booking'=>['DRF-9-00000001','DRF-8-00000263'],
            'dealer'=>['DLR-9-0000001','DLR-8-0000008'],
            'stock_bill'=>['B-9-00001','B-8-00019'],
            'stock_slip'=>['S-9-01','S-8-100'],
            'site'=>['SITE-9-000001','SITE-8-000010'],
        ] as $kind=>[$fresh,$existing]) {
            self::assertSame($fresh,$allocator->preview(9,$kind));
            self::assertSame($existing,$allocator->preview(8,$kind));
            self::assertSame($fresh,DB::transaction(fn()=>$allocator->next(9,$kind)));
            self::assertSame($existing,DB::transaction(fn()=>$allocator->next(8,$kind)));
        }
        self::assertSame('99',DB::table('stock_entries')->value('slip_no'));
        self::assertSame('B-00018',DB::table('stock_bills')->value('bill_no'));
        self::assertSame('BK-8-00000262',DB::table('bookings')->value('final_booking_number'));
        self::assertSame('SITE-8-000009',DB::table('sites')->value('site_code'));
        self::assertSame('DLR-0000007',Dealer::firstOrFail()->code);
    }

    public function test_preview_is_read_only_rollback_preserves_number_and_project_counters_never_interfere(): void
    {
        $allocator=app(ProjectDocumentSequence::class);
        self::assertSame('S-4-01',$allocator->preview(4,'stock_slip'));
        self::assertSame(0,DB::table('project_document_sequences')->count());
        DB::beginTransaction();
        self::assertSame('S-4-01',$allocator->next(4,'stock_slip'));
        DB::rollBack();
        self::assertSame('S-4-01',DB::transaction(fn()=>$allocator->next(4,'stock_slip')));
        self::assertSame('S-5-01',DB::transaction(fn()=>$allocator->next(5,'stock_slip')));
        self::assertSame('S-4-02',DB::transaction(fn()=>$allocator->next(4,'stock_slip')));
        self::assertSame('B-4-00001',DB::transaction(fn()=>$allocator->next(4,'stock_bill')));
        $this->expectException(\LogicException::class);
        $allocator->next(4,'stock_bill');
    }
}
