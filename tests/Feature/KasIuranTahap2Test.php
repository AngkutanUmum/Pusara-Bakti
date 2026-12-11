<?php

use App\Enums\AkunKas;
use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Filament\Resources\KasTransaksiResource\Pages\ListKasTransaksi;
use App\Models\Anggota;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Tagihan;
use App\Models\User;
use App\Services\DasborService;
use App\Services\KasService;
use App\Services\LaporanService;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\TarifIuranSeeder;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([TarifIuranSeeder::class, KasKategoriSeeder::class]);
    $this->admin = User::factory()->create(['peran' => Peran::AdminBendahara]);
});

it('hapus satu baris pembayaran dari menu Kas menghapus seluruh pembayaran itu', function () {
    $kepala = Anggota::factory()->create();
    $t1 = Tagihan::create(['anggota_id' => $kepala->id, 'tahun' => 2024]);
    $t2 = Tagihan::create(['anggota_id' => Anggota::factory()->tanggungan($kepala)->create()->id, 'tahun' => 2024]);
    $kode = bayarTagihanUji($t1, 250000);
    $kedua = KasTransaksi::where('kode_pembayaran', $kode)->orderByDesc('id')->first();
    $p = persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 250000, $kedua, 'hapus');

    app(KasService::class)->hapus($kedua, $this->admin, $p->id);

    expect(KasTransaksi::where('kode_pembayaran', $kode)->count())->toBe(0)
        ->and($t1->fresh()->lunas())->toBeFalse()->and($t2->fresh()->lunas())->toBeFalse();
});

it('saldo total menghitung baris impor tanpa akun, dan per akun menampilkannya terpisah', function () {
    $lain = KasKategori::where('nama', 'Lainnya')->first();
    KasTransaksi::create(['tanggal' => '2024-01-02', 'kas_kategori_id' => $lain->id, 'uraian' => 'a', 'masuk' => 100000, 'keluar' => 0, 'akun' => 'bsi']);
    KasTransaksi::create(['tanggal' => '2024-01-02', 'kas_kategori_id' => $lain->id, 'uraian' => 'b', 'masuk' => 30000, 'keluar' => 0, 'akun' => null, 'dari_impor' => true]);

    expect(app(KasService::class)->saldo())->toBe(130000)
        ->and(app(LaporanService::class)->saldoPerAkun(now()))
        ->toBe(['bsi' => 100000, 'tunai' => 0, LaporanService::AKUN_KOSONG => 30000]);
});

it('lengkapi akun hanya untuk baris tanpa akun, tanpa persetujuan', function () {
    $lain = KasKategori::where('nama', 'Lainnya')->first();
    $kosong = KasTransaksi::create(['tanggal' => '2024-01-02', 'kas_kategori_id' => $lain->id, 'uraian' => 'b', 'masuk' => 30000, 'keluar' => 0, 'akun' => null]);
    $isi = KasTransaksi::create(['tanggal' => '2024-01-02', 'kas_kategori_id' => $lain->id, 'uraian' => 'c', 'masuk' => 1, 'keluar' => 0, 'akun' => 'bsi']);
    $this->actingAs($this->admin);

    Livewire::test(ListKasTransaksi::class)
        ->filterTable('akun_kosong')->assertCanSeeTableRecords([$kosong])->assertCanNotSeeTableRecords([$isi])
        ->assertTableActionHidden('lengkapiAkun', $isi)
        ->callTableAction('lengkapiAkun', $kosong, ['akun' => 'tunai']);

    expect($kosong->fresh()->akun)->toBe(AkunKas::Tunai);
});

it('kepatuhan menghitung orang dan penunggak dasbor per KK', function () {
    Carbon::setTestNow('2026-03-01');
    $kepala = Anggota::factory()->create(['kawasan' => 'Sigma', 'rw' => null, 'rt' => null]);
    $istri = Anggota::factory()->tanggungan($kepala)->create();
    $lunas = Tagihan::create(['anggota_id' => $kepala->id, 'tahun' => 2025]);
    Tagihan::create(['anggota_id' => $istri->id, 'tahun' => 2025]);
    Tagihan::create(['anggota_id' => $istri->id, 'tahun' => 2024]);
    bayarTagihanUji($lunas);

    expect(app(LaporanService::class)->kepatuhan(2025)->sole())
        ->toMatchArray(['wilayah' => 'Sigma', 'terdaftar' => 2, 'lunas' => 1, 'infaq_yayasan' => 6000]);

    $r = app(DasborService::class)->penunggak()->sole();
    expect($r['anggota']->id)->toBe($kepala->id)->and($r['tahun'])->toBe(2)->and($r['sisa'])->toBe(250000);
});
