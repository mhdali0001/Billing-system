<?php

namespace App\Support;

/**
 * كل المبالغ في النظام بالدولار. الحسابات تتم بالسنت (أعداد صحيحة)
 * لتجنّب أخطاء التقريب، ثم تُخزَّن بخانتين عشريتين.
 */
final class Money
{
    public static function toCents(string|int|float|null $amount): int
    {
        if ($amount === null || $amount === '') {
            return 0;
        }

        return (int) round(((float) $amount) * 100);
    }

    public static function fromCents(int $cents): string
    {
        return number_format($cents / 100, 2, '.', '');
    }

    public static function format(string|int|float|null $amount): string
    {
        $value = round((float) $amount, 2);

        return ($value < 0 ? '-' : '').'$'.number_format(abs($value), 2);
    }

    /** للكميات: 2 بدلاً من 2.00، و1.5 بدلاً من 1.50 */
    public static function quantity(string|int|float|null $quantity): string
    {
        $formatted = number_format((float) $quantity, 2, '.', ',');

        return rtrim(rtrim($formatted, '0'), '.');
    }
}
