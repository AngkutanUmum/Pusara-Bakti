<?php

/**
 * Membuat tests/fixtures/rt_contoh.xlsx — tiruan kecil sheet per RT (workbook asli belum tersedia).
 * Jalankan: /opt/homebrew/opt/php@8.3/bin/php tests/fixtures/buat_rt_contoh.php
 *
 * Tata letak (asumsi, lihat laporan Tugas 7):
 *  - baris 1 judul, baris 2 kosong, baris 3 kepala kolom;
 *  - kolom "No", "Nama", lalu per tahun 2016–2019 lima kolom:
 *    "Lunas YYYY", "Status byr YYYY", "Infaq Yysn", "Infaq PB", "Keterangan"
 *    (kepala Infaq/Keterangan tanpa tahun ikut tahun "Lunas" di kirinya);
 *  - kepala sengaja tidak seragam (huruf besar, spasi ganda) untuk menguji toleransi;
 *  - baris "Jumlah" di akhir adalah total, bukan anggota;
 *  - kolom tak dikenal: "Alamat" (setelah Nama) dan "Byr 2020" (paling kanan) harus masuk catatan + isu;
 *  - Keterangan 2017 Warsini berupa tanggal Excel asli (serial 42964, format tanggal = 17 Agu 2017);
 *  - Keterangan 2019 Joko S berupa angka biasa 50000 (bukan tanggal walau masuk rentang serial).
 */

require __DIR__.'/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$kepala = ['No', 'Nama', 'Alamat'];
foreach ([2016, 2017, 2018, 2019] as $th) {
    $lunas = $th === 2019 ? "LUNAS  {$th}" : "Lunas {$th}";
    $kepala = [...$kepala, $lunas, "Status byr {$th}", $th === 2018 ? 'Infaq  Yysn' : 'Infaq Yysn', 'Infaq PB', 'Keterangan'];
}

// [nama, [tahun => [lunas, status, yysn, pb, ket]]]
$anggota = [
    ['Dadang Syarifudin Manalu', [
        2016 => [100000, 'Lunas', null, null, 'bayar tunai'],
        'alamat' => 'Jl. Mawar 5',
        'byr2020' => 125000,
        2017 => [100000, 'Lunas', 6000, 4000, null],
        2018 => [100000, 'Lunas', 6000, 4000, null],
        2019 => [150000, 'Lunas', 6000, 29000, null],
    ]],
    ['Hendra Gunawan', [
        2018 => [200000, 'Lunas', 12000, 8000, 'byr 2017+2018'],
    ]],
    ['Warsini( pindah ke Taman Mini )', [
        2017 => [100000, 'Lunas', 6000, 4000, new DateTimeImmutable('2017-08-17')],
    ]],
    ['Joko S', [
        2019 => [125000, 'Lunas', 6000, 4000, 50000],
    ]],
    ['Joko Susanto', [
        2019 => ['lunas', 'Lunas', null, null, null],
    ]],
    ['Rina Kusumawati (gabung 2017)', [
        2018 => ['100.000', 'Lunas', 6000, 4000, '3 Juli 18'],
    ]],
];

$ss = new Spreadsheet;
$kepala[] = 'Byr 2020';
$ws = $ss->getActiveSheet();
$ws->setTitle('rt1');
$ws->setCellValue('A1', 'DAFTAR ANGGOTA PUSARA BAKTI RW 15 RT 01');
$ws->fromArray($kepala, null, 'A3');

$baris = 4;
foreach ($anggota as $i => [$nama, $perTahun]) {
    $sel = [$i + 1, $nama, $perTahun['alamat'] ?? null];
    foreach ([2016, 2017, 2018, 2019] as $th) {
        $sel = [...$sel, ...($perTahun[$th] ?? [null, null, null, null, null])];
    }
    $sel[] = $perTahun['byr2020'] ?? null;
    foreach ($sel as $k => $v) {
        if ($v !== null) {
            // Teks ditulis apa adanya agar "100.000" tidak diubah jadi angka 100 oleh PhpSpreadsheet.
            if ($v instanceof DateTimeInterface) {
                // Tanggal asli Excel: serial angka dengan format tanggal.
                $ws->setCellValue([$k + 1, $baris], ExcelDate::PHPToExcel($v));
                $ws->getStyle([$k + 1, $baris])->getNumberFormat()->setFormatCode('d mmm yyyy');
            } else {
                $ws->setCellValueExplicit([$k + 1, $baris], $v, is_string($v) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC);
            }
        }
    }
    $baris++;
}
$baris++; // satu baris kosong
$ws->setCellValue("B{$baris}", 'Jumlah');
$ws->setCellValue("I{$baris}", 200000); // Lunas 2017

(new Xlsx($ss))->save(__DIR__.'/rt_contoh.xlsx');
echo "ditulis: tests/fixtures/rt_contoh.xlsx\n";
