<?php

namespace App\Support\Crm;

/**
 * Conservative identity comparison only. Never mutate legacy contact values.
 * Pakistani mobile formats with an unambiguous 10-digit subscriber number
 * compare equally; unsupported/invalid values remain review candidates.
 */
final class LegacyIdentity
{
    public static function mobile(?string $value): ?string
    {
        $value = trim($value ?? '');
        if (!preg_match('/^[+0-9() .-]+$/D', $value)) return null;
        $digits = preg_replace('/[^0-9]/', '', $value);
        if (preg_match('/^0092(3[0-9]{9})$/D', $digits, $m)
            || preg_match('/^92(3[0-9]{9})$/D', $digits, $m)
            || preg_match('/^0(3[0-9]{9})$/D', $digits, $m)
            || preg_match('/^(3[0-9]{9})$/D', $digits, $m)) {
            return '+92'.$m[1];
        }
        return null;
    }

    public static function cnic(?string $value): ?string
    {
        $value = trim($value ?? '');
        if (!preg_match('/^[0-9]{13}$|^[0-9]{5}-[0-9]{7}-[0-9]$/D', $value)) return null;
        $digits = str_replace('-', '', $value);
        if (count(array_unique(str_split($digits))) === 1) return null;
        return $digits;
    }
}
