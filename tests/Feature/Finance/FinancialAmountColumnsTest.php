<?php
namespace Tests\Feature\Finance;

use App\Services\Finance\FinancialAmountColumns;
use App\Services\Finance\OriginalCustomerWorkflow;
use App\Services\Finance\BalancedOriginalPprIntegrity;
use App\Services\Finance\CanonicalVoucherDirection;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class FinancialAmountColumnsTest extends TestCase
{
    public function test_canonical_cash_and_booking_source_amounts_follow_account_direction(): void
    {
        Schema::dropAllTables();
        foreach (['ledgers','customer_ledger','draft_ledgers'] as $table) {
            Schema::create($table,function(Blueprint $t){$t->id();$t->decimal('debit',15,2);$t->decimal('credit',15,2);});
        }
        self::assertSame(['debit'=>'0.00','credit'=>'100.00'],CanonicalVoucherDirection::storedAmounts('customer_ledger','CCR',false,'100'));
        self::assertSame(['debit'=>'100.00','credit'=>'0.00'],CanonicalVoucherDirection::storedAmounts('ledgers','CCR',true,'100'));
        self::assertSame(['debit'=>'0.00','credit'=>'100.00'],CanonicalVoucherDirection::storedAmounts('ledgers','CDR',true,'100'));
        self::assertSame(['debit'=>'0.00','credit'=>'100.00'],FinancialAmountColumns::customerAmounts('PPR','0.00','100.00'));
        self::assertSame(['debit'=>'100.00','credit'=>'0.00'],FinancialAmountColumns::customerAmounts('EC','100.00','0.00'));
        self::assertSame(['debit'=>'0.00','credit'=>'100.00'],FinancialAmountColumns::customerAmounts('ECP','0.00','100.00'));
    }

    public function test_custody_hash_remains_stable_after_canonical_column_conversion(): void
    {
        foreach(['CR','CP','DR','PPR','EC','ECP'] as $type){
            $debit=in_array($type,['CP','DR','EC'],true)?'22.50':'0.00';
            $credit=$debit==='0.00'?'22.50':'0.00';
            $metadata=['transaction_type'=>$type,'project_id'=>1,'date'=>'2026-12-22'];
            $old=(object)($metadata+FinancialAmountColumns::historicalFingerprintAmounts($type,$debit,$credit));
            $new=(object)($metadata+['debit'=>$debit,'credit'=>$credit]);
            self::assertSame(OriginalCustomerWorkflow::fingerprint($old),OriginalCustomerWorkflow::fingerprint($new),$type);
        }
    }

    public function test_mixed_schema_cannot_be_interpreted_as_a_financial_amount(): void
    {
        $this->expectException(\DomainException::class);
        FinancialAmountColumns::read((object)['debit'=>'10','amount_in'=>'10','credit'=>'0','amount_out'=>'0'],false);
    }
    public function test_legacy_snapshot_translation_preserves_direction_and_refuses_conflicts(): void
    {
        $old=['amount_in'=>'0.00','amount_out'=>'12.50','counter_amount_in'=>'12.50','counter_amount_out'=>'0.00',
            'ledger_evidence'=>[['in'=>'12.50','out'=>'0.00']]];
        $expected=['credit'=>'0.00','debit'=>'12.50','counter_credit'=>'12.50','counter_debit'=>'0.00',
            'ledger_evidence'=>[['debit'=>'12.50','credit'=>'0.00']]];
        self::assertSame($expected,FinancialAmountColumns::normalizeVoucherSnapshot($old));
        self::assertSame($expected,FinancialAmountColumns::normalizeVoucherSnapshot($expected));
        self::assertSame('12.50',FinancialAmountColumns::sourceMagnitude((object)['credit'=>'12.50','debit'=>null]));
        $this->expectExceptionMessage('AMBIGUOUS_VOUCHER_SNAPSHOT');
        FinancialAmountColumns::normalizeVoucherSnapshot($old+['debit'=>'1.00']);
    }
}
