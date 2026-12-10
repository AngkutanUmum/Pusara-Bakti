<?php

use App\Enums\Peran;
use App\Support\Kontras;

function temaStaff(): array
{
    $tema = config('tema_staff');
    expect($tema)->toBeArray('config tidak ditemukan: config/tema_staff.php');

    return $tema;
}

it('teks_utama_aaa_di_latar_dan_kartu', function () {
    $w = temaStaff()['warna'];
    expect(Kontras::rasio($w['teks'], $w['latar']))->toBeGreaterThanOrEqual(7.0)
        ->and(Kontras::rasio($w['teks'], $w['latar_kartu']))->toBeGreaterThanOrEqual(7.0)
        ->and(Kontras::rasio($w['teks_redup'], $w['latar']))->toBeGreaterThanOrEqual(4.5)
        ->and(Kontras::rasio($w['teks_redup'], $w['latar_kartu']))->toBeGreaterThanOrEqual(4.5);
});

it('tombol_dan_status_aa', function () {
    $w = temaStaff()['warna'];
    expect(Kontras::rasio($w['utama_teks'], $w['utama']))->toBeGreaterThanOrEqual(4.5)
        ->and(Kontras::rasio($w['sidebar_teks'], $w['sidebar']))->toBeGreaterThanOrEqual(4.5);
    foreach (['sukses', 'peringatan', 'bahaya', 'info'] as $k) {
        expect(Kontras::rasio($w[$k], $w[$k.'_latar']))->toBeGreaterThanOrEqual(4.5);
    }
});

it('ukuran_minimum', function () {
    $t = temaStaff();
    expect($t['font']['dasar_px'])->toBeGreaterThanOrEqual(16)
        ->and($t['font']['pimpinan_px'])->toBeGreaterThanOrEqual(18)
        ->and($t['ukuran']['sentuh_px'])->toBeGreaterThanOrEqual(44)
        ->and($t['ukuran']['sentuh_pimpinan_px'])->toBeGreaterThanOrEqual(48);
});

it('profil_peran_lengkap_dan_pimpinan_memakai_ukuran_besar', function () {
    $t = temaStaff();
    expect(array_keys($t['peran']))->toEqualCanonicalizing(array_column(Peran::cases(), 'value'));

    expect($t['peran'][Peran::Pimpinan->value])->toBe([
        'font_px' => $t['font']['pimpinan_px'],
        'sentuh_px' => $t['ukuran']['sentuh_pimpinan_px'],
    ]);
    foreach ([Peran::AdminBendahara, Peran::Staff] as $p) {
        expect($t['peran'][$p->value])->toBe([
            'font_px' => $t['font']['dasar_px'],
            'sentuh_px' => $t['ukuran']['sentuh_px'],
        ]);
    }
});
