<?php

use App\Enums\AkunKas;
use App\Enums\JenisKas;
use App\Enums\JenisPersetujuan;
use App\Enums\StatusEkonomi;
use App\Enums\StatusKasus;
use App\Models\Anggota;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Kasus;
use App\Models\KasusStatusLog;
use App\Models\PaketItem;
use App\Models\Pengaturan;
use App\Services\KasService;
use Database\Seeders\BahanSeeder;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\PaketItemSeeder;
use Database\Seeders\PengaturanSeeder;

beforeEach(fn () => $this->seed(KasKategoriSeeder::class));

it('kategori_uang_duka_ada_dan_santunan_lama_tidak_ada', function () {
    expect(KasKategori::where('nama', 'Uang Duka')->exists())->toBeTrue()
        ->and(KasKategori::where('nama', 'Santunan')->exists())->toBeFalse();
});

it('migrasi_mengganti_nama_santunan_lama_dan_kas_lama_mengikuti', function () {
    $migrasi = require database_path('migrations/2026_12_05_000002_rename_santunan_to_uang_duka.php');
    KasKategori::where('nama', 'Uang Duka')->delete();
    $lama = KasKategori::create(['nama' => 'Santunan', 'jenis' => JenisKas::Keluar]);
    $kas = app(KasService::class)->catatKeluar(now(), 'Santunan', 'x', 1000, AkunKas::Tunai);
    $migrasi->up();

    expect($lama->fresh()->nama)->toBe('Uang Duka')->and($kas->fresh()->kategori->nama)->toBe('Uang Duka');
});

it('kategori_baru_punya_jenis_yang_benar', function () {
    expect(KasKategori::where('nama', 'Uang Duka')->value('jenis'))->toBe(JenisKas::Keluar)
        ->and(KasKategori::where('nama', 'Santunan Tidak Mampu')->value('jenis'))->toBe(JenisKas::Keluar)
        ->and(KasKategori::where('nama', 'Biaya Pemakaman Non-Anggota')->value('jenis'))->toBe(JenisKas::Masuk);
});

it('pengaturan_terseed_empat_nilai', function () {
    $this->seed(PengaturanSeeder::class);
    expect(Pengaturan::nilai('uang_duka_tpu_rekanan'))->toBe(1100000)
        ->and(Pengaturan::nilai('uang_duka_luar_tpu'))->toBe(1500000)
        ->and(Pengaturan::nilai('biaya_non_anggota'))->toBe(1500000)
        ->and(Pengaturan::count())->toBe(4);
});

it('pengaturan_kunci_tidak_ada_melempar_exception', function () {
    Pengaturan::nilai('tidak_ada');
})->throws(OutOfBoundsException::class);

it('anggota_default_status_ekonomi_biasa', function () {
    $a = Anggota::factory()->create();
    expect($a->fresh()->status_ekonomi)->toBe(StatusEkonomi::Biasa);
});

it('kasus_uangDukaDibayar_dan_santunanDibayar_melihat_kas_berkategori_dan_ber_kasus_id', function () {
    $kasus = Kasus::create(kasusDasarFase3());
    $lain = Kasus::create(kasusDasarFase3());
    $svc = app(KasService::class);
    // Fase 4: kas keluar uang duka/santunan memakai persetujuan Pimpinan (di sini tanpa subjek, satu per baris).
    persetujuanDisetujuiUji(JenisPersetujuan::UangDuka, 1100000);
    persetujuanDisetujuiUji(JenisPersetujuan::UangDuka, 1100000);
    persetujuanDisetujuiUji(JenisPersetujuan::Santunan, 500000);

    expect($kasus->uangDukaDibayar())->toBeFalse()->and($kasus->santunanDibayar())->toBeFalse();
    $svc->catatKeluar(now(), 'Uang Duka', 'x', 1100000, AkunKas::Tunai, $lain->id);
    // Baris Uang Duka tanpa kasus kini hanya ada dari impor buku kas lama (catat manual ditolak).
    KasTransaksi::create(['tanggal' => now()->toDateString(), 'kas_kategori_id' => KasKategori::where('nama', 'Uang Duka')->value('id'),
        'uraian' => 'tanpa kasus', 'masuk' => 0, 'keluar' => 1100000, 'akun' => AkunKas::Tunai, 'sumber' => '2020!1']);
    expect($kasus->uangDukaDibayar())->toBeFalse();
    $svc->catatKeluar(now(), 'Uang Duka', 'x', 1100000, AkunKas::Tunai, $kasus->id);
    expect($kasus->uangDukaDibayar())->toBeTrue()->and($kasus->santunanDibayar())->toBeFalse();
    $svc->catatKeluar(now(), 'Santunan Tidak Mampu', 'x', 500000, AkunKas::Tunai, $kasus->id);
    expect($kasus->santunanDibayar())->toBeTrue();
});

it('biayaNonAnggotaTerbayar_menjumlah_kas_masuk', function () {
    $kasus = Kasus::create(kasusDasarFase3());
    $svc = app(KasService::class);
    $svc->catatMasuk(now(), 'Biaya Pemakaman Non-Anggota', 'a', 1000000, AkunKas::Bsi, $kasus->id);
    $svc->catatMasuk(now(), 'Biaya Pemakaman Non-Anggota', 'b', 500000, AkunKas::Tunai, $kasus->id);
    $svc->catatMasuk(now(), 'Infaq', 'c', 700000, AkunKas::Tunai, $kasus->id);
    expect($kasus->biayaNonAnggotaTerbayar())->toBe(1500000);
});

it('paket_seeder_membuat_item_untuk_aset_yang_ada_dan_melewati_yang_tidak_ada', function () {
    $this->seed(BahanSeeder::class);
    Aset::create(['nama' => 'Tenda PB', 'jumlah' => 2]);
    $this->seed(PaketItemSeeder::class);

    $tenda = PaketItem::where('aset_id', Aset::where('nama', 'Tenda PB')->value('id'))->first();
    expect($tenda->tahap->value)->toBe('persiapan_area')->and($tenda->jumlah)->toBe(1)
        ->and(PaketItem::where('jenis', 'aset')->count())->toBe(1)
        ->and(PaketItem::where('jenis', 'bahan')->count())->toBeGreaterThan(10);
    $kafan = PaketItem::where('bahan_id', Bahan::where('nama', 'Kain kafan')->value('id'))->first();
    expect($kafan->jumlah)->toBe(0)->and($kafan->jumlah_laki)->toBeNull();
});

it('status_log_tidak_bisa_diubah_atau_dihapus', function () {
    $kasus = Kasus::create(kasusDasarFase3());
    $log = KasusStatusLog::create(['kasus_id' => $kasus->id, 'status' => StatusKasus::Dilaporkan, 'waktu' => now()]);
    expect(fn () => $log->update(['catatan' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class)
        ->and(StatusKasus::Pengiriman->urutan())->toBe(2);
});
