<?php

namespace App\Filament\Pages;

use App\Exports\RekapKasusExport;
use App\Filament\Concerns\MenuPengurus;
use App\Filament\Concerns\PilihPeriode;
use App\Services\LaporanService;
use Filament\Pages\Page;

class RekapKasus extends Page
{
    use MenuPengurus;
    use PilihPeriode;

    protected static string $kunciMenu = 'rekap_kasus';

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static ?string $title = 'Rekap Kasus';

    protected static ?string $slug = 'rekap-kasus';

    protected static string $view = 'filament.pages.rekap-kasus';

    public static function canAccess(): bool
    {
        return auth()->user()?->bisaLihatLaporan() ?? false;
    }

    protected function getViewData(): array
    {
        [$dari, $sampai] = $this->periode();

        return [
            'r' => app(LaporanService::class)->rekapKasus($dari, $sampai),
            'jenis' => RekapKasusExport::JENIS,
        ] + $this->dataPeriode($dari, $sampai);
    }
}
