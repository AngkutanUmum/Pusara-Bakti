<?php

use App\Models\KasKategori;
use App\Models\Pembayaran;
use App\Models\TarifIuran;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\TarifIuranSeeder;

beforeEach(function () {
    $this->seed(TarifIuranSeeder::class);
    $this->seed(KasKategoriSeeder::class);
});

test('tarif_2018_adalah_100000', function () {
    $t = TarifIuran::untukTahun(2018);
    expect($t->total)->toBe(100000)->and($t->iuran)->toBe(90000);
});

test('tarif_2019_dan_seterusnya_125000', function () {
    foreach ([2019, 2026] as $tahun) {
        $t = TarifIuran::untukTahun($tahun);
        expect($t->total)->toBe(125000)
            ->and($t->iuran)->toBe(115000)
            ->and($t->infaq_yayasan)->toBe(6000)
            ->and($t->infaq_pb)->toBe(4000);
    }
});

test('tarif_2016_tidak_ada', function () {
    expect(TarifIuran::untukTahun(2016))->toBeNull();
});

test('kategori_kas_lengkap', function () {
    $nama = ['Iuran', 'Infaq', 'Honor', 'Setoran Yayasan', 'Uang Duka', 'Santunan Tidak Mampu', 'Biaya Pemakaman Non-Anggota', 'TPU', 'Ambulans', 'Angkut Peralatan', 'Pengadaan', 'Perbaikan', 'Laundry', 'Bensin', 'Administrasi', 'THR', 'Pemindahan Antar Akun', 'Lainnya'];
    expect(KasKategori::pluck('nama')->all())->toEqualCanonicalizing($nama);
    expect(KasKategori::where('nama', 'Lainnya')->first()->jenis)->toBeNull();
});

test('pembayaran_jumlah_dihitung_dari_komponen', function () {
    $p = Pembayaran::factory()->create(['iuran' => 115000, 'infaq_yayasan' => 6000, 'infaq_pb' => 29000]);
    expect($p->fresh()->jumlah)->toBe(150000);
});
