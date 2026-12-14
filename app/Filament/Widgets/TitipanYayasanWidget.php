<?php

namespace App\Filament\Widgets;

use App\Services\LaporanService;
use App\Support\Rupiah;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class TitipanYayasanWidget extends StatsOverviewWidget
{
    protected static ?int $sort = 3;

    protected function getHeading(): ?string
    {
        return 'Titipan Yayasan';
    }

    protected function getStats(): array
    {
        $hari = now();
        $t = app(LaporanService::class)->ringkasan($hari->copy()->startOfYear(), $hari)['titipan_yayasan'];

        return [
            Stat::make('Infaq Yayasan diterima', Rupiah::format($t['diterima'])),
            Stat::make('Disetor ke Yayasan', Rupiah::format($t['disetor'])),
            Stat::make('Sisa titipan', Rupiah::format($t['sisa'])),
        ];
    }
}
