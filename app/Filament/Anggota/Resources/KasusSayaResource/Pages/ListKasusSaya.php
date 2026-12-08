<?php

namespace App\Filament\Anggota\Resources\KasusSayaResource\Pages;

use App\Filament\Anggota\Resources\KasusSayaResource;
use Filament\Resources\Pages\ListRecords;

class ListKasusSaya extends ListRecords
{
    protected static string $resource = KasusSayaResource::class;

    /** Kartu per baris untuk layar < 768px (lihat filament.anggota.daftar-kartu). */
    public const KARTU = 'anggota.kartu-kasus';

    protected static string $view = 'filament.anggota.daftar-kartu';
}
