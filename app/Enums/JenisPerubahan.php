<?php

namespace App\Enums;

enum JenisPerubahan: string
{
    case UbahKontak = 'ubah_kontak';
    case TambahKeluarga = 'tambah_keluarga';
    case UbahKeluarga = 'ubah_keluarga';
    case Lainnya = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::UbahKontak => 'Ubah nomor WA / alamat',
            self::TambahKeluarga => 'Tambah anggota keluarga',
            self::UbahKeluarga => 'Ubah data anggota keluarga',
            self::Lainnya => 'Lainnya',
        };
    }
}
