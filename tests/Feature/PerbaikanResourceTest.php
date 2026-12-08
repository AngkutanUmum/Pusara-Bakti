<?php

use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Enums\StatusPerbaikan;
use App\Filament\Resources\PerbaikanResource\Pages\CreatePerbaikan;
use App\Filament\Resources\PerbaikanResource\Pages\ListPerbaikan;
use App\Models\Aset;
use App\Models\KasTransaksi;
use App\Models\Perbaikan;
use App\Models\User;
use Database\Seeders\KasKategoriSeeder;
use Livewire\Livewire;

beforeEach(fn () => $this->seed(KasKategoriSeeder::class));

function perbaikanUji(): Perbaikan
{
    $a = Aset::create(['nama' => 'Tenda', 'jumlah' => 5, 'jumlah_rusak' => 2]);

    return Perbaikan::create(['aset_id' => $a->id, 'tanggal' => '2026-12-01', 'uraian' => 'Ganti rangka',
        'jumlah_unit' => 1, 'biaya' => 150000, 'status' => StatusPerbaikan::Dikerjakan]);
}

function masukPerbaikanSebagai(Peran $peran): void
{
    test()->actingAs(User::factory()->create(['peran' => $peran]));
}

it('staff_tidak_bisa_hapus', function () {
    masukPerbaikanSebagai(Peran::Staff);
    $p = perbaikanUji();

    Livewire::test(ListPerbaikan::class)->assertTableActionHidden('delete', $p);
    expect(Perbaikan::count())->toBe(1);
});

it('staff_bisa_buat_dan_selesaikan_dengan_kas', function () {
    masukPerbaikanSebagai(Peran::Staff);
    $p = perbaikanUji();
    persetujuanDisetujuiUji(JenisPersetujuan::Perbaikan, 150000, $p);

    Livewire::test(ListPerbaikan::class)
        ->callTableAction('selesaikan', $p, ['bukti' => buktiUji(), 'catat_kas' => true, 'akun' => 'bsi'])
        ->assertHasNoTableActionErrors();

    expect(KasTransaksi::sole()->keluar)->toBe(150000)
        ->and($p->fresh()->status)->toBe(StatusPerbaikan::Selesai);
});

it('admin_hapus_membatalkan_kas', function () {
    masukPerbaikanSebagai(Peran::AdminBendahara);
    $p = perbaikanUji();
    persetujuanDisetujuiUji(JenisPersetujuan::Perbaikan, 150000, $p);
    Livewire::test(ListPerbaikan::class)->callTableAction('selesaikan', $p, ['bukti' => buktiUji(), 'catat_kas' => true, 'akun' => 'tunai']);
    expect(KasTransaksi::count())->toBe(1);
    persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 150000, $p->fresh()->kasTransaksi, 'hapus');

    Livewire::test(ListPerbaikan::class)->callTableAction('delete', $p->fresh());

    expect(KasTransaksi::count())->toBe(0)->and(Perbaikan::count())->toBe(0);
});

it('aset_tanpa_lacak_kondisi_tidak_ada_di_pilihan', function () {
    masukPerbaikanSebagai(Peran::Staff);
    $amb = Aset::create(['nama' => 'Ambulans', 'jumlah' => 1, 'lacak_kondisi' => false]);
    $tenda = Aset::create(['nama' => 'Tenda', 'jumlah' => 5]);

    Livewire::test(CreatePerbaikan::class)
        ->fillForm(['aset_id' => $amb->id, 'tanggal' => '2026-12-01', 'uraian' => 'x', 'jumlah_unit' => 1, 'biaya' => 0, 'status' => 'direncanakan'])
        ->call('create')
        ->assertHasErrors(['aset_id']);
    expect(Perbaikan::count())->toBe(0);

    Livewire::test(CreatePerbaikan::class)
        ->fillForm(['aset_id' => $tenda->id, 'tanggal' => '2026-12-01', 'uraian' => 'x', 'jumlah_unit' => 1, 'biaya' => 0, 'status' => 'direncanakan'])
        ->call('create')->assertHasNoFormErrors();
    expect(Perbaikan::count())->toBe(1);
});

it('pimpinan_hanya_melihat', function () {
    masukPerbaikanSebagai(Peran::Pimpinan);
    $p = perbaikanUji();

    Livewire::test(ListPerbaikan::class)
        ->assertTableActionHidden('selesaikan', $p)
        ->assertTableActionHidden('delete', $p);
});
