<?php

use App\Enums\Peran;
use App\Filament\Resources\AsetResource;
use App\Filament\Resources\AsetResource\Pages\CreateAset;
use App\Filament\Resources\AsetResource\Pages\ListAset;
use App\Models\Aset;
use App\Models\User;
use Livewire\Livewire;

function loginAs(Peran $peran): User
{
    $user = User::factory()->create(['peran' => $peran]);
    test()->actingAs($user);

    return $user;
}

it('rusak_lebih_dari_jumlah_ditolak', function () {
    loginAs(Peran::Staff);

    Livewire::test(CreateAset::class)
        ->fillForm(['nama' => 'Kursi', 'jumlah' => 5, 'jumlah_rusak' => 6, 'lacak_kondisi' => true])
        ->call('create')
        ->assertHasFormErrors(['jumlah_rusak']);

    expect(Aset::count())->toBe(0);
});

it('ambulans_tidak_menampilkan_field_rusak', function () {
    loginAs(Peran::Staff);

    Livewire::test(CreateAset::class)
        ->fillForm(['nama' => 'Ambulans', 'jumlah' => 1, 'lacak_kondisi' => false])
        ->assertFormFieldIsHidden('jumlah_rusak')
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Aset::where('nama', 'Ambulans')->first()->jumlah_rusak)->toBe(0);
});

it('staff_bisa_tambah_tapi_tidak_hapus', function () {
    loginAs(Peran::Staff);
    $aset = Aset::create(['nama' => 'Kursi', 'jumlah' => 5]);

    Livewire::test(CreateAset::class)
        ->fillForm(['nama' => 'Tenda', 'jumlah' => 2, 'lacak_kondisi' => true, 'jumlah_rusak' => 0])
        ->call('create')
        ->assertHasNoFormErrors();
    expect(Aset::where('nama', 'Tenda')->exists())->toBeTrue();

    Livewire::test(ListAset::class)->assertTableActionHidden('delete', $aset);
});

it('pimpinan_tidak_bisa_tambah', function () {
    loginAs(Peran::Pimpinan);

    expect(AsetResource::canCreate())->toBeFalse();
    Livewire::test(ListAset::class)->assertSuccessful();
    Livewire::test(CreateAset::class)->assertForbidden();
});
