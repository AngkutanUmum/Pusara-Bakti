<?php

use App\Enums\Peran;
use App\Enums\StatusAkunAnggota;
use App\Enums\StatusAnggota;
use App\Filament\Resources\AkunAnggotaResource\Pages\ListAkunAnggota;
use App\Models\AkunAnggota;
use App\Models\Anggota;
use App\Models\KartuKeluarga;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use OwenIt\Auditing\Models\Audit;

function kkResAkun(string $wa, array $attr = []): Anggota
{
    return KartuKeluarga::buatDengan($attr + [
        'nama' => fake()->name(),
        'status_keanggotaan' => StatusAnggota::Aktif, 'no_wa' => $wa, 'alamat' => 'Jl. Kenanga 7',
        'kawasan' => 'Duta Indah', 'rw' => 15, 'rt' => 5,
    ]);
}

function akunResAkun(Anggota $a, array $attr = []): AkunAnggota
{
    return AkunAnggota::create($attr + [
        'anggota_id' => $a->id, 'password' => 'rahasia123',
        'status' => StatusAkunAnggota::Menunggu,
    ]);
}

function penggunaResAkun(Peran $peran): User
{
    $u = User::factory()->create(['peran' => $peran]);
    test()->actingAs($u);

    return $u;
}

/** Ambil notifikasi terakhir yang dikirim Filament dalam permintaan ini. */
function notifikasiTerakhir(): array
{
    return collect(session('filament.notifications'))->last() ?? [];
}

it('staff melihat daftar akun dengan nama, wilayah, dan alamat', function () {
    penggunaResAkun(Peran::Staff);
    $a = kkResAkun('081200000001', ['nama' => 'Sri Rahayu']);
    $akun = akunResAkun($a);

    Livewire::test(ListAkunAnggota::class)
        ->assertCanSeeTableRecords([$akun])
        ->assertSee('Sri Rahayu')->assertSee('Duta Indah RW 15 RT 5')->assertSee('Jl. Kenanga 7');
});

it('tab menunggu dan minta reset menyaring akun', function () {
    penggunaResAkun(Peran::Staff);
    $menunggu = akunResAkun(kkResAkun('081200000001'));
    $aktif = akunResAkun(kkResAkun('081200000002'), ['status' => StatusAkunAnggota::Aktif]);
    $reset = akunResAkun(kkResAkun('081200000003'), ['status' => StatusAkunAnggota::Aktif, 'minta_reset_pada' => now()]);

    Livewire::test(ListAkunAnggota::class)
        ->set('activeTab', 'menunggu')
        ->assertCanSeeTableRecords([$menunggu])->assertCanNotSeeTableRecords([$aktif, $reset])
        ->set('activeTab', 'minta_reset')
        ->assertCanSeeTableRecords([$reset])->assertCanNotSeeTableRecords([$aktif, $menunggu]);
});

it('Staff dapat menyetujui, menolak, dan memblokir akun', function () {
    $staff = penggunaResAkun(Peran::Staff);
    $a1 = akunResAkun(kkResAkun('081200000001'));
    $a2 = akunResAkun(kkResAkun('081200000002'));
    $a3 = akunResAkun(kkResAkun('081200000003'), ['status' => StatusAkunAnggota::Aktif]);

    Livewire::test(ListAkunAnggota::class)
        ->callTableAction('setujui', $a1)
        ->callTableAction('tolak', $a2)
        ->callTableAction('blokir', $a3)
        ->assertHasNoTableActionErrors();

    expect($a1->fresh()->status)->toBe(StatusAkunAnggota::Aktif)
        ->and(Audit::where('auditable_type', $a1->getMorphClass())->where('auditable_id', $a1->id)
            ->where('event', 'updated')->value('user_id'))->toBe($staff->id) // penyetuju tercatat di audit
        ->and($a2->fresh()->status)->toBe(StatusAkunAnggota::Ditolak)
        ->and($a3->fresh()->status)->toBe(StatusAkunAnggota::Diblokir);
});

it('Staff mereset sandi: sandi dan tautan wa.me tampil sekali, tidak tersimpan polos', function () {
    penggunaResAkun(Peran::Staff);
    $akun = akunResAkun(kkResAkun('081200000001'), ['status' => StatusAkunAnggota::Aktif, 'minta_reset_pada' => now()]);

    Livewire::test(ListAkunAnggota::class)->callTableAction('resetSandi', $akun);

    $n = notifikasiTerakhir();
    expect($n['title'])->toBe('Sandi sementara dibuat');
    preg_match('/Sandi sementara: (\S+)/', strip_tags($n['body']), $m);
    $sandi = $m[1];
    $akun->refresh();
    expect(Hash::check($sandi, $akun->password))->toBeTrue()
        ->and($akun->password)->not->toBe($sandi)
        ->and($akun->wajib_ganti_sandi)->toBeTrue()
        ->and($akun->minta_reset_pada)->toBeNull()
        ->and($n['actions'][0]['url'])->toStartWith('https://wa.me/6281200000001?text=');
});

it('Staff membuat akun untuk anggota bernomor WA tanpa akun', function () {
    penggunaResAkun(Peran::Staff);
    $a = kkResAkun('081200000001');

    Livewire::test(ListAkunAnggota::class)
        ->callAction('buatAkun', ['anggota_id' => $a->id])
        ->assertHasNoActionErrors();

    $akun = AkunAnggota::where('anggota_id', $a->id)->first();
    expect($akun->status)->toBe(StatusAkunAnggota::Aktif)->and($akun->wajib_ganti_sandi)->toBeTrue();
    $n = notifikasiTerakhir();
    expect($n['title'])->toBe('Sandi sementara dibuat')
        ->and($n['actions'][0]['url'])->toStartWith('https://wa.me/6281200000001?text=');
});

it('galat service tampil sebagai notifikasi bahaya', function () {
    penggunaResAkun(Peran::Staff);
    $a = kkResAkun('081200000001');
    akunResAkun($a);

    Livewire::test(ListAkunAnggota::class)
        ->callAction('buatAkun', ['anggota_id' => $a->id])
        ->assertNotified('Akun tidak dibuat');
    expect(AkunAnggota::count())->toBe(1);
});

it('Pimpinan tidak melihat tombol kelola akun', function () {
    penggunaResAkun(Peran::Pimpinan);
    $akun = akunResAkun(kkResAkun('081200000001'));

    Livewire::test(ListAkunAnggota::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$akun])
        ->assertTableActionHidden('setujui', $akun)
        ->assertTableActionHidden('tolak', $akun)
        ->assertTableActionHidden('blokir', $akun)
        ->assertTableActionHidden('resetSandi', $akun)
        ->assertActionHidden('buatAkun');
});

it('admin juga bisa mengelola akun', function () {
    penggunaResAkun(Peran::AdminBendahara);
    $akun = akunResAkun(kkResAkun('081200000001'));

    Livewire::test(ListAkunAnggota::class)->assertTableActionVisible('setujui', $akun)->assertActionVisible('buatAkun');
});
