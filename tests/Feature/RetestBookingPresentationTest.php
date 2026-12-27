<?php

namespace Tests\Feature;

use App\Http\Controllers\PlotController;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Blade,DB,Schema};
use Tests\TestCase;

final class RetestBookingPresentationTest extends TestCase
{
    public function test_inventory_value_chart_render_uses_exact_selected_project_values():void
    {
        Schema::create('plots',function(Blueprint $t){$t->id();$t->string('name');$t->integer('project_id');$t->integer('type');$t->decimal('size',15,2);
            $t->decimal('amount',15,2);$t->boolean('sold');$t->boolean('is_active');$t->softDeletes();});
        Schema::create('hold_plots',function(Blueprint $t){$t->id();$t->integer('plot_id');$t->softDeletes();});
        Schema::create('bookings',function(Blueprint $t){$t->id();$t->integer('project_id');$t->integer('plot_id');$t->string('cancel_status');$t->timestamp('cancel_posted_at')->nullable();
            $t->string('status');$t->string('lifecycle_status')->nullable();$t->decimal('total_price',15,2);$t->softDeletes();});
        foreach([
            [1,1,1,5,600000,1],[2,1,1,5,500000,0],[3,1,2,2,250000,0],[4,2,1,5,999999,0],
        ] as [$id,$project,$type,$size,$amount,$sold]){
            DB::table('plots')->insert(['id'=>$id,'name'=>'P-'.$id,'project_id'=>$project,'type'=>$type,'size'=>$size,'amount'=>$amount,'sold'=>$sold,'is_active'=>1]);
        }
        DB::table('hold_plots')->insert(['plot_id'=>3]);
        DB::table('bookings')->insert(['project_id'=>1,'plot_id'=>1,'cancel_status'=>'0','status'=>'active','lifecycle_status'=>'approved','total_price'=>'3100000.25']);
        $request=Request::create('/admin/booking/plot/project/inventory','GET',[],['selected_action'=>'1']);
        app()->instance('request',$request);
        $data=app(PlotController::class)->inventory($request)->getData();
        self::assertSame('3100000.25',$data['soldInventoryValue']);
        self::assertSame('2500000.00',$data['unsoldInventoryValue']);
        self::assertSame('500000.00',$data['holdInventoryValue']);
        self::assertSame(['sold'=>3100000.25,'pending'=>2500000.0,'hold'=>500000.0],$data['valueChartData']);
        $blade=file_get_contents(resource_path('views/admin/plots/inventory.blade.php'));
        preg_match('/@if \(bccomp\(bcadd\(bcadd\(\$soldInventoryValue.*?@endif/s',$blade,$match);
        self::assertNotEmpty($match);
        $chart=Blade::render($match[0],$data);
        self::assertStringContainsString('id="inventoryValueChart"',$chart);
        self::assertStringNotContainsString('No inventory value data available',$chart);
        $empty=Blade::render($match[0],array_replace($data,['soldInventoryValue'=>'0.00','unsoldInventoryValue'=>'0.00','holdInventoryValue'=>'0.00']));
        self::assertStringContainsString('No inventory value data available',$empty);
        self::assertStringNotContainsString('id="inventoryValueChart"',$empty);
    }

    public function test_cash_dr_has_one_visible_preview_and_canonical_hidden_compatibility_fields():void
    {
        $blade=file_get_contents(resource_path('views/admin/finance/voucher/cash_voucher.blade.php'));
        self::assertMatchesRegularExpression('/<input type="hidden"\s+name="voucher_number" id="voucher_number"/',$blade);
        self::assertMatchesRegularExpression('/<input type="hidden" name="voucher"/',$blade);
        self::assertSame(1,substr_count($blade,'id="display_voucher_number"'));
        self::assertStringContainsString('formData.display_voucher_preview',$blade);
        self::assertStringContainsString('voucherVisible !== voucherHidden',$blade);
        self::assertStringContainsString("No dealer assigned",file_get_contents(resource_path('views/admin/booking/dealer-agreement-revisions.blade.php')));
    }
}
