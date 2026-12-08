<?php

use App\Support\Kontras;

function tema(): array
{
    return config('tema_anggota');
}

it('teks_utama_aaa_di_latar_dan_kartu', function () {
    $w = tema()['warna'];
    expect(Kontras::rasio($w['teks'], $w['latar']))->toBeGreaterThanOrEqual(7.0)
        ->and(Kontras::rasio($w['teks'], $w['latar_kartu']))->toBeGreaterThanOrEqual(7.0);
});

it('tombol_dan_status_aa', function () {
    $w = tema()['warna'];
    expect(Kontras::rasio($w['utama_teks'], $w['utama']))->toBeGreaterThanOrEqual(4.5);
    foreach (['sukses', 'peringatan', 'bahaya'] as $k) {
        expect(Kontras::rasio($w[$k], $w[$k.'_latar']))->toBeGreaterThanOrEqual(4.5);
    }
});

it('ukuran_minimum', function () {
    $t = tema();
    expect($t['font']['dasar_px'])->toBeGreaterThanOrEqual(18)
        ->and($t['font']['input_px'])->toBeGreaterThanOrEqual(16)
        ->and($t['font']['judul_px'])->toBeGreaterThanOrEqual(28)
        ->and($t['ukuran']['sentuh_px'])->toBeGreaterThanOrEqual(48)
        ->and($t['ukuran']['jarak_px'])->toBeGreaterThanOrEqual(8);
});
