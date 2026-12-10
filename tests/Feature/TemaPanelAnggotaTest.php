<?php

use App\Enums\Peran;
use App\Enums\StatusAkunAnggota;
use App\Enums\StatusAnggota;
use App\Models\AkunAnggota;
use App\Models\Anggota;
use App\Models\User;
use App\Models\Wilayah;
use Filament\Facades\Filament;

// Vite diganti penanda teks secara global di tests/Pest.php.

function halamanAnggota()
{
    $a = Anggota::create([
        'nama' => 'Bu Uji', 'wilayah_id' => Wilayah::factory()->create()->id,
        'status' => StatusAnggota::Aktif, 'no_wa' => '081200000009', 'alamat' => 'Jl. Kenanga 7',
    ]);
    $akun = AkunAnggota::create([
        'anggota_id' => $a->id, 'no_wa' => $a->no_wa, 'password' => 'rahasia123', 'status' => StatusAkunAnggota::Aktif,
    ]);

    return test()->actingAs($akun, 'anggota')->get('/anggota');
}

test('panel anggota memakai navigasi atas dan tanpa sidebar', function () {
    expect(Filament::getPanel('anggota')->hasTopNavigation())->toBeTrue();

    // Filament tetap menyertakan laci sidebar khusus layar kecil; di desktop ia disembunyikan (lg:-translate-x-full)
    // dan navigasi ada di bilah atas. Panel Staff tidak memakai kelas penyembunyi itu.
    halamanAnggota()->assertOk()
        ->assertSee('fi-topbar', false)
        ->assertSee('lg:-translate-x-full', false)
        ->assertDontSee('lg:translate-x-0 rtl:lg:-translate-x-0', false);
});

test('panel anggota tidak menyediakan mode gelap', function () {
    expect(Filament::getPanel('anggota')->hasDarkMode())->toBeFalse();
});

test('panel anggota memuat tema sendiri', function () {
    halamanAnggota()->assertOk()
        ->assertSee('vite:resources/css/filament/anggota/theme.css', false)
        ->assertSee('--ukuran-sentuh:3rem', false)
        ->assertSee('fonts.bunny.net/css?family=fraunces', false)
        ->assertSee('plus-jakarta-sans', false);
});

test('admin panel has its own theme and keeps its sidebar', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]))
        ->get('/admin/anggotas')->assertOk()
        ->assertSee('fi-sidebar', false)
        ->assertSee('lg:translate-x-0', false)
        ->assertSee('resources/css/filament/admin/theme.css', false)
        ->assertDontSee('resources/css/filament/anggota', false)
        ->assertDontSee('fonts.bunny.net/css?family=fraunces', false);
});

test('halaman masuk admin memuat Fraunces miring', function () {
    $this->get('/admin/login')->assertOk()->assertSee('fonts.bunny.net/css?family=fraunces:500i', false);
});
