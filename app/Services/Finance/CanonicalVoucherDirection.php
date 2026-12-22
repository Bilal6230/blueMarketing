<?php

namespace App\Services\Finance;

/** Canonical two-account receipt/payment contract, independent of legacy storage. */
final class CanonicalVoucherDirection
{
    public static function amounts(string $series, bool $fundingAccount, string $amount): array
    {
        $receipt = match ($series) {
            'CR', 'CCR', 'BOR', 'PPR', 'ECP' => true,
            'DR', 'CP', 'CDR', 'BOP' => false,
            default => throw new \DomainException('CANONICAL_VOUCHER_UNSUPPORTED_SERIES'),
        };
        $amount = (new OriginalLedgerReport())->money($amount);
        if ($amount === '0.00') {
            throw new \DomainException('CANONICAL_VOUCHER_AMOUNT_REQUIRED');
        }
        $debit = $receipt === $fundingAccount;
        return ['debit' => $debit ? $amount : '0.00', 'credit' => $debit ? '0.00' : $amount];
    }
}
