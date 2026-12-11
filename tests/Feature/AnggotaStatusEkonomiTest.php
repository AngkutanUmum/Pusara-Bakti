<?php

use App\Enums\Peran;
use App\Enums\StatusEkonomi;
use App\Filament\Resources\AnggotaResource\Pages\EditAnggota;
use App\Filament\Resources\AnggotaResource\Pages\ListAnggotas;
use App\Models\Anggota;
use App\Models\User;
use Livewire\Livewire;

function masukSebagaiEkonomi(Peran $peran): User
{
    $user = User::factory()->create(['peran' => $peran]);
    test()->actingAs($user);

    return $user;
}

it('staff_bisa_menetapkan_tidak_mampu_dan_kembali_biasa', function () {
    masukSebagaiEkonomi(Peran::Staff);
    $a = Anggota::factory()->create();

    Livewire::test(EditAnggota::class, ['record' => $a->getRouteKey()])
        ->fillForm(['status_ekonomi' => 'tidak_mampu'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($a->fresh()->status_ekonomi)->toBe(StatusEkonomi::TidakMampu);

    Livewire::test(EditAnggota::class, ['record' => $a->getRouteKey()])
        ->fillForm(['status_ekonomi' => 'biasa'])
        ->call('save')
        ->assertHasNoFormErrors();
    expect($a->fresh()->status_ekonomi)->toBe(StatusEkonomi::Biasa);
});

it('pimpinan_tidak_bisa_mengubah', function () {
    masukSebagaiEkonomi(Peran::Pimpinan);
    $a = Anggota::factory()->create();

    expect(User::first()->can('update', $a))->toBeFalse();
    Livewire::test(EditAnggota::class, ['record' => $a->getRouteKey()])->assertForbidden();
});

it('filter_tidak_mampu_hanya_menampilkan_anggota_tidak_mampu', function () {
    masukSebagaiEkonomi(Peran::Staff);
    $tm = Anggota::factory()->create(['status_ekonomi' => 'tidak_mampu']);
    $bs = Anggota::factory()->create();

    Livewire::test(ListAnggotas::class)
        ->filterTable('tidak_mampu', true)
        ->assertCanSeeTableRecords([$tm])
        ->assertCanNotSeeTableRecords([$bs]);
});

it('perubahan_status_tercatat_di_audit', function () {
    masukSebagaiEkonomi(Peran::Staff);
    $a = Anggota::factory()->create();

    Livewire::test(EditAnggota::class, ['record' => $a->getRouteKey()])
        ->fillForm(['status_ekonomi' => 'tidak_mampu'])
        ->call('save');

    $audit = $a->audits()->where('event', 'updated')->latest('id')->first();
    expect($audit)->not->toBeNull()
        ->and($audit->new_values['status_ekonomi'])->toBe('tidak_mampu');
});
