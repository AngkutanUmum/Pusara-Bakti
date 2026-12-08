<?php

use App\Enums\Peran;
use App\Filament\Pages\Auth\EditProfil;
use App\Filament\Resources\AnggotaResource\Pages\CreateAnggota;
use App\Models\Anggota;
use App\Models\Pengaturan;
use App\Models\User;
use App\Models\Wilayah;
use Illuminate\Database\QueryException;
use Livewire\Livewire;

beforeEach(fn () => $this->wilayah = Wilayah::factory()->create());

function buatAnggotaKontak(array $attr = []): Anggota
{
    return Anggota::create(array_merge(['nama' => fake()->name(), 'wilayah_id' => test()->wilayah->id], $attr));
}

it('menyimpan_no_wa_dinormalkan_dan_alamat', function () {
    $a = buatAnggotaKontak(['no_wa' => '0812-3456-789', 'alamat' => 'Jl. Mawar 1']);

    expect($a->fresh()->no_wa)->toBe('+628123456789')
        ->and($a->fresh()->alamat)->toBe('Jl. Mawar 1');
});

it('nomor_tidak_valid_disimpan_null', function () {
    expect(buatAnggotaKontak(['no_wa' => 'abc'])->fresh()->no_wa)->toBeNull();
});

it('nomor_sama_setelah_normalisasi_melanggar_keunikan', function () {
    buatAnggotaKontak(['no_wa' => '0812 3456 789']);
    buatAnggotaKontak(['no_wa' => '+628123456789']);
})->throws(QueryException::class);

it('dua_anggota_tanpa_nomor_diperbolehkan', function () {
    buatAnggotaKontak();
    buatAnggotaKontak(['no_wa' => '']);

    expect(Anggota::whereNull('no_wa')->count())->toBe(2);
});

it('batas_restock_jenazah_terseed_dua', function () {
    expect(Pengaturan::nilai('batas_restock_jenazah'))->toBe(2);
});

it('form_anggota_menolak_nomor_ganda_dan_menormalkan', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    buatAnggotaKontak(['no_wa' => '+628123456789']);

    Livewire::test(CreateAnggota::class)
        ->fillForm(['nama' => 'Budi', 'wilayah_id' => $this->wilayah->id, 'status' => 'aktif', 'no_wa' => '0812 3456 789'])
        ->call('create')
        ->assertHasFormErrors(['no_wa']);

    Livewire::test(CreateAnggota::class)
        ->fillForm(['nama' => 'Budi', 'wilayah_id' => $this->wilayah->id, 'status' => 'aktif', 'no_wa' => '0857-1111-2222'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Anggota::where('nama', 'Budi')->value('no_wa'))->toBe('+6285711112222');
});

it('profil_menyimpan_no_wa_pengguna', function () {
    $u = User::factory()->create(['peran' => Peran::Staff]);
    $this->actingAs($u);

    Livewire::test(EditProfil::class)
        ->fillForm(['no_wa' => '0812-9999-8888'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($u->fresh()->no_wa)->toBe('+6281299998888');
});
