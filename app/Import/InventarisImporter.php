<?php

namespace App\Import;

use App\Models\Aset;
use App\Models\ImportIssue;
use PhpOffice\PhpSpreadsheet\IOFactory;

/**
 * Impor daftar inventaris (kepala NO | KETERANGAN | JUMLAH). Idempoten menurut nama rapi huruf kecil
 * (termasuk aset terhapus); aset yang sudah ada tidak diubah. Ambulans dipastikan ada; bila baru dibuat, dihitung `dibuat`.
 */
class InventarisImporter
{
    public function impor(string $path): InventarisHasil
    {
        $hasil = new InventarisHasil;
        $sheet = IOFactory::createReaderForFile($path)->listWorksheetNames($path)[0];

        $kolomNama = $kolomJumlah = null;
        foreach (SheetReader::baris($path, $sheet) as $no => $sel) {
            if ($kolomNama === null) {
                $kepala = array_map(fn ($v) => is_string($v) ? mb_strtoupper(trim($v)) : null, $sel);
                $nama = array_search('KETERANGAN', $kepala, true);
                $jumlah = array_search('JUMLAH', $kepala, true);
                if ($nama !== false && $jumlah !== false && in_array('NO', $kepala, true)) {
                    [$kolomNama, $kolomJumlah] = [$nama, $jumlah];
                }

                continue;
            }

            $nama = self::rapikan($sel[$kolomNama] ?? null);
            if ($nama === '') {
                continue;
            }
            $jumlah = self::jumlah($sel[$kolomJumlah] ?? null);
            if ($jumlah === null) {
                ImportIssue::firstOrCreate([
                    'sheet' => $sheet, 'baris' => $no, 'jenis' => 'jumlah_tidak_terbaca',
                    'pesan' => "Jumlah '{$nama}' bukan bilangan bulat ≥ 1: ".json_encode($sel[$kolomJumlah] ?? null),
                ]);
                $hasil->isu++;

                continue;
            }
            self::buat($nama, ['jumlah' => $jumlah]) ? $hasil->dibuat++ : $hasil->dilewati++;
        }

        if (self::buat('Ambulans', ['jumlah' => 1, 'lacak_kondisi' => false])) {
            $hasil->dibuat++;
        }

        return $hasil;
    }

    /** @return bool true bila dibuat, false bila sudah ada (termasuk terhapus) */
    private static function buat(string $nama, array $atribut): bool
    {
        if (Aset::withTrashed()->whereRaw('lower(nama) = ?', [mb_strtolower($nama)])->exists()) {
            return false;
        }
        Aset::create(['nama' => $nama] + $atribut);

        return true;
    }

    private static function rapikan(mixed $v): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', (string) $v));

        return $s === '' ? '' : mb_strtoupper(mb_substr($s, 0, 1)).mb_substr($s, 1);
    }

    private static function jumlah(mixed $v): ?int
    {
        if (is_string($v)) {
            $v = trim($v);
            $v = ctype_digit($v) ? (int) $v : null;
        } elseif (is_float($v)) {
            $v = floor($v) == $v ? (int) $v : null;
        }

        return is_int($v) && $v >= 1 ? $v : null;
    }
}
