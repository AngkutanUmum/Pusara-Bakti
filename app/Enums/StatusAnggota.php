<?php

namespace App\Enums;

enum StatusAnggota: string
{
    case Aktif = 'aktif';
    case Pindah = 'pindah';
    case Meninggal = 'meninggal';
    case Nonaktif = 'nonaktif';
}
