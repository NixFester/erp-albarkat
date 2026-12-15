<?php

namespace App\Filament\Support;

class QtyFormatter
{
    /**
     * Supported selling & inventory units.
     *
     * @var array<string, string>
     */
    public const UNIT_OPTIONS = [
        'Pcs' => 'Pcs',
        'Meter' => 'Meter',
        'Roll' => 'Roll',
    ];

    public static function normalizeUnit(?string $unit): string
    {
        $clean = mb_strtolower(trim((string) $unit));

        return match ($clean) {
            'meter', 'm' => 'Meter',
            'roll', 'rol' => 'Roll',
            default => 'Pcs',
        };
    }

    public static function formatWithUnit(float|int|string|null $qty, ?string $unit = 'Pcs'): string
    {
        return static::format($qty) . ' ' . static::normalizeUnit($unit);
    }

    /**
     * Summarize a collection of ['qty' => ..., 'unit' => ...] or models with qty & unit.
     *
     * @param  iterable<int|string, mixed>  $rows
     */
    public static function summarizeUnits(iterable $rows): string
    {
        $totals = [];
        foreach ($rows as $row) {
            $qty = is_array($row) ? (float) ($row['qty'] ?? 0) : (float) ($row->qty ?? 0);
            if ($qty <= 0) {
                continue;
            }
            $unitRaw = is_array($row) ? ($row['unit'] ?? 'Pcs') : ($row->unit ?? 'Pcs');
            $unit = static::normalizeUnit(is_string($unitRaw) ? $unitRaw : null);
            $totals[$unit] = round(($totals[$unit] ?? 0.0) + $qty, 2);
        }

        if (empty($totals)) {
            return '0 Pcs';
        }

        $parts = [];
        foreach ($totals as $unit => $sum) {
            $parts[] = static::format($sum) . ' ' . $unit;
        }

        return implode(' · ', $parts);
    }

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
