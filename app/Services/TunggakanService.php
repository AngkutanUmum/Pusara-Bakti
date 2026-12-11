<?php

namespace App\Services;

use App\Models\Tagihan;
use Illuminate\Support\Collection;

/**
 * Aturan tunggakan bersama (Fase 3 penutupan kasus dan dasbor Fase 4).
 * Tagihan sebaiknya dimuat dengan Tagihan::denganTerbayar() agar tidak N+1.
 */
class TunggakanService
{
    /**
     * Berpotensi hilang hak (aturan 24 bulan): tahun acuan-1 dan acuan-2 keduanya punya tagihan dan total terbayarnya 0.
     * Koleksi boleh berisi tagihan beberapa orang satu KK; dihitung per tahun. Bekerja pada tagihan yang sudah dimuat.
     *
     * @param  Collection<int, Tagihan>  $tagihan
     */
    public static function berpotensiHilangHak(Collection $tagihan, int $tahunAcuan): bool
    {
        return collect([$tahunAcuan - 1, $tahunAcuan - 2])->every(function (int $th) use ($tagihan) {
            $tahunIni = $tagihan->where('tahun', $th);

            return $tahunIni->isNotEmpty() && $tahunIni->sum(fn (Tagihan $t) => self::terbayar($t)) === 0;
        });
    }

    /**
     * tahun = jumlah tahun (sebelum acuan) yang masih ada sisanya (diputihkan tidak dihitung), sisa = totalnya.
     *
     * @param  Collection<int, Tagihan>  $tagihan
     * @return array{tahun:int, sisa:int, berpotensiHilangHak:bool}
     */
    public function dariTagihan(Collection $tagihan, ?int $tahunAcuan = null): array
    {
        $acuan = $tahunAcuan ?? (int) now()->year;
        $belumLunas = $tagihan->filter(fn (Tagihan $t) => $t->tahun < $acuan && self::sisa($t) > 0);

        return [
            'tahun' => $belumLunas->pluck('tahun')->unique()->count(),
            'sisa' => (int) $belumLunas->sum(fn (Tagihan $t) => self::sisa($t)),
            'berpotensiHilangHak' => self::berpotensiHilangHak($tagihan, $acuan),
        ];
    }

    private static function terbayar(Tagihan $t): int
    {
        return $t->terbayar();
    }

    private static function sisa(Tagihan $t): int
    {
        return $t->sisa();
    }
}
