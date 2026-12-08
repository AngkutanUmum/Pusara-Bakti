<?php

use App\Enums\AkunKas;
use App\Enums\JenisPersetujuan;
use App\Models\KasTransaksi;
use App\Models\Kasus;
use App\Services\KasService;
use Database\Seeders\KasKategoriSeeder;
use Illuminate\Support\Carbon;

beforeEach(fn () => $this->seed(KasKategoriSeeder::class));

it('membuat_kas_masuk_dengan_kasus_id', function () {
    $kasus = Kasus::create(kasusDasarFase3());
    $kas = app(KasService::class)->catatMasuk(Carbon::parse('2026-12-02'), 'Biaya Pemakaman Non-Anggota', 'Terima biaya', 1500000, AkunKas::Bsi, $kasus->id);

    expect($kas->masuk)->toBe(1500000)->and($kas->keluar)->toBe(0)
        ->and($kas->kasus_id)->toBe($kasus->id)
        ->and($kas->kategori->nama)->toBe('Biaya Pemakaman Non-Anggota')
        ->and(KasTransaksi::count())->toBe(1);
});

it('menolak_kategori_keluar', function () {
    app(KasService::class)->catatMasuk(now(), 'Honor', 'x', 1000, AkunKas::Tunai);
})->throws(InvalidArgumentException::class);

it('menolak_jumlah_nol', function () {
    app(KasService::class)->catatMasuk(now(), 'Infaq', 'x', 0, AkunKas::Tunai);
})->throws(InvalidArgumentException::class);

it('menolak_akun_lama', function () {
    app(KasService::class)->catatMasuk(now(), 'Infaq', 'x', 1000, AkunKas::Lama);
})->throws(InvalidArgumentException::class);

it('catatKeluar_menerima_kasus_id', function () {
    $kasus = Kasus::create(kasusDasarFase3());
    persetujuanDisetujuiUji(JenisPersetujuan::UangDuka, 1100000);
    $kas = app(KasService::class)->catatKeluar(now(), 'Uang Duka', 'Uang duka', 1100000, AkunKas::Tunai, $kasus->id);

    expect($kas->kasus_id)->toBe($kasus->id);
});
