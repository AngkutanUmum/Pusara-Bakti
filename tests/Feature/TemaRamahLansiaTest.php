<?php

use App\Enums\Peran;
use App\Filament\Widgets\SaldoKasWidget;
use App\Models\User;
use App\Services\LaporanService;
use Livewire\Livewire;

// Tahap 2 redesign untuk pengguna 40+: satu ukuran untuk semua pengurus, judul berhuruf kalimat,
// saldo minus tampak sebagai peringatan, latar krem di kedua panel, tombol form selebar layar di HP.

it('setiap peran pengurus mendapat huruf 18px dan area sentuh 48px', function (Peran $peran) {
    $this->actingAs(User::factory()->create(['peran' => $peran]))
        ->get('/admin')->assertOk()
        ->assertSee('--ukuran-dasar:1.125rem', false)
        ->assertSee('--ukuran-sentuh:max(44px, 3rem)', false);
})->with(Peran::cases());

it('judul halaman memakai huruf kalimat, bukan Huruf Besar Tiap Kata', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]))
        ->get('/admin/kas-transaksis')->assertOk()
        ->assertSee('Kas masuk dan keluar')
        ->assertSee('Buat transaksi kas')
        ->assertDontSee('Kas Masuk Dan Keluar');
});

it('saldo minus diberi penanda peringatan, saldo positif tidak', function () {
    $this->mock(LaporanService::class)->shouldReceive('saldoPerAkun')->andReturn(['bsi' => -5000, 'tunai' => 2000]);
    $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));

    $html = Livewire::test(SaldoKasWidget::class)->html();

    expect(substr_count($html, 'saldo-minus'))->toBe(2); // total dan BSI; tunai positif
});

it('latar krem juga menutupi layout Filament di panel anggota', function () {
    $css = file_get_contents(resource_path('css/filament/anggota/theme.css'));
    expect($css)->toMatch('/\.fi-layout[^{]*\{[^}]*background-color:\s*var\(--warna-latar/s');
});

it('saldo minus berwarna bahaya dan tombol form selebar layar di HP', function () {
    $css = file_get_contents(resource_path('css/filament/admin/theme.css'));
    expect($css)->toMatch('/\.saldo-minus[^{]*\{[^}]*color:\s*var\(--warna-bahaya/s')
        ->and($css)->toMatch('/@media \(max-width: 767\.98px\)[^@]*\.fi-form-actions[^{]*\.fi-btn[^{]*\{[^}]*width:\s*100%/s');
});
