<?php

use App\Enums\Peran;
use App\Enums\StatusEkonomi;
use App\Filament\Resources\AnggotaResource\Pages\ListAnggotas;
use App\Filament\Resources\KasTransaksiResource\Pages\ListKasTransaksi;
use App\Models\KartuKeluarga;
use App\Models\KasTransaksi;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

// Tahap 4 redesign 40+: Beranda di HP hanya yang perlu tindakan; tabel PC tidak terpotong; lencana "Biasa" hilang.

beforeEach(fn () => $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara])));

it('widget ringkasan angka ditandai hanya untuk PC, dan Beranda HP memberi tahu letak angka lengkap', function () {
    foreach (['ambulans', 'aset-perbaikan', 'bahan'] as $w) {
        expect(file_get_contents(resource_path("views/filament/widgets/{$w}.blade.php")))->toContain('ringkasan-pc');
    }
    expect(file_get_contents(resource_path('views/filament/widgets/perlu-tindakan.blade.php')))->toContain('hanya-hp');

    $css = file_get_contents(resource_path('css/filament/admin/theme.css'));
    expect($css)->toMatch('/\.fi-dashboard-page[^{]*\.ringkasan-pc[^{]*\{[^}]*display:\s*none/s')
        ->and($css)->toMatch('/\.fi-dashboard-page[^{]*\.fi-wi-stats-overview[^{]*\{[^}]*display:\s*none/s');
});

it('penunggak di HP: lima teratas dulu, sisanya lewat tombol', function () {
    expect(file_get_contents(resource_path('views/filament/widgets/penunggak.blade.php')))
        ->toContain('Tampilkan semua');
    expect(file_get_contents(resource_path('css/filament/admin/theme.css')))
        ->toMatch('/\.tabel-penunggak:not\(\.semua\) tbody tr:nth-child\(n \+ 6\)/');
});

it('tidak mampu ditandai di bawah status, tanpa kolom status ekonomi yang hampir selalu kosong', function () {
    $biasa = KartuKeluarga::buatDengan(['nama' => 'Pak Biasa', 'kawasan' => 'Uji']);
    $miskin = KartuKeluarga::buatDengan(['nama' => 'Pak Kurang', 'kawasan' => 'Uji', 'status_ekonomi' => StatusEkonomi::TidakMampu]);

    $tabel = Livewire::test(ListAnggotas::class)->assertTableColumnDoesNotExist('status_ekonomi')->instance()->getTable();
    $status = $tabel->getColumn('status_keanggotaan');
    expect($status->record($miskin)->getDescriptionBelow())->toBe('Tidak mampu')
        ->and($status->record($biasa)->getDescriptionBelow())->toBeNull();
});

it('kas: satu kolom jumlah bertanda +/- menggantikan Masuk dan Keluar, aksi dalam tombol Kelola', function () {
    $masuk = KasTransaksi::factory()->create(['masuk' => 125000, 'keluar' => 0]);
    $keluar = KasTransaksi::factory()->create(['masuk' => 0, 'keluar' => 150000]);

    Livewire::test(ListKasTransaksi::class)
        ->assertTableColumnDoesNotExist('masuk')
        ->assertTableColumnDoesNotExist('keluar')
        ->assertTableColumnStateSet('jumlah', 125000, $masuk)
        ->assertTableColumnStateSet('jumlah', -150000, $keluar)
        ->assertTableColumnFormattedStateSet('jumlah', '+Rp125.000', $masuk)
        ->assertTableColumnFormattedStateSet('jumlah', '−Rp150.000', $keluar)
        ->assertSee('Kelola');
});

it('sidebar tidak melebar karena huruf 18px', function () {
    expect(Filament::getPanel('admin')->getSidebarWidth())->toBe('18rem');
});

it('judul yang tersisa memakai huruf kalimat', function () {
    $this->get('/admin/kepatuhan-iuran')->assertOk()->assertSee('Kepatuhan iuran per wilayah')->assertDontSee('Kepatuhan Iuran per Wilayah');
});
