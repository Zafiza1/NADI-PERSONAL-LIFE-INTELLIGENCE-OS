<?php

namespace App\Modules\Finance;

/** Integer minor units everywhere; this only turns them into text for people. */
final class Money
{
    public static function format(int $minor, string $currency): string
    {
        $exp = config("money.exponents.$currency", 2);
        $digits = str_pad((string) abs($minor), $exp + 1, '0', STR_PAD_LEFT);
        $whole = $exp ? substr($digits, 0, -$exp) : $digits;
        $text = strrev(implode('.', str_split(strrev($whole), 3))).($exp ? ','.substr($digits, -$exp) : '');

        return ($minor < 0 ? '-' : '').($currency === 'IDR' ? 'Rp' : "$currency ").$text;
    }
}
