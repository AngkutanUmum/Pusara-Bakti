<?php

namespace App\Import;

/**
 * Memisah sel nama mentah: "Nama/alias1/alias2 (catatan) + tambahan".
 * Kurung berisi "gabung YYYY" atau hanya "YYYY" → tahun_gabung; kurung lain dan bagian setelah "+" → catatan.
 */
class NameNormalizer
{
    /** @return array{nama:string, alias:string[], catatan:?string, tahun_gabung:?int} */
    public static function pisah(string $mentah): array
    {
        $teks = self::rapikan($mentah);
        $catatan = [];
        $tahunGabung = null;

        if (($plus = mb_strpos($teks, '+')) !== false) {
            $catatan[] = self::rapikan(mb_substr($teks, $plus + 1));
            $teks = mb_substr($teks, 0, $plus);
        }

        // Kurung yang tidak ditutup tetap dibaca sampai akhir teks.
        $teks = preg_replace_callback('/\(([^)]*)\)?/u', function ($m) use (&$catatan, &$tahunGabung) {
            $isi = self::rapikan($m[1]);
            if (preg_match('/^(?:gabung\s*)?((?:19|20)\d{2})$/iu', $isi, $t)) {
                $tahunGabung = (int) $t[1];
            } elseif ($isi !== '') {
                $catatan[] = $isi;
            }

            return ' ';
        }, $teks);

        $bagian = array_values(array_filter(array_map(self::rapikan(...), explode('/', $teks)), fn ($s) => $s !== ''));

        $catatan = array_filter($catatan, fn ($s) => $s !== '');

        return [
            'nama' => $bagian[0] ?? '',
            'alias' => array_slice($bagian, 1),
            'catatan' => $catatan ? implode('; ', $catatan) : null,
            'tahun_gabung' => $tahunGabung,
        ];
    }

    /** Kunci pencocokan: huruf kecil, spasi dirapikan. */
    public static function normal(string $nama): string
    {
        return mb_strtolower(self::rapikan($nama));
    }

    private static function rapikan(string $s): string
    {
        return trim(preg_replace('/\s+/u', ' ', $s));
    }
}
