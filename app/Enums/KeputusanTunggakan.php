<?php

namespace App\Enums;

enum KeputusanTunggakan: string
{
    case TidakAda = 'tidak_ada';
    case DibebankanPenerus = 'dibebankan_penerus';
    case Diputihkan = 'diputihkan';
    case DicatatManual = 'dicatat_manual';

    public function label(): string
    {
        return match ($this) {
            self::TidakAda => 'Tidak ada tunggakan',
            self::DibebankanPenerus => 'Dibebankan ke penerus',
            self::Diputihkan => 'Diputihkan (tidak mampu)',
            self::DicatatManual => 'Tetap tercatat belum lunas (diselesaikan manual)',
        };
    }
}
