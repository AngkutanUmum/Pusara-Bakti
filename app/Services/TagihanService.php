<?php

namespace App\Services;

use App\Models\Anggota;
use App\Models\Tagihan;
use App\Models\TarifIuran;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class TagihanService
{
    public function buatUntukTahun(int $tahun): int
    {
        TarifIuran::untukTahun($tahun) ?? throw new RuntimeException("Tarif iuran tahun {$tahun} belum diatur.");

        return DB::transaction(function () use ($tahun) {
            $dibuat = 0;
            // Penunggak dua tahun dinonaktifkan dulu agar tidak ditagih lagi.
            app(StatusIuranService::class)->perbaruiSemua();

            Anggota::ditagih()
                ->where(fn ($q) => $q->whereNull('tahun_gabung')->orWhere('tahun_gabung', '<=', $tahun))
                ->whereDoesntHave('tagihan', fn ($q) => $q->where('tahun', $tahun))
                // Per id, bukan offset: tiap tagihan baru mengeluarkan anggota dari hasil, offset jadi melompati sisanya.
                ->lazyById()->each(function (Anggota $a) use ($tahun, &$dibuat) {
                    Tagihan::create(['anggota_id' => $a->id, 'kartu_keluarga_id' => $a->kartu_keluarga_id, 'tahun' => $tahun]);
                    $dibuat++;
                });

            return $dibuat;
        });
    }
}
