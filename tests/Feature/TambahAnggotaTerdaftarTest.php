<?php

use App\Enums\Peran;
use App\Filament\Resources\AnggotaResource\Pages\EditAnggota;
use App\Filament\Resources\AnggotaResource\RelationManagers\SatuKkRelationManager;
use App\Models\Anggota;
use App\Models\KartuKeluarga;
use App\Models\Tagihan;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function rmSatuKk(Anggota $a)
{
    return Livewire::test(SatuKkRelationManager::class, ['ownerRecord' => $a, 'pageClass' => EditAnggota::class]);
}

it('memindahkan anggota terdaftar yang sendirian di KK-nya: tagihan ikut, KK lama dihapus', function () {
    $budi = Anggota::factory()->create(['nama' => 'Budi Kepala', 'alamat' => 'Jl. Melati 1', 'kawasan' => 'Duta Indah', 'rw' => 15, 'rt' => 3]);
    $ahmad = Anggota::factory()->create(['nama' => 'Ahmad Sendiri', 'alamat' => 'Jl. Lama 9', 'kawasan' => 'Sigma', 'rw' => 2, 'rt' => 1]);
    $kkLama = $ahmad->kartu_keluarga_id;
    $lunas = Tagihan::factory()->create(['anggota_id' => $ahmad->id, 'tahun' => 2023]);
    bayarTagihanUji($lunas);
    $belum = Tagihan::factory()->create(['anggota_id' => $ahmad->id, 'tahun' => 2024]);

    $budi->kartuKeluarga->masukkan($ahmad, 'anak');

    expect($ahmad->fresh()->kartu_keluarga_id)->toBe($budi->kartu_keluarga_id)
        ->and($ahmad->fresh()->hubungan)->toBe('anak')
        ->and($belum->fresh()->kartu_keluarga_id)->toBe($budi->kartu_keluarga_id)
        ->and($lunas->fresh()->kartu_keluarga_id)->toBe($budi->kartu_keluarga_id)
        ->and($lunas->fresh()->lunas())->toBeTrue()
        ->and(KartuKeluarga::find($kkLama))->toBeNull()
        // Alamat dan wilayah mengikuti KK baru (kolom sendiri dikosongkan, diambil dari kepala).
        ->and($ahmad->fresh()->only(['alamat', 'kawasan', 'rw', 'rt']))->toBe(['alamat' => null, 'kawasan' => null, 'rw' => null, 'rt' => null])
        ->and($ahmad->fresh()->alamatLengkap())->toBe('Jl. Melati 1, Duta Indah RW 15 RT 3');
});

it('menolak orang yang KK-nya masih berisi anggota lain, yang sudah meninggal, atau yang sudah di KK ini', function () {
    $budi = Anggota::factory()->create();
    $kk = $budi->kartuKeluarga;
    $kepalaLain = Anggota::factory()->create();
    Anggota::factory()->tanggungan($kepalaLain, 'anak')->create();
    $almarhum = Anggota::factory()->create(['tanggal_meninggal' => '2025-01-01']);
    $istri = Anggota::factory()->tanggungan($budi, 'istri')->create();

    foreach ([$kepalaLain, $almarhum, $istri] as $orang) {
        expect(fn () => $kk->masukkan($orang, 'anak'))->toThrow(ValidationException::class);
    }
    expect($kepalaLain->fresh()->kartu_keluarga_id)->not->toBe($kk->id);
});

it('staff mencari nama terdaftar lalu menambahkannya; pimpinan tidak melihat tombolnya', function () {
    $budi = Anggota::factory()->create(['nama' => 'Budi Kepala']);
    $ahmad = Anggota::factory()->create(['nama' => 'Ahmad Sendiri']);
    $berisi = Anggota::factory()->create(['nama' => 'Ahmad Berkeluarga']);
    Anggota::factory()->tanggungan($berisi, 'anak')->create();

    test()->actingAs(User::factory()->create(['peran' => Peran::Pimpinan]));
    rmSatuKk($budi)->assertTableActionHidden('tambahTerdaftar');

    test()->actingAs(User::factory()->create(['peran' => Peran::Staff]));
    $hasil = SatuKkRelationManager::cariTerdaftar('ahmad', $budi->kartu_keluarga_id);
    expect(array_keys($hasil))->toBe([$ahmad->id]);

    rmSatuKk($budi)
        ->callTableAction('tambahTerdaftar', data: ['anggota_id' => $ahmad->id, 'hubungan' => 'anak'])
        ->assertHasNoTableActionErrors();
    expect($ahmad->fresh()->kartu_keluarga_id)->toBe($budi->kartu_keluarga_id);
});

it('galat pemindahan tampil sebagai notifikasi, bukan diam', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::Staff]));
    $budi = Anggota::factory()->create();
    $ahmad = Anggota::factory()->create(['nama' => 'Ahmad']);
    Anggota::factory()->tanggungan($ahmad, 'anak')->create(); // KK Ahmad tidak lagi kosong

    rmSatuKk($budi)->callTableAction('tambahTerdaftar', data: ['anggota_id' => $ahmad->id, 'hubungan' => 'anak'])
        ->assertNotified('KK Ahmad masih berisi anggota lain. Pindahkan atau atur mereka dulu.');
    expect($ahmad->fresh()->kartu_keluarga_id)->not->toBe($budi->kartu_keluarga_id);
});
