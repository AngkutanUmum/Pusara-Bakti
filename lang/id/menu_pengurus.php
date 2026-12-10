<?php

// Menu panel pengurus (/admin): istilah sehari-hari, urutan grup, dan item per grup.
// Kunci 'pimpinan' => false menyembunyikan item dari menu Pimpinan (tampilan saja; otorisasi tidak berubah).
// Alasan istilah: docs/design/staff-DESIGN.md ("Istilah menu").
return [
    // Urutan grup di sidebar; kunci dipakai kolom 'grup' pada item.
    'grup' => [
        'anggota' => 'Anggota',
        'uang' => 'Keuangan',
        'layanan_duka' => 'Layanan duka',
        'inventaris' => 'Inventaris',
        'persetujuan' => 'Persetujuan',
        'pengaturan' => 'Pengaturan',
    ],
    'item' => [
        'beranda' => ['label' => 'Beranda', 'grup' => null, 'urutan' => 0],
        'anggota' => ['label' => 'Anggota', 'grup' => 'anggota', 'urutan' => 1],
        'akun_anggota' => ['label' => 'Akun anggota', 'grup' => 'anggota', 'urutan' => 2, 'pimpinan' => false],
        'permintaan_perubahan' => ['label' => 'Permintaan perubahan', 'grup' => 'anggota', 'urutan' => 3],
        'tagihan' => ['label' => 'Iuran dan tagihan', 'grup' => 'uang', 'urutan' => 1],
        'pembayaran' => ['label' => 'Pembayaran iuran', 'grup' => 'uang', 'urutan' => 2, 'pimpinan' => false],
        'impor_iuran' => ['label' => 'Impor iuran', 'grup' => 'uang', 'urutan' => 3, 'pimpinan' => false],
        'uang_masuk' => ['label' => 'Uang masuk', 'grup' => 'uang', 'urutan' => 4, 'pimpinan' => false],
        'uang_keluar' => ['label' => 'Uang keluar', 'grup' => 'uang', 'urutan' => 5, 'pimpinan' => false],
        'laporan_keuangan' => ['label' => 'Laporan keuangan', 'grup' => 'uang', 'urutan' => 6],
        'kepatuhan_iuran' => ['label' => 'Kepatuhan iuran', 'grup' => 'uang', 'urutan' => 7],
        'kasus' => ['label' => 'Kasus', 'grup' => 'layanan_duka', 'urutan' => 1],
        'rekap_kasus' => ['label' => 'Rekap kasus', 'grup' => 'layanan_duka', 'urutan' => 2],
        'aset' => ['label' => 'Aset', 'grup' => 'inventaris', 'urutan' => 1],
        'pemakaian_aset' => ['label' => 'Pemakaian aset', 'grup' => 'inventaris', 'urutan' => 2],
        'bahan' => ['label' => 'Bahan', 'grup' => 'inventaris', 'urutan' => 3],
        'mutasi_stok' => ['label' => 'Mutasi stok', 'grup' => 'inventaris', 'urutan' => 4],
        'perbaikan' => ['label' => 'Perbaikan', 'grup' => 'inventaris', 'urutan' => 5],
        'persetujuan' => ['label' => 'Persetujuan', 'grup' => 'persetujuan', 'urutan' => 1],
        'pengaturan_persetujuan' => ['label' => 'Pengaturan persetujuan', 'grup' => 'pengaturan', 'urutan' => 1, 'pimpinan' => false],
        'wilayah' => ['label' => 'Wilayah', 'grup' => 'pengaturan', 'urutan' => 2, 'pimpinan' => false],
        'masalah_impor' => ['label' => 'Masalah impor', 'grup' => 'pengaturan', 'urutan' => 3, 'pimpinan' => false],
        'audit' => ['label' => 'Audit', 'grup' => 'pengaturan', 'urutan' => 4, 'pimpinan' => false],
    ],
];
