<?php

namespace App\Filament\Widgets;

use App\Services\LaporanService;
use App\Support\Rupiah;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class SaldoKasWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getHeading(): ?string
    {
        return 'Saldo kas';
    }

    protected function getStats(): array
    {
        $perAkun = app(LaporanService::class)->saldoPerAkun(now());
        $stats = [$this->stat('Total saldo kas', array_sum($perAkun))];

        foreach ($perAkun as $akun => $saldo) {
            $stats[] = $this->stat(strtoupper($akun), $saldo);
        }

        return $stats;
    }

    private function stat(string $label, int|float $saldo): Stat
    {
        return Stat::make($label, Rupiah::format($saldo))->extraAttributes($saldo < 0 ? ['class' => 'saldo-minus'] : []);
    }
}
