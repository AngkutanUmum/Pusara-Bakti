<?php

use App\Enums\Peran;
use App\Enums\StatusAkunAnggota;
use App\Enums\StatusAnggota;
use App\Filament\Anggota\Pages\Masuk as MasukAnggota;
use App\Filament\Pages\Auth\Masuk as MasukPengurus;
use App\Models\AkunAnggota;
use App\Models\KartuKeluarga;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cookie;
use Livewire\Livewire;

// Tombol halaman depan, tombol "Kembali", login ulang per tab, dan "Ingat saya" yang hanya mengingat identitas.

it('tombol halaman depan putih dan menjadi hijau saat hover, tekan, atau fokus', function () {
    $html = $this->get('/')->assertOk()->getContent();
    expect($html)->not->toContain('class="utama"')
        ->and($html)->toMatch('/a\s*\{[^}]*background:\s*#FFFFFF/i')
        ->and($html)->toMatch('/a:hover,\s*a:active,\s*a:focus-visible\s*\{[^}]*background:\s*#4F6B1B[^}]*color:\s*#FFFFFF/i');
});

it('halaman Buat, Ubah, dan Lihat punya tombol kembali ke daftarnya; daftar tidak', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    $orang = KartuKeluarga::buatDengan(['nama' => 'Uji Kembali', 'kawasan' => 'Uji']);

    foreach (["/admin/anggotas/{$orang->id}/edit", '/admin/anggotas/create'] as $url) {
        $this->get($url)->assertOk()->assertSee('Kembali ke Anggota')->assertSee('href="'.url('/admin/anggotas').'"', false);
    }
    $this->get('/admin/anggotas')->assertOk()->assertDontSee('Kembali ke Anggota');
});

it('panel anggota: halaman buat permintaan punya tombol kembali', function () {
    $a = KartuKeluarga::buatDengan(['nama' => 'Bu Kembali', 'status_keanggotaan' => StatusAnggota::Aktif, 'no_wa' => '081200000071']);
    $akun = AkunAnggota::create(['anggota_id' => $a->id, 'password' => 'rahasia123', 'status' => StatusAkunAnggota::Aktif]);

    $this->actingAs($akun, 'anggota')->get('/anggota/permintaan/buat')->assertOk()->assertSee('Kembali ke');
});

it('halaman login, daftar, dan lupa sandi punya tombol kembali ke halaman depan', function (string $url) {
    $this->get($url)->assertOk()->assertSee('Kembali ke halaman depan')->assertSee('href="'.url('/').'"', false);
})->with(['/admin/login', '/anggota/login', '/anggota/register', '/anggota/lupa-sandi']);

it('sesi berakhir setelah 60 menit tidak aktif', function () {
    expect(config('session.lifetime'))->toBe(60);
});

it('tab baru tanpa lewat halaman login dikeluarkan; halaman login menandai tab', function () {
    $this->get('/admin/login')->assertSee("sessionStorage.setItem('pb-tab'", false);

    $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]))
        ->get('/admin')->assertOk()
        ->assertSee("sessionStorage.getItem('pb-tab')", false)
        ->assertSee('action="'.route('filament.admin.auth.logout').'"', false);
});

it('halaman login anggota juga menandai tab', function () {
    $this->get('/anggota/login')->assertSee("sessionStorage.setItem('pb-tab'", false);
});

it('ingat saya pengurus: email diingat di perangkat, tanpa login berminggu-minggu', function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $u = User::factory()->create(['peran' => Peran::AdminBendahara, 'email' => 'bendahara@contoh.test', 'password' => 'rahasia123', 'remember_token' => null]);

    Livewire::test(MasukPengurus::class)
        ->fillForm(['email' => 'bendahara@contoh.test', 'password' => 'rahasia123', 'remember' => true])
        ->call('authenticate')->assertHasNoFormErrors();

    expect(Cookie::hasQueued('pb_ingat_email'))->toBeTrue()
        ->and(Cookie::queued('pb_ingat_email')->getValue())->toBe('bendahara@contoh.test')
        ->and($u->fresh()->remember_token)->toBeNull();

    auth()->logout();
    $this->withCookie('pb_ingat_email', 'bendahara@contoh.test')->get('/admin/login')->assertOk()
        ->assertSee('bendahara@contoh.test');
});

it('ingat saya anggota: nomor WA diingat, tidak dicentang berarti dilupakan', function () {
    Filament::setCurrentPanel(Filament::getPanel('anggota'));
    $a = KartuKeluarga::buatDengan(['nama' => 'Bu Ingat', 'status_keanggotaan' => StatusAnggota::Aktif, 'no_wa' => '081200000072']);
    AkunAnggota::create(['anggota_id' => $a->id, 'password' => 'rahasia123', 'status' => StatusAkunAnggota::Aktif]);

    Livewire::test(MasukAnggota::class)
        ->fillForm(['no_wa' => '081200000072', 'password' => 'rahasia123', 'remember' => true])
        ->call('authenticate')->assertHasNoFormErrors();
    expect(Cookie::queued('pb_ingat_wa')?->getValue())->toBe('081200000072');

    auth('anggota')->logout();
    $this->withCookie('pb_ingat_wa', '081200000072')->get('/anggota/login')->assertOk()
        ->assertSee('081200000072');

    Livewire::test(MasukAnggota::class)
        ->fillForm(['no_wa' => '081200000072', 'password' => 'rahasia123', 'remember' => false])
        ->call('authenticate');
    expect(Cookie::queued('pb_ingat_wa')?->getValue())->toBeNull(); // cookie dihapus (forget)
});

it('login anggota: sandi dengan ikon mata, "Ingat nomor saya", tanpa "Butuh bantuan?" bila WA pengurus kosong', function () {
    config(['dasbor.wa_pengurus' => null]);
    $this->get('/anggota/login')->assertOk()
        ->assertSee('aria-label="Tampilkan sandi"', false)
        ->assertSee('Ingat nomor saya')
        ->assertDontSee('di HP ini')
        ->assertDontSee('Butuh bantuan?');

    config(['dasbor.wa_pengurus' => '+6281200000000']);
    $this->get('/anggota/login')->assertSee('Butuh bantuan?');
});
