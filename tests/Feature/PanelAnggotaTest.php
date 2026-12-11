<?php

use App\Enums\Peran;
use App\Enums\StatusAkunAnggota;
use App\Enums\StatusAnggota;
use App\Filament\Anggota\Pages\Daftar;
use App\Filament\Anggota\Pages\GantiSandi;
use App\Filament\Anggota\Pages\LupaSandi;
use App\Filament\Anggota\Pages\Masuk;
use App\Filament\Anggota\Resources\KasusSayaResource\Pages\ListKasusSaya;
use App\Filament\Anggota\Resources\KeluargaSayaResource\Pages\ListKeluargaSaya;
use App\Filament\Anggota\Resources\TagihanSayaResource\Pages\ListTagihanSaya;
use App\Models\AkunAnggota;
use App\Models\Anggota;
use App\Models\KartuKeluarga;
use App\Models\Kasus;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('anggota'));
});

function kkPanel(string $wa, array $attr = []): Anggota
{
    return KartuKeluarga::buatDengan($attr + [
        'nama' => fake()->name(),
        'status_keanggotaan' => StatusAnggota::Aktif, 'no_wa' => $wa, 'alamat' => 'Jl. Kenanga 7',
    ]);
}

function akunPanel(Anggota $a, array $attr = []): AkunAnggota
{
    return AkunAnggota::create($attr + [
        'anggota_id' => $a->id, 'no_wa' => $a->no_wa, 'password' => 'rahasia123',
        'status' => StatusAkunAnggota::Aktif,
    ]);
}

function kasusPanel(Anggota $a, array $o = []): Kasus
{
    return Kasus::create(kasusDasarFase3($o + [
        'jenis_almarhum' => 'anggota_utama', 'anggota_id' => $a->id, 'nama_almarhum' => $a->nama,
    ]));
}

it('anggota hanya melihat tagihan KK sendiri', function () {
    $saya = kkPanel('081200000001');
    $lain = kkPanel('081200000002');
    $tSaya = Tagihan::create(['anggota_id' => $saya->id, 'tahun' => 2025, 'jumlah' => 125000]);
    $tLain = Tagihan::create(['anggota_id' => $lain->id, 'tahun' => 2025, 'jumlah' => 125000]);
    $this->actingAs(akunPanel($saya), 'anggota');

    Livewire::test(ListTagihanSaya::class)
        ->assertCanSeeTableRecords([$tSaya])
        ->assertCanNotSeeTableRecords([$tLain]);
});

it('keluarga dan kasus hanya milik KK sendiri', function () {
    $saya = kkPanel('081200000001');
    $lain = kkPanel('081200000002');
    $kSaya = Anggota::factory()->tanggungan($saya, 'anak')->create(['nama' => 'Anak Saya']);
    $kLain = Anggota::factory()->tanggungan($lain, 'anak')->create(['nama' => 'Anak Lain']);
    $ksSaya = kasusPanel($saya);
    $ksLain = kasusPanel($lain);
    $ksUmum = Kasus::create(kasusDasarFase3()); // bukan anggota, anggota_id null
    $this->actingAs(akunPanel($saya), 'anggota');

    Livewire::test(ListKeluargaSaya::class)->assertCanSeeTableRecords([$kSaya])->assertCanNotSeeTableRecords([$kLain]);
    Livewire::test(ListKasusSaya::class)->assertCanSeeTableRecords([$ksSaya])->assertCanNotSeeTableRecords([$ksLain, $ksUmum]);
});

it('akses langsung ke ID milik KK lain mengembalikan 404 untuk tagihan, kasus, dan keluarga', function () {
    $saya = kkPanel('081200000001');
    $lain = kkPanel('081200000002');
    $tSaya = Tagihan::create(['anggota_id' => $saya->id, 'tahun' => 2025, 'jumlah' => 125000]);
    $tLain = Tagihan::create(['anggota_id' => $lain->id, 'tahun' => 2025, 'jumlah' => 125000]);
    $kSaya = Anggota::factory()->tanggungan($saya, 'anak')->create(['nama' => 'Anak Saya']);
    $kLain = Anggota::factory()->tanggungan($lain, 'anak')->create(['nama' => 'Anak Lain']);
    $ksSaya = kasusPanel($saya);
    $ksLain = kasusPanel($lain);
    $this->actingAs(akunPanel($saya), 'anggota');

    $this->get("/anggota/tagihan/{$tSaya->id}")->assertOk();
    $this->get("/anggota/tagihan/{$tLain->id}")->assertNotFound();
    $this->get("/anggota/keluarga/{$kSaya->id}")->assertOk();
    $this->get("/anggota/keluarga/{$kLain->id}")->assertNotFound();
    $this->get("/anggota/kasus/{$ksSaya->id}")->assertOk();
    $this->get("/anggota/kasus/{$ksLain->id}")->assertNotFound();
});

