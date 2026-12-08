<?php

namespace App\Filament\Anggota\Resources\PermintaanSayaResource\Pages;

use App\Filament\Anggota\Resources\PermintaanSayaResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPermintaanSaya extends ListRecords
{
    protected static string $resource = PermintaanSayaResource::class;

    /** Kartu per baris untuk layar < 768px (lihat filament.anggota.daftar-kartu). */
    public const KARTU = 'anggota.kartu-permintaan';

    protected static string $view = 'filament.anggota.daftar-kartu';

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('istilah_anggota.ajukan_perubahan'))];
    }
}
