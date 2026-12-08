<?php

namespace App\Services;

use App\Models\Anggota;
use App\Models\Tagihan;
use Illuminate\Support\Collection;

/**
 * Aturan tunggakan bersama (Fase 3 penutupan kasus dan dasbor Fase 4).
 * Tagihan boleh sudah dimuat dengan withSum('pembayaran as terbayar_sum', 'jumlah') agar tidak N+1.
 */
class TunggakanService
{
    /**
     * Berpotensi hilang hak (aturan 24 bulan): tagihan tahun acuan-1 dan acuan-2 keduanya ada dan terbayar 0.
     * Bekerja pada koleksi tagihan yang sudah dimuat (mis. yang terkunci saat penutupan kasus).
     *
     * @param  Collection<int, Tagihan>  $tagihan
     */
    public static function berpotensiHilangHak(Collection $tagihan, int $tahunAcuan): bool
    {
        return collect([$tahunAcuan - 1, $tahunAcuan - 2])->every(function (int $th) use ($tagihan) {
            $t = $tagihan->firstWhere('tahun', $th);

            return $t !== null && self::terbayar($t) === 0;
        });
    }

    /** @return array{tahun:int, sisa:int, berpotensiHilangHak:bool} */
    public function hitung(Anggota $a, ?int $tahunAcuan = null): array
    {
        return $this->dariTagihan($a->tagihan()->withSum('pembayaran as terbayar_sum', 'jumlah')->get(), $tahunAcuan);
    }

    /**
     * tahun = jumlah tagihan tahun sebelum acuan yang masih ada sisanya (diputihkan tidak dihitung), sisa = totalnya.
     *
     * @param  Collection<int, Tagihan>  $tagihan
     * @return array{tahun:int, sisa:int, berpotensiHilangHak:bool}
     */
    public function dariTagihan(Collection $tagihan, ?int $tahunAcuan = null): array
    {
        $acuan = $tahunAcuan ?? (int) now()->year;
        $belumLunas = $tagihan->filter(fn (Tagihan $t) => $t->tahun < $acuan && self::sisa($t) > 0);

        return [
            'tahun' => $belumLunas->count(),
            'sisa' => (int) $belumLunas->sum(fn (Tagihan $t) => self::sisa($t)),
            'berpotensiHilangHak' => self::berpotensiHilangHak($tagihan, $acuan),
        ];
    }

    private static function terbayar(Tagihan $t): int
    {
        return array_key_exists('terbayar_sum', $t->getAttributes()) ? (int) $t->getAttribute('terbayar_sum') : $t->terbayar();
    }

    private static function sisa(Tagihan $t): int
    {
        return $t->diputihkan() ? 0 : max(0, (int) $t->jumlah - self::terbayar($t));
    }
}
