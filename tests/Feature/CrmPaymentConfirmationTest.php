<?php
namespace Tests\Feature;

use App\Support\Crm\PaymentConfirmation;
use Tests\TestCase;

final class CrmPaymentConfirmationTest extends TestCase
{
    private function receipt(): array
    {
        return ['id'=>1,'reference'=>'PPR-1','date'=>'2026-12-16','amount'=>'50.10'];
    }

    public function test_partial_payment_uses_current_verified_net_balance_and_delivery_hold(): void
    {
        $result=PaymentConfirmation::project([$this->receipt()],'100.20','50.10');
        self::assertSame('50.10',$result['rows'][0]['amount']);
        self::assertSame('50.10',$result['rows'][0]['current_balance']);
        self::assertSame('HOLD',$result['rows'][0]['delivery']);
    }

    public function test_duplicate_or_unreconciled_receipts_are_not_confirmation_evidence(): void
    {
        self::assertSame([],PaymentConfirmation::project([$this->receipt(),$this->receipt()],'100.20','100.20')['rows']);
        self::assertSame('Review required',PaymentConfirmation::project([$this->receipt()],'100.20','0.00')['state']);
        self::assertSame([],PaymentConfirmation::project([array_replace($this->receipt(),['amount'=>'-50.10'])],'100.20','-50.10')['rows']);
    }

    public function test_no_verified_receipts_produce_no_confirmation(): void
    {
        self::assertSame([],PaymentConfirmation::project([],'100.20','0.00')['rows']);
    }
}
