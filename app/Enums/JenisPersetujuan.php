<?php

namespace App\Enums;

enum JenisPersetujuan: string
{
    case UangDuka = 'uang_duka';
    case Santunan = 'santunan';
    case Pengadaan = 'pengadaan';
    case Perbaikan = 'perbaikan';
    case SetoranYayasan = 'setoran_yayasan';
    case KoreksiKas = 'koreksi_kas';

    public function label(): string
    {
        return match ($this) {
            self::UangDuka => 'Uang duka',
            self::Santunan => 'Santunan',
            self::Pengadaan => 'Pengadaan',
            self::Perbaikan => 'Perbaikan',
            self::SetoranYayasan => 'Setoran Yayasan',
            self::KoreksiKas => 'Koreksi kas',
        };
    }

    /** Jenis yang selalu wajib persetujuan, apa pun pengaturannya. */
    public function selaluWajib(): bool
    {
        return in_array($this, [self::UangDuka, self::Santunan], true);
    }
}
