<?php

use App\Enums\JenisPerubahan;
use App\Enums\Peran;
use App\Enums\StatusAkunAnggota;
use App\Enums\StatusAnggota;
use App\Exceptions\AkunAnggotaException;
use App\Exceptions\PermintaanPerubahanException;
use App\Filament\Anggota\Pages\Daftar;
use App\Filament\Resources\AkunAnggotaResource\Pages\ListAkunAnggota;
use App\Filament\Resources\AnggotaResource\Pages\EditAnggota;
use App\Models\AkunAnggota;
use App\Models\Anggota;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\AkunAnggotaService;
use App\Services\PermintaanPerubahanService;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use OwenIt\Auditing\Models\Audit;

beforeEach(function () {
    $this->wilayah = Wilayah::factory()->create();
    $this->svc = app(AkunAnggotaService::class);
});

function kkF4(?string $wa = null, array $attr = []): Anggota
{
    return Anggota::create($attr + [
        'nama' => fake()->name(), 'wilayah_id' => test()->wilayah->id,
        'status' => StatusAnggota::Aktif, 'no_wa' => $wa,
    ]);
}

function akunF4(Anggota $a, StatusAkunAnggota $status = StatusAkunAnggota::Aktif): AkunAnggota
{
    return AkunAnggota::create([
        'anggota_id' => $a->id, 'no_wa' => $a->no_wa, 'password' => 'rahasia123', 'status' => $status,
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

it('ubah nomor WA oleh pengurus ikut mengubah nomor login akun (lama gagal, baru berhasil) dan tercatat audit', function () {
    staffF4();
    $a = kkF4('081200000001');
    $akun = akunF4($a);

    ubahWaLewatForm($a, '0812-0000-0099')->assertHasNoFormErrors();

    expect($akun->fresh()->no_wa)->toBe('+6281200000099')
        ->and(fn () => $this->svc->masuk('081200000001', 'rahasia123'))->toThrow(AkunAnggotaException::class)
        ->and($this->svc->masuk('081200000099', 'rahasia123')->id)->toBe($akun->id)
        ->and(Audit::where('auditable_type', $akun->getMorphClass())->where('auditable_id', $akun->id)
            ->where('event', 'updated')->get()->contains(fn ($x) => ($x->new_values['no_wa'] ?? null) === '+6281200000099'))->toBeTrue();
});

it('form anggota menolak nomor yang dipegang akun milik anggota aktif lain', function () {
    staffF4();
    $lain = kkF4('081200000001');
    akunF4($lain);
    // Data lama: nomor anggota sudah dikosongkan tanpa lewat model, akun masih memegang nomornya.
    DB::table('anggota')->where('id', $lain->id)->update(['no_wa' => null]);
    $a = kkF4('081200000002');

    ubahWaLewatForm($a, '081200000001')->assertHasFormErrors(['no_wa']);
    expect($a->fresh()->no_wa)->toBe('+6281200000002');
});

it('serah terima ke penerus: nomor almarhum dipindah ke penerus, penerus bisa mendaftar, akun lama melepas nomor', function () {
    staffF4();
    $ortu = kkF4('081200000001');
    $akunOrtu = akunF4($ortu);
    $penerus = kkF4(null, ['pewaris_dari_id' => $ortu->id]);

    $ortu->update(['status' => StatusAnggota::Meninggal]);
    ubahWaLewatForm($ortu, null)->assertHasNoFormErrors();
    ubahWaLewatForm($penerus, '0812 0000 0001')->assertHasNoFormErrors();

    $akunBaru = $this->svc->daftar('081200000001', 'rahasia123');

    expect($akunBaru->anggota_id)->toBe($penerus->id)
        ->and($akunOrtu->fresh()->no_wa)->toBeNull();
});

it('akun basi milik anggota tidak aktif melepas nomornya saat nomor dipakai penerus (form, daftar, buat akun)', function () {
    staffF4();
    $ortu = kkF4('081200000001');
    $akunOrtu = akunF4($ortu);
    $ortu->update(['status' => StatusAnggota::Meninggal]);
    // Data lama: nomor anggota dikosongkan tanpa sinkron, akun almarhum masih memegang nomor.
    DB::table('anggota')->where('id', $ortu->id)->update(['no_wa' => null]);
    $penerus = kkF4();

    ubahWaLewatForm($penerus, '081200000001')->assertHasNoFormErrors();
    expect($akunOrtu->fresh()->no_wa)->toBeNull();

    // Jalur daftar: akun basi dipulihkan nomornya lewat DB, lalu penerus mendaftar.
    DB::table('akun_anggota')->where('id', $akunOrtu->id)->update(['no_wa' => '+6281200000001']);
    $akun = $this->svc->daftar('081200000001', 'rahasia123');
    expect($akun->anggota_id)->toBe($penerus->id)->and($akunOrtu->fresh()->no_wa)->toBeNull();

    // Jalur buat akun.
    $akun->delete();
    DB::table('akun_anggota')->where('id', $akunOrtu->id)->update(['no_wa' => '+6281200000001']);
    $hasil = $this->svc->buatAkun($penerus->fresh(), User::first());
    expect($hasil['sandi'])->not->toBeEmpty()->and($akunOrtu->fresh()->no_wa)->toBeNull();
});

it('permintaan ubah kontak memakai nomor akun basi melepasnya; nomor akun anggota aktif lain tetap ditolak', function () {
    $perm = app(PermintaanPerubahanService::class);
    $ortu = kkF4('081200000001');
    $akunOrtu = akunF4($ortu);
    $ortu->update(['status' => StatusAnggota::Meninggal]);
    DB::table('anggota')->where('id', $ortu->id)->update(['no_wa' => null]);
    $penerus = kkF4('081200000005');
    $akunPenerus = akunF4($penerus);

    $p = $perm->ajukan($penerus, JenisPerubahan::UbahKontak, ['no_wa' => '081200000001']);
    $perm->setujui($p, User::factory()->create(['peran' => Peran::Staff]));

    expect($akunOrtu->fresh()->no_wa)->toBeNull()
        ->and($akunPenerus->fresh()->no_wa)->toBe('+6281200000001');

    $aktifLain = kkF4('081200000007');
    akunF4($aktifLain);
    DB::table('anggota')->where('id', $aktifLain->id)->update(['no_wa' => null]);
    $p2 = $perm->ajukan($penerus, JenisPerubahan::UbahKontak, ['no_wa' => '081200000007']);
    expect(fn () => $perm->setujui($p2, User::factory()->create(['peran' => Peran::Staff])))
        ->toThrow(PermintaanPerubahanException::class, 'sudah dipakai');
});

it('daftar dan buat akun mengubah pelanggaran unik menjadi pesan, bukan galat 500', function () {
    $lain = kkF4('081200000001');
    akunF4($lain);
    DB::table('anggota')->where('id', $lain->id)->update(['no_wa' => null]);
    $a = kkF4();
    DB::table('anggota')->where('id', $a->id)->update(['no_wa' => '+6281200000001']);

    expect(fn () => $this->svc->daftar('081200000001', 'rahasia123'))->toThrow(AkunAnggotaException::class)
        ->and(fn () => $this->svc->buatAkun($a->fresh(), User::factory()->create(['peran' => Peran::Staff])))->toThrow(AkunAnggotaException::class);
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
    $a->update(['status' => StatusAnggota::Meninggal]);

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
