<?php

// Token tiga lapis panel pengurus (/admin): primitif ($palet) -> semantik ('warna', 'font', 'ukuran')
// -> komponen (CSS variable, diturunkan Tugas 2). Alasan tiap pilihan: docs/design/staff-DESIGN.md.
// Rasio kontras dan ukuran minimum dijaga oleh tests/Unit/TemaStaffTest.php.
$palet = [
    'putih' => '#FFFFFF',
    'krem' => '#F2E8CF',        // DESIGN.md "Islamic Green": latar krem
    'tinta' => '#0F172A',
    'abu_tua' => '#475569',
    'zaitun' => '#4F6B1B',      // zaitun DESIGN.md (#6B8E23) digelapkan: teks putih/krem di atasnya harus >= 4.5:1
    'hijau_dalam' => '#17583A',
    'hijau_muda' => '#E2F1E8',
    'kuning_tua' => '#7A4100',
    'kuning_muda' => '#FCEFD6',
    'merah_tua' => '#8F1D1D',
    'merah_muda' => '#FBE7E5',
    'biru_batu' => '#1E4A6E',
    'biru_muda' => '#E4EEF6',
];

$font = [
    // Satu keluarga untuk semua (judul, label, angka); Fraunces miring hanya di judul halaman masuk.
    'keluarga' => "'Plus Jakarta Sans', system-ui, sans-serif",
    'dasar_px' => 16,
    'pimpinan_px' => 18,
];

$ukuran = [
    'sentuh_px' => 44,
    'sentuh_pimpinan_px' => 48,
];

return [
    'warna' => [
        'teks' => $palet['tinta'],
        'teks_redup' => $palet['abu_tua'],
        'latar' => $palet['krem'],
        'latar_kartu' => $palet['putih'],
        'sidebar' => $palet['zaitun'],
        'sidebar_teks' => $palet['krem'],
        'utama' => $palet['zaitun'],
        'utama_teks' => $palet['putih'],
        'sukses' => $palet['hijau_dalam'],
        'sukses_latar' => $palet['hijau_muda'],
        'peringatan' => $palet['kuning_tua'],
        'peringatan_latar' => $palet['kuning_muda'],
        'bahaya' => $palet['merah_tua'],
        'bahaya_latar' => $palet['merah_muda'],
        'info' => $palet['biru_batu'],
        'info_latar' => $palet['biru_muda'],
    ],
    'font' => $font,
    'ukuran' => $ukuran,
    // Profil tampilan per App\Enums\Peran: Pimpinan (lebih tua, sering di HP) memakai standar Fase 4b.
    'peran' => [
        'admin_bendahara' => ['font_px' => $font['dasar_px'], 'sentuh_px' => $ukuran['sentuh_px']],
        'staff' => ['font_px' => $font['dasar_px'], 'sentuh_px' => $ukuran['sentuh_px']],
        'pimpinan' => ['font_px' => $font['pimpinan_px'], 'sentuh_px' => $ukuran['sentuh_pimpinan_px']],
    ],
];
