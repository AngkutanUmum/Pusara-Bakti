<?php

use App\Enums\StatusAkunAnggota;
use App\Enums\StatusAnggota;
use App\Filament\Anggota\Pages\Daftar;
use App\Filament\Anggota\Pages\GantiSandi;
use App\Filament\Anggota\Pages\LupaSandi;
use App\Filament\Anggota\Pages\Masuk;
use App\Models\AkunAnggota;
use App\Models\Anggota;
use App\Models\Wilayah;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('anggota'));
    config(['dasbor.wa_pengurus' => '+6281200000000']);
});

$kk = fn (string $wa) => Anggota::create([
    'nama' => 'KK Uji', 'wilayah_id' => Wilayah::factory()->create()->id,
    'status' => StatusAnggota::Aktif, 'no_wa' => $wa, 'alamat' => 'Jl. Uji',
]);

it('form masuk memuat type tel, inputmode tel, autocomplete tel dan current-password', function () {
    $html = Livewire::test(Masuk::class)->html();

    expect($html)->toContain('type="tel"')->toContain('inputmode="tel"')
        ->toContain('autocomplete="tel"')->toContain('autocomplete="current-password"');
});

it('form daftar memakai new-password dan menampilkan pernyataan_data', function () {
    config(['dasbor.pernyataan_data' => 'Data dipakai hanya untuk pelayanan']);

    Livewire::test(Daftar::class)->assertSee('Data dipakai hanya untuk pelayanan')
        ->assertSeeHtml('autocomplete="new-password"');
});

it('setiap input punya label terlihat', function () {
    Livewire::test(Masuk::class)->assertSee('Nomor WhatsApp')->assertSee('Sandi');
    Livewire::test(Daftar::class)->assertSee('Nomor WhatsApp')->assertSee('Ulangi sandi');
    Livewire::test(LupaSandi::class)->assertSee('Nomor WhatsApp');
});

it('tombol tampilkan sandi berlabel teks dan ada aria-pressed', function () {
    $html = Livewire::test(Masuk::class)->html();

    expect($html)->toContain('Tampilkan sandi')->toContain('aria-pressed')->toContain('<button');
});

it('pesan nomor belum terdaftar sama pada nomor tak dikenal dan nomor yang sudah dipakai, dengan tombol Hubungi pengurus', function () use ($kk) {
    $kk('081200000001');
    AkunAnggota::create(['anggota_id' => Anggota::first()->id, 'no_wa' => '+6281200000001', 'password' => 'rahasia123', 'status' => StatusAkunAnggota::Aktif]);
    $pesan = 'nomor belum terdaftar atau sudah dipakai, hubungi pengurus';
    $isi = fn (string $no) => Livewire::test(Daftar::class)
        ->fillForm(['no_wa' => $no, 'password' => 'rahasia123', 'passwordConfirmation' => 'rahasia123', 'setuju' => true])
        ->call('register')
        ->assertHasFormErrors(['no_wa'])
        ->assertSee($pesan)->assertSee('Hubungi pengurus lewat WhatsApp');

    $isi('089999999999');
    $isi('081200000001');
});

it('akun terkunci menampilkan sisa menit dalam kalimat sehari-hari', function () use ($kk) {
    $kk('081200000001');
    RateLimiter::hit('masuk-anggota:+6281200000001|127.0.0.1', 600);
    foreach (range(1, 4) as $i) {
        RateLimiter::hit('masuk-anggota:+6281200000001|127.0.0.1', 600);
    }

    Livewire::test(Masuk::class)
        ->fillForm(['no_wa' => '081200000001', 'password' => 'salah-salah'])
        ->call('authenticate')
        ->assertSee('Terlalu banyak salah. Coba lagi dalam 10 menit.');
});

it('tombol Hubungi pengurus tersembunyi bila wa_pengurus kosong', function () {
    config(['dasbor.wa_pengurus' => null]);

    Livewire::test(Masuk::class)->assertDontSee('Hubungi pengurus lewat WhatsApp');
    Livewire::test(Daftar::class)->assertDontSee('Hubungi pengurus lewat WhatsApp');
});

it('tombol Hubungi pengurus mengarah ke WhatsApp pengurus', function () {
    Livewire::test(LupaSandi::class)->assertSeeHtml('https://wa.me/6281200000000?text=');
});

it('akun menunggu menampilkan halaman Menunggu persetujuan dengan langkah berikutnya', function () use ($kk) {
    $kk('081200000001');

    Livewire::test(Daftar::class)
        ->fillForm(['no_wa' => '081200000001', 'password' => 'rahasia123', 'passwordConfirmation' => 'rahasia123', 'setuju' => true])
        ->call('register')
        ->assertSee('Menunggu persetujuan')
        ->assertSee('Langkah berikutnya')
        ->assertDontSee('Ulangi sandi');
});

it('ganti sandi memakai new-password dan tombol tampilkan sandi', function () {
    $akun = AkunAnggota::create(['anggota_id' => Anggota::create([
        'nama' => 'X', 'wilayah_id' => Wilayah::factory()->create()->id, 'status' => StatusAnggota::Aktif, 'no_wa' => '081200000001',
    ])->id, 'no_wa' => '+6281200000001', 'password' => 'rahasia123', 'status' => StatusAkunAnggota::Aktif]);
    $this->actingAs($akun, 'anggota');

    $html = Livewire::test(GantiSandi::class)->html();
    expect($html)->toContain('autocomplete="new-password"')->toContain('Tampilkan sandi');
});
