<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\MenuPengurus;
use App\Services\LaporanService;
use Filament\Pages\Page;

class KepatuhanIuran extends Page
{
    use MenuPengurus;

    protected static string $kunciMenu = 'kepatuhan_iuran';

    protected static ?string $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?string $title = 'Kepatuhan Iuran per Wilayah';

    protected static ?string $slug = 'kepatuhan-iuran';

    protected static string $view = 'filament.pages.kepatuhan-iuran';

    public ?int $tahun = null; // kosong = tahun ini

    public static function canAccess(): bool
    {
        return auth()->user()?->bisaLihatLaporan() ?? false;
    }

    public function mount(): void
    {
        $this->tahun = now()->year;
    }

    protected function getViewData(): array
    {
        $baris = app(LaporanService::class)->kepatuhan($this->tahun ?: now()->year);
        $terdaftar = $baris->sum('terdaftar');
        $lunas = $baris->sum('lunas');

        return [
            'baris' => $baris,
            'total' => [
                'terdaftar' => $terdaftar,
                'lunas' => $lunas,
                'persen' => $terdaftar > 0 ? round($lunas / $terdaftar * 100, 1) : 0.0,
                'infaq_yayasan' => $baris->sum('infaq_yayasan'),
            ],
            'tahunPilihan' => range(now()->year + 1, 2017),
        ];
    }
}
