<?php

namespace App\Filament\Anggota\Resources\TagihanSayaResource\Pages;

use App\Filament\Anggota\Resources\TagihanSayaResource;
use Filament\Resources\Pages\ListRecords;

class ListTagihanSaya extends ListRecords
{
    protected static string $resource = TagihanSayaResource::class;

    /** Kartu per baris untuk layar < 768px (lihat filament.anggota.daftar-kartu). */
    public const KARTU = 'anggota.kartu-tagihan';

    protected static string $view = 'filament.anggota.daftar-kartu';
}
