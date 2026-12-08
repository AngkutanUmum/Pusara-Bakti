<?php

use App\Models\Aset;
use App\Models\PemakaianAset;
use Carbon\Carbon;

function pakai(Aset $aset, int $jumlah, string $mulai, ?string $kembali = null): PemakaianAset
{
    return $aset->pemakaian()->create([
        'jumlah' => $jumlah, 'pemakai' => 'Warga', 'keperluan' => 'Acara',
        'tanggal_mulai' => $mulai, 'tanggal_kembali' => $kembali,
    ]);
}

it('tersedia_kursi_50_rusak_3_adalah_47', function () {
    $kursi = Aset::create(['nama' => 'Kursi', 'jumlah' => 50, 'jumlah_rusak' => 3]);

    expect($kursi->tersedia())->toBe(47);
});

it('tersedia_mengurangi_pemakaian_yang_belum_kembali', function () {
    $kursi = Aset::create(['nama' => 'Kursi', 'jumlah' => 50, 'jumlah_rusak' => 3]);
    pakai($kursi, 10, '2026-12-01');

    expect($kursi->tersedia(Carbon::parse('2026-12-05')))->toBe(37);
});

it('tersedia_kembali_penuh_setelah_tanggal_kembali', function () {
    $kursi = Aset::create(['nama' => 'Kursi', 'jumlah' => 50, 'jumlah_rusak' => 3]);
    pakai($kursi, 10, '2026-12-01', '2026-12-04');

    expect($kursi->tersedia(Carbon::parse('2026-12-03')))->toBe(37)
        ->and($kursi->tersedia(Carbon::parse('2026-12-04')))->toBe(47)
        ->and($kursi->tersedia(Carbon::parse('2026-12-05')))->toBe(47);
});

it('tersediaMinimum_melihat_pemakaian_terjadwal_setelah_tanggal_dari', function () {
    $ambulans = Aset::create(['nama' => 'Ambulans', 'jumlah' => 1, 'lacak_kondisi' => false]);
    pakai($ambulans, 1, '2026-12-10', '2026-12-11');

    expect($ambulans->tersedia(Carbon::parse('2026-12-09')))->toBe(1)
        ->and($ambulans->tersediaMinimum(Carbon::parse('2026-12-09')))->toBe(0);
});
