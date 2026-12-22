<?php

namespace Tests\Unit\Finance;

use App\Services\Finance\CanonicalVoucherDirection;
use PHPUnit\Framework\TestCase;

final class CanonicalVoucherDirectionTest extends TestCase
{
    public function test_receipts_credit_party_and_debit_funding(): void
    {
        foreach (['CR','CCR','BOR','PPR','ECP'] as $series) {
            self::assertSame(['debit'=>'0.00','credit'=>'25.50'], CanonicalVoucherDirection::amounts($series, false, '25.50'));
            self::assertSame(['debit'=>'25.50','credit'=>'0.00'], CanonicalVoucherDirection::amounts($series, true, '25.50'));
        }
    }

    public function test_payments_debit_party_and_credit_funding(): void
    {
        foreach (['DR','CP','CDR','BOP'] as $series) {
            self::assertSame(['debit'=>'25.50','credit'=>'0.00'], CanonicalVoucherDirection::amounts($series, false, '25.50'));
            self::assertSame(['debit'=>'0.00','credit'=>'25.50'], CanonicalVoucherDirection::amounts($series, true, '25.50'));
        }
    }

    public function test_legacy_cash_writer_boundary_preserves_correct_receipt_and_payment_legs(): void
    {
        self::assertSame(['amount_in'=>'25.50','amount_out'=>'0.00'], CanonicalVoucherDirection::legacyAmounts('CCR', false, '25.50'));
        self::assertSame(['amount_in'=>'0.00','amount_out'=>'25.50'], CanonicalVoucherDirection::legacyAmounts('CCR', true, '25.50'));
        self::assertSame(['amount_in'=>'0.00','amount_out'=>'25.50'], CanonicalVoucherDirection::legacyAmounts('CDR', false, '25.50'));
        self::assertSame(['amount_in'=>'25.50','amount_out'=>'0.00'], CanonicalVoucherDirection::legacyAmounts('CDR', true, '25.50'));
    }

    public function test_unsupported_series_is_rejected(): void
    {
        $this->expectException(\DomainException::class);
        CanonicalVoucherDirection::amounts('JV', false, '25.50');
    }

    public function test_zero_amount_is_rejected(): void
    {
        $this->expectException(\DomainException::class);
        CanonicalVoucherDirection::amounts('CR', false, '0.00');
    }
}
