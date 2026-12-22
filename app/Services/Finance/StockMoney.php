<?php

namespace App\Services\Finance;

/** Stock forms and API speak rupees; persisted *_minor fields speak paisa. */
final class StockMoney
{
    public const MAJOR_RULE = 'regex:/^\d{1,12}(?:\.\d{1,2})?$/D';

    public static function toMinor(mixed $money): int
    {
        if (!preg_match('/^(\d{1,12})(?:\.(\d{1,2}))?$/D', (string)$money, $parts)) {
            throw new \DomainException('STOCK_MONEY_INVALID');
        }
        return (int)$parts[1]*100 + (int)str_pad($parts[2] ?? '', 2, '0');
    }

    public static function toMajor(int $minor): string
    {
        if ($minor < 0) {
            throw new \DomainException('STOCK_MONEY_INVALID');
        }
        return intdiv($minor, 100).'.'.str_pad((string)($minor % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Quantity is scaled by 1000. Calculate and round once, in paisa. */
    public static function lineAmount(int $quantityMilli, int $rateMinor): int
    {
        if ($quantityMilli <= 0 || $rateMinor < 0 || ($rateMinor > 0 && $quantityMilli > intdiv(PHP_INT_MAX-500, $rateMinor))) {
            throw new \DomainException('STOCK_MONEY_INVALID');
        }
        return intdiv($quantityMilli * $rateMinor + 500, 1000);
    }
}