it('tagihan menampilkan sisa dan riwayat pembayaran', function () {
    $saya = kkPanel('081200000001');
    $t = Tagihan::create(['anggota_id' => $saya->id, 'tahun' => 2025, 'jumlah' => 125000]);
    Pembayaran::create(['tagihan_id' => $t->id, 'tanggal' => '2025-03-04', 'iuran' => 50000]);
    $this->actingAs(akunPanel($saya), 'anggota');

    $this->get("/anggota/tagihan/{$t->id}")->assertOk()
        ->assertSee('75.000')->assertSee('50.000')->assertSee('04 Mar 2025');
});

it('kasus tidak menampilkan kolom uang atau catatan petugas', function () {
    $saya = kkPanel('081200000001');
    $k = kasusPanel($saya, ['uang_duka_nominal' => 1234567, 'santunan_nominal' => 7654321, 'catatan' => 'CATATAN-RAHASIA-PETUGAS']);
    $this->actingAs(akunPanel($saya), 'anggota');

    foreach (['/anggota/kasus', "/anggota/kasus/{$k->id}"] as $url) {
        $this->get($url)->assertOk()
            ->assertSee($k->nomor)
            ->assertDontSee('1.234.567')->assertDontSee('7.654.321')
            ->assertDontSee('CATATAN-RAHASIA-PETUGAS')
            ->assertDontSee('Uang duka');
    }
});

it('profil menampilkan data KK sendiri', function () {
    $saya = kkPanel('081200000001', ['nama' => 'Sri Rahayu', 'kawasan' => 'Duta Indah', 'rw' => 15, 'rt' => 5]);
    $this->actingAs(akunPanel($saya), 'anggota');

    $this->get('/anggota/profil')->assertOk()
        ->assertSee('Sri Rahayu')->assertSee('Duta Indah RW 15 RT 5')->assertSee('Jl. Kenanga 7')->assertSee('+6281200000001');
});

it('masuk dengan nomor dan sandi yang benar', function () {
    $akun = akunPanel(kkPanel('081200000001'));

    Livewire::test(Masuk::class)
        ->fillForm(['no_wa' => '0812-0000-0001', 'password' => 'rahasia123'])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect();

    expect(Auth::guard('anggota')->id())->toBe($akun->id);
});

it('akun menunggu tidak bisa masuk panel', function () {
    $akun = akunPanel(kkPanel('081200000001'), ['status' => StatusAkunAnggota::Menunggu]);

    Livewire::test(Masuk::class)
        ->fillForm(['no_wa' => '081200000001', 'password' => 'rahasia123'])
        ->call('authenticate')
        ->assertHasFormErrors(['no_wa']);
    expect(Auth::guard('anggota')->check())->toBeFalse();

    // Sesi yang sudah ada pun ditolak.
    $this->actingAs($akun, 'anggota')->get('/anggota/profil')->assertRedirect('/anggota/login');
    $this->assertGuest('anggota');
});

it('akun yang diblokir atau anggotanya meninggal terlempar pada permintaan berikutnya', function () {
    $a1 = kkPanel('081200000001');
    $akun1 = akunPanel($a1);
    $this->actingAs($akun1, 'anggota')->get('/anggota/profil')->assertOk();
    $akun1->update(['status' => StatusAkunAnggota::Diblokir]);
    $this->get('/anggota/profil')->assertRedirect('/anggota/login');
    $this->assertGuest('anggota');

    $a2 = kkPanel('081200000002');
    $akun2 = akunPanel($a2);
    $this->actingAs($akun2, 'anggota')->get('/anggota/tagihan')->assertOk();
    $a2->update(['tanggal_meninggal' => '2025-01-01']);
    $this->get('/anggota/tagihan')->assertRedirect('/anggota/login');
    $this->assertGuest('anggota');
});

it('wajib_ganti_sandi mengalihkan ke halaman ganti sandi dari semua halaman', function () {
    $akun = akunPanel(kkPanel('081200000001'), ['wajib_ganti_sandi' => true]);
    $this->actingAs($akun, 'anggota');

    foreach (['/anggota/profil', '/anggota/tagihan', '/anggota/kasus', '/anggota/keluarga'] as $url) {
        $this->get($url)->assertRedirect('/anggota/ganti-sandi');
    }
    $this->get('/anggota/ganti-sandi')->assertOk();

    Livewire::test(GantiSandi::class)
        ->fillForm(['sandi_lama' => 'rahasia123', 'sandi' => 'sandibaru99', 'sandi_confirmation' => 'sandibaru99'])
        ->call('simpan')
        ->assertHasNoFormErrors();

    $akun->refresh();
    expect($akun->wajib_ganti_sandi)->toBeFalse()->and(Hash::check('sandibaru99', $akun->password))->toBeTrue();
    $this->get('/anggota/profil')->assertOk();
});

