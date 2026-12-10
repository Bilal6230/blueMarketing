<?php

namespace Tests\Feature;

use App\Models\Plot;
use App\Services\Booking\InventoryBookingPricing;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class InventoryBookingPricingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing',app()->environment());
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        $this->assertSame(':memory:',DB::connection()->getDatabaseName());
        Schema::create('facings',function(Blueprint $t){$t->id();$t->string('name');});
        DB::table('facings')->insert([
            ['id'=>91,'name'=>' Park Facing '],
            ['id'=>2,'name'=>'Mosque Facing'],
            ['id'=>3,'name'=>'School'],
            ['id'=>4,'name'=>' Nothing '],
            ['id'=>5,'name'=>'Doubal Road'],
        ]);
    }

    private function plot(array $attributes=[]): Plot
    {
        return (new Plot())->forceFill(array_replace([
            'size'=>'5.2500','amount'=>'100.00','unit'=>'2','type'=>1,'is_corner'=>1,'facing_id'=>91,
        ],$attributes));
    }

    private function actor(bool $allowed): object
    {
        return new class($allowed) {
            public function __construct(private bool $allowed){}
            public function can($permission){return $this->allowed && $permission==='update booking price';}
        };
    }

    private function resolve(Plot $plot,array $input,bool $allowed=false): array
    {
        return DB::transaction(fn()=>InventoryBookingPricing::resolve($plot,$input,
            InventoryBookingPricing::defaultRate($plot,null),['corner'=>'10','facing'=>'5'],$this->actor($allowed)));
    }

    public function test_plot_amount_takes_priority_and_zero_uses_compatible_project_rate(): void
    {
        $rates=[1=>['unit'=>'2','rate'=>'900']];
        self::assertSame('100.00',InventoryBookingPricing::defaultRate($this->plot(),$rates));
        self::assertSame('900.00',InventoryBookingPricing::defaultRate($this->plot(['amount'=>'0']),$rates));
        self::assertNull(InventoryBookingPricing::defaultRate($this->plot(['amount'=>'0','unit'=>'1']),$rates));
    }

    public function test_server_derives_both_flags_and_default_charges_not_client_flags(): void
    {
        $r=$this->resolve($this->plot(),['plot_rate'=>'100','is_corner'=>0,'is_park'=>0]);
        self::assertTrue($r['is_corner']);
        self::assertTrue($r['is_park']);
        self::assertSame('52.50',$r['carner_price']);
        self::assertSame('26.25',$r['park_facing']);
        self::assertSame('plot_current',$r['rate_source']);
        $r=$this->resolve($this->plot(['is_corner'=>0,'facing_id'=>4]),['plot_rate'=>'100','is_corner'=>1,'is_park'=>1]);
        self::assertFalse($r['is_corner']);
        self::assertFalse($r['is_park']);
        self::assertSame('0.00',$r['carner_price']);
        self::assertSame('0.00',$r['park_facing']);
    }

    public function test_all_named_facings_except_nothing_use_existing_charge_slot(): void
    {
        foreach([91=>'Park Facing',2=>'Mosque Facing',3=>'School',5=>'Doubal Road'] as $id=>$name){
            $r=$this->resolve($this->plot(['facing_id'=>$id]),['plot_rate'=>'100','park_facing'=>'12.34'],true);
            self::assertTrue($r['is_park']);
            self::assertSame($name,$r['facing_name']);
            self::assertSame('12.34',$r['park_facing']);
        }
        foreach([4,999,null] as $id){
            $r=$this->resolve($this->plot(['facing_id'=>$id]),['plot_rate'=>'100']);
            self::assertFalse($r['is_park']);
            self::assertNull($r['facing_name']);
            self::assertSame('0.00',$r['park_facing']);
        }
        $this->expectException(ValidationException::class);
        $this->resolve($this->plot(['facing_id'=>4]),['plot_rate'=>'100','park_facing'=>'1'],true);
    }

    public function test_authorized_overrides_are_used_and_inapplicable_charge_rejected(): void
    {
        $r=$this->resolve($this->plot(),['plot_rate'=>'110','park_facing'=>'0','carner_price'=>'12.34'],true);
        self::assertSame('110.00',$r['plot_rate']);
        self::assertSame('manual',$r['rate_source']);
        self::assertSame('0.00',$r['park_facing']);
        self::assertSame('12.34',$r['carner_price']);
        $this->expectException(ValidationException::class);
        $this->resolve($this->plot(['is_corner'=>0]),['plot_rate'=>'100','carner_price'=>'1'],true);
    }

    public function test_unauthorized_rate_or_charge_override_is_rejected(): void
    {
        foreach([['plot_rate'=>'110'],['plot_rate'=>'100','park_facing'=>'0'],['plot_rate'=>'100','carner_price'=>'1']] as $input){
            try{
                $this->resolve($this->plot(),$input);
                self::fail('Override accepted without permission.');
            }catch(HttpExceptionInterface $e){
                self::assertSame(403,$e->getStatusCode());
            }
        }
    }
}
