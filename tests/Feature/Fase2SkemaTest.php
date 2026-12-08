<?php

use App\Models\Aset;
use App\Models\Bahan;
use App\Models\KasKategori;
use Database\Seeders\BahanSeeder;
use Database\Seeders\KasKategoriSeeder;
use Illuminate\Database\QueryException;

beforeEach(function () {
    $this->seed(KasKategoriSeeder::class);
    $this->seed(BahanSeeder::class);
});

test('empat_belas_bahan_terseed_dengan_nama_persis', function () {
    $nama = ['Sabun', 'Dettol', 'Kamper', 'Kain kafan', 'Perlak', 'Sarung tangan', 'Gayung', 'Ember', 'Handuk', 'Kapas', 'Cotton bud', 'Masker', 'Gunting', 'Alas memandikan'];
    expect(Bahan::count())->toBe(14)
        ->and(Bahan::pluck('nama')->all())->toEqualCanonicalizing($nama)
        ->and(Bahan::where('aktif', true)->count())->toBe(14)
        ->and(Bahan::whereNotNull('satuan')->orWhereNotNull('stok_minimum')->count())->toBe(0);
});

test('kategori_kas_perbaikan_ada', function () {
    expect(KasKategori::where('nama', 'Perbaikan')->first()?->jenis?->value)->toBe('keluar');
});

test('nama_aset_unik', function () {
    Aset::create(['nama' => 'Tenda', 'jumlah' => 2]);
    expect(fn () => Aset::create(['nama' => 'Tenda', 'jumlah' => 1]))->toThrow(QueryException::class);
});

test('ubah_aset_membuat_baris_audit', function () {
    $aset = Aset::create(['nama' => 'Kursi', 'jumlah' => 10]);
    $aset->update(['jumlah' => 12]);
    expect($aset->audits()->count())->toBe(2);
});
