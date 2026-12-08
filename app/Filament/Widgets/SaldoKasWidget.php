<?php

namespace App\Filament\Widgets;

use App\Enums\AkunKas;
use App\Services\LaporanService;
use App\Support\Rupiah;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class SaldoKasWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getHeading(): ?string
    {
        return 'Saldo Kas';
    }

    protected function getStats(): array
    {
        $perAkun = app(LaporanService::class)->saldoPerAkun(now());
        $stats = [Stat::make('Total Saldo Kas', Rupiah::format(array_sum($perAkun)))];

        foreach (AkunKas::cases() as $akun) {
            $stats[] = Stat::make(strtoupper($akun->value), Rupiah::format($perAkun[$akun->value] ?? 0));
        }

        return $stats;
    }
}
