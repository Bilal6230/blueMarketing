<?php

namespace App\Support;

final class PlotLabel
{
    public static function prefix(int $type, string $name): string
    {
        $prefix = match ($type) {
            1 => 'R-',
            2 => 'C-',
            default => '',
        };

        return $prefix !== '' && str_starts_with(strtoupper(trim($name)), $prefix) ? '' : $prefix;
    }

    public static function display(int $type, string $name): string
    {
        return self::prefix($type, $name).trim($name);
    }
}
