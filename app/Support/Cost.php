<?php

namespace App\Support;

final class Cost
{
    public static function input(mixed $value): ?float
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }

        return (float) $value;
    }

    public static function unit(mixed $amount, mixed $percentage, float $price, mixed $additional): ?float
    {
        $amount = self::input($amount);
        $percentage = self::input($percentage);
        $additional = self::input($additional);

        if ($amount === null && $percentage === null && $additional === null) {
            return null;
        }

        return round(($amount ?? 0.0) + (($percentage ?? 0.0) / 100 * $price) + ($additional ?? 0.0), 4);
    }

    public static function field(mixed $value): string
    {
        $value = self::input($value);
        if ($value === null) {
            return '';
        }

        return rtrim(rtrim(number_format($value, 4, '.', ''), '0'), '.');
    }
}
