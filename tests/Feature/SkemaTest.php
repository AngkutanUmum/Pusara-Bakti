<?php

use App\Models\KasKategori;
use App\Models\TarifIuran;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\TarifIuranSeeder;

beforeEach(function () {
    $this->seed(TarifIuranSeeder::class);
    $this->seed(KasKategoriSeeder::class);
});

test('tarif_2018_adalah_100000', function () {
    expect(TarifIuran::untukTahun(2018)->nominal)->toBe(100000);
});

test('tarif_2019_dan_seterusnya_125000', function () {
    foreach ([2019, 2026] as $tahun) {
        $t = TarifIuran::untukTahun($tahun);
        expect($t->nominal)->toBe(125000)
            ->and($t->infaq_yayasan)->toBe(6000)
            ->and($t->infaqPb())->toBe(119000);
    }
});

test('tarif_2016_tidak_ada', function () {
    expect(TarifIuran::untukTahun(2016))->toBeNull();
});

test('kategori_kas_lengkap', function () {
    // Hanya kategori tetap; kategori lain dibuat pengguna.
    $nama = ['Iuran', 'Infaq', 'Setoran Yayasan', 'Uang Duka', 'Santunan Tidak Mampu', 'Biaya Pemakaman Non-Anggota', 'Pengadaan', 'Perbaikan', 'Lainnya'];
    expect(KasKategori::pluck('nama')->all())->toEqualCanonicalizing($nama);
    expect(KasKategori::where('nama', 'Lainnya')->first()->jenis)->toBeNull();
});
