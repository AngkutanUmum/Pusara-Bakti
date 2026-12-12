<?php

use App\Enums\Peran;
use App\Filament\Resources\PemakaianAsetResource\Pages\CreatePemakaianAset;
use App\Filament\Resources\PemakaianAsetResource\Pages\ListPemakaianAset;
use App\Models\Aset;
use App\Models\Kasus;
use App\Models\PemakaianAset;
use App\Models\User;
use App\Services\PemakaianAsetService;
use Livewire\Livewire;

function masukPemakaianSebagai(Peran $peran): void
{
    test()->actingAs(User::factory()->create(['peran' => $peran]));
}

it('pimpinan_tidak_bisa_catat', function () {
    masukPemakaianSebagai(Peran::Pimpinan);

    Livewire::test(CreatePemakaianAset::class)->assertForbidden();
});

it('staff_catat_lewat_form_dan_ditolak_bila_melebihi', function () {
    masukPemakaianSebagai(Peran::Staff);
    $a = Aset::create(['nama' => 'Kursi', 'jumlah' => 50, 'jumlah_rusak' => 3]);
    $data = ['aset_id' => $a->id, 'pemakai' => 'Pak RT', 'keperluan' => 'Acara', 'tanggal_mulai' => now()->toDateString()];

    Livewire::test(CreatePemakaianAset::class)
        ->fillForm($data + ['jumlah' => 48])->call('create')
        ->assertHasFormErrors(['jumlah']);

    Livewire::test(CreatePemakaianAset::class)
        ->fillForm($data + ['jumlah' => 47])->call('create')
        ->assertHasNoFormErrors();
    expect(PemakaianAset::count())->toBe(1);
});

it('staff_kembalikan_dan_staff_tidak_bisa_hapus', function () {
    masukPemakaianSebagai(Peran::Staff);
    $a = Aset::create(['nama' => 'Ambulans', 'jumlah' => 1, 'lacak_kondisi' => false]);
    $p = PemakaianAset::create(['aset_id' => $a->id, 'jumlah' => 1, 'pemakai' => 'X', 'keperluan' => 'Y', 'tanggal_mulai' => now()->toDateString()]);

    Livewire::test(ListPemakaianAset::class)
        ->assertTableActionHidden('delete', $p)
        ->callTableAction('kembalikan', $p, ['tanggal_kembali' => now()->toDateString()])
        ->assertHasNoTableActionErrors();

    expect($p->fresh()->tanggal_kembali)->not->toBeNull();
});

it('pimpinan_tidak_melihat_kembalikan', function () {
    masukPemakaianSebagai(Peran::Pimpinan);
    $a = Aset::create(['nama' => 'Ambulans', 'jumlah' => 1, 'lacak_kondisi' => false]);
    $p = PemakaianAset::create(['aset_id' => $a->id, 'jumlah' => 1, 'pemakai' => 'X', 'keperluan' => 'Y', 'tanggal_mulai' => now()->toDateString()]);

    Livewire::test(ListPemakaianAset::class)->assertTableActionHidden('kembalikan', $p);
});

it('kembalikan_disembunyikan_untuk_pemakaian_milik_kasus', function () {
    masukPemakaianSebagai(Peran::Staff);
    $a = Aset::create(['nama' => 'Keranda', 'jumlah' => 3]);
    $k = Kasus::create(kasusDasarFase3());
    $p = app(PemakaianAsetService::class)->catat($a, 1, $k->nomor, "Kasus {$k->nomor}", now());
    $k->items()->create(['aset_id' => $a->id, 'sumber' => 'gudang', 'jumlah' => 1, 'pemakaian_aset_id' => $p->id]);

    Livewire::test(ListPemakaianAset::class)->assertTableActionHidden('kembalikan', $p);
});
