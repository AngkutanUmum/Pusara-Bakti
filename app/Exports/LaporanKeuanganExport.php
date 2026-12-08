<?php

namespace App\Exports;

use Carbon\CarbonInterface;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;

class LaporanKeuanganExport implements FromArray, ShouldAutoSize
{
    /** @param array<string, mixed> $ringkasan hasil LaporanService::ringkasan */
    public function __construct(
        private array $ringkasan,
        private CarbonInterface $dari,
        private CarbonInterface $sampai,
    ) {}

    public function array(): array
    {
        $r = $this->ringkasan;
        $baris = [
            ['Laporan Keuangan Yayasan Pusara Bakti'],
            ['Periode', $this->dari->format('d/m/Y').' - '.$this->sampai->format('d/m/Y')],
            [],
            ['Saldo awal', $r['saldo_awal']],
            [],
            ['Pemasukan per kategori'],
        ];
        foreach ($r['pemasukan'] as $nama => $jumlah) {
            $baris[] = [$nama, $jumlah];
        }
        $baris[] = ['Total pemasukan', $r['total_masuk']];
        $baris[] = [];
        $baris[] = ['Pengeluaran per kategori'];
        foreach ($r['pengeluaran'] as $nama => $jumlah) {
            $baris[] = [$nama, $jumlah];
        }
        $baris[] = ['Total pengeluaran', $r['total_keluar']];
        $baris[] = [];
        $baris[] = ['Saldo akhir', $r['saldo_akhir']];
        $baris[] = [];
        $baris[] = ['Titipan Infaq Yayasan (kumulatif sampai akhir periode)'];
        $baris[] = ['Diterima', $r['titipan_yayasan']['diterima']];
        $baris[] = ['Disetor', $r['titipan_yayasan']['disetor']];
        $baris[] = ['Sisa titipan', $r['titipan_yayasan']['sisa']];
        $baris[] = [];
        $baris[] = ['Saldo bersih Pusara Bakti', $r['saldo_bersih_pb']];

        return $baris;
    }
}
