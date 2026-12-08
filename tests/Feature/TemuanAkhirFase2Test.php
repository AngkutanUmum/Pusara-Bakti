<?php

use App\Enums\AkunKas;
use App\Enums\JenisMutasi;
use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Enums\StatusPerbaikan;
use App\Filament\Resources\AsetResource\Pages\EditAset;
use App\Filament\Resources\AsetResource\Pages\ListAset;
use App\Filament\Resources\PerbaikanResource\Pages\EditPerbaikan;
use App\Filament\Resources\PerbaikanResource\Pages\ListPerbaikan;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\KasTransaksi;
use App\Models\PemakaianAset;
use App\Models\Perbaikan;
use App\Models\User;
use App\Services\PerbaikanService;
use App\Services\StokService;
use Database\Seeders\KasKategoriSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(KasKategoriSeeder::class);
    $this->admin = User::factory()->create(['peran' => Peran::AdminBendahara]);
    $this->actingAs($this->admin);
});

function perbaikanBerKas(): Perbaikan
{
    $a = Aset::create(['nama' => 'Tenda', 'jumlah' => 5, 'jumlah_rusak' => 2]);
    $p = Perbaikan::create(['aset_id' => $a->id, 'tanggal' => '2026-12-01', 'uraian' => 'Rangka',
        'jumlah_unit' => 1, 'biaya' => 150000, 'status' => StatusPerbaikan::Dikerjakan]);
    persetujuanDisetujuiUji(JenisPersetujuan::Perbaikan, 150000, $p);

    return app(PerbaikanService::class)->ubahStatus($p, StatusPerbaikan::Selesai, AkunKas::Tunai, true);
}

it('kas_turunan_perbaikan_dan_mutasi_tidak_bisa_dihapus_dari_menu_kas', function () {
    $p = perbaikanBerKas();
    $b = Bahan::create(['nama' => 'Dettol']);
    persetujuanDisetujuiUji(JenisPersetujuan::Pengadaan, 20000, $b);
    $m = app(StokService::class)->catat($b, JenisMutasi::Masuk, 2, now(), null, 20000, AkunKas::Tunai, true);

    expect($this->admin->can('delete', $p->kasTransaksi))->toBeFalse()
        ->and($this->admin->can('delete', $m->kasTransaksi))->toBeFalse()
        ->and($this->admin->can('update', $p->kasTransaksi))->toBeTrue();

    $bebas = KasTransaksi::create(['tanggal' => '2026-12-01', 'kas_kategori_id' => $p->kasTransaksi->kas_kategori_id,
        'uraian' => 'x', 'masuk' => 0, 'keluar' => 1000, 'akun' => 'tunai']);
    expect($this->admin->can('delete', $bebas))->toBeTrue();
});

it('hapus_di_halaman_edit_perbaikan_redirect_dan_menghapus_kas', function () {
    $p = perbaikanBerKas();
    $kasId = $p->kas_transaksi_id;
    persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 150000, $p->kasTransaksi, 'hapus');

    Livewire::test(EditPerbaikan::class, ['record' => $p->getRouteKey()])
        ->callAction('delete')
        ->assertRedirect();

    expect(Perbaikan::find($p->id))->toBeNull()
        ->and(KasTransaksi::find($kasId))->toBeNull();
});

it('admin_bisa_pulihkan_aset_terhapus_staff_tidak', function () {
    $a = Aset::create(['nama' => 'Kursi', 'jumlah' => 5]);
    $a->delete();

    Livewire::test(ListAset::class)
        ->filterTable('trashed', true)
        ->assertTableActionVisible('restore', $a)
        ->callTableAction('restore', $a);
    expect(Aset::find($a->id))->not->toBeNull();

    $a->delete();
    $this->actingAs(User::factory()->create(['peran' => Peran::Staff]));
    Livewire::test(ListAset::class)
        ->filterTable('trashed', true)
        ->assertTableActionHidden('restore', $a);
});

it('aset_tidak_boleh_diturunkan_di_bawah_yang_dipinjam', function () {
    $a = Aset::create(['nama' => 'Kursi', 'jumlah' => 10]);
    PemakaianAset::create(['aset_id' => $a->id, 'jumlah' => 8, 'pemakai' => 'X', 'keperluan' => 'Y',
        'tanggal_mulai' => now()->toDateString()]);

    Livewire::test(EditAset::class, ['record' => $a->getRouteKey()])
        ->fillForm(['jumlah' => 5])->call('save')
        ->assertHasFormErrors(['jumlah']);
    Livewire::test(EditAset::class, ['record' => $a->getRouteKey()])
        ->fillForm(['jumlah' => 10, 'jumlah_rusak' => 3])->call('save')
        ->assertHasFormErrors(['jumlah_rusak']);
    expect($a->fresh()->jumlah)->toBe(10);

    Livewire::test(EditAset::class, ['record' => $a->getRouteKey()])
        ->fillForm(['jumlah' => 8])->call('save')
        ->assertHasNoFormErrors();
});

it('selesaikan_dengan_galat_service_jadi_notifikasi_bukan_500', function () {
    $a = Aset::create(['nama' => 'Tenda', 'jumlah' => 5, 'jumlah_rusak' => 2]);
    $p = Perbaikan::create(['aset_id' => $a->id, 'tanggal' => '2026-12-01', 'uraian' => 'x',
        'jumlah_unit' => 1, 'biaya' => 1000, 'status' => StatusPerbaikan::Dikerjakan]);

    $this->mock(PerbaikanService::class)->shouldReceive('ubahStatus')->andThrow(new LogicException('Tidak bisa'));

    Livewire::test(ListPerbaikan::class)
        ->callTableAction('selesaikan', $p, ['catat_kas' => false])
        ->assertNotified('Tidak bisa');
    expect($p->fresh()->status)->toBe(StatusPerbaikan::Dikerjakan);
});

it('nama_aset_terhapus_tetap_tampil_di_perbaikan_dan_pemakaian', function () {
    $p = perbaikanBerKas();
    $pm = PemakaianAset::create(['aset_id' => $p->aset_id, 'jumlah' => 1, 'pemakai' => 'X', 'keperluan' => 'Y',
        'tanggal_mulai' => now()->toDateString()]);
    $p->aset->delete();

    expect($p->fresh()->aset->nama)->toBe('Tenda')->and($pm->fresh()->aset->nama)->toBe('Tenda');
});
