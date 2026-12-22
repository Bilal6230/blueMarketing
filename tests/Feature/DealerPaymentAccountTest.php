<?php

namespace Tests\Feature;

use App\Services\Finance\DealerPaymentAccount;
use App\Services\Finance\BalancedBankVoucherIntegrity;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\{DB,Schema};
use Tests\TestCase;

final class DealerPaymentAccountTest extends TestCase
{
    protected function setUp():void
    {
        parent::setUp();
        config()->set('database.default','sqlite');
        config()->set('database.connections.sqlite.database',':memory:');
        DB::purge('sqlite'); DB::setDefaultConnection('sqlite');
        Schema::create('ledgers',function(Blueprint $t){$t->id();$t->decimal('amount_in',15,2);$t->decimal('amount_out',15,2);});
        Schema::create('dealers',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->integer('project_head_subhead_id');$t->boolean('is_active');
        });
        Schema::create('project_cash_accounts',function(Blueprint $t){
            $t->id();$t->integer('project_id');$t->integer('account_mapping_id');$t->boolean('is_active');
        });
        DB::table('dealers')->insert([
            ['id'=>1,'project_id'=>1,'project_head_subhead_id'=>105,'is_active'=>1],
            ['id'=>2,'project_id'=>2,'project_head_subhead_id'=>205,'is_active'=>1],
            ['id'=>3,'project_id'=>1,'project_head_subhead_id'=>106,'is_active'=>0],
        ]);
        DB::table('project_cash_accounts')->insert(['project_id'=>1,'account_mapping_id'=>103,'is_active'=>1]);
    }

    private function rejected(callable $callback):void
    {
        try{$callback();self::fail('Invalid dealer payment accepted');}
        catch(\DomainException $e){self::assertNotEmpty($e->getMessage());}
    }

    public function test_cash_payment_uses_registered_dealer_debit_and_configured_cash_credit():void
    {
        DealerPaymentAccount::assertSelection(1,'DR',1,103,105,1);
        DealerPaymentAccount::assertOutgoing(1,'DR',103,105,1);
        self::assertSame(1,(int)DealerPaymentAccount::dealer(1,105)->id);
        $this->rejected(fn()=>DealerPaymentAccount::assertOutgoing(1,'DR',105,103,1));
        $this->rejected(fn()=>DealerPaymentAccount::assertOutgoing(1,'DR',104,105,1));
        $this->rejected(fn()=>DealerPaymentAccount::assertOutgoing(1,'DR',103,105,2));
        $this->rejected(fn()=>DealerPaymentAccount::assertSelection(1,'DR',2,103,105,1));
        $this->rejected(fn()=>DealerPaymentAccount::assertSelection(1,'DR',1,103,106,1));
        DB::table('project_cash_accounts')->update(['is_active'=>0]);
        $this->rejected(fn()=>DealerPaymentAccount::assertOutgoing(1,'DR',103,105,1));
    }

    public function test_bank_payment_polarity_is_specialized_only_for_registered_dealer():void
    {
        DealerPaymentAccount::assertSelection(1,'BOP',1,105,104,2);
        DealerPaymentAccount::assertOutgoing(1,'BOP',105,104,2);
        self::assertTrue(DealerPaymentAccount::bankDealerDebit(1,'BOP',105));
        self::assertFalse(DealerPaymentAccount::bankDealerDebit(1,'BOP',104));
        self::assertSame(['amount_in'=>'25.00','amount_out'=>0],BalancedBankVoucherIntegrity::ledgerAmounts('BOP',false,'25.00',true));
        self::assertSame(['amount_in'=>0,'amount_out'=>'25.00'],BalancedBankVoucherIntegrity::ledgerAmounts('BOP',true,'25.00',true));
        self::assertSame(['amount_out'=>'25.00','amount_in'=>0],BalancedBankVoucherIntegrity::ledgerAmounts('BOP',false,'25.00'));
        $this->rejected(fn()=>DealerPaymentAccount::assertOutgoing(1,'BOP',104,105,2));
        $this->rejected(fn()=>DealerPaymentAccount::assertSelection(1,'BOP',1,105,104,1));
        $this->rejected(fn()=>DealerPaymentAccount::assertSelection(1,'CR',1,105,104,1));
    }

    public function test_existing_inactive_dealer_liability_can_be_paid_without_foreign_identity():void
    {
        self::assertNull(DealerPaymentAccount::dealer(1,205));
        self::assertSame(3,(int)DealerPaymentAccount::dealer(1,106)->id);
        DealerPaymentAccount::assertSelection(1,'DR',3,103,106,1);
        DealerPaymentAccount::assertOutgoing(1,'DR',103,106,1);
        DealerPaymentAccount::assertOutgoing(1,'DR',103,104,1);
        $this->rejected(fn()=>DealerPaymentAccount::assertSelection(1,'DR',2,103,205,1));
    }
}
