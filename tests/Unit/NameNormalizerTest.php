<?php

use App\Import\NameNormalizer;

it('memisah_nama_dan_alias', function () {
    $h = NameNormalizer::pisah('Budi Hartono/budi tono/Sumiyati');

    expect($h['nama'])->toBe('Budi Hartono')
        ->and($h['alias'])->toBe(['budi tono', 'Sumiyati'])
        ->and($h['catatan'])->toBeNull()
        ->and($h['tahun_gabung'])->toBeNull();
});

it('isi_kurung_menjadi_catatan', function () {
    $h = NameNormalizer::pisah('Warsini( pindah ke Taman Mini )');

    expect($h['nama'])->toBe('Warsini')
        ->and($h['catatan'])->toBe('pindah ke Taman Mini')
        ->and($h['tahun_gabung'])->toBeNull();
});

it('tahun_gabung_dari_kurung', function (string $mentah, string $nama, int $tahun) {
    $h = NameNormalizer::pisah($mentah);

    expect($h['nama'])->toBe($nama)
        ->and($h['tahun_gabung'])->toBe($tahun)
        ->and($h['catatan'])->toBeNull();
})->with([
    ['Rina Kusumawati (gabung 2017)', 'Rina Kusumawati', 2017],
    ['Dodi AS (2018)', 'Dodi AS', 2018],
]);

it('tambahan_plus_menjadi_catatan', function () {
    $h = NameNormalizer::pisah('Agus Wijaya Putra + adik(60rb)');

    expect($h['nama'])->toBe('Agus Wijaya Putra')
        ->and($h['catatan'])->toContain('adik')
        ->and($h['alias'])->toBe([]);
});

it('merapikan_spasi', function () {
    expect(NameNormalizer::pisah("  Joko   Susanto \n")['nama'])->toBe('Joko Susanto');
});
