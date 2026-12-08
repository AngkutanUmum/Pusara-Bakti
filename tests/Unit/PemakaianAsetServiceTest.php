<?php

use App\Models\Aset;
use App\Models\PemakaianAset;
use App\Services\PemakaianAsetService;
use Illuminate\Validation\ValidationException;

function asetKursiUji(): Aset
{
    return Aset::create(['nama' => 'Kursi', 'jumlah' => 50, 'jumlah_rusak' => 3]);
}

function asetAmbulansUji(): Aset
{
    return Aset::create(['nama' => 'Ambulans', 'jumlah' => 1, 'lacak_kondisi' => false]);
}

function catatUji(Aset $a, int $n, $mulai): PemakaianAset
{
    return app(PemakaianAsetService::class)->catat($a, $n, 'Pak RT', 'Acara', $mulai);
}

it('catat_47_berhasil', function () {
    $a = asetKursiUji();
    $p = catatUji($a, 47, now());

    expect($p->jumlah)->toBe(47)->and($a->tersedia())->toBe(0);
});

it('catat_48_ditolak', function () {
    expect(fn () => catatUji(asetKursiUji(), 48, now()))->toThrow(ValidationException::class);
});

it('catat_nol_ditolak', function () {
    expect(fn () => catatUji(asetKursiUji(), 0, now()))->toThrow(ValidationException::class);
});

it('dua_pemakaian_bertumpuk_ditolak', function () {
    $a = asetAmbulansUji();
    catatUji($a, 1, now());

    expect(fn () => catatUji($a, 1, now()))->toThrow(ValidationException::class);
});

it('pemakaian_terbuka_sebelum_pemakaian_terjadwal_ditolak', function () {
    $a = asetAmbulansUji();
    catatUji($a, 1, now()->addDays(7));

    expect(fn () => catatUji($a, 1, now()->addDays(6)))->toThrow(ValidationException::class);
});

it('setelah_kembali_bisa_dipakai_lagi', function () {
    $a = asetAmbulansUji();
    $p = catatUji($a, 1, now());
    app(PemakaianAsetService::class)->kembalikan($p, now());

    expect(catatUji($a, 1, now())->jumlah)->toBe(1);
});

it('kembali_sebelum_mulai_ditolak', function () {
    $p = catatUji(asetAmbulansUji(), 1, now()->addDays(3));

    expect(fn () => app(PemakaianAsetService::class)->kembalikan($p, now()))->toThrow(ValidationException::class);
});

it('kembali_dua_kali_ditolak', function () {
    $p = catatUji(asetAmbulansUji(), 1, now());
    app(PemakaianAsetService::class)->kembalikan($p, now());

    expect(fn () => app(PemakaianAsetService::class)->kembalikan($p, now()))->toThrow(LogicException::class);
});
