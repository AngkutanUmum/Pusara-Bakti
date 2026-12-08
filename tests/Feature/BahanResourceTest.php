<?php

use App\Enums\JenisMutasi;
use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Filament\Resources\BahanResource\Pages\ListBahan;
use App\Filament\Resources\MutasiStokResource\Pages\ListMutasiStok;
use App\Models\Bahan;
use App\Models\KasTransaksi;
use App\Models\MutasiStok;
use App\Models\User;
use App\Services\StokService;
use Database\Seeders\KasKategoriSeeder;
use Livewire\Livewire;

beforeEach(fn () => $this->seed(KasKategoriSeeder::class));

function masukStokSebagai(Peran $peran): void
{
    test()->actingAs(User::factory()->create(['peran' => $peran]));
}

function mutasiStokUji(): MutasiStok
{
    $b = Bahan::create(['nama' => 'Dettol', 'satuan' => 'botol', 'stok_minimum' => 2]);

    return app(StokService::class)->catat($b, JenisMutasi::Masuk, 5, now());
}

it('staff_tidak_bisa_hapus_mutasi', function () {
    masukStokSebagai(Peran::Staff);
    $m = mutasiStokUji();

    Livewire::test(ListMutasiStok::class)->assertTableActionHidden('delete', $m);
    expect(MutasiStok::count())->toBe(1);
});

it('admin_hapus_mutasi_lewat_service', function () {
    masukStokSebagai(Peran::AdminBendahara);
    $m = mutasiStokUji();

    Livewire::test(ListMutasiStok::class)->callTableAction('delete', $m);

    expect(MutasiStok::count())->toBe(0);
});

it('staff_bisa_masuk_dengan_kas_dan_keluar', function () {
    masukStokSebagai(Peran::Staff);
    $b = Bahan::create(['nama' => 'Masker', 'stok_minimum' => 2]);
    persetujuanDisetujuiUji(JenisPersetujuan::Pengadaan, 40000, $b);

    Livewire::test(ListBahan::class)
        ->callTableAction('masuk', $b, ['bukti' => buktiUji(), 'jumlah' => 10, 'tanggal' => '2026-12-01', 'harga_total' => 40000, 'catat_kas' => true, 'akun' => 'bsi'])
        ->assertHasNoTableActionErrors()
        ->callTableAction('keluar', $b, ['jumlah' => 4, 'tanggal' => '2026-12-02']);

    expect($b->stok())->toBe(6)->and(KasTransaksi::sole()->keluar)->toBe(40000);
});

it('keluar_melebihi_stok_menampilkan_notifikasi_bukan_error', function () {
    masukStokSebagai(Peran::Staff);
    $b = Bahan::create(['nama' => 'Masker']);

    Livewire::test(ListBahan::class)
        ->callTableAction('keluar', $b, ['jumlah' => 1, 'tanggal' => '2026-12-02'])
        ->assertNotified();

    expect(MutasiStok::count())->toBe(0);
});

it('pimpinan_hanya_melihat', function () {
    masukStokSebagai(Peran::Pimpinan);
    $b = mutasiStokUji()->bahan;

    Livewire::test(ListBahan::class)
        ->assertTableActionHidden('masuk', $b)
        ->assertTableActionHidden('keluar', $b);
});

it('filter_menipis_habis', function () {
    masukStokSebagai(Peran::Staff);
    $aman = Bahan::create(['nama' => 'Aman', 'stok_minimum' => 1]);
    app(StokService::class)->catat($aman, JenisMutasi::Masuk, 9, now());
    $habis = Bahan::create(['nama' => 'Habis', 'stok_minimum' => 1]);

    Livewire::test(ListBahan::class)
        ->filterTable('menipis')
        ->assertCanSeeTableRecords([$habis])
        ->assertCanNotSeeTableRecords([$aman]);
});
