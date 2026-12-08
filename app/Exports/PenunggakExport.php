<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

class PenunggakExport implements FromArray, ShouldAutoSize
{
    /** @param Collection $penunggak hasil DasborService::penunggak */
    public function __construct(private Collection $penunggak) {}

    public function array(): array
    {
        $baris = [['Nama', 'Wilayah', 'Jumlah Tahun', 'Total Sisa', 'Berpotensi Kehilangan Hak']];
        foreach ($this->penunggak as $r) {
            $baris[] = [$r['anggota']->nama, $r['wilayah'], $r['tahun'], $r['sisa'], $r['berpotensiHilangHak'] ? 'Ya' : 'Tidak'];
        }

        return $baris;
    }
}
