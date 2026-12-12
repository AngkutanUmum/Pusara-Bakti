<?php

use App\Enums\Peran;
use App\Enums\StatusAkunAnggota;
use App\Enums\StatusAnggota;
use App\Exceptions\AkunAnggotaException;
use App\Filament\Anggota\Pages\Daftar;
use App\Filament\Resources\AkunAnggotaResource\Pages\ListAkunAnggota;
use App\Filament\Resources\AnggotaResource\Pages\EditAnggota;
use App\Models\AkunAnggota;
use App\Models\Anggota;
use App\Models\KartuKeluarga;
use App\Models\User;
use App\Services\AkunAnggotaService;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    $this->svc = app(AkunAnggotaService::class);
});

function kkF4(?string $wa = null, array $attr = []): Anggota
{
    return KartuKeluarga::buatDengan($attr + [
        'nama' => fake()->name(), 'jenis_kelamin' => 'L', 'kawasan' => 'Duta Indah',
        'status_keanggotaan' => StatusAnggota::Aktif, 'no_wa' => $wa,
    ]);
}

function akunF4(Anggota $a, StatusAkunAnggota $status = StatusAkunAnggota::Aktif): AkunAnggota
{
    return AkunAnggota::create([
        'anggota_id' => $a->id, 'password' => 'rahasia123', 'status' => $status,
    ]);
}

function staffF4(): User
{
    $u = User::factory()->create(['peran' => Peran::Staff]);
    test()->actingAs($u);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    return $u;
}

function ubahWaLewatForm(Anggota $a, ?string $wa)
{
    return Livewire::test(EditAnggota::class, ['record' => $a->getRouteKey()])
        ->fillForm(['no_wa' => $wa])
        ->call('save');
}

// I1: sinkron nomor login

it('ubah nomor WA oleh pengurus langsung mengubah nomor login (lama gagal, baru berhasil)', function () {
    staffF4();
    $a = kkF4('081200000001');
    $akun = akunF4($a);

    ubahWaLewatForm($a, '0812-0000-0099')->assertHasNoFormErrors();

    // Login memakai anggota.no_wa langsung: tidak ada salinan nomor di akun yang perlu disinkronkan.
    expect(fn () => $this->svc->masuk('081200000001', 'rahasia123'))->toThrow(AkunAnggotaException::class)
        ->and($this->svc->masuk('081200000099', 'rahasia123')->id)->toBe($akun->id);
});

it('serah terima ke penerus: nomor almarhum dipindah ke penerus dan penerus bisa mendaftar', function () {
    staffF4();
    $ortu = kkF4('081200000001');
    $akunOrtu = akunF4($ortu);
    $penerus = kkF4(null);

    $ortu->update(['tanggal_meninggal' => '2025-01-01']);
    ubahWaLewatForm($ortu, null)->assertHasNoFormErrors();
    ubahWaLewatForm($penerus, '0812 0000 0001')->assertHasNoFormErrors();

    $akunBaru = $this->svc->daftar('081200000001', 'rahasia123');

    expect($akunBaru->anggota_id)->toBe($penerus->id)->and($akunOrtu->fresh()->anggota_id)->toBe($ortu->id);
});

// I2: aktifkan kembali

it('akun ditolak atau diblokir bisa diaktifkan kembali lewat tombol Aktifkan kembali', function (StatusAkunAnggota $status) {
    staffF4();
    $akun = akunF4(kkF4('081200000001'), $status);

    Livewire::test(ListAkunAnggota::class)
        ->assertTableActionVisible('aktifkanKembali', $akun)
        ->callTableAction('aktifkanKembali', $akun);

    expect($akun->fresh()->status)->toBe(StatusAkunAnggota::Aktif);
})->with([StatusAkunAnggota::Ditolak, StatusAkunAnggota::Diblokir]);

it('Aktifkan kembali tidak tampil untuk akun aktif/menunggu dan untuk Pimpinan', function () {
    staffF4();
    $aktif = akunF4(kkF4('081200000001'));
    $menunggu = akunF4(kkF4('081200000002'), StatusAkunAnggota::Menunggu);
    Livewire::test(ListAkunAnggota::class)
        ->assertTableActionHidden('aktifkanKembali', $aktif)
        ->assertTableActionHidden('aktifkanKembali', $menunggu);

    $this->actingAs(User::factory()->create(['peran' => Peran::Pimpinan]));
    $blokir = akunF4(kkF4('081200000003'), StatusAkunAnggota::Diblokir);
    Livewire::test(ListAkunAnggota::class)->assertTableActionHidden('aktifkanKembali', $blokir);
});

it('setujui menolak anggota yang tidak aktif dan akun yang sudah aktif', function () {
    $oleh = User::factory()->create(['peran' => Peran::Staff]);
    $a = kkF4('081200000001');
    $akun = akunF4($a, StatusAkunAnggota::Diblokir);
    $a->update(['tanggal_meninggal' => '2025-01-01']);

    expect(fn () => $this->svc->setujui($akun, $oleh))->toThrow(AkunAnggotaException::class);
    expect($akun->fresh()->status)->toBe(StatusAkunAnggota::Diblokir);

    $aktif = akunF4(kkF4('081200000002'));
    expect(fn () => $this->svc->setujui($aktif, $oleh))->toThrow(AkunAnggotaException::class);
});

// I3: batas daftar hanya untuk isian yang lolos validasi

it('isian daftar yang tidak lolos validasi tidak memakai kuota percobaan', function () {
    Filament::setCurrentPanel(Filament::getPanel('anggota'));
    kkF4('081200000001');

    foreach (range(1, 6) as $i) {
        Livewire::test(Daftar::class)
            ->fillForm(['no_wa' => '081200000001', 'password' => 'rahasia123', 'passwordConfirmation' => 'salahketik', 'setuju' => true])
            ->call('register')
            ->assertHasFormErrors(['password']);
    }

    Livewire::test(Daftar::class)
        ->fillForm(['no_wa' => '081200000001', 'password' => 'rahasia123', 'passwordConfirmation' => 'rahasia123', 'setuju' => true])
        ->call('register')
        ->assertHasNoFormErrors()
        ->assertNotified('Menunggu persetujuan');

    expect(AkunAnggota::count())->toBe(1);
});

// M1: sesi anggota berakhir setelah sandi direset

it('sesi anggota yang sedang berjalan berakhir setelah pengurus mereset sandi', function () {
    $akun = akunF4(kkF4('081200000001'));
    $this->actingAs($akun, 'anggota');

    $this->get('/anggota/profil')->assertOk();
    $hashLama = $akun->fresh()->getAuthPassword();

    $this->svc->resetSandi($akun, User::factory()->create(['peran' => Peran::Staff]));
    // Permintaan nyata memuat akun dari database; actingAs menyimpan objek lama, jadi pasang ulang yang segar.
    $this->actingAs($akun->fresh(), 'anggota');
    // actingAs juga menjadikan `anggota` guard bawaan; pada permintaan nyata guard bawaan masih `web` sampai
    // Authenticate panel memanggil shouldUse('anggota'). Kembalikan agar urutan middleware benar-benar teruji.
    auth()->shouldUse('web');

    $this->withSession(['password_hash_anggota' => $hashLama])
        ->get('/anggota/profil')
        ->assertRedirect(Filament::getPanel('anggota')->getLoginUrl());
    expect(auth('anggota')->check())->toBeFalse();
});
