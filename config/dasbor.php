<?php

return [
    // Nama aset yang dihitung sebagai ambulans di dasbor.
    'ambulans_aset' => 'Ambulans',
    // Nama aset tandu; ikut otomatis (1) ke kasus yang mencentang butuh tandu, seperti ambulans untuk butuh ambulans.
    'tandu_aset' => 'Tandu',

    // Pernyataan penggunaan data pribadi yang tampil di halaman daftar panel anggota.
    'pernyataan_data' => 'Yayasan Pusara Bakti mencatat data Anda (nama kepala keluarga, nomor WhatsApp, alamat, anggota keluarga yang ditanggung, serta catatan iuran dan layanan duka) hanya untuk mengurus keanggotaan dana kematian, iuran, dan pelayanan saat ada anggota keluarga yang meninggal. Data hanya dibuka oleh pengurus yang bertugas, tidak dijual, dan tidak diberikan kepada pihak lain, kecuali diwajibkan oleh hukum. Data almarhum diberikan kepada pengelola TPU hanya bila Pusara Bakti yang mengurus pemakamannya. Data disimpan selama Anda menjadi anggota dan sesudahnya sebatas yang diperlukan untuk catatan keuangan yayasan. Anda dapat melihat data Anda di aplikasi ini, meminta perbaikan lewat menu Ajukan perubahan data, atau meminta akun dinonaktifkan dengan menghubungi pengurus.',

    // Nomor WhatsApp pengurus (format +62…) untuk tombol "Hubungi pengurus"; kosong = tombol disembunyikan.
    'wa_pengurus' => env('WA_PENGURUS'),
];
