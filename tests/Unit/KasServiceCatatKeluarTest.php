<?php

use App\Enums\AkunKas;
use App\Enums\JenisPersetujuan;
use App\Models\KasTransaksi;
use App\Services\KasService;
use Database\Seeders\KasKategoriSeeder;
use Illuminate\Support\Carbon;

beforeEach(fn () => $this->seed(KasKategoriSeeder::class));

it('membuat_satu_kas_keluar_dengan_kategori_dan_jumlah', function () {
    persetujuanDisetujuiUji(JenisPersetujuan::Perbaikan, 150000);
    $kas = app(KasService::class)->catatKeluar(Carbon::parse('2026-12-02'), 'Perbaikan', 'Servis tenda', 150000, AkunKas::Tunai);

    expect(KasTransaksi::count())->toBe(1)
        ->and($kas->keluar)->toBe(150000)
        ->and($kas->masuk)->toBe(0)
        ->and($kas->kategori->nama)->toBe('Perbaikan')
        ->and($kas->akun)->toBe(AkunKas::Tunai)
        ->and($kas->uraian)->toBe('Servis tenda');
});

it('menolak_jumlah_nol', function () {
    app(KasService::class)->catatKeluar(now(), 'Perbaikan', 'x', 0, AkunKas::Tunai);
})->throws(InvalidArgumentException::class);

it('menolak_akun_lama', function () {
    app(KasService::class)->catatKeluar(now(), 'Perbaikan', 'x', 1000, AkunKas::Lama);
})->throws(InvalidArgumentException::class);

it('menolak_kategori_tidak_dikenal', function () {
    app(KasService::class)->catatKeluar(now(), 'Tidak Ada', 'x', 1000, AkunKas::Tunai);
})->throws(InvalidArgumentException::class);
