<?php

namespace App\Enums;

enum JenisAlmarhum: string
{
    case AnggotaUtama = 'anggota_utama';
    case Keluarga = 'keluarga';
    case BukanAnggota = 'bukan_anggota';
}
