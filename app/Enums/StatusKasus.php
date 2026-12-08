<?php

namespace App\Enums;

enum StatusKasus: string
{
    case Dilaporkan = 'dilaporkan';
    case Pengurusan = 'pengurusan';
    case Pengiriman = 'pengiriman';
    case Dimakamkan = 'dimakamkan';
    case Ditutup = 'ditutup';

    public function urutan(): int
    {
        return array_search($this, self::cases(), true);
    }
}
