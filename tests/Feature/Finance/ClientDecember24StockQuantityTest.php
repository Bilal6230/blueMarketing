<?php

namespace Tests\Feature\Finance;

use App\Http\Controllers\StockController;
use App\Services\Dashboard\ModuleMetrics;
use App\Services\Finance\StockQuantityReport;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Schema};
use Tests\TestCase;

final class ClientDecember24StockQuantityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropAllTables();
        Schema::create('stock_items', function (Blueprint $t) {
            $t->id(); $t->string('name'); $t->string('unit'); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('stock_project_item_definitions', function (Blueprint $t) {
            $t->id(); $t->integer('project_id'); $t->integer('item_id'); $t->string('name'); $t->string('unit');
            $t->integer('default_rate_minor'); $t->boolean('is_active')->default(true); $t->softDeletes();
        });
        Schema::create('stock_project_item_balances', function (Blueprint $t) {
            $t->id(); $t->integer('project_id'); $t->integer('item_id'); $t->decimal('on_hand_qty',16,3);
        });
        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id(); $t->integer('project_id'); $t->integer('item_id'); $t->string('direction');
            $t->decimal('qty',16,3); $t->date('movement_date'); $t->boolean('is_active')->default(true); $t->softDeletes();
        });
        foreach ([1,2,3] as $id) DB::table('stock_items')->insert(['id'=>$id,'name'=>'Global #'.$id,'unit'=>'Global Unit']);
        DB::table('stock_project_item_definitions')->insert([
            ['project_id'=>1,'item_id'=>1,'name'=>'Cement','unit'=>'Bag','default_rate_minor'=>140000],
            ['project_id'=>1,'item_id'=>2,'name'=>'Sand','unit'=>'kg','default_rate_minor'=>10000],
            ['project_id'=>1,'item_id'=>3,'name'=>'Lime','unit'=>'bag','default_rate_minor'=>30000],
            ['project_id'=>2,'item_id'=>1,'name'=>'Other cement','unit'=>'box','default_rate_minor'=>50000],
        ]);
        DB::table('stock_project_item_balances')->insert([
            ['project_id'=>1,'item_id'=>1,'on_hand_qty'=>10.125],
            ['project_id'=>1,'item_id'=>2,'on_hand_qty'=>3.75],
            ['project_id'=>1,'item_id'=>3,'on_hand_qty'=>2],
            ['project_id'=>2,'item_id'=>1,'on_hand_qty'=>90],
        ]);
        DB::table('stock_movements')->insert([
            ['project_id'=>1,'item_id'=>1,'direction'=>'IN','qty'=>12.125,'movement_date'=>now()->toDateString(),'is_active'=>true],
            ['project_id'=>1,'item_id'=>1,'direction'=>'OUT','qty'=>2,'movement_date'=>now()->toDateString(),'is_active'=>true],
            ['project_id'=>1,'item_id'=>2,'direction'=>'IN','qty'=>3.75,'movement_date'=>now()->toDateString(),'is_active'=>true],
            ['project_id'=>2,'item_id'=>1,'direction'=>'IN','qty'=>90,'movement_date'=>now()->toDateString(),'is_active'=>true],
            ['project_id'=>1,'item_id'=>2,'direction'=>'OUT','qty'=>99,'movement_date'=>now()->toDateString(),'is_active'=>false],
        ]);
    }

    public function test_report_and_dashboard_use_identical_unit_groups_without_cross_project_or_fraction_loss(): void
    {
        $request=Request::create('/', 'GET', ['from'=>now()->toDateString(),'to'=>now()->toDateString()], ['selected_action'=>'1'], [], ['HTTP_ACCEPT'=>'application/json']);
        $this->app->instance('request',$request);
        $dashboard=(new ModuleMetrics())->stock(1);
        $report=(new StockController())->report($request)->getData(true)['data'];
        self::assertSame(3,$report['kpi']['items']);
        self::assertNull($report['kpi']['available']);
        self::assertNull($dashboard['quantity']);
        self::assertEquals($report['kpi']['by_unit'],$dashboard['by_unit']);
        self::assertEquals([
            ['unit'=>'Bag','purchase_qty'=>12.125,'sale_qty'=>2.0,'available'=>12.125],
            ['unit'=>'kg','purchase_qty'=>3.75,'sale_qty'=>0.0,'available'=>3.75],
        ], $report['kpi']['by_unit']);
        self::assertSame('Cement',$report['rows'][0]['item_name']);
        self::assertSame(10.125,$report['rows'][0]['available']);
        self::assertEquals(15150.0,(new ModuleMetrics())->stock(1)['value']);
        $other=(new StockQuantityReport())->rows(2,now()->toDateString(),now()->toDateString());
        self::assertSame('box',$other[0]['item_unit']);
        self::assertSame(90.0,$other[0]['available']);
    }
}
