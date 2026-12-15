<?php

namespace App\Filament\Support;

class QtyFormatter
{
    public static function parse(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        if (is_int($value) || is_float($value)) {
            return round((float) $value, 2);
        }

        $str = trim((string) $value);
        if ($str === '') {
            return 0.0;
        }

        if (str_contains($str, ',') && str_contains($str, '.')) {
            $str = str_replace('.', '', $str);
            $str = str_replace(',', '.', $str);
        } elseif (str_contains($str, ',')) {
            $str = str_replace(',', '.', $str);
        }

        $clean = preg_replace('/[^0-9.\-]/', '', $str);

        if ($clean === '' || $clean === '-' || $clean === '.') {
            return 0.0;
        }

        return round((float) $clean, 2);
    }

    public static function normalize(float|int|string|null $value): int|float
    {
        $rounded = round((float) ($value ?? 0), 2);
        if (abs($rounded - round($rounded)) < 1e-6) {
            return (int) round($rounded);
        }

        return $rounded;
    }

    public static function format(float|int|string|null $value): string
    {
        $num = static::normalize($value);
        if (is_int($num)) {
            return number_format($num, 0, ',', '.');
        }

        $formatted = number_format((float) $num, 2, ',', '.');

        return rtrim(rtrim($formatted, '0'), ',');
    }
}
