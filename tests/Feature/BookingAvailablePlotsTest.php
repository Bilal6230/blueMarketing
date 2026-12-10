<?php

namespace Tests\Feature;

use App\Http\Controllers\BookingController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class BookingAvailablePlotsTest extends TestCase
{
    public function test_lookup_works_without_retired_definition_tables_and_excludes_unavailable_plots(): void
    {
        config()->set('database.default','sqlite');
        config()->set('database.connections.sqlite.database',':memory:');
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        Schema::create('plots',function(Blueprint $t){
            $t->id();$t->unsignedBigInteger('project_id');$t->string('name');
            $t->integer('type');$t->decimal('size',10,4);$t->string('unit');
            $t->decimal('amount',14,2);$t->boolean('is_corner')->default(false);
            $t->unsignedBigInteger('road_id')->nullable();$t->unsignedBigInteger('facing_id')->nullable();
            $t->boolean('sold')->default(false);$t->boolean('is_active')->default(true);$t->softDeletes();
        });
        Schema::create('hold_plots',function(Blueprint $t){$t->id();$t->unsignedBigInteger('plot_id');$t->softDeletes();});
        Schema::create('facings',function(Blueprint $t){$t->id();$t->string('name');});
        DB::table('facings')->insert([['id'=>91,'name'=>' Park Facing '],['id'=>92,'name'=>'Mosque Facing']]);
        foreach([1,2,3,4,5,6,7] as $id){
            DB::table('plots')->insert(['id'=>$id,'project_id'=>$id===5?6:5,
                'name'=>'P'.$id,'type'=>$id===6?2:1,'size'=>5.25,'unit'=>'Marla',
                'amount'=>100000,'is_corner'=>$id===1,'facing_id'=>$id===1?91:92,'sold'=>$id===2,'is_active'=>$id!==3,
                'deleted_at'=>$id===7?now():null]);
        }
        DB::table('hold_plots')->insert(['plot_id'=>4]);
        foreach([1=>1,2=>6] as $type=>$id){
            $request=Request::create('/admin/get-plots','POST',['plot_type'=>$type],['selected_action'=>'5']);
            $this->app->instance('request',$request);
            $rows=(new BookingController())->getPlots($request)->getData(true);
            self::assertSame([$id],array_column($rows,'id'));
            self::assertSame('Marla',$rows[0]['unit']);
            self::assertEquals(5.25,$rows[0]['size']);
            self::assertSame($id===1,$rows[0]['is_corner']);
            self::assertSame('100000.00',$rows[0]['suggested_rate']);
            self::assertTrue($rows[0]['is_park']);
            self::assertSame($id===1?'Park Facing':'Mosque Facing',$rows[0]['facing_name']);
        }
    }
}
