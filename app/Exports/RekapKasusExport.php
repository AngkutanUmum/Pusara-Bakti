<?php

namespace App\Exports;

use Carbon\CarbonInterface;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

class RekapKasusExport implements FromArray, ShouldAutoSize
{
    public const JENIS = ['anggota_utama' => 'Anggota utama', 'keluarga' => 'Keluarga anggota', 'bukan_anggota' => 'Bukan anggota'];

    /** @param array<string, mixed> $rekap hasil LaporanService::rekapKasus */
    public function __construct(
        private array $rekap,
        private CarbonInterface $dari,
        private CarbonInterface $sampai,
    ) {}

    public function array(): array
    {
        $r = $this->rekap;
        $baris = [
            ['Rekap Kasus Yayasan Pusara Bakti'],
            ['Periode (tanggal lapor)', $this->dari->format('d/m/Y').' - '.$this->sampai->format('d/m/Y')],
            [],
            ['Jumlah kasus per jenis almarhum'],
        ];
        foreach ($r['jumlah_per_jenis'] as $jenis => $n) {
            $baris[] = [self::JENIS[$jenis] ?? $jenis, $n];
        }
        $baris[] = ['Total kasus', array_sum($r['jumlah_per_jenis'])];
        $baris[] = [];
        $baris[] = ['Jumlah kasus per wilayah'];
        foreach ($r['per_wilayah'] as $nama => $n) {
            $baris[] = [$nama, $n];
        }
        $baris[] = [];
        $baris[] = ['Uang (kas bertanggal dalam periode)'];
        $baris[] = ['Uang duka dibayar', $r['uang_duka']];
        $baris[] = ['Santunan dibayar', $r['santunan']];
        $baris[] = ['Biaya lapangan', $r['biaya_lapangan']];
        $baris[] = ['Penerimaan biaya bukan anggota', $r['penerimaan_non_anggota']];

        return $baris;
    }
}
