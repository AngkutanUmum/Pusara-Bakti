<?php

namespace App\Enums;

enum TahapItem: string
{
    case PersiapanArea = 'persiapan_area';
    case Memandikan = 'memandikan';
    case Mengkafani = 'mengkafani';
    case Evakuasi = 'evakuasi';
    case Pengantaran = 'pengantaran';
}
