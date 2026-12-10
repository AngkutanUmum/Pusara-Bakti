<?php

namespace App\Services;

use App\Enums\StatusAnggota;
use App\Models\Anggota;
use App\Models\Tagihan;
use App\Models\TarifIuran;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TagihanService
{
    public function buatUntukTahun(int $tahun): int
    {
        $tarif = TarifIuran::untukTahun($tahun)
            ?? throw new RuntimeException("Tarif iuran tahun {$tahun} belum diatur.");

        return DB::transaction(function () use ($tahun, $tarif) {
            $dibuat = 0;

            Anggota::where('status', StatusAnggota::Aktif)
                ->where(fn ($q) => $q->whereNull('tahun_gabung')->orWhere('tahun_gabung', '<=', $tahun))
                ->whereDoesntHave('tagihan', fn ($q) => $q->where('tahun', $tahun))
                // Per id, bukan offset: tiap tagihan baru mengeluarkan anggota dari hasil, offset jadi melompati sisanya.
                ->lazyById()->each(function (Anggota $a) use ($tahun, $tarif, &$dibuat) {
                    Tagihan::create(['anggota_id' => $a->id, 'tahun' => $tahun, 'jumlah' => $tarif->total]);
                    $dibuat++;
                });

            return $dibuat;
        });
    }
}
