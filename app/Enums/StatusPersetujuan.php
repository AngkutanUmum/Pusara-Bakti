<?php

namespace App\Enums;

enum StatusPersetujuan: string
{
    case Menunggu = 'menunggu';
    case Disetujui = 'disetujui';
    case Ditolak = 'ditolak';
    case Dibatalkan = 'dibatalkan';
    case Terpakai = 'terpakai';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function warna(): string
    {
        return match ($this) {
            self::Menunggu => 'warning',
            self::Disetujui => 'success',
            self::Ditolak => 'danger',
            self::Dibatalkan => 'gray',
            self::Terpakai => 'info',
        };
    }
}
