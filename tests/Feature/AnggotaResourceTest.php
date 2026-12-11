<?php

use App\Enums\Peran;
use App\Enums\StatusAnggota;
use App\Filament\Resources\AnggotaResource;
use App\Filament\Resources\AnggotaResource\Pages\CreateAnggota;
use App\Filament\Resources\AnggotaResource\Pages\EditAnggota;
use App\Filament\Resources\AnggotaResource\Pages\ListAnggotas;
use App\Filament\Resources\AnggotaResource\RelationManagers\SatuKkRelationManager;
use App\Models\Anggota;
use App\Models\KartuKeluarga;
use App\Models\Tagihan;
use App\Models\User;
use Livewire\Livewire;

function masukSebagai(Peran $peran): User
{
    $user = User::factory()->create(['peran' => $peran]);
    test()->actingAs($user);

    return $user;
}

it('staff_bisa_tambah_kepala_kk_lalu_tanggungan', function () {
    masukSebagai(Peran::Staff);
    Anggota::factory()->create(['kawasan' => 'Duta Indah']);

    Livewire::test(CreateAnggota::class)
        ->fillForm([
            'nama' => 'Budi Santoso',
            'jenis_kelamin' => 'L',
            'kawasan' => 'Duta Indah',
            'rw' => 15,
            'rt' => 3,
            'status_keanggotaan' => StatusAnggota::Aktif->value,
            'tahun_gabung' => 2017,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $budi = Anggota::where('nama', 'Budi Santoso')->firstOrFail();
    expect($budi->isKepala())->toBeTrue()->and($budi->hubungan)->toBe('kepala');

    Livewire::test(SatuKkRelationManager::class, ['ownerRecord' => $budi, 'pageClass' => EditAnggota::class])
        ->callTableAction('create', data: ['nama' => 'Siti Santoso', 'jenis_kelamin' => 'P', 'hubungan' => 'istri'])
        ->assertHasNoTableActionErrors();

    $siti = Anggota::where('nama', 'Siti Santoso')->firstOrFail();
    expect($siti->kartu_keluarga_id)->toBe($budi->kartu_keluarga_id)
        ->and($siti->isKepala())->toBeFalse()
        ->and($siti->labelWilayah())->toBe('Duta Indah RW 15 RT 3');
});

it('tambah_anggota_ke_kk_yang_ada_lewat_form', function () {
    masukSebagai(Peran::Staff);
    $kepala = Anggota::factory()->create();

    Livewire::test(CreateAnggota::class)
        ->fillForm(['nama' => 'Anak', 'jenis_kelamin' => 'P', 'kartu_keluarga_id' => $kepala->kartu_keluarga_id, 'hubungan' => 'anak'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Anggota::where('nama', 'Anak')->first()->kartu_keluarga_id)->toBe($kepala->kartu_keluarga_id)
        ->and($kepala->fresh()->isKepala())->toBeTrue();
});

it('jenis_kelamin_dan_kawasan_kepala_wajib_di_form', function () {
    masukSebagai(Peran::Staff);

    Livewire::test(CreateAnggota::class)
        ->fillForm(['nama' => 'Tanpa Kelamin'])
        ->call('create')
        ->assertHasFormErrors(['jenis_kelamin' => 'required', 'kawasan' => 'required']);
});

it('hapus_kepala_yang_masih_punya_anggota_ditolak_kepala_tunggal_terhapus_bersama_kk', function () {
    masukSebagai(Peran::AdminBendahara);
    $kepala = Anggota::factory()->create();
    Anggota::factory()->tanggungan($kepala)->create();
    $sendiri = Anggota::factory()->create();

    Livewire::test(ListAnggotas::class)->callTableAction('delete', $kepala)
        ->assertNotified('Anggota ini kepala KK yang masih berisi anggota lain, jadi tidak bisa dihapus.');
    expect(Anggota::find($kepala->id))->not->toBeNull();

    Livewire::test(ListAnggotas::class)->callTableAction('delete', $sendiri);
    expect(Anggota::find($sendiri->id))->toBeNull()
        ->and(KartuKeluarga::find($sendiri->kartu_keluarga_id))->toBeNull();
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

it('filter_kawasan_ikut_kepala_dan_status', function () {
    masukSebagai(Peran::Staff);
    $a = Anggota::factory()->create(['kawasan' => 'Sigma']);
    $istri = Anggota::factory()->tanggungan($a)->create();
    $b = Anggota::factory()->create(['kawasan' => 'Duta Indah', 'status_keanggotaan' => StatusAnggota::TidakAktif]);

    Livewire::test(ListAnggotas::class)
        ->filterTable('kawasan', 'Sigma')
        ->assertCanSeeTableRecords([$a, $istri])
        ->assertCanNotSeeTableRecords([$b])
        ->removeTableFilter('kawasan')
        ->filterTable('status_keanggotaan', 'tidak_aktif')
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
        ->assertNotified('Anggota ini tidak bisa dihapus karena sudah punya tagihan atau kasus. Ubah statusnya menjadi Tidak aktif.');
    Livewire::test(EditAnggota::class, ['record' => $anggota->id])->callAction('delete');

    expect(Anggota::find($anggota->id))->not->toBeNull();
});
