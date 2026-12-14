<?php

use App\Enums\Peran;
use App\Filament\Resources\AkunAnggotaResource\Pages\ListAkunAnggota;
use App\Filament\Resources\AnggotaResource\Pages\ListAnggotas;
use App\Filament\Resources\KasusResource\Pages\ListKasus;
use App\Filament\Resources\PemakaianAsetResource\Pages\ListPemakaianAset;
use App\Filament\Resources\PerbaikanResource\Pages\ListPerbaikan;
use App\Filament\Resources\PermintaanPerubahanResource\Pages\ListPermintaanPerubahan;
use App\Models\AkunAnggota;
use App\Models\Anggota;
use App\Models\KartuKeluarga;
use App\Models\Kasus;
use App\Models\PemakaianAset;
use App\Models\Perbaikan;
use App\Models\PermintaanPerubahan;
use App\Models\User;
use Livewire\Livewire;

// Tahap 3 redesign 40+: daftar administrasi tampil sebagai kartu ringkas di HP (lihat theme.css .kartu-hp).

beforeEach(fn () => $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara])));

it('baris daftar administrasi diberi kelas kartu-hp', function (string $halaman, string $model) {
    $tabel = Livewire::test($halaman)->instance()->getTable();
    expect($tabel->getRecordClasses(new $model))->toContain('kartu-hp');
})->with([
    [ListAnggotas::class, Anggota::class],
    [ListKasus::class, Kasus::class],
    [ListPermintaanPerubahan::class, PermintaanPerubahan::class],
    [ListAkunAnggota::class, AkunAnggota::class],
    [ListPemakaianAset::class, PemakaianAset::class],
    [ListPerbaikan::class, Perbaikan::class],
]);

it('daftar anggota di HP: kartu-hp, tombol Ubah/Hapus disembunyikan, filter berlabel Saring', function () {
    KartuKeluarga::buatDengan(['nama' => 'Uji Kartu', 'kawasan' => 'Uji']);

    $this->get('/admin/anggotas')->assertOk()
        ->assertSee('kartu-hp', false)
        ->assertSee('sembunyi-di-hp', false)
        ->assertSee('Saring');
});

it('css kartu HP: kartu ditumpuk ringkas, tautan nama menutupi kartu, aksi Ubah/Hapus tersembunyi', function () {
    $css = file_get_contents(resource_path('css/filament/admin/theme.css'));
    expect($css)->toContain('.kartu-hp')
        ->and($css)->toMatch('/\.kartu-hp[^{]*\.sembunyi-di-hp[^{]*\{[^}]*display:\s*none/s')
        ->and($css)->toMatch('/\.tabel-penunggak/');
});

it('penunggak di Beranda memakai tabel yang bisa menjadi daftar di HP', function () {
    expect(file_get_contents(resource_path('views/filament/widgets/penunggak.blade.php')))
        ->toContain('tabel-penunggak');
});
