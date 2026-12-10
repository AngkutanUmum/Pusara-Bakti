<?php

// Token tiga lapis: primitif (palet) -> semantik (warna) -> dipakai komponen lewat kunci 'warna'.
// Rasio kontras dijaga oleh tests/Unit/TemaAnggotaTest.php.
$palet = [
    'krem' => '#F2E8CF',        // DESIGN.md "Islamic Green"
    'putih' => '#FFFFFF',
    'tinta' => '#0F172A',
    'zaitun' => '#4F6B1B',   // zaitun DESIGN.md (#6B8E23) digelapkan agar teks putih >= 4.5:1
    'hijau_dalam' => '#14532D',
    'hijau_muda' => '#E3F2E7',
    'kuning_tua' => '#7A4100',
    'kuning_muda' => '#FFF1D6',
    'merah_tua' => '#8F1D1D',
    'merah_muda' => '#FDE8E6',
];

return [
    'warna' => [
        'teks' => $palet['tinta'],
        'latar' => $palet['krem'],
        'latar_kartu' => $palet['putih'],
        'utama' => $palet['zaitun'],
        'utama_teks' => $palet['putih'],
        'sukses' => $palet['hijau_dalam'],
        'sukses_latar' => $palet['hijau_muda'],
        'peringatan' => $palet['kuning_tua'],
        'peringatan_latar' => $palet['kuning_muda'],
        'bahaya' => $palet['merah_tua'],
        'bahaya_latar' => $palet['merah_muda'],
    ],
    'font' => [
        // Plus Jakarta Sans (DESIGN.md); Fraunces 600 hanya untuk judul.
        'keluarga' => "'Plus Jakarta Sans', system-ui, sans-serif",
        'keluarga_judul' => "'Fraunces', Georgia, serif",
        'dasar_px' => 18,
        'input_px' => 16,
        'judul_px' => 28,
    ],
    'ukuran' => [
        'sentuh_px' => 48,
        'jarak_px' => 8,
    ],
];
