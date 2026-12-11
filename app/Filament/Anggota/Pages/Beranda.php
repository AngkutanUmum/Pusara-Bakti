<?php

namespace App\Filament\Anggota\Pages;

use App\Enums\StatusKasus;
use App\Filament\Anggota\Resources\KasusSayaResource;
use App\Filament\Anggota\Resources\TagihanSayaResource;
use App\Models\Tagihan;
use Filament\Pages\Dashboard;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Halaman awal panel anggota (`/anggota`): satu ringkasan iuran tahun ini, satu tombol utama, dan kartu
 * layanan hanya bila ada kasus berjalan. Data lewat query resource yang sudah dibatasi pada KK sendiri.
 */
class Beranda extends Dashboard
{
    protected static string $view = 'filament.anggota.beranda';

    protected static ?int $navigationSort = -3;

    protected static ?string $navigationIcon = 'heroicon-o-home';

    public function getTitle(): string
    {
        return __('istilah_anggota.beranda');
    }

    public static function getNavigationLabel(): string
    {
        return __('istilah_anggota.beranda');
    }

    public function getSubheading(): ?string
    {
        return 'Keluarga '.(Auth::guard('anggota')->user()->anggota->kartuKeluarga?->kepala?->nama ?? '');
    }

    public function getTahun(): int
    {
        return (int) now()->year;
    }

    public function getTagihanTahunIni(): ?Tagihan
    {
        return TagihanSayaResource::getEloquentQuery()->denganTerbayar()->where('tahun', $this->getTahun())->first();
    }

    public function getKasusBerjalan(): Collection
    {
        return KasusSayaResource::getEloquentQuery()
            ->where('status', '!=', StatusKasus::Ditutup->value)
            ->orderByDesc('tanggal_lapor')
            ->get();
    }
}
