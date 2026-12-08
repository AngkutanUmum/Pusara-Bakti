<?php

use App\Enums\Peran;
use App\Enums\StatusEkonomi;
use App\Filament\Resources\AnggotaResource\Pages\EditAnggota;
use App\Filament\Resources\AnggotaResource\Pages\ListAnggotas;
use App\Models\Anggota;
use App\Models\User;
use App\Models\Wilayah;
use Livewire\Livewire;

function masukSebagaiEkonomi(Peran $peran): User
{
    $user = User::factory()->create(['peran' => $peran]);
    test()->actingAs($user);

    return $user;
}

it('staff_bisa_menetapkan_tidak_mampu_dengan_penetapan_dan_tanggal', function () {
    masukSebagaiEkonomi(Peran::Staff);
    $a = Anggota::factory()->create();

    Livewire::test(EditAnggota::class, ['record' => $a->getRouteKey()])
        ->fillForm([
            'status_ekonomi' => 'tidak_mampu',
            'status_ekonomi_oleh' => 'Pak Korwil',
            'status_ekonomi_tanggal' => '2026-11-01',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $a->refresh();
    expect($a->status_ekonomi)->toBe(StatusEkonomi::TidakMampu)
        ->and($a->status_ekonomi_oleh)->toBe('Pak Korwil')
        ->and($a->status_ekonomi_tanggal->toDateString())->toBe('2026-11-01');
});

it('tidak_mampu_tanpa_penetap_ditolak', function () {
    masukSebagaiEkonomi(Peran::Staff);
    $a = Anggota::factory()->create();

    Livewire::test(EditAnggota::class, ['record' => $a->getRouteKey()])
        ->fillForm(['status_ekonomi' => 'tidak_mampu', 'status_ekonomi_oleh' => null, 'status_ekonomi_tanggal' => '2026-11-01'])
        ->call('save')
        ->assertHasFormErrors(['status_ekonomi_oleh' => 'required']);
});

it('tidak_mampu_tanpa_tanggal_ditolak', function () {
    masukSebagaiEkonomi(Peran::Staff);
    $a = Anggota::factory()->create();

    Livewire::test(EditAnggota::class, ['record' => $a->getRouteKey()])
        ->fillForm(['status_ekonomi' => 'tidak_mampu', 'status_ekonomi_oleh' => 'Pak Korwil', 'status_ekonomi_tanggal' => null])
        ->call('save')
        ->assertHasFormErrors(['status_ekonomi_tanggal' => 'required']);
});

it('kembali_ke_biasa_mengosongkan_penetap_dan_tanggal', function () {
    masukSebagaiEkonomi(Peran::Staff);
    $a = Anggota::factory()->create([
        'status_ekonomi' => 'tidak_mampu', 'status_ekonomi_oleh' => 'Pak Korwil', 'status_ekonomi_tanggal' => '2026-11-01',
    ]);

    Livewire::test(EditAnggota::class, ['record' => $a->getRouteKey()])
        ->fillForm(['status_ekonomi' => 'biasa'])
        ->call('save')
        ->assertHasNoFormErrors();

    $a->refresh();
    expect($a->status_ekonomi)->toBe(StatusEkonomi::Biasa)
        ->and($a->status_ekonomi_oleh)->toBeNull()
        ->and($a->status_ekonomi_tanggal)->toBeNull();

    // jalur tulis lain juga mengikuti (hook model)
    $a->update(['status_ekonomi' => 'tidak_mampu', 'status_ekonomi_oleh' => 'X', 'status_ekonomi_tanggal' => '2026-11-02']);
    $a->update(['status_ekonomi' => 'biasa']);
    expect($a->fresh()->status_ekonomi_oleh)->toBeNull();
});

it('terisi_otomatis_dari_korwil_wilayah_saat_dipilih_tidak_mampu', function () {
    masukSebagaiEkonomi(Peran::Staff);
    $w = Wilayah::factory()->create(['korwil_nama' => 'Bu Korwil']);
    $a = Anggota::factory()->create(['wilayah_id' => $w->id]);

    Livewire::test(EditAnggota::class, ['record' => $a->getRouteKey()])
        ->fillForm(['status_ekonomi' => 'tidak_mampu'])
        ->assertFormSet(['status_ekonomi_oleh' => 'Bu Korwil']);
});

it('pimpinan_tidak_bisa_mengubah', function () {
    masukSebagaiEkonomi(Peran::Pimpinan);
    $a = Anggota::factory()->create();

    expect(User::first()->can('update', $a))->toBeFalse();
    Livewire::test(EditAnggota::class, ['record' => $a->getRouteKey()])->assertForbidden();
});

it('filter_tidak_mampu_hanya_menampilkan_anggota_tidak_mampu', function () {
    masukSebagaiEkonomi(Peran::Staff);
    $tm = Anggota::factory()->create(['status_ekonomi' => 'tidak_mampu', 'status_ekonomi_oleh' => 'K', 'status_ekonomi_tanggal' => '2026-11-01']);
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
        ->fillForm(['status_ekonomi' => 'tidak_mampu', 'status_ekonomi_oleh' => 'Pak Korwil', 'status_ekonomi_tanggal' => '2026-11-01'])
        ->call('save');

    $audit = $a->audits()->where('event', 'updated')->latest('id')->first();
    expect($audit)->not->toBeNull()
        ->and($audit->new_values['status_ekonomi'])->toBe('tidak_mampu');
});