it('pendaftaran memicu pesan Menunggu persetujuan', function () {
    $a = kkPanel('081200000001');

    Livewire::test(Daftar::class)
        ->fillForm(['no_wa' => '081200000001', 'password' => 'rahasia123', 'passwordConfirmation' => 'rahasia123', 'setuju' => true])
        ->call('register')
        ->assertHasNoFormErrors()
        ->assertNotified('Menunggu persetujuan');

    expect(AkunAnggota::where('anggota_id', $a->id)->first()->status)->toBe(StatusAkunAnggota::Menunggu)
        ->and(Auth::guard('anggota')->check())->toBeFalse();
});

it('pendaftaran nomor tak dikenal menampilkan pesan service', function () {
    Livewire::test(Daftar::class)
        ->fillForm(['no_wa' => '089999999999', 'password' => 'rahasia123', 'passwordConfirmation' => 'rahasia123', 'setuju' => true])
        ->call('register')
        ->assertHasFormErrors(['no_wa']);
    expect(AkunAnggota::count())->toBe(0);
});

it('halaman daftar memuat pernyataan penggunaan data', function () {
    $teks = config('dasbor.pernyataan_data');
    expect($teks)->not->toBe('Isi oleh pengurus')
        ->toContain('Pusara Bakti', 'nomor WhatsApp', 'tidak dijual', 'Ajukan perubahan data');
    $this->get('/anggota/register')->assertOk()->assertSee('tidak dijual');
});

it('pendaftaran keenam dari satu IP ditolak', function () {
    foreach (range(1, 6) as $i) {
        kkPanel('08120000000'.$i);
    }
    foreach (range(1, 5) as $i) {
        Livewire::test(Daftar::class)
            ->fillForm(['no_wa' => '08120000000'.$i, 'password' => 'rahasia123', 'passwordConfirmation' => 'rahasia123', 'setuju' => true])
            ->call('register')->assertHasNoFormErrors();
    }

    Livewire::test(Daftar::class)
        ->fillForm(['no_wa' => '081200000006', 'password' => 'rahasia123', 'passwordConfirmation' => 'rahasia123', 'setuju' => true])
        ->call('register')
        ->assertNotified('Terlalu banyak percobaan pendaftaran');

    expect(AkunAnggota::count())->toBe(5);
});

it('lupa sandi hanya menandai akun yang cocok dengan pesan yang sama', function () {
    $akun = akunPanel(kkPanel('081200000001'));

    Livewire::test(LupaSandi::class)
        ->fillForm(['no_wa' => '0812 0000 0001'])->call('kirim')
        ->assertNotified('Permintaan diterima');
    expect($akun->fresh()->minta_reset_pada)->not->toBeNull();

    Livewire::test(LupaSandi::class)
        ->fillForm(['no_wa' => '089999999999'])->call('kirim')
        ->assertNotified('Permintaan diterima');
    expect(AkunAnggota::whereNotNull('minta_reset_pada')->count())->toBe(1);

    $this->get('/anggota/lupa-sandi')->assertOk();
});

it('panel anggota tidak bisa dibuka tanpa masuk dan pengguna staff tidak dianggap anggota', function () {
    $this->get('/anggota/profil')->assertRedirect('/anggota/login');
    $this->get('/anggota/login')->assertOk()->assertSee('Lupa sandi?')->assertSee('Nomor WhatsApp');
    $this->actingAs(User::factory()->create(['peran' => Peran::Staff]))
        ->get('/anggota/profil')->assertRedirect('/anggota/login');
});

it('anggota bukan kepala melihat tagihan, kasus, dan isi KK sendiri, bukan KK lain', function () {
    $kepala = kkPanel('081200000001');
    $istri = Anggota::factory()->tanggungan($kepala)->create(['no_wa' => '081200000009']);
    $anak = Anggota::factory()->tanggungan($kepala, 'anak')->create();
    $lain = kkPanel('081200000002');
    $tKk = Tagihan::create(['anggota_id' => $kepala->id, 'tahun' => 2025, 'jumlah' => 125000]);
    $tLain = Tagihan::create(['anggota_id' => $lain->id, 'tahun' => 2025, 'jumlah' => 125000]);
    $kKk = kasusPanel($anak, ['jenis_almarhum' => 'keluarga']);
    $kLain = kasusPanel($lain);
    $this->actingAs(akunPanel($istri), 'anggota');

    Livewire::test(ListTagihanSaya::class)->assertCanSeeTableRecords([$tKk])->assertCanNotSeeTableRecords([$tLain]);
    Livewire::test(ListKasusSaya::class)->assertCanSeeTableRecords([$kKk])->assertCanNotSeeTableRecords([$kLain]);
    Livewire::test(ListKeluargaSaya::class)->assertCanSeeTableRecords([$kepala, $anak])->assertCanNotSeeTableRecords([$lain]);
});
