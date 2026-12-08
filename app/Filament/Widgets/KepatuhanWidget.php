<?php

namespace App\Filament\Widgets;

use App\Services\LaporanService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class KepatuhanWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 2;

    protected function getHeading(): ?string
    {
        return 'Kepatuhan Iuran';
    }

    protected function getStats(): array
    {
        $tahun = (int) now()->year;
        $baris = app(LaporanService::class)->kepatuhan($tahun);
        $terdaftar = (int) $baris->sum('terdaftar');
        $lunas = (int) $baris->sum('lunas');
        $persen = $terdaftar > 0 ? round($lunas / $terdaftar * 100, 1) : 0;

        return [
            Stat::make("Terdaftar {$tahun}", number_format($terdaftar, 0, ',', '.')),
            Stat::make("Lunas {$tahun}", number_format($lunas, 0, ',', '.')),
            Stat::make('Persentase Lunas', str_replace('.', ',', (string) $persen).'%'),
        ];
    }
}
