<?php

namespace App\Enums;

enum StatusPermintaan: string
{
    case Menunggu = 'menunggu';
    case Disetujui = 'disetujui';
    case Ditolak = 'ditolak';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
