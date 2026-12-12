<?php

use App\Enums\AkunKas;
use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Enums\StatusPerbaikan;
use App\Enums\StatusPersetujuan;
use App\Filament\Resources\PersetujuanResource\Pages\ListPersetujuan;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\KasTransaksi;
use App\Models\User;
use App\Services\PengadaanService;
use App\Services\PerbaikanService;
use App\Services\PersetujuanService;
use Database\Seeders\KasKategoriSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed(KasKategoriSeeder::class);
    $this->staff = User::factory()->create(['peran' => Peran::Staff]);
    $this->pimpinan = User::factory()->create(['peran' => Peran::Pimpinan]);
    $this->admin = User::factory()->create(['peran' => Peran::AdminBendahara]);
});

function disetujuiBarang(JenisPersetujuan $jenis, int $rupiah, $barang, int $jumlahBarang)
{
    $svc = app(PersetujuanService::class);
    $p = $svc->ajukan($jenis, $rupiah, 'uji', test()->staff, $barang, jumlahBarang: $jumlahBarang);
    $svc->setujui($p, test()->pimpinan);

    return $p->fresh();
}

it('pengadaan bahan: catat belanja membuat kas keluar Pengadaan dan mutasi masuk sejumlah barang', function () {
    $b = Bahan::create(['nama' => 'Kain kafan', 'satuan' => 'meter']); // barang baru, stok 0
    $p = disetujuiBarang(JenisPersetujuan::Pengadaan, 300000, $b, 20);

    $kas = app(PengadaanService::class)->catatBelanja($p, Carbon::parse('2026-12-10'), AkunKas::Tunai, 280000, $this->admin);

    expect($kas->keluar)->toBe(280000)->and($kas->kategori->nama)->toBe('Pengadaan')
        ->and($b->fresh()->stok())->toBe(20)
        ->and($b->mutasi()->sole()->kas_transaksi_id)->toBe($kas->id)
        ->and($p->fresh()->status)->toBe(StatusPersetujuan::Terpakai);

    expect(fn () => app(PengadaanService::class)->catatBelanja($p->fresh(), now(), AkunKas::Tunai, 1000, $this->admin))->toThrow(ValidationException::class);
});

it('pengadaan aset menaikkan jumlah aset; nominal melebihi yang disetujui ditolak', function () {
    $a = Aset::create(['nama' => 'Tenda', 'jumlah' => 0]);
    $p = disetujuiBarang(JenisPersetujuan::Pengadaan, 1000000, $a, 2);

    expect(fn () => app(PengadaanService::class)->catatBelanja($p, now(), AkunKas::Bsi, 1000001, $this->admin))->toThrow(Exception::class);
    app(PengadaanService::class)->catatBelanja($p, now(), AkunKas::Bsi, 1000000, $this->admin);

    expect($a->fresh()->jumlah)->toBe(2)->and(KasTransaksi::sole()->keluar)->toBe(1000000);
});

it('perbaikan berbiaya membuat baris perbaikan sedang diperbaiki; selesai mengurangi jumlah rusak', function () {
    $a = Aset::create(['nama' => 'Keranda', 'jumlah' => 3, 'jumlah_rusak' => 2]);
    $p = disetujuiBarang(JenisPersetujuan::Perbaikan, 150000, $a, 2);

    $kas = app(PengadaanService::class)->catatBelanja($p, now(), AkunKas::Tunai, 150000, $this->admin);
    $per = $a->perbaikan()->sole();

    expect($per->status)->toBe(StatusPerbaikan::SedangDiperbaiki)
        ->and($per->jumlah_unit)->toBe(2)
        ->and($per->kas_transaksi_id)->toBe($kas->id);

    app(PerbaikanService::class)->selesai($per);
    expect($a->fresh()->jumlah_rusak)->toBe(0);
});

it('perbaikan manual tanpa biaya tidak boleh melebihi unit rusak yang belum diperbaiki', function () {
    $a = Aset::create(['nama' => 'Kursi', 'jumlah' => 50, 'jumlah_rusak' => 3]);
    app(PerbaikanService::class)->catat($a, 2, 'Las relawan', now());

    expect(fn () => app(PerbaikanService::class)->catat($a, 2, 'Lagi', now()))->toThrow(ValidationException::class)
        ->and($a->perbaikan()->sole()->kas_transaksi_id)->toBeNull();
});

it('hanya bendahara yang mencatat belanja, dan hanya untuk pengadaan/perbaikan yang disetujui', function () {
    $b = Bahan::create(['nama' => 'Kamper']);
    $p = disetujuiBarang(JenisPersetujuan::Pengadaan, 10000, $b, 1);

    expect(fn () => app(PengadaanService::class)->catatBelanja($p, now(), AkunKas::Tunai, 10000, $this->staff))->toThrow(LogicException::class);

    $menunggu = app(PersetujuanService::class)->ajukan(JenisPersetujuan::Pengadaan, 10000, 'x', $this->staff, $b, jumlahBarang: 1);
    expect(fn () => app(PengadaanService::class)->catatBelanja($menunggu, now(), AkunKas::Tunai, 10000, $this->admin))->toThrow(ValidationException::class);
});

it('bendahara mencatat belanja dari menu Persetujuan; pimpinan tidak melihat tombolnya', function () {
    $b = Bahan::create(['nama' => 'Sabun']);
    $p = disetujuiBarang(JenisPersetujuan::Pengadaan, 50000, $b, 5);

    $this->actingAs($this->pimpinan);
    Livewire\Livewire::test(ListPersetujuan::class)
        ->assertTableActionHidden('catatBelanja', $p);

    $this->actingAs($this->admin);
    Livewire\Livewire::test(ListPersetujuan::class)
        ->callTableAction('catatBelanja', $p, ['nominal' => '50.000', 'tanggal' => '2026-12-10', 'akun' => 'tunai', 'bukti' => buktiUji()])
        ->assertHasNoTableActionErrors();
    expect($b->fresh()->stok())->toBe(5);
});
