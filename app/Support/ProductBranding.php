<?php

namespace App\Support;

/**
 * ERP product branding. Project names, company logos and custom installation
 * names are independent of this product identity.
 */
final class ProductBranding
{
    public const NAME = 'Smart Developer ERP';

    public static function displayName(?string $configured): string
    {
        $trimmed = trim($configured ?? '');

        return in_array(strtolower($trimmed), ['', 'erp', 'erp system', 'waqas erp', 'laravel'], true)
            ? self::NAME
            : $trimmed;
    }
}
