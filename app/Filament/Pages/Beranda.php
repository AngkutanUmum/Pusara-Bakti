<?php

namespace App\Filament\Pages;

use App\Enums\Peran;
use App\Filament\Concerns\MenuPengurus;
use App\Filament\Widgets\AmbulansWidget;
use App\Filament\Widgets\DukaWidget;
use App\Filament\Widgets\KepatuhanWidget;
use App\Filament\Widgets\PerluTindakanWidget;
use App\Filament\Widgets\SaldoKasWidget;
use Filament\Pages\Dashboard;

/** Dasbor panel pengurus dengan istilah "Beranda"; rute tetap 'dashboard'. */
class Beranda extends Dashboard
{
    use MenuPengurus;

    protected static string $kunciMenu = 'beranda';

    protected static ?string $slug = 'dashboard';

    public function getTitle(): string
    {
        return static::getNavigationLabel();
    }

    /** Pimpinan hanya melihat ringkasan (tampilan saja; izin widget tidak berubah). */
    public function getWidgets(): array
    {
        $semua = parent::getWidgets();

        return auth()->user()?->peran === Peran::Pimpinan
            ? array_values(array_intersect($semua, [PerluTindakanWidget::class, SaldoKasWidget::class, KepatuhanWidget::class, DukaWidget::class, AmbulansWidget::class]))
            : $semua;
    }
}
