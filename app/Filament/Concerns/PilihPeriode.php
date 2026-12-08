<?php

namespace App\Filament\Concerns;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/** Filter periode (bulan / tahun / rentang) bersama untuk halaman laporan. */
trait PilihPeriode
{
    public string $mode = 'bulan'; // bulan | tahun | rentang

    public ?int $bulan = null; // boleh kosong saat pengguna menghapus isian; periode() memakai bulan/tahun ini

    public ?int $tahun = null;

    public ?string $dari = null;

    public ?string $sampai = null;

    public function mount(): void
    {
        $this->bulan = now()->month;
        $this->tahun = now()->year;
        $this->dari = now()->startOfMonth()->toDateString();
        $this->sampai = now()->toDateString();
    }

    /** @return array{0: CarbonInterface, 1: CarbonInterface} */
    public function periode(): array
    {
        $tahun = $this->tahun ?: now()->year;
        $bulan = $this->bulan ?: now()->month;
        if ($this->mode === 'tahun') {
            $d = Carbon::create($tahun, 1, 1);

            return [$d, $d->copy()->endOfYear()->startOfDay()];
        }
        if ($this->mode === 'rentang') {
            try {
                $dari = Carbon::parse($this->dari)->startOfDay();
                $sampai = Carbon::parse($this->sampai)->startOfDay();
            } catch (\Throwable) {
                $dari = $sampai = now()->startOfDay();
            }

            return $dari->gt($sampai) ? [$sampai, $dari] : [$dari, $sampai];
        }
        $d = Carbon::create($tahun, max(1, min(12, $bulan)), 1);

        return [$d, $d->copy()->endOfMonth()->startOfDay()];
    }

    /** Data periode untuk komponen <x-laporan.filter-periode>. */
    protected function dataPeriode(CarbonInterface $dari, CarbonInterface $sampai): array
    {
        return [
            'tglDari' => $dari,
            'tglSampai' => $sampai,
            'query' => http_build_query(['dari' => $dari->toDateString(), 'sampai' => $sampai->toDateString()]),
        ];
    }
}
