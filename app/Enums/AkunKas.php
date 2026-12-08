<?php

namespace App\Enums;

enum AkunKas: string
{
    case Bsi = 'bsi';
    case Tunai = 'tunai';
    case Lama = 'lama'; // data impor sebelum akun dipisah
}
