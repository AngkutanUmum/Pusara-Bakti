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
use App\Models\Keluarga;
use App\Models\PermintaanPerubahan;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\PermintaanPerubahanService;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->wilayah = Wilayah::factory()->create(['nama' => 'RT 05 Mawar']);
    $this->svc = app(PermintaanPerubahanService::class);
});

function kkPerm(string $wa): Anggota
{
    return Anggota::create([
        'nama' => fake()->name(), 'wilayah_id' => test()->wilayah->id,
        'status' => StatusAnggota::Aktif, 'no_wa' => $wa, 'alamat' => 'Jl. Lama 1',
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

it('keluargaId milik KK lain ditolak', function () {
    $a = kkPerm('081200000001');
    $b = kkPerm('081200000002');
    $kb = Keluarga::create(['anggota_id' => $b->id, 'nama' => 'Anak B', 'hubungan' => 'anak']);

    expect(fn () => $this->svc->ajukan($a, JenisPerubahan::UbahKeluarga, ['nama' => 'X'], $kb->id))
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
    $p = $this->svc->ajukan($a, JenisPerubahan::TambahKeluarga, ['nama' => 'Budi', 'hubungan' => 'anak']);
    $this->svc->setujui($p, staffPerm());
    $basi = PermintaanPerubahan::find($p->id);
    $basi->status = StatusPermintaan::Menunggu; // salinan basi di memori

    expect(fn () => $this->svc->setujui($basi, staffPerm()))->toThrow(PermintaanPerubahanException::class);
    expect(Keluarga::where('anggota_id', $a->id)->count())->toBe(1);
});

it('setujui tambah_keluarga membuat anggota keluarga', function () {
    $a = kkPerm('081200000001');
    $p = $this->svc->ajukan($a, JenisPerubahan::TambahKeluarga, ['nama' => 'Budi', 'hubungan' => 'anak']);

    $this->svc->setujui($p, staffPerm());

    $k = Keluarga::where('anggota_id', $a->id)->first();
    expect($k->nama)->toBe('Budi')->and($k->hubungan)->toBe('anak');
});

it('setujui ubah_keluarga hanya mengubah nama dan hubungan', function () {
    $a = kkPerm('081200000001');
    $k = Keluarga::create(['anggota_id' => $a->id, 'nama' => 'Lama', 'hubungan' => 'anak', 'ditanggung' => true]);
    $p = $this->svc->ajukan($a, JenisPerubahan::UbahKeluarga, ['nama' => 'Baru', 'hubungan' => 'cucu', 'ditanggung' => false], $k->id);

    $this->svc->setujui($p, staffPerm());

    expect($k->fresh()->nama)->toBe('Baru')->and($k->fresh()->hubungan)->toBe('cucu')->and($k->fresh()->ditanggung)->toBeTrue();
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

it('anggota mengajukan lewat halaman dan keluargaId KK lain ditolak', function () {
    $a = kkPerm('081200000001');
    $b = kkPerm('081200000002');
    $kb = Keluarga::create(['anggota_id' => $b->id, 'nama' => 'Anak B', 'hubungan' => 'anak']);
    Filament::setCurrentPanel(Filament::getPanel('anggota'));
    $akun = AkunAnggota::create(['anggota_id' => $a->id, 'no_wa' => $a->no_wa, 'password' => 'rahasia123', 'status' => StatusAkunAnggota::Aktif]);
    $this->actingAs($akun, 'anggota');

    Livewire::test(CreatePermintaanSaya::class)
        ->fillForm(['jenis' => 'ubah_keluarga', 'keluarga_id' => $kb->id, 'nama' => 'X'])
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
