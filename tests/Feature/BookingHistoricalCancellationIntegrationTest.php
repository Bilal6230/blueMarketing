<?php
namespace Tests\Feature;

use App\Models\Booking;
use App\Services\Booking\HistoricalCancellation;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class BookingHistoricalCancellationIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default'=>'sqlite','database.connections.sqlite.database'=>':memory:']);
        DB::purge('sqlite');
        DB::reconnect('sqlite');
        Schema::create('journal_vouchers',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->string('type');$t->string('reference');
            $t->decimal('total_debit',15,2);$t->decimal('total_credit',15,2);$t->softDeletes();
        });
        Schema::create('journal_voucher_details',function(Blueprint $t){
            $t->id();$t->integer('journal_voucher_id');$t->integer('account_id');
            $t->decimal('debit',15,2);$t->decimal('credit',15,2);$t->softDeletes();
        });
        Schema::create('project_head_subheads',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->integer('customer_id')->nullable();$t->integer('plot_id')->nullable();
            $t->integer('head_accounting_id');$t->integer('subhead_accounting_id');
        });
        Schema::create('ledgers',function(Blueprint $t){
            $t->id();$t->string('type');$t->integer('type_id');$t->integer('journal_voucher_detail_id');
            $t->integer('reference');$t->integer('project_head_subheads_id');
            $t->decimal('amount_in',15,2);$t->decimal('amount_out',15,2);$t->boolean('is_active');
        });
        DB::table('project_head_subheads')->insert([
            ['id'=>11,'project_id'=>5,'customer_id'=>2,'plot_id'=>3,'head_accounting_id'=>99,'subhead_accounting_id'=>201],
            ['id'=>12,'project_id'=>5,'customer_id'=>null,'plot_id'=>null,'head_accounting_id'=>16,'subhead_accounting_id'=>123],
        ]);
        foreach([1=>'BOOKING-7',2=>'CANCEL-7-RE_SALE'] as $id=>$ref){
            DB::table('journal_vouchers')->insert(['id'=>$id,'project_id'=>5,'type'=>'SV','reference'=>$ref,'total_debit'=>500000,'total_credit'=>500000]);
        }
        foreach([[1,11,0,500000],[1,12,500000,0],[2,11,500000,0],[2,12,0,500000]] as [$journal,$account,$debit,$credit]){
            $detail=DB::table('journal_voucher_details')->insertGetId(['journal_voucher_id'=>$journal,'account_id'=>$account,'debit'=>$debit,'credit'=>$credit]);
            DB::table('ledgers')->insert(['type'=>'SV','type_id'=>$journal,'journal_voucher_detail_id'=>$detail,'reference'=>7,
                'project_head_subheads_id'=>$account,'amount_in'=>$debit,'amount_out'=>$credit,'is_active'=>1]);
        }
    }

    private function booking(): Booking
    {
        return (new Booking)->forceFill(['id'=>7,'project_id'=>5,'customer_id'=>2,'plot_id'=>3,
            'total_price'=>'500000.00','cancel_status'=>1,'cancel_type'=>'re_sale','cancel_effect'=>'none',
            'cancel_sale_amount'=>'500000.00','cancel_posted_at'=>'2026-12-01']);
    }

    private function snapshot(): array
    {
        return collect(['journal_vouchers','journal_voucher_details','project_head_subheads','ledgers'])
            ->mapWithKeys(fn($table)=>[$table=>DB::table($table)->orderBy('id')->get()->toJson()])->all();
    }

    public function test_reconciled_historical_sale_and_cancellation_are_accepted_without_writes(): void
    {
        $before=$this->snapshot();
        app(HistoricalCancellation::class)->assertReconciled($this->booking());
        self::assertSame($before,$this->snapshot());
    }

    public function test_archived_detail_without_active_ledger_is_ignored(): void
    {
        DB::table('journal_voucher_details')->insert(['journal_voucher_id'=>1,'account_id'=>11,'debit'=>25,'credit'=>0,'deleted_at'=>now()]);
        $before=$this->snapshot();
        app(HistoricalCancellation::class)->assertReconciled($this->booking());
        self::assertSame($before,$this->snapshot());
    }


    public function test_commercial_historical_sales_account_is_exact_not_hardcoded(): void
    {
        DB::table('project_head_subheads')->where('id',12)->update(['head_accounting_id'=>77,'subhead_accounting_id'=>88]);
        $before=$this->snapshot();
        app(HistoricalCancellation::class)->assertReconciled($this->booking());
        self::assertSame($before,$this->snapshot());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('corruptions')]
    public function test_invalid_history_is_rejected_without_repair(string $kind): void
    {
        match($kind){
            'amount'=>DB::table('ledgers')->where('id',1)->update(['amount_out'=>499999]),
            'foreign'=>DB::table('project_head_subheads')->where('id',11)->update(['project_id'=>6]),
            'missing'=>DB::table('ledgers')->where('id',4)->delete(),
            'archived'=>DB::table('journal_vouchers')->where('id',2)->update(['deleted_at'=>now()]),
            'duplicate'=>DB::table('journal_vouchers')->insert(['project_id'=>5,'type'=>'SV','reference'=>'BOOKING-7','total_debit'=>500000,'total_credit'=>500000]),
        };
        $before=$this->snapshot();
        try {
            app(HistoricalCancellation::class)->assertReconciled($this->booking());
            self::fail('Expected historical evidence rejection.');
        } catch(HttpException $e){self::assertSame(409,$e->getStatusCode());}
        self::assertSame($before,$this->snapshot());
    }

    public static function corruptions(): array
    {
        return array_map(fn($kind)=>[$kind],['amount','foreign','missing','archived','duplicate']);
    }
}
