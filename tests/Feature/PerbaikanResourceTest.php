<?php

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
        'jumlah_unit' => 1, 'status' => StatusPerbaikan::SedangDiperbaiki]);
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

it('staff_bisa_menyelesaikan_perbaikan_dan_jumlah_rusak_berkurang', function () {
    masukPerbaikanSebagai(Peran::Staff);
    $p = perbaikanUji();

    Livewire::test(ListPerbaikan::class)->callTableAction('selesaikan', $p)->assertHasNoTableActionErrors();

    expect($p->fresh()->status)->toBe(StatusPerbaikan::Selesai)->and($p->aset->fresh()->jumlah_rusak)->toBe(1)
        ->and(KasTransaksi::count())->toBe(0);
});

it('aset_tanpa_lacak_kondisi_tidak_ada_di_pilihan', function () {
    masukPerbaikanSebagai(Peran::Staff);
    $amb = Aset::create(['nama' => 'Ambulans', 'jumlah' => 1, 'lacak_kondisi' => false]);
    $tenda = Aset::create(['nama' => 'Tenda', 'jumlah' => 5, 'jumlah_rusak' => 1]);

    Livewire::test(CreatePerbaikan::class)
        ->fillForm(['aset_id' => $amb->id, 'tanggal' => '2026-12-01', 'uraian' => 'x', 'jumlah_unit' => 1])
        ->call('create')
        ->assertHasFormErrors(['aset_id']);
    expect(Perbaikan::count())->toBe(0);

    Livewire::test(CreatePerbaikan::class)
        ->fillForm(['aset_id' => $tenda->id, 'tanggal' => '2026-12-01', 'uraian' => 'x', 'jumlah_unit' => 1])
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
