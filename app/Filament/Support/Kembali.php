<?php

namespace App\Filament\Support;

use Filament\Resources\Pages\CreateRecord;
use Filament\Resources\Pages\EditRecord;
use Filament\Resources\Pages\ViewRecord;

/** Tombol "← Kembali ke …" untuk pengguna 40+: selalu ke halaman induk yang pasti, bukan riwayat browser. */
class Kembali
{
    /** Render hook PAGE_START: hanya di halaman Buat/Ubah/Lihat, menuju daftar resource-nya. */
    public static function keDaftar(array $scopes): string
    {
        $halaman = collect($scopes)->first(fn (string $s) => is_subclass_of($s, CreateRecord::class)
            || is_subclass_of($s, EditRecord::class) || is_subclass_of($s, ViewRecord::class));
        $resource = $halaman ? $halaman::getResource() : null;

        if (! $resource || ! $resource::hasPage('index')) {
            return '';
        }

        return view('filament.kembali', [
            'url' => $resource::getUrl('index'),
            'label' => $resource::getTitleCasePluralModelLabel(),
        ])->render();
    }

    /** Render hook SIMPLE_PAGE_START di halaman masuk/daftar/lupa sandi; juga menandai tab ini sudah lewat halaman masuk. */
    public static function keHalamanDepan(): string
    {
        return view('filament.kembali', ['url' => url('/'), 'label' => 'halaman depan'])->render()
            ."<script>sessionStorage.setItem('pb-tab', '1')</script>";
    }
}
