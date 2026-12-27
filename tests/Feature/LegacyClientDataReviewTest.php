<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

final class LegacyClientDataReviewTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('projects', function (Blueprint $t) {
            $t->id(); $t->json('financial_account_mappings')->nullable();
        });
        Schema::create('bookings', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('customer_id');
            $t->unsignedBigInteger('plot_id'); $t->string('status')->default('active');
            $t->string('cancel_status')->default('1'); $t->timestamp('cancel_posted_at')->nullable();
            $t->string('lifecycle_status')->nullable(); $t->softDeletes();
        });
        foreach (['head_accountings', 'subhead_accountings'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id(); $t->string('name'); $t->boolean('is_active')->default(true);
            });
        }
        Schema::create('project_head_subheads', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('head_accounting_id');
            $t->unsignedBigInteger('subhead_accounting_id'); $t->unsignedBigInteger('customer_id')->nullable();
            $t->unsignedBigInteger('plot_id')->nullable(); $t->softDeletes();
        });
        Schema::create('sites', function (Blueprint $t) {
            $t->id(); $t->unsignedBigInteger('project_id'); $t->boolean('is_active')->default(true);
        });
        Schema::create('labours', function (Blueprint $t) {
            $t->id(); $t->json('project_assignments')->nullable(); $t->string('status')->default('active'); $t->softDeletes();
        });
        foreach (['labour_attendances', 'labour_ledgers'] as $table) {
            Schema::create($table, function (Blueprint $t) {
                $t->id(); $t->unsignedBigInteger('project_id'); $t->unsignedBigInteger('labour_id');
                $t->unsignedBigInteger('site_id')->nullable();
            });
        }
        DB::table('projects')->insert([['id'=>1,'financial_account_mappings'=>json_encode(['booking.old_sale'=>1])],['id'=>2,'financial_account_mappings'=>null]]);
        DB::table('head_accountings')->insert([['id'=>10,'name'=>'Old Plot Buyers Payable'],['id'=>20,'name'=>'Receivables']]);
        DB::table('subhead_accountings')->insert(['id'=>1,'name'=>'Account']);
        DB::table('project_head_subheads')->insert([
            ['id'=>1,'project_id'=>1,'head_accounting_id'=>10,'subhead_accounting_id'=>1,'customer_id'=>null,'plot_id'=>null],
            ['id'=>2,'project_id'=>1,'head_accounting_id'=>20,'subhead_accounting_id'=>1,'customer_id'=>5,'plot_id'=>6],
            ['id'=>3,'project_id'=>1,'head_accounting_id'=>10,'subhead_accounting_id'=>1,'customer_id'=>7,'plot_id'=>8],
            ['id'=>4,'project_id'=>2,'head_accounting_id'=>20,'subhead_accounting_id'=>1,'customer_id'=>5,'plot_id'=>6],
            ['id'=>5,'project_id'=>1,'head_accounting_id'=>20,'subhead_accounting_id'=>1,'customer_id'=>9,'plot_id'=>10],
        ]);
        DB::table('bookings')->insert([
            ['id'=>1,'project_id'=>1,'customer_id'=>5,'plot_id'=>6,'cancel_status'=>'1'],
            ['id'=>2,'project_id'=>1,'customer_id'=>7,'plot_id'=>8,'cancel_status'=>'1'],
            ['id'=>3,'project_id'=>2,'customer_id'=>5,'plot_id'=>6,'cancel_status'=>'1'],
            ['id'=>4,'project_id'=>1,'customer_id'=>9,'plot_id'=>10,'cancel_status'=>'1'],
            ['id'=>5,'project_id'=>1,'customer_id'=>9,'plot_id'=>10,'cancel_status'=>'0'],
        ]);
        DB::table('sites')->insert([['id'=>1,'project_id'=>1],['id'=>2,'project_id'=>2]]);
        DB::table('labours')->insert([
            ['id'=>1,'project_assignments'=>'{"1":{"site_id":null}}'],
            ['id'=>2,'project_assignments'=>'{"1":{"site_id":1}}'],
            ['id'=>3,'project_assignments'=>'{"2":{"site_id":2}}'],
            ['id'=>4,'project_assignments'=>null],
            ['id'=>5,'project_assignments'=>'{"1":{"site_id":2}}'],
            ['id'=>6,'project_assignments'=>'{}'],
        ]);
        DB::table('labour_attendances')->insert([
            ['project_id'=>1,'labour_id'=>1,'site_id'=>1],
            ['project_id'=>2,'labour_id'=>1,'site_id'=>2],
            ['project_id'=>1,'labour_id'=>6,'site_id'=>1],
        ]);
    }

    public function test_review_is_exactly_project_scoped_and_never_mutates_evidence(): void
    {
        $tables = ['bookings','project_head_subheads','labours','labour_attendances','labour_ledgers'];
        $before = array_map(fn ($table) => DB::table($table)->get()->toJson(), $tables);
        self::assertSame(0, Artisan::call('erp:review-legacy-client-data', [
            'project'=>1,'--json'=>true,'--include-unassigned'=>true,
        ]));
        $report = json_decode(trim(Artisan::output()), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame(10, $report['expected_payable_head_id']);
        self::assertSame([1,4], array_column($report['cancelled_buyer_review'], 'booking_id'));
        self::assertSame([2], $report['cancelled_buyer_review'][0]['mapping_ids']);
        self::assertSame('CURRENT_BOOKING_SHARES_PARTY_AND_PLOT', $report['cancelled_buyer_review'][1]['reason']);
        self::assertSame([1,5,6], array_column($report['labour_site_review'], 'worker_id'));
        self::assertSame([1], $report['labour_site_review'][0]['historical_site_ids']);
        self::assertSame([4], $report['global_unassigned_worker_ids']);
        self::assertSame($before, array_map(fn ($table) => DB::table($table)->get()->toJson(), $tables));
    }

    public function test_missing_mapping_is_not_inferred_from_other_project(): void
    {
        self::assertSame(0, Artisan::call('erp:review-legacy-client-data', ['project'=>2,'--json'=>true]));
        $report = json_decode(trim(Artisan::output()), true, 512, JSON_THROW_ON_ERROR);
        self::assertNull($report['expected_payable_head_id']);
        self::assertNotEmpty($report['payable_mapping_blocker']);
        self::assertSame([3], array_column($report['cancelled_buyer_review'], 'booking_id'));
        self::assertNull($report['global_unassigned_worker_ids']);
        self::assertSame(1, Artisan::call('erp:review-legacy-client-data', ['project'=>999]));
    }
}
