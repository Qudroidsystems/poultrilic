<?php

namespace App\Support;

/** Land sizes: acres, hectares, square metres, square feet and local "plots" (size set in Prices & Costs). */
class Area
{
    public const UNITS = ['acre' => 'acres', 'hectare' => 'hectares', 'm2' => 'm²', 'ft2' => 'ft²', 'plot' => 'plots'];

    private const SINGULAR = ['acre' => 'acre', 'hectare' => 'hectare', 'm2' => 'm²', 'ft2' => 'ft²', 'plot' => 'plot'];

    public static function factor(string $unit): float
    {
        return match ($unit) {
            'acre' => 4046.8564224,
            'hectare' => 10000.0,
            'ft2' => 0.09290304,
            'plot' => (float) FarmSettings::get('plot_size_m2'),
            default => 1.0,
        };
    }

    public static function toM2(float $value, ?string $unit): float
    {
        return round($value * self::factor($unit ?: 'm2'), 4);
    }

    public static function fromM2(float $m2, string $unit): float
    {
        return $m2 / self::factor($unit);
    }

    public static function label(float $value, ?string $unit): string
    {
        $unit = $unit ?: 'm2';
        $num = number_format($value, $value >= 1000 ? 0 : 2, '.', ',');
        if (str_contains($num, '.')) {
            $num = rtrim(rtrim($num, '0'), '.');
        }
        $word = in_array($unit, ['m2', 'ft2'], true) || $value == 1 ? self::SINGULAR[$unit] : self::UNITS[$unit];

        return $num . ' ' . $word;
    }

    /** "0.12 acre · 0.05 ha · 1.08 plots · 500 m²" for any area. */
    public static function summary(float $m2): string
    {
        if ($m2 <= 0) {
            return '—';
        }
        $fmt = fn ($v) => rtrim(rtrim(number_format($v, 2, '.', ','), '0'), '.');

        return $fmt(self::fromM2($m2, 'acre')) . ' acre · ' . $fmt(self::fromM2($m2, 'hectare')) . ' ha · '
            . $fmt(self::fromM2($m2, 'plot')) . ' plots · ' . number_format($m2) . ' m²';
    }
}
