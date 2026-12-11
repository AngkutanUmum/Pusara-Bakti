<?php

use App\Enums\JenisPerubahan;
use App\Enums\Peran;
use App\Enums\StatusAkunAnggota;
use App\Enums\StatusAnggota;
use App\Enums\StatusPermintaan;
use App\Exceptions\PermintaanPerubahanException;
use App\Filament\Anggota\Resources\PermintaanSayaResource;
use App\Filament\Anggota\Resources\PermintaanSayaResource\Pages\CreatePermintaanSaya;
use App\Filament\Anggota\Resources\PermintaanSayaResource\Pages\ListPermintaanSaya;
use App\Filament\Resources\PermintaanPerubahanResource\Pages\ListPermintaanPerubahan;
use App\Models\AkunAnggota;
use App\Models\Anggota;
use App\Models\KartuKeluarga;
use App\Models\PermintaanPerubahan;
use App\Models\User;
use App\Services\PermintaanPerubahanService;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->svc = app(PermintaanPerubahanService::class);
});

function kkPerm(string $wa): Anggota
{
    return KartuKeluarga::buatDengan([
        'nama' => fake()->name(),
        'status_keanggotaan' => StatusAnggota::Aktif, 'no_wa' => $wa, 'alamat' => 'Jl. Lama 1',
    ]);
}

function staffPerm(Peran $p = Peran::Staff): User
{
    return User::factory()->create(['peran' => $p]);
}

it('maksimal 3 permintaan menunggu per anggota', function () {
    $a = kkPerm('081200000001');
    for ($i = 0; $i < 3; $i++) {
        $this->svc->ajukan($a, JenisPerubahan::Lainnya, [], null, "x{$i}");
    }

    expect(fn () => $this->svc->ajukan($a, JenisPerubahan::Lainnya, [], null, 'x'))
        ->toThrow(PermintaanPerubahanException::class);
    expect(PermintaanPerubahan::count())->toBe(3);
});

it('target anggota KK lain ditolak', function () {
    $a = kkPerm('081200000001');
    $b = kkPerm('081200000002');
    $kb = Anggota::factory()->tanggungan($b, 'anak')->create(['nama' => 'Anak B']);

    expect(fn () => $this->svc->ajukan($a, JenisPerubahan::UbahAnggota, ['nama' => 'X'], $kb->id))
        ->toThrow(PermintaanPerubahanException::class);
    expect(PermintaanPerubahan::count())->toBe(0);
});

it('setujui ubah_kontak menerapkan no_wa dan alamat serta memperbarui no_wa pada akun', function () {
    $a = kkPerm('081200000001');
    $akun = AkunAnggota::create(['anggota_id' => $a->id, 'no_wa' => $a->no_wa, 'password' => 'rahasia123', 'status' => StatusAkunAnggota::Aktif]);
    $p = $this->svc->ajukan($a, JenisPerubahan::UbahKontak, ['no_wa' => '0812-9999-0000', 'alamat' => 'Jl. Baru 9']);

    $this->svc->setujui($p, staffPerm());

    expect($a->fresh()->no_wa)->toBe('+6281299990000')
        ->and($a->fresh()->alamat)->toBe('Jl. Baru 9')
        ->and($akun->fresh()->no_wa)->toBe('+6281299990000')
        ->and($p->fresh()->status->value)->toBe('disetujui')
        ->and($p->fresh()->ditangani_oleh)->not->toBeNull();
});

it('setujui ubah_kontak dengan nomor yang dipakai KK lain gagal dan permintaan tetap menunggu', function () {
    $a = kkPerm('081200000001');
    kkPerm('081200000002');
    $p = $this->svc->ajukan($a, JenisPerubahan::UbahKontak, ['no_wa' => '081200000002', 'alamat' => 'Jl. Baru 9']);

    expect(fn () => $this->svc->setujui($p, staffPerm()))
        ->toThrow(PermintaanPerubahanException::class, 'sudah dipakai');

    expect($p->fresh()->status->value)->toBe('menunggu')
        ->and($a->fresh()->no_wa)->toBe('+6281200000001')
        ->and($a->fresh()->alamat)->toBe('Jl. Lama 1');
});

it('setujui tidak dapat diterapkan dua kali', function () {
    $a = kkPerm('081200000001');
    $p = $this->svc->ajukan($a, JenisPerubahan::TambahAnggota, ['nama' => 'Budi', 'hubungan' => 'anak', 'jenis_kelamin' => 'L']);
    $this->svc->setujui($p, staffPerm());
    $basi = PermintaanPerubahan::find($p->id);
    $basi->status = StatusPermintaan::Menunggu; // salinan basi di memori

    expect(fn () => $this->svc->setujui($basi, staffPerm()))->toThrow(PermintaanPerubahanException::class);
    expect(Anggota::where('nama', 'Budi')->count())->toBe(1);
});

it('setujui tambah_keluarga membuat anggota keluarga', function () {
    $a = kkPerm('081200000001');
    expect(fn () => $this->svc->ajukan($a, JenisPerubahan::TambahAnggota, ['nama' => 'Budi', 'hubungan' => 'anak']))
        ->toThrow(PermintaanPerubahanException::class, 'jenis kelamin');
    $p = $this->svc->ajukan($a, JenisPerubahan::TambahAnggota, ['nama' => 'Budi', 'hubungan' => 'anak', 'jenis_kelamin' => 'L']);

    $this->svc->setujui($p, staffPerm());

    $k = Anggota::where('nama', 'Budi')->first();
    expect($k->kartu_keluarga_id)->toBe($a->kartu_keluarga_id)->and($k->hubungan)->toBe('anak')
        ->and($k->jenis_kelamin)->toBe('L')->and($k->isKepala())->toBeFalse();
});

