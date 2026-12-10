<?php

namespace App\Support;

class Rupiah
{
    public static function format(int|float|null $nilai): string
    {
        // Minus di depan Rp: -Rp1.150.000, bukan Rp-1.150.000.
        return ((int) $nilai < 0 ? '-' : '').'Rp'.number_format(abs((int) $nilai), 0, ',', '.');
    }
}
