<?php

namespace App\Enums;

enum StatusAkunAnggota: string
{
    case Menunggu = 'menunggu';
    case Aktif = 'aktif';
    case Ditolak = 'ditolak';
    case Diblokir = 'diblokir';
}
