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

    public function test_explicit_storage_conventions_have_exact_credit_and_debit_column_mapping(): void
    {
        self::assertSame(['debit'=>'amount_out','credit'=>'amount_in'], \App\Services\Finance\FinancialAmountColumns::resolve(['amount_in','amount_out'],false));
        self::assertSame(['debit'=>'amount_in','credit'=>'amount_out'], \App\Services\Finance\FinancialAmountColumns::resolve(['amount_in','amount_out'],true));
        self::assertSame(['debit'=>'debit','credit'=>'credit'], \App\Services\Finance\FinancialAmountColumns::resolve(['debit','credit'],false));
        self::assertSame(['debit'=>'debit','credit'=>'credit'], \App\Services\Finance\FinancialAmountColumns::resolve(['debit','credit'],true));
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
