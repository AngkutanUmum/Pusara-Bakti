<?php

use App\Enums\Peran;
use App\Filament\Resources\BahanResource\Pages\ListBahan;
use App\Filament\Resources\KasTransaksiResource\Pages\ListKasTransaksi;
use App\Filament\Resources\TagihanResource\Pages\ListTagihan;
use App\Models\Bahan;
use App\Models\KasTransaksi;
use App\Models\Tagihan;
use App\Models\User;
use Filament\Tables\Actions\ActionGroup;
use Livewire\Livewire;

// Tampilan HP (14 Des, iPhone 11): ukuran menyesuaikan lebar layar, semua daftar jadi kartu ringkas,
// aksi banyak digabung "Kelola", satu kotak Cari, isi kartu rata kiri.

beforeEach(fn () => $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara])));

it('semua daftar pengurus memakai kartu ringkas di HP', function (string $halaman, string $model) {
    expect(Livewire::test($halaman)->instance()->getTable()->getRecordClasses(new $model))->toContain('kartu-hp');
})->with([
    [ListBahan::class, Bahan::class],
    [ListKasTransaksi::class, KasTransaksi::class],
    [ListTagihan::class, Tagihan::class],
]);

it('kolom uang ditandai agar tampil tebal di kanan atas kartu', function () {
    $kolom = Livewire::test(ListKasTransaksi::class)->instance()->getTable()->getColumn('jumlah');
    expect($kolom->getExtraCellAttributes()['class'] ?? '')->toContain('sel-angka');
});

it('aksi Bahan digabung dalam satu tombol Kelola', function () {
    $aksi = Livewire::test(ListBahan::class)->instance()->getTable()->getActions();
    expect($aksi)->toHaveCount(1)
        ->and($aksi[0])->toBeInstanceOf(ActionGroup::class)
        ->and($aksi[0]->getLabel())->toBe('Kelola');
});

it('ukuran huruf mengikuti lebar layar dan area sentuh tidak pernah di bawah 44px', function () {
    $this->get('/admin')->assertOk()->assertSee('--ukuran-sentuh:max(44px, 3rem)', false);

    foreach (['admin', 'anggota'] as $panel) {
        expect(file_get_contents(resource_path("css/filament/{$panel}/theme.css")))->toMatch('/html\s*\{[^}]*font-size:\s*clamp\(1rem,/s');
    }
    $css = file_get_contents(resource_path('css/filament/admin/theme.css'));
    expect($css)
        ->and($css)->toMatch('/\.fi-ta-col-toggle[^{]*\{[^}]*display:\s*none/s')
        ->and($css)->toMatch('/\.fi-topbar \.fi-global-search-field[^{]*:focus-within/s');
});
