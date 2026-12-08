<?php

use App\Enums\AkunKas;
use App\Enums\JenisMutasi;
use App\Enums\JenisPersetujuan;
use App\Models\Bahan;
use App\Models\KasTransaksi;
use App\Models\MutasiStok;
use App\Services\StokService;
use Database\Seeders\KasKategoriSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => $this->seed(KasKategoriSeeder::class));

function bahanStokUji(?int $min = null, int $awal = 0): Bahan
{
    $b = Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah', 'stok_minimum' => $min]);
    if ($awal > 0) {
        app(StokService::class)->catat($b, JenisMutasi::Masuk, $awal, now(), 'stok awal');
    }

    return $b;
}

it('stok_adalah_masuk_dikurangi_keluar', function () {
    $b = bahanStokUji(null, 10);
    app(StokService::class)->catat($b, JenisMutasi::Keluar, 4, now());

    expect($b->stok())->toBe(6);
});

it('keluar_melebihi_stok_ditolak', function () {
    $b = bahanStokUji(null, 2);

    expect(fn () => app(StokService::class)->catat($b, JenisMutasi::Keluar, 3, now()))
        ->toThrow(ValidationException::class);
    expect($b->stok())->toBe(2);
});

it('stok_awal_tanpa_catat_kas_tidak_membuat_kas', function () {
    bahanStokUji(null, 5);

    expect(KasTransaksi::count())->toBe(0);
});

it('pembelian_catat_kas_membuat_satu_kas_pengadaan_senilai_harga_total', function () {
    $b = bahanStokUji();
    persetujuanDisetujuiUji(JenisPersetujuan::Pengadaan, 75000, $b);
    $m = app(StokService::class)->catat($b, JenisMutasi::Masuk, 5, now(), null, 75000, AkunKas::Tunai, true);

    $kas = KasTransaksi::sole();
    expect($kas->keluar)->toBe(75000)
        ->and($kas->kategori->nama)->toBe('Pengadaan')
        ->and($kas->uraian)->toBe('Pembelian Sabun')
        ->and($m->kas_transaksi_id)->toBe($kas->id);
});

it('catat_kas_pada_jenis_keluar_ditolak', function () {
    $b = bahanStokUji(null, 5);

    expect(fn () => app(StokService::class)->catat($b, JenisMutasi::Keluar, 1, now(), null, 1000, AkunKas::Tunai, true))
        ->toThrow(InvalidArgumentException::class);
    expect(KasTransaksi::count())->toBe(0);
});

it('catat_kas_tanpa_akun_ditolak', function () {
    $b = bahanStokUji();

    expect(fn () => app(StokService::class)->catat($b, JenisMutasi::Masuk, 1, now(), null, 1000, null, true))
        ->toThrow(InvalidArgumentException::class);
    expect(MutasiStok::count())->toBe(0);
});

it('status_null_bila_minimum_kosong', function () {
    expect(bahanStokUji(null, 3)->status())->toBeNull();
});

it('status_menipis_habis_aman', function () {
    $s = app(StokService::class);
    $b = bahanStokUji(5, 3);
    expect($b->status())->toBe('menipis');

    $s->catat($b, JenisMutasi::Keluar, 3, now());
    expect($b->status())->toBe('habis');

    $s->catat($b, JenisMutasi::Masuk, 12, now());
    expect($b->status())->toBe('aman');
});

it('hapus_masuk_yang_membuat_stok_negatif_ditolak', function () {
    $s = app(StokService::class);
    $b = bahanStokUji();
    $masuk = $s->catat($b, JenisMutasi::Masuk, 5, now());
    $s->catat($b, JenisMutasi::Keluar, 3, now());

    expect(fn () => $s->hapus($masuk))->toThrow(ValidationException::class);
    expect(MutasiStok::count())->toBe(2)->and($b->stok())->toBe(2);
});

it('hapus_pembelian_mengembalikan_saldo_kas', function () {
    $s = app(StokService::class);
    $b = bahanStokUji();
    persetujuanDisetujuiUji(JenisPersetujuan::Pengadaan, 50000, $b);
    $m = $s->catat($b, JenisMutasi::Masuk, 5, now(), null, 50000, AkunKas::Bsi, true);
    persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 50000, $m->kasTransaksi, 'hapus');

    $s->hapus($m);

    expect(KasTransaksi::count())->toBe(0)->and(MutasiStok::count())->toBe(0)->and($b->stok())->toBe(0);
});

it('dua_keluar_berurutan_tidak_melebihi_stok', function () {
    $s = app(StokService::class);
    $b = bahanStokUji(null, 5);
    $s->catat($b, JenisMutasi::Keluar, 3, now());

    expect(fn () => $s->catat($b, JenisMutasi::Keluar, 3, now()))->toThrow(ValidationException::class);
    expect($b->stok())->toBe(2);
});
