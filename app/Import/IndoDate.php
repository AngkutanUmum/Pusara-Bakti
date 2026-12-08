<?php

namespace App\Import;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/** Mengenali tanggal campur dari workbook lama; selain pola yang dikenal → null (tidak menebak). */
class IndoDate
{
    private const BULAN = [
        'jan' => 1, 'januari' => 1,
        'feb' => 2, 'peb' => 2, 'februari' => 2, 'pebruari' => 2,
        'mar' => 3, 'maret' => 3,
        'apr' => 4, 'aprl' => 4, 'april' => 4,
        'mei' => 5, 'may' => 5,
        'jun' => 6, 'juni' => 6,
        'jul' => 7, 'juli' => 7,
        'agu' => 8, 'agt' => 8, 'agst' => 8, 'ags' => 8, 'agus' => 8, 'agustus' => 8, 'aug' => 8,
        'sep' => 9, 'sept' => 9, 'september' => 9,
        'okt' => 10, 'oktober' => 10, 'oct' => 10,
        'nov' => 11, 'nop' => 11, 'november' => 11, 'nopember' => 11,
        'des' => 12, 'desember' => 12, 'dec' => 12,
    ];

    // Serial Excel hanya diterima untuk 1 Jan 2000 – 31 Des 2099 agar angka biasa tidak terbaca sebagai tanggal.
    private const SERIAL_MIN = 36526;

    private const SERIAL_MAX = 73050;

    public static function parse(mixed $nilai): ?CarbonImmutable
    {
        if ($nilai instanceof DateTimeInterface) {
            return CarbonImmutable::instance($nilai)->startOfDay();
        }

        if (is_int($nilai) || is_float($nilai)) {
            if ($nilai < self::SERIAL_MIN || $nilai > self::SERIAL_MAX) {
                return null;
            }

            return CarbonImmutable::instance(ExcelDate::excelToDateTimeObject(floor($nilai)))->startOfDay();
        }

        if (! is_string($nilai)) {
            return null;
        }

        $teks = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $nilai)));

        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $teks, $m)) {
            return self::buat((int) $m[1], (int) $m[2], (int) $m[3]);
        }

        // Hari-bulan-tahun angka, seperti di buku kas lama: "07-01-'17", "10/1/2017".
        if (preg_match("/^(\d{1,2})[-\/.](\d{1,2})[-\/.]'?(\d{4}|\d{2})$/", $teks, $m)) {
            return self::buat(strlen($m[3]) === 2 ? 2000 + (int) $m[3] : (int) $m[3], (int) $m[2], (int) $m[1]);
        }

        if (preg_match('/^(\d{1,2}) ?([a-z]+)\.? ?(\d{4}|\d{2})$/', $teks, $m) && isset(self::BULAN[$m[2]])) {
            $tahun = strlen($m[3]) === 2 ? 2000 + (int) $m[3] : (int) $m[3];

            return self::buat($tahun, self::BULAN[$m[2]], (int) $m[1]);
        }

        return null;
    }

    private static function buat(int $tahun, int $bulan, int $hari): ?CarbonImmutable
    {
        return checkdate($bulan, $hari, $tahun) ? CarbonImmutable::create($tahun, $bulan, $hari) : null;
    }
}
