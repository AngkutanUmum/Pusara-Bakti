<?php

/*
 * Peta sheet workbook lama (anggota_pb_xl_2017.xlsx). Dibaca oleh perintah import:pb (Tugas 9).
 * Setiap sheet = satu lokasi (kawasan + RW + RT). Duta Indah, Blok M, Intan Lestari, Sigma, dan Cilepuk adalah
 * perumahan berbeda; yang tanpa RW/RT bernomor diisi null. `nama` hanya label untuk pesan impor.
 */

$rt = [];
foreach (range(1, 15) as $i) {
    $no = str_pad((string) $i, 2, '0', STR_PAD_LEFT);
    $rt[$i === 3 ? 'rt03' : "rt{$i}"] = ['kawasan' => 'Duta Indah', 'rw' => 15, 'rt' => $i, 'nama' => "RW 15 RT {$no}"]; // workbook asli: "rt03"
}

return [
    'sheet_wilayah' => $rt + [
        'RW021 BlokM' => ['kawasan' => 'Blok M', 'rw' => 21, 'rt' => null, 'nama' => 'Blok M'],
        'rw22ntan lestari' => ['kawasan' => 'Intan Lestari', 'rw' => 22, 'rt' => null, 'nama' => 'Intan Lestari'],
        'sigma' => ['kawasan' => 'Sigma', 'rw' => null, 'rt' => null, 'nama' => 'Sigma'],
        'clp. gab' => ['kawasan' => 'Cilepuk', 'rw' => null, 'rt' => null, 'nama' => 'Cilepuk'],
    ],

    // Buku kas tahunan (Tugas 8). "2021" dilewati karena digantikan "2021 rev 1".
    'sheet_kas' => ['PB 2017 updated', 'PB 2018', '2019', '2020', '2021 rev 1', '2022', '2023'],

    /*
     * Kata kunci uraian buku kas → nama kas_kategori (Tugas 8). Dicocokkan berurutan, yang paling spesifik dulu;
     * tanpa beda huruf besar/kecil, spasi dirapikan, sebagai kata utuh. "infaq ke" menangkap "Bayar infaq ke Yayasan"
     * termasuk salah ketik "Yauasan".
     */
    'kategori_kata_kunci' => [
        // Pemindahan kas ↔ bank di dalam akun lama (2017!88 "Setor BSM + Bagi Hasil"): LedgerImporter menambah baris
        // penyeimbang dan isu `pemindahan_internal`.
        'setor bsm' => 'Pemindahan Antar Akun',
        'infaq ke' => 'Setoran Yayasan',
        'infaq pb ke yayasan' => 'Setoran Yayasan',
        'penyerahan infaq' => 'Setoran Yayasan',
        'penggantian biaya pemakaman' => 'Uang Duka',
        'penggantian biaya pemakamam' => 'Uang Duka', // salah ketik di workbook asli
        'biaya penggantian pemakaman' => 'Uang Duka',
        'biaya pemakaman' => 'Uang Duka',
        'tpu' => 'TPU',
        'ambulance' => 'Ambulans',
        'ambulans' => 'Ambulans',
        'angkut peralatan' => 'Angkut Peralatan',
        'jasa angkut' => 'Angkut Peralatan',
        'pasang tenda' => 'Angkut Peralatan',
        'pemasangan tenda' => 'Angkut Peralatan',
        'pasang/bongkar' => 'Angkut Peralatan',
        'pasang dan bongkar' => 'Angkut Peralatan',
        'honor' => 'Honor',
        'thr' => 'THR',
        'laundry' => 'Laundry',
        'laoundry' => 'Laundry',
        'terima iuran' => 'Iuran',
        'terima iuaran' => 'Iuran',
        'terima iuraqn' => 'Iuran',
        'teima iuran' => 'Iuran',
        'pembayaran iuran' => 'Iuran',
        'setoran rt' => 'Iuran',
        'setoran sigma' => 'Iuran',
        'setoran intan' => 'Iuran',
        'setoran anggt' => 'Iuran',
        'terima infaq' => 'Infaq',
        'kumpulan infaq' => 'Infaq',
        'infaq rt' => 'Infaq',
        'infaq cilepuk' => 'Infaq',
        'infaq intan' => 'Infaq',
        'infaq u pb' => 'Infaq',
        'kain kafan' => 'Pengadaan',
        'tali kafan' => 'Pengadaan',
        'masker' => 'Pengadaan',
        'parfum' => 'Pengadaan',
        'air mineral' => 'Pengadaan',
        'tikar' => 'Pengadaan',
        'kapas' => 'Pengadaan',
        'kamper' => 'Pengadaan',
        'bensin' => 'Bensin',
        'fotokopi' => 'Administrasi',
        'fotocopy' => 'Administrasi',
        'poto copy' => 'Administrasi',
    ],

    /*
     * Rekonsiliasi (Tugas 9). Label kolom wilayah di sheet Resume (huruf kecil, spasi dirapikan) → kunci sheet_wilayah.
     * Beberapa label boleh menunjuk satu wilayah (Cilepuk 1 dan 2 sama-sama dari sheet "clp. gab"; angkanya dijumlah).
     */
    'sheet_resume' => 'Resume',
    'resume_wilayah' => [
        '01/15' => 'rt1', '02/15' => 'rt2', '03/15' => 'rt03', '04/15' => 'rt4', '05/15' => 'rt5',
        '06/15' => 'rt6', '07/15' => 'rt7', '08/15' => 'rt8', '09/15' => 'rt9', '10/15' => 'rt10',
        '11/15' => 'rt11', '12/15' => 'rt12', '13/15' => 'rt13', '14/15' => 'rt14', '15/15' => 'rt15',
        'rw 021 blok m' => 'RW021 BlokM',
        're 022 intan' => 'rw22ntan lestari', // "RE" salah ketik di workbook asli
        'sigma' => 'sigma',
        'cilepuk 1' => 'clp. gab',
        'cilepuk 2' => 'clp. gab',
    ],

    // Saldo penutup buku kas lama yang sudah dikonfirmasi pengurus; angka asli hanya di .env server. Kosong = tidak dibandingkan.
    'saldo_akhir' => ['tanggal' => '2023-12-31', 'jumlah' => filled(env('IMPOR_SALDO_AKHIR')) ? (int) env('IMPOR_SALDO_AKHIR') : null],

    'sheet_dilewati' => ['2021', '2024', 'Resume', 'pb masuk', 'pb kluar', 'THR 21,22,23,24', 'bagi hasil bsm 2017'],
];
