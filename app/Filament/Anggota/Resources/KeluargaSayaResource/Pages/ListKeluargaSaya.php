<?php

namespace App\Filament\Anggota\Resources\KeluargaSayaResource\Pages;

use App\Filament\Anggota\Resources\KeluargaSayaResource;
use Filament\Resources\Pages\ListRecords;

class ListKeluargaSaya extends ListRecords
{
    protected static string $resource = KeluargaSayaResource::class;

    /** Kartu per baris untuk layar < 768px (lihat filament.anggota.daftar-kartu). */
    public const KARTU = 'anggota.kartu-keluarga';

    protected static string $view = 'filament.anggota.daftar-kartu';
}
