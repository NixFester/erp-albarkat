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
                ? number_format((float) $state, 0, ',', '.')
                : null)
            ->dehydrateStateUsing(function (mixed $state): ?float {
                if ($state === null || $state === '') {
                    return null;
                }

                if (is_numeric($state)) {
                    return (float) $state;
                }

                $digits = preg_replace('/[^0-9]/', '', (string) $state);

                return $digits === '' ? null : (float) $digits;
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
     * Format a numeric value consistently as Indonesian Rupiah (Rp 1.000.000).
     */
    public static function format(float | int | string | null $amount): string
    {
        $numeric = is_numeric($amount) ? (float) $amount : 0.0;

        return 'Rp ' . number_format($numeric, 0, ',', '.');
    }
}
