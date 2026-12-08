<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\MenuPengurus;
use App\Filament\Concerns\PilihPeriode;
use App\Services\LaporanService;
use Filament\Pages\Page;

class LaporanKeuangan extends Page
{
    use MenuPengurus;
    use PilihPeriode;

    protected static string $kunciMenu = 'laporan_keuangan';

    protected static ?string $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static ?string $title = 'Laporan Keuangan';

    protected static ?string $slug = 'laporan-keuangan';

    protected static string $view = 'filament.pages.laporan-keuangan';

    public static function canAccess(): bool
    {
        return auth()->user()?->bisaLihatLaporan() ?? false;
    }

    protected function getViewData(): array
    {
        [$dari, $sampai] = $this->periode();
        $laporan = app(LaporanService::class);

        return [
            'r' => $laporan->ringkasan($dari, $sampai),
            'akun' => $laporan->saldoPerAkun($sampai),
        ] + $this->dataPeriode($dari, $sampai);
    }
}
