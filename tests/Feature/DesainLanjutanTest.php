<?php

use App\Enums\Peran;
use App\Filament\Anggota\Resources\KeluargaSayaResource\Pages\ListKeluargaSaya;
use App\Models\AkunAnggota;
use App\Models\Aset;
use App\Models\KartuKeluarga;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Enums\FontWeight;
use Livewire\Livewire;

// Perbaikan dari critique 14 Des: sesi, halaman galat, label, form Kasus, laporan, notifikasi, validasi, PWA.

function pengurus(): User
{
    return User::factory()->create(['peran' => Peran::AdminBendahara]);
}

it('halaman setelah login memperingatkan sebelum sesi habis dan bisa memperpanjang', function () {
    $this->actingAs(pengurus())->get('/admin')->assertOk()
        ->assertSee('id="sesi-hampir-habis"', false)
        ->assertSee('Lanjutkan', false)
        ->assertSee('sesi\\/perpanjang', false); // URL di dalam @js, garis miring di-escape

    $this->get(route('sesi.perpanjang'))->assertNoContent();
});

it('halaman galat berbahasa Indonesia, bermerek, dengan jalan kembali', function () {
    $this->get('/halaman-yang-tidak-ada')->assertNotFound()
        ->assertSee('Halaman tidak ditemukan')
        ->assertSee('Kembali ke halaman depan')
        ->assertDontSee('Not Found');

    expect(__('Page Expired'))->toBe('Sesi sudah berakhir')
        ->and(__('Server Error'))->toBe('Terjadi kesalahan di server')
        ->and(__('Service Unavailable'))->toBe('Sedang dalam perbaikan')
        ->and(__('Forbidden'))->toBe('Anda tidak punya akses ke halaman ini');
});

it('label Alamat tersambung ke kotak isiannya (tidak ada id ganda)', function () {
    $orang = KartuKeluarga::buatDengan(['nama' => 'Uji Alamat', 'kawasan' => 'Uji']);
    $html = $this->actingAs(pengurus())->get("/admin/anggotas/{$orang->id}/edit")->assertOk()->getContent();

    expect(substr_count($html, 'id="data.alamat"'))->toBe(1);
});

it('form kasus: label perlengkapan tanpa akhiran "(aset)"', function () {
    Aset::create(['nama' => 'Keranda', 'jumlah' => 1]);
    $this->actingAs(pengurus())->get('/admin/kasuses/create')->assertOk()
        ->assertSee('Keranda')->assertDontSee('Keranda (aset)');
});

it('laporan keuangan: judul huruf kalimat, nama akun rapi, minus merah, tombol unduh netral', function () {
    $html = $this->actingAs(pengurus())->get('/admin/laporan-keuangan')->assertOk()->getContent();

    expect($html)->toContain('Laporan keuangan')->not->toContain('Laporan Keuangan')
        ->and($html)->not->toContain('Akun bsi')
        ->and(file_get_contents(resource_path('views/components/laporan/baris.blade.php')))->toContain('text-danger-700')
        ->and(file_get_contents(resource_path('views/filament/pages/partials/filter-periode.blade.php')))->not->toContain('color="danger"');
});

it('kartu keluarga anggota: nilai hubungan dan status sama-sama tebal', function () {
    $a = KartuKeluarga::buatDengan(['nama' => 'Bu Tebal', 'no_wa' => '081200000081']);
    $akun = AkunAnggota::create(['anggota_id' => $a->id, 'password' => 'rahasia123', 'status' => 'aktif']);
    Filament::setCurrentPanel(Filament::getPanel('anggota'));
    $this->actingAs($akun, 'anggota');

    $tabel = Livewire::test(ListKeluargaSaya::class)->instance()->getTable();
    expect($tabel->getColumn('hubungan')->getWeight(null))->toBe(FontWeight::Bold)
        ->and($tabel->getColumn('status')->getWeight(null))->toBe(FontWeight::Bold);
});

it('css: tombol wizard selebar layar di HP dan kotak centang 24px', function () {
    expect(file_get_contents(resource_path('css/filament/anggota/theme.css')))
        ->toMatch('/\.fi-fo-wizard > div:last-child \.fi-btn[^{]*\{[^}]*width:\s*100%/s')
        ->and(file_get_contents(resource_path('css/filament/islamic-green.css')))
        ->toMatch('/\.fi-checkbox-input[^{]*\{[^}]*width:\s*1\.5rem/s');
});

it('notifikasi bertahan 10 detik', function () {
    expect(Notification::make()->getDuration())->toBe(10000);
});

it('validasi bawaan browser dimatikan agar pesan Indonesia tampil di bawah isian', function () {
    $this->get('/admin/login')->assertSee('noValidate = true', false);
    $this->get('/')->assertOk();
});

it('bisa dipasang di layar utama HP (manifest + ikon)', function () {
    $m = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);
    expect($m['name'])->toBe('Pusara Bakti')->and($m['display'])->toBe('standalone')
        ->and(collect($m['icons'])->pluck('sizes')->all())->toContain('192x192', '512x512');
    foreach ($m['icons'] as $ikon) {
        expect(file_exists(public_path(ltrim($ikon['src'], '/'))))->toBeTrue();
    }
    $this->get('/')->assertSee('rel="manifest"', false);
    $this->get('/admin/login')->assertSee('rel="manifest"', false);
});

it('panel anggota: laci menu tertutup saat dibuka di HP', function () {
    $a = KartuKeluarga::buatDengan(['nama' => 'Bu Laci', 'no_wa' => '081200000082']);
    $akun = AkunAnggota::create(['anggota_id' => $a->id, 'password' => 'rahasia123', 'status' => 'aktif']);
    $this->actingAs($akun, 'anggota')->get('/anggota')->assertOk()
        ->assertSee('window.Alpine.store("sidebar")?.close()', false);
});
