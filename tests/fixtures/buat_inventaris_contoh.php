<?php

/**
 * Membuat tests/fixtures/inventaris_contoh.xlsx — tiruan daftar inventaris asli (storage/import/inventaris_PB.xlsx).
 * Jalankan: /opt/homebrew/opt/php@8.3/bin/php tests/fixtures/buat_inventaris_contoh.php
 *
 * Tata letak asli: sheet "Sheet1", judul di B2, kepala di baris 4 (kolom B "NO", C "KETERANGAN", D "JUMLAH"),
 * 17 barang di baris 5-21. Ada "kursi " (huruf kecil, spasi di ujung), "gayung", "ember besar", "celemek", "tas peralatan".
 */

require __DIR__.'/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

$barang = [
    ['Keranda', 1], ['Tandu', 2], ['Peralatan mandi jenazah', 1], ['Tenda PB', 2], ['kursi ', 50],
    ['Gerobak angkut alat-alat', 1], ['Kontainer', 1], ['Meja Kerja', 1], ['Bangku Kerja', 1], ['Lemari', 1],
    ['Rak', 1], ['Ember kecil', 1], ['gayung', 1], ['ember besar', 1], ['celemek', 10],
    ['tas peralatan', 1], ['Hordeng', 2],
];

$ss = new Spreadsheet;
$ws = $ss->getActiveSheet()->setTitle('Sheet1');
$ws->setCellValue('B2', 'LIST BARANG INVENTARIS PUSARA BAKTI 2026');
foreach (['B' => 'NO', 'C' => 'KETERANGAN', 'D' => 'JUMLAH'] as $kol => $teks) {
    $ws->setCellValue("{$kol}4", $teks);
}
foreach ($barang as $i => [$nama, $jumlah]) {
    $r = 5 + $i;
    $ws->setCellValue("B{$r}", $i + 1);
    $ws->setCellValueExplicit("C{$r}", $nama, DataType::TYPE_STRING);
    $ws->setCellValue("D{$r}", $jumlah);
}

(new Xlsx($ss))->save(__DIR__.'/inventaris_contoh.xlsx');
echo "ditulis: tests/fixtures/inventaris_contoh.xlsx\n";
