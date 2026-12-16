<?php

namespace App\Filament\Support;

use Filament\Forms\Components\TextInput;
use Filament\Support\RawJs;

class RupiahInput
{
    /**
     * Build a senior-friendly Indonesian Rupiah text input that formats
     * thousands live with dots (1000000 -> 1.000.000) while storing clean numbers.
     */
    public static function make(string $name, ?string $label = null): TextInput
    {
        $input = TextInput::make($name)
            ->prefix('Rp')
            ->inputMode('numeric')
            ->mask(RawJs::make("\$money(\$input, ',', '.', 0)"))
            ->stripCharacters('.')
            ->numeric()
            ->minValue(0)
            ->formatStateUsing(fn (mixed $state): ?string => filled($state)
                ? number_format(static::parse($state), 0, ',', '.')
                : null)
            ->dehydrateStateUsing(function (mixed $state): ?float {
                if ($state === null || $state === '') {
                    return null;
                }

                return static::parse($state);
            })
            ->extraInputAttributes([
                'class' => 'tabular-nums text-base',
            ]);

        if ($label !== null) {
            $input->label($label);
        }

        return $input;
    }

    /**
     * Parse an Indonesian dot-thousands Rupiah value (e.g. "100.000" -> 100000.0)
     * while preserving genuine SQL decimal strings (e.g. "100000.00" -> 100000.0).
     */
    public static function parse(mixed $value): float
    {
        if ($value === null || $value === '') {
            return 0.0;
        }

        if (is_int($value) || is_float($value)) {
            return (float) $value;
        }

        $str = trim((string) $value);
        if ($str === '') {
            return 0.0;
        }

        if (preg_match('/^-?\d+(\.\d{1,2})?$/', $str) === 1) {
            return (float) $str;
        }

        $withoutThousands = str_replace('.', '', $str);
        $cleaned = preg_replace('/[^0-9,\-]/', '', $withoutThousands) ?? '';
        $normalized = str_replace(',', '.', $cleaned);

        return is_numeric($normalized) ? (float) $normalized : 0.0;
    }

    /**
     * Format a numeric value consistently as Indonesian Rupiah (Rp 1.000.000).
     */
    public static function format(float | int | string | null $amount): string
    {
        $numeric = static::parse($amount);

        return 'Rp ' . number_format($numeric, 0, ',', '.');
    }
}
