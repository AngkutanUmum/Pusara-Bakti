<?php

/**
 * Membuat tests/fixtures/kas_contoh.xlsx — tiruan kecil buku kas tahunan (disederhanakan dari workbook asli storage/import/anggota_pb_xl_2017.xlsx).
 * Jalankan: /opt/homebrew/opt/php@8.3/bin/php tests/fixtures/buat_kas_contoh.php
 *
 * Tata letak (asumsi, lihat laporan Tugas 8):
 *  - Sheet "PB 2017 updated" (sheet kas pertama di config import.sheet_kas) meniru workbook asli: kepala dua baris
 *    (baris 4 "Tgl | Keterangan | Uang | Uang | Infaq", baris 5 "Masuk Rp. | Keluar Rp. | Yayasan"), saldo awal di baris
 *    "Saldo Kas + BSM per 31 Des 2016" pada kolom Masuk (berpecahan), tanggal teks "10-01-'17", kolom Infaq Yayasan
 *    (tidak dikenali), nominal berpecahan, baris data pertama tanpa tanggal untuk diwarisi, dan saldo akhir di bawah.
 *  - Sheet "2023": judul baris 1, kepala baris 3: "No", "TANGGAL", "Uraian", "Masuk", "Keluar", "Saldo", "No. Bukti"
 *    (kolom terakhir tidak dikenali), plus satu nilai di kolom H tanpa kepala.
 *  - Tanggal campur: "3 Juli 23", "2023-07-12", "15 Des23", "13 Okt   23", sel tanggal Excel asli, teks tak terbaca.
 *  - Nominal berupa angka atau teks "Rp 400.000".
 *  - Ringkasan setelah baris Total yang menutup transaksi (Saldo akhir, Tunai, Bank) tidak boleh jadi kas.
 */

require __DIR__.'/../../vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/** @param array<int, array<int, mixed>> $baris nomor baris Excel → nilai per kolom (A = 0) */
function tulis(Worksheet $ws, array $baris): void
{
    foreach ($baris as $no => $sel) {
        foreach ($sel as $k => $v) {
            if ($v === null) {
                continue;
            }
            if ($v instanceof DateTimeInterface) {
                $ws->setCellValue([$k + 1, $no], ExcelDate::PHPToExcel($v));
                $ws->getStyle([$k + 1, $no])->getNumberFormat()->setFormatCode('d mmm yyyy');
            } else {
                // Teks ditulis apa adanya ("2023-07-12", "Rp 400.000" tidak diubah PhpSpreadsheet).
                $ws->setCellValueExplicit([$k + 1, $no], $v, is_string($v) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC);
            }
        }
    }
}

$ss = new Spreadsheet;

$pertama = $ss->getActiveSheet()->setTitle('PB 2017 updated');
tulis($pertama, [
    1 => ['          Laporan Pertanggungjawaban Keuangan'],
    2 => ['Unit Pusara Bhakti'],
    4 => ['Tgl', 'Keterangan', 'Uang', 'Uang ', 'Infaq '],               // kepala dua baris, seperti workbook asli
    5 => [null, null, 'Masuk Rp. ', 'Keluar Rp.', 'Yayasan'],
    6 => [null, 'Saldo Kas + BSM per 31 Des 2016', 5000000.83],          // saldo awal, berpecahan
    7 => [null, 'Ambulance ke RS', null, 350000],                        // tidak ada tanggal untuk diwarisi
    8 => ["10-01-'17", 'Terima Iuran 2017 RT 1', 1000000, null, 60000],
    9 => [null, 'TPU Kampung Kandang', null, 200000.4],                  // mewarisi 10 Jan 2017; berpecahan
    10 => [null, 'Penyerahan infaq ke Yayasan', null, null, 1171000],    // nominal hanya di kolom tak dikenal
    11 => [null, 'Total', 1000000, 200000],
    12 => [null, 'Saldo Kas per 31 Des 2017', 5800001],                  // saldo akhir, bukan saldo awal
    13 => [null, 'Bank (termasuk bagi hasil)', 5000000],                 // ringkasan setelah Total
]);

$ws = $ss->createSheet()->setTitle('2023');
tulis($ws, [
    1 => ['BUKU KAS PUSARA BAKTI TAHUN 2023'],
    3 => ['No', 'TANGGAL', 'Uraian', 'Masuk', 'Keluar', 'Saldo', 'No. Bukti'],
    4 => [null, null, 'Saldo awal tahun 2022', null, null, 1000000],     // saldo bawaan sheet sebelumnya
    5 => [null, null, 'Terima Iuran 2023 RT1-5 RW 21 (Blok M)'],         // judul, tanpa angka
    6 => [1, '3 Juli 23', 'Honor Darto', null, 500000, 500000, 'BK-01'],
    7 => [2, null, 'Terima Iuran 2023 RT13 RW 15 tahap 2', 875000, '  ', 1375000], // Keluar berisi spasi saja
    8 => [3, '2023-07-12', 'Bayar infaq ke Yauasan', null, 2000000],
    9 => [4, '15 Des23', 'Beli Kain Kafan', null, 300000],
    10 => [5, '13 Okt   23', 'Sewa tenda', null, 150000],
    11 => [6, new DateTimeImmutable('2023-10-20'), 'Penggantian biaya pemakaman alm. Bpk Slamet', null, 1000000],
    12 => [null, null, 'Sub Total', 875000, 3950000],
    13 => [7, 'awal Nov', 'Terima infaq hamba Allah', 50000],             // tanggal tak terbaca → warisi 20 Okt
    14 => [8, null, 'Koreksi', 10000, 10000],                            // masuk dan keluar terisi
    15 => [9, null, 'Terima Iuran RT 3', null, 100000],                  // arah bertentangan dengan kategori
    16 => [10, '1 Nov 23', null, 25000],                                 // nominal tanpa uraian
    17 => [11, null, 'Bayar THR petugas', null, 'Rp 400.000', null, null, 'lihat nota'],
    18 => [null, null, 'Total', 925000, 4950000],
    19 => [null, null, 'Saldo Akhir Des 2023', 1000000],
    20 => [null, null, 'Tunai', 400000],                                  // ringkasan setelah Total
]);

(new Xlsx($ss))->save(__DIR__.'/kas_contoh.xlsx');
echo "ditulis: tests/fixtures/kas_contoh.xlsx\n";
