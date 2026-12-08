<?php

use App\Enums\Peran;
use App\Enums\StatusAnggota;
use App\Filament\Resources\AnggotaResource;
use App\Filament\Resources\AnggotaResource\Pages\CreateAnggota;
use App\Filament\Resources\AnggotaResource\Pages\EditAnggota;
use App\Filament\Resources\AnggotaResource\Pages\ListAnggotas;
use App\Filament\Resources\AnggotaResource\RelationManagers\KeluargaRelationManager;
use App\Models\Anggota;
use App\Models\Tagihan;
use App\Models\User;
use App\Models\Wilayah;
use Livewire\Livewire;

function masukSebagai(Peran $peran): User
{
    $user = User::factory()->create(['peran' => $peran]);
    test()->actingAs($user);

    return $user;
}

it('staff_bisa_tambah_anggota_dan_keluarga', function () {
    masukSebagai(Peran::Staff);
    $wilayah = Wilayah::factory()->create();

    Livewire::test(CreateAnggota::class)
        ->fillForm([
            'nama' => 'Budi Santoso',
            'wilayah_id' => $wilayah->id,
            'status' => StatusAnggota::Aktif->value,
            'tahun_gabung' => 2017,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $anggota = Anggota::where('nama', 'Budi Santoso')->firstOrFail();
    expect($anggota->wilayah_id)->toBe($wilayah->id);

    Livewire::test(KeluargaRelationManager::class, [
        'ownerRecord' => $anggota,
        'pageClass' => EditAnggota::class,
    ])
        ->callTableAction('create', data: [
            'nama' => 'Siti Santoso',
            'hubungan' => 'istri',
            'ditanggung' => true,
        ])
        ->assertHasNoTableActionErrors();

    expect($anggota->keluarga()->where('nama', 'Siti Santoso')->where('ditanggung', true)->exists())->toBeTrue();
});

it('pencarian_menemukan_nama_lama', function () {
    masukSebagai(Peran::Staff);
    $lama = Anggota::factory()->create(['nama' => 'Budi Hartono', 'legacy_name' => 'Budi Hartono/budi tono/Sumiyati']);
    $lain = Anggota::factory()->create(['nama' => 'Orang Lain']);

    Livewire::test(ListAnggotas::class)
        ->searchTable('Sumiyati')
        ->assertCanSeeTableRecords([$lama])
        ->assertCanNotSeeTableRecords([$lain]);
});

it('filter_wilayah_dan_status', function () {
    masukSebagai(Peran::Staff);
    $w = Wilayah::factory()->create();
    $a = Anggota::factory()->create(['wilayah_id' => $w->id]);
    $b = Anggota::factory()->create(['status' => StatusAnggota::Pindah]);

    Livewire::test(ListAnggotas::class)
        ->filterTable('wilayah_id', $w->id)
        ->assertCanSeeTableRecords([$a])
        ->assertCanNotSeeTableRecords([$b])
        ->removeTableFilter('wilayah_id')
        ->filterTable('status', 'pindah')
        ->assertCanSeeTableRecords([$b])
        ->assertCanNotSeeTableRecords([$a]);
});

it('pimpinan_tidak_bisa_tambah', function () {
    $user = masukSebagai(Peran::Pimpinan);

    $this->get(AnggotaResource::getUrl('create'))->assertForbidden();
    expect($user->can('create', Anggota::class))->toBeFalse();
    $this->get(AnggotaResource::getUrl('index'))->assertOk();
});

it('staff_tidak_bisa_hapus', function () {
    $user = masukSebagai(Peran::Staff);
    $anggota = Anggota::factory()->create();

    Livewire::test(ListAnggotas::class)
        ->assertTableActionHidden('delete', $anggota);

    expect($user->can('delete', $anggota))->toBeFalse();
});

it('admin_bisa_hapus', function () {
    masukSebagai(Peran::AdminBendahara);
    $anggota = Anggota::factory()->create();

    Livewire::test(ListAnggotas::class)
        ->assertTableActionVisible('delete', $anggota)
        ->callTableAction('delete', $anggota);

    expect(Anggota::find($anggota->id))->toBeNull();
});

it('hapus_anggota_yang_punya_tagihan_ditolak_dengan_pesan_tanpa_galat_dan_tanpa_hapus_massal', function () {
    masukSebagai(Peran::AdminBendahara);
    $anggota = Anggota::factory()->create();
    Tagihan::create(['anggota_id' => $anggota->id, 'tahun' => 2024, 'jumlah' => 125000]);

    Livewire::test(ListAnggotas::class)
        ->assertTableBulkActionDoesNotExist('delete')
        ->callTableAction('delete', $anggota)
        ->assertNotified('Anggota ini sudah punya riwayat (tagihan, keluarga, atau kasus) dan tidak bisa dihapus. Ubah statusnya menjadi Nonaktif.');
    Livewire::test(EditAnggota::class, ['record' => $anggota->id])->callAction('delete');

    expect(Anggota::find($anggota->id))->not->toBeNull();
});
