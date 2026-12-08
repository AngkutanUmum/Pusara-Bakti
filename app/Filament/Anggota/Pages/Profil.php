<?php

namespace App\Filament\Anggota\Pages;

use App\Enums\StatusKasus;
use App\Filament\Anggota\Resources\TagihanSayaResource;
use App\Models\Anggota;
use App\Models\Kasus;
use App\Models\Tagihan;
use App\Support\Rupiah;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Auth;

/** Profil keluarga: data KK sendiri, hanya baca (perubahan lewat permintaan ke pengurus). */
class Profil extends Page
{
    protected static string $view = 'filament.anggota.profil';

    protected static ?string $slug = 'profil';

    protected static ?string $title = 'Profil keluarga';

    protected static ?string $navigationLabel = 'Profil';

    protected static ?string $navigationIcon = 'heroicon-o-identification';

    protected static ?int $navigationSort = -2;

    public function getAnggota(): Anggota
    {
        return Auth::guard('anggota')->user()->anggota()->with('wilayah')->firstOrFail();
    }

    /** @return array{tahun:int, status:string} */
    public function getIuranTahunIni(): array
    {
        $tahun = (int) now()->year;
        $t = Tagihan::where('anggota_id', $this->getAnggota()->id)->where('tahun', $tahun)->first();

        return ['tahun' => $tahun, 'status' => $t ? TagihanSayaResource::status($t).($t->lunas() ? '' : ' (sisa '.Rupiah::format($t->sisa()).')') : 'Belum ada tagihan'];
    }

    public function getKasusBerjalan(): int
    {
        return Kasus::where('anggota_id', $this->getAnggota()->id)->where('status', '!=', StatusKasus::Ditutup->value)->count();
    }
}