it('setujui ubah_anggota hanya mengubah nama dan hubungan', function () {
    $a = kkPerm('081200000001');
    $k = Anggota::factory()->tanggungan($a, 'anak')->create(['nama' => 'Lama', 'status_ekonomi' => 'biasa']);
    $p = $this->svc->ajukan($a, JenisPerubahan::UbahAnggota, ['nama' => 'Baru', 'hubungan' => 'cucu', 'status_ekonomi' => 'tidak_mampu'], $k->id);

    $this->svc->setujui($p, staffPerm());

    expect($k->fresh()->nama)->toBe('Baru')->and($k->fresh()->hubungan)->toBe('cucu')->and($k->fresh()->status_ekonomi->value)->toBe('biasa');
});

it('setujui lainnya hanya menandai selesai', function () {
    $a = kkPerm('081200000001');
    $p = $this->svc->ajukan($a, JenisPerubahan::Lainnya, [], null, 'Tolong cek data');

    $this->svc->setujui($p, staffPerm());

    expect($p->fresh()->status->value)->toBe('disetujui');
});

it('tolak tanpa catatan gagal, dengan catatan berhasil', function () {
    $a = kkPerm('081200000001');
    $p = $this->svc->ajukan($a, JenisPerubahan::Lainnya, [], null, 'x');

    expect(fn () => $this->svc->tolak($p, staffPerm(), '  '))->toThrow(PermintaanPerubahanException::class);
    expect($p->fresh()->status->value)->toBe('menunggu');

    $this->svc->tolak($p, staffPerm(), 'Data sudah benar');
    expect($p->fresh()->status->value)->toBe('ditolak')->and($p->fresh()->catatan_penanganan)->toBe('Data sudah benar');
});

it('anggota hanya melihat permintaan sendiri beserta status dan catatan, ID asing 404', function () {
    $a = kkPerm('081200000001');
    $b = kkPerm('081200000002');
    $mine = $this->svc->ajukan($a, JenisPerubahan::Lainnya, [], null, 'punya saya');
    $foreign = $this->svc->ajukan($b, JenisPerubahan::Lainnya, [], null, 'punya lain');
    $this->svc->tolak($mine, staffPerm(), 'Alasan penolakan');

    Filament::setCurrentPanel(Filament::getPanel('anggota'));
    $akun = AkunAnggota::create(['anggota_id' => $a->id, 'no_wa' => $a->no_wa, 'password' => 'rahasia123', 'status' => StatusAkunAnggota::Aktif]);
    $this->actingAs($akun, 'anggota');

    Livewire::test(ListPermintaanSaya::class)
        ->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$foreign])
        ->assertSee('Alasan penolakan');

    expect(PermintaanSayaResource::getEloquentQuery()->whereKey($foreign->id)->exists())->toBeFalse();
    expect(PermintaanSayaResource::can('create'))->toBeTrue()
        ->and(PermintaanSayaResource::can('edit', $mine))->toBeFalse();
});

it('anggota mengajukan lewat halaman dan target anggota KK lain ditolak', function () {
    $a = kkPerm('081200000001');
    $b = kkPerm('081200000002');
    $kb = Anggota::factory()->tanggungan($b, 'anak')->create(['nama' => 'Anak B']);
    Filament::setCurrentPanel(Filament::getPanel('anggota'));
    $akun = AkunAnggota::create(['anggota_id' => $a->id, 'no_wa' => $a->no_wa, 'password' => 'rahasia123', 'status' => StatusAkunAnggota::Aktif]);
    $this->actingAs($akun, 'anggota');

    Livewire::test(CreatePermintaanSaya::class)
        ->fillForm(['jenis' => 'ubah_anggota', 'target_anggota_id' => $kb->id, 'nama' => 'X'])
        ->call('create');
    expect(PermintaanPerubahan::count())->toBe(0);

    Livewire::test(CreatePermintaanSaya::class)
        ->fillForm(['jenis' => 'ubah_kontak', 'alamat' => 'Jl. Baru'])
        ->call('create')->assertHasNoFormErrors();
    $p = PermintaanPerubahan::first();
    expect($p->anggota_id)->toBe($a->id)->and($p->data['alamat'])->toBe('Jl. Baru');
});

it('staff menyetujui dan menolak lewat resource, pimpinan hanya melihat', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $a = kkPerm('081200000001');
    $p = $this->svc->ajukan($a, JenisPerubahan::UbahKontak, ['no_wa' => '081288887777']);

    $this->actingAs(staffPerm(Peran::Pimpinan));
    Livewire::test(ListPermintaanPerubahan::class)->assertCanSeeTableRecords([$p])
        ->assertTableActionHidden('setujui', $p)->assertTableActionHidden('tolak', $p);

    $this->actingAs(staffPerm());
    Livewire::test(ListPermintaanPerubahan::class)
        ->callTableAction('setujui', $p);
    expect($p->fresh()->status->value)->toBe('disetujui')->and($a->fresh()->no_wa)->toBe('+6281288887777');
});
