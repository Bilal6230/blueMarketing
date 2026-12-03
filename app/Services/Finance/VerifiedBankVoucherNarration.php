<?php

namespace App\Services\Finance;

/**
 * Ledger narration for vouchers sourced from passed Cheque/Online management.
 * This formats evidence only; it never decides eligibility or posts money.
 */
final class VerifiedBankVoucherNarration
{
    public static function compose(
        string $series,
        string $method,
        int $sourceId,
        string $displayNumber,
        ?string $bankName,
        ?string $instrumentNumber,
        ?string $passingDate,
        ?string $voucherDate,
        ?string $reference,
        ?string $userNarration,
        ?object $source = null
    ): string {
        if (!in_array($series,['BOR','BOP','CR','DR'],true)
            || !in_array($method,['online','cheque'],true)
            || $sourceId < 1 || trim($displayNumber)==='') {
            throw new \DomainException('Verified bank narration requires a linked source and voucher identity.');
        }

        $manual = self::manual((string)$userNarration);
        $date = substr((string)$passingDate, 0, 10);
        $fields = $method === 'online'
            ? ['Online', 'Trx: '.($source->reference ?? $instrumentNumber),
                'S Bank: '.($source->sending_bank ?? ''), 'R Bank: '.($source->receiving_bank ?? $bankName), 'Date: '.$date]
            : ['Cheque', 'Title: '.($source->cheque_title ?? ''), 'Chq: '.substr((string)($source->cheque_number ?? $instrumentNumber), -4),
                'Bank: '.($source->bank_name ?? $bankName), 'Passing Date: '.$date];
        // Source identity and full reference remain in structured allocation and cheque history.
        $block = implode(' | ', array_filter($fields, static fn($field) => !str_ends_with(trim($field), ':')));
        return $manual === '' ? $block : $manual."\n".$block;
    }

    public static function manual(string $value): string
    {
        return trim((string)preg_replace('/(?:^|\\n)\\s*(?:SOURCE )?(?:Cheque|Online) \\| [^\\r\\n]*/i', '', $value));
    }

    /** Read-only normalization for old descriptions; never rewrite posted ledger evidence. */
    public static function compact(string $value): string
    {
        $value = preg_replace('/^SOURCE /m', '', $value);
        return str_replace(
            ['Transaction ID / Reference:', 'Sending Bank:', 'Receiving Bank:', 'Cheque Number: ****', 'Bank Name:', 'Clearing Date:'],
            ['Trx:', 'S Bank:', 'R Bank:', 'Chq:', 'Bank:', str_contains($value, 'Cheque |') ? 'Passing Date:' : 'Date:'],
            $value
        );
    }
}
