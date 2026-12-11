<?php

namespace App\Enums;

enum JenisPerubahan: string
{
    case UbahKontak = 'ubah_kontak';
    case TambahAnggota = 'tambah_anggota';
    case UbahAnggota = 'ubah_anggota';
    case Lainnya = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::UbahKontak => 'Ubah nomor WA / alamat',
            self::TambahAnggota => 'Tambah anggota keluarga',
            self::UbahAnggota => 'Ubah data anggota keluarga',
            self::Lainnya => 'Lainnya',
        };
    }
}
