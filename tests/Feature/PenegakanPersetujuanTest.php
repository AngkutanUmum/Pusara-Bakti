<?php

use App\Enums\AkunKas;
use App\Enums\JenisMutasi;
use App\Enums\JenisPersetujuan;
use App\Enums\KeputusanTunggakan;
use App\Enums\Peran;
use App\Enums\StatusEkonomi;
use App\Enums\StatusKasus;
use App\Enums\StatusPerbaikan;
use App\Enums\StatusPersetujuan;
use App\Exceptions\PersetujuanDiperlukanException;
use App\Filament\Concerns\TawarkanPersetujuan;
use App\Filament\Resources\BahanResource\Pages\ListBahan;
use App\Filament\Resources\KasTransaksiResource;
use App\Filament\Resources\KasTransaksiResource\Pages\CreateKasTransaksi;
use App\Filament\Resources\KasTransaksiResource\Pages\EditKasTransaksi;
use App\Filament\Resources\KasTransaksiResource\Pages\ListKasTransaksi;
use App\Filament\Resources\KasusResource\Pages\ViewKasus;
use App\Filament\Resources\KasusResource\RelationManagers\BiayaRelationManager;
use App\Filament\Resources\MutasiStokResource\Pages\ListMutasiStok;
use App\Filament\Resources\PerbaikanResource\Pages\EditPerbaikan;
use App\Filament\Resources\PerbaikanResource\Pages\ListPerbaikan;
use App\Livewire\AjukanPersetujuan;
use App\Models\Anggota;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Kasus;
use App\Models\MutasiStok;
use App\Models\PengaturanPersetujuan;
use App\Models\Perbaikan;
use App\Models\Persetujuan;
use App\Models\User;
use App\Services\KasService;
use App\Services\KasusBiayaService;
use App\Services\KasusService;
use App\Services\PerbaikanService;
use App\Services\PersetujuanService;
use App\Services\StokService;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\PengaturanSeeder;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([PengaturanSeeder::class, KasKategoriSeeder::class]);
    KasKategori::create(['nama' => 'Honor', 'jenis' => 'keluar']); // kategori buatan pengguna (tidak lagi bawaan seeder)
});

function pnpKasus(StatusEkonomi $se = StatusEkonomi::Biasa): Kasus
{
    $a = Anggota::factory()->create(['status_ekonomi' => $se, 'tahun_gabung' => 2010]);
    $k = app(KasusService::class)->buat([
        'jenis_almarhum' => 'anggota_utama', 'anggota_id' => $a->id, 'wilayah_id' => $a->wilayah_id,
        'jenis_kelamin' => 'L', 'tanggal_meninggal' => '2026-12-01', 'tanggal_lapor' => '2026-12-01',
        'pelapor_nama' => 'P', 'pelapor_kontak' => '0800', 'lokasi_wafat' => 'rumah',
        'lokasi_pemandian' => 'rumah_duka', 'makam_jenis' => 'tpu_rekanan', 'lokasi_makam' => 'TPU',
    ]);
    if ($se === StatusEkonomi::TidakMampu) {
        $k->update(['santunan_nominal' => 500000]);
    }

    return $k->fresh();
}

function pnpPengguna(Peran $peran = Peran::AdminBendahara): User
{
    $u = User::factory()->create(['peran' => $peran]);
    test()->actingAs($u);

    return $u;
}

function pnpPerbaikan(): Perbaikan
{
    $a = Aset::firstOrCreate(['nama' => 'Tenda'], ['jumlah' => 5, 'jumlah_rusak' => 2]);

    return Perbaikan::create(['aset_id' => $a->id, 'tanggal' => '2026-12-01', 'uraian' => 'Ganti rangka',
        'jumlah_unit' => 1, 'biaya' => 150000, 'status' => StatusPerbaikan::Dikerjakan]);
}

function pnpKasManual(int $keluar = 200000, string $kategori = 'Lainnya', array $o = []): KasTransaksi
{
    return KasTransaksi::create($o + ['tanggal' => '2026-12-01', 'kas_kategori_id' => KasKategori::firstOrCreate(['nama' => $kategori], ['jenis' => 'keluar'])->id,
        'uraian' => 'Beli ATK', 'masuk' => 0, 'keluar' => $keluar, 'akun' => AkunKas::Tunai]);
}

/** Menjalankan $f, memastikan PersetujuanDiperlukanException dilempar, dan mengembalikannya. */
function pnpGagal(callable $f): PersetujuanDiperlukanException
{
    try {
        $f();
    } catch (PersetujuanDiperlukanException $e) {
        return $e;
    }

    throw new RuntimeException('PersetujuanDiperlukanException tidak dilempar.');
}

function pnpSaldo(): int
{
    return app(KasService::class)->saldo();
}

function pnpTgl(): Carbon
{
    return Carbon::parse('2026-12-02');
}

/** Notifikasi terakhir yang dikirim Filament (disimpan di sesi). */
function pnpNotifikasiTerakhir(): array
{
    return collect(session('filament.notifications', []))->last() ?? [];
}

// ---------- Uang duka & santunan ----------

it('bayar uang duka gagal tanpa persetujuan dan kas tidak berubah', function () {
    $k = pnpKasus();
    $saldo = pnpSaldo();

    $e = pnpGagal(fn () => app(KasusBiayaService::class)->bayarUangDuka($k, pnpTgl(), AkunKas::Bsi));

    expect($e->jenis)->toBe(JenisPersetujuan::UangDuka)
        ->and($e->jumlah)->toBe(1100000)
        ->and($e->subjek?->is($k))->toBeTrue()
        ->and(KasTransaksi::count())->toBe(0)
        ->and(pnpSaldo())->toBe($saldo)
        ->and($k->fresh()->uangDukaDibayar())->toBeFalse();
});

it('bayar uang duka berhasil dengan persetujuan disetujui lalu persetujuan terpakai', function () {
    $k = pnpKasus();
    $p = persetujuanDisetujuiUji(JenisPersetujuan::UangDuka, 1100000, $k);

    $kas = app(KasusBiayaService::class)->bayarUangDuka($k, pnpTgl(), AkunKas::Bsi);

    expect($kas->keluar)->toBe(1100000)
        ->and($p->fresh()->status)->toBe(StatusPersetujuan::Terpakai)
        ->and($p->fresh()->terpakai_pada)->not->toBeNull();
});

it('bayar uang duka dengan id persetujuan eksplisit dan jumlah tidak boleh melebihi yang disetujui', function () {
    $k = pnpKasus();
    $kurang = persetujuanDisetujuiUji(JenisPersetujuan::UangDuka, 1000000, $k);

    pnpGagal(fn () => app(KasusBiayaService::class)->bayarUangDuka($k, pnpTgl(), AkunKas::Bsi, $kurang->id));
    expect(KasTransaksi::count())->toBe(0)->and($kurang->fresh()->status)->toBe(StatusPersetujuan::Disetujui);

    $cukup = persetujuanDisetujuiUji(JenisPersetujuan::UangDuka, 1100000, $k);
    app(KasusBiayaService::class)->bayarUangDuka($k, pnpTgl(), AkunKas::Bsi, $cukup->id);
    expect($cukup->fresh()->status)->toBe(StatusPersetujuan::Terpakai);
});

it('persetujuan kasus lain tidak bisa dipakai', function () {
    $k = pnpKasus();
    $lain = pnpKasus();
    persetujuanDisetujuiUji(JenisPersetujuan::UangDuka, 1100000, $lain);

    pnpGagal(fn () => app(KasusBiayaService::class)->bayarUangDuka($k, pnpTgl(), AkunKas::Bsi));
    expect(KasTransaksi::count())->toBe(0);
});

it('bayar santunan gagal tanpa persetujuan dan berhasil dengan persetujuan', function () {
    $k = pnpKasus(StatusEkonomi::TidakMampu);

    $e = pnpGagal(fn () => app(KasusBiayaService::class)->bayarSantunan($k, pnpTgl(), AkunKas::Tunai));
    expect($e->jenis)->toBe(JenisPersetujuan::Santunan)->and($e->jumlah)->toBe(500000)
        ->and(KasTransaksi::count())->toBe(0)->and($k->fresh()->santunanDibayar())->toBeFalse();

    $p = persetujuanDisetujuiUji(JenisPersetujuan::Santunan, 500000, $k);
    app(KasusBiayaService::class)->bayarSantunan($k, pnpTgl(), AkunKas::Tunai);
    expect($k->fresh()->santunanDibayar())->toBeTrue()->and($p->fresh()->status)->toBe(StatusPersetujuan::Terpakai);
});

it('uang duka tetap wajib walau pengaturannya dimatikan langsung di tabel', function () {
    $k = pnpKasus();
    PengaturanPersetujuan::query()->update(['wajib' => false, 'batas_nominal' => 99_000_000]);

    pnpGagal(fn () => app(KasusBiayaService::class)->bayarUangDuka($k, pnpTgl(), AkunKas::Bsi));
    expect(KasTransaksi::count())->toBe(0);
});

// ---------- Biaya lapangan ----------

it('biaya lapangan pengadaan gagal tanpa persetujuan, kategori lapangan lain tidak butuh persetujuan', function () {
    $k = pnpKasus();
    $svc = app(KasusBiayaService::class);

    $e = pnpGagal(fn () => $svc->catatBiayaLapangan($k, 'Pengadaan', 300000, pnpTgl(), AkunKas::Tunai));
    expect($e->jenis)->toBe(JenisPersetujuan::Pengadaan)->and($e->subjek?->is($k))->toBeTrue()
        ->and(KasTransaksi::count())->toBe(0);

    $svc->catatBiayaLapangan($k, 'TPU', 300000, pnpTgl(), AkunKas::Tunai);
    expect(KasTransaksi::count())->toBe(1)->and(Persetujuan::count())->toBe(0);
});

it('persetujuan kedua kali gagal', function () {
    $k = pnpKasus();
    $svc = app(KasusBiayaService::class);
    $p = persetujuanDisetujuiUji(JenisPersetujuan::Pengadaan, 500000, $k);

    $svc->catatBiayaLapangan($k, 'Pengadaan', 300000, pnpTgl(), AkunKas::Tunai, null, $p->id);
    expect($p->fresh()->status)->toBe(StatusPersetujuan::Terpakai);

    // Sisa 200.000 dari jumlah disetujui tidak bisa dipakai lagi, baik dengan id maupun dicari otomatis.
    pnpGagal(fn () => $svc->catatBiayaLapangan($k, 'Pengadaan', 100000, pnpTgl(), AkunKas::Tunai, null, $p->id));
    pnpGagal(fn () => $svc->catatBiayaLapangan($k, 'Pengadaan', 100000, pnpTgl(), AkunKas::Tunai));
    expect(KasTransaksi::count())->toBe(1);
});

// ---------- Stok ----------

it('pembelian stok dengan catat kas gagal tanpa persetujuan dan stok serta kas tidak berubah', function () {
    $b = Bahan::create(['nama' => 'Kain kafan', 'satuan' => 'meter']);

    $e = pnpGagal(fn () => app(StokService::class)->catat($b, JenisMutasi::Masuk, 10, pnpTgl(), null, 750000, AkunKas::Bsi, true));

    expect($e->jenis)->toBe(JenisPersetujuan::Pengadaan)->and($e->jumlah)->toBe(750000)->and($e->subjek?->is($b))->toBeTrue()
        ->and(KasTransaksi::count())->toBe(0)->and(MutasiStok::count())->toBe(0)->and($b->fresh()->stok())->toBe(0);
});

it('pembelian stok berhasil dengan persetujuan; tanpa catat kas tidak butuh persetujuan', function () {
    $b = Bahan::create(['nama' => 'Kain kafan', 'satuan' => 'meter']);
    $p = persetujuanDisetujuiUji(JenisPersetujuan::Pengadaan, 750000, $b);

    $m = app(StokService::class)->catat($b, JenisMutasi::Masuk, 10, pnpTgl(), null, 750000, AkunKas::Bsi, true, null, $p->id);
    expect($m->kas_transaksi_id)->not->toBeNull()->and($p->fresh()->status)->toBe(StatusPersetujuan::Terpakai);

    app(StokService::class)->catat($b, JenisMutasi::Masuk, 5, pnpTgl(), null, 100000);
    expect($b->fresh()->stok())->toBe(15)->and(KasTransaksi::count())->toBe(1);
});

it('pengadaan di bawah atau sama dengan batas_nominal tidak butuh persetujuan', function () {
    PengaturanPersetujuan::where('jenis', 'pengadaan')->update(['wajib' => true, 'batas_nominal' => 500000]);
    $b = Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah']);
    $stok = app(StokService::class);

    $stok->catat($b, JenisMutasi::Masuk, 1, pnpTgl(), null, 500000, AkunKas::Tunai, true);
    expect(KasTransaksi::count())->toBe(1);

    pnpGagal(fn () => $stok->catat($b, JenisMutasi::Masuk, 1, pnpTgl(), null, 500001, AkunKas::Tunai, true));
    expect(KasTransaksi::count())->toBe(1);
});

// ---------- Perbaikan ----------

it('perbaikan selesai dengan catat kas gagal tanpa persetujuan dan tidak ada yang berubah', function () {
    $p = pnpPerbaikan();

    $e = pnpGagal(fn () => app(PerbaikanService::class)->ubahStatus($p, StatusPerbaikan::Selesai, AkunKas::Bsi, true));

    expect($e->jenis)->toBe(JenisPersetujuan::Perbaikan)->and($e->jumlah)->toBe(150000)->and($e->subjek?->is($p))->toBeTrue()
        ->and(KasTransaksi::count())->toBe(0)
        ->and($p->fresh()->status)->toBe(StatusPerbaikan::Dikerjakan)
        ->and($p->aset->fresh()->jumlah_rusak)->toBe(2);
});

it('perbaikan selesai berhasil dengan persetujuan; tanpa catat kas tidak butuh persetujuan', function () {
    $p = pnpPerbaikan();
    $ok = persetujuanDisetujuiUji(JenisPersetujuan::Perbaikan, 150000, $p);
    $p = app(PerbaikanService::class)->ubahStatus($p, StatusPerbaikan::Selesai, AkunKas::Bsi, true, $ok->id);
    expect($p->kas_transaksi_id)->not->toBeNull()->and($ok->fresh()->status)->toBe(StatusPersetujuan::Terpakai);

    $q = pnpPerbaikan();
    app(PerbaikanService::class)->ubahStatus($q, StatusPerbaikan::Selesai);
    expect($q->fresh()->status)->toBe(StatusPerbaikan::Selesai)->and(KasTransaksi::count())->toBe(1);
});

// ---------- Setoran Yayasan & jalur lain ----------

it('setoran yayasan gagal tanpa persetujuan dan berhasil dengan persetujuan', function () {
    $kas = app(KasService::class);

    $e = pnpGagal(fn () => $kas->catatKeluar(pnpTgl(), 'Setoran Yayasan', 'Setor', 2000000, AkunKas::Bsi));
    expect($e->jenis)->toBe(JenisPersetujuan::SetoranYayasan)->and($e->subjek)->toBeNull()->and(KasTransaksi::count())->toBe(0);

    $p = persetujuanDisetujuiUji(JenisPersetujuan::SetoranYayasan, 2000000);
    $kas->catatKeluar(pnpTgl(), 'Setoran Yayasan', 'Setor', 2000000, AkunKas::Bsi, null, $p->id);
    expect(KasTransaksi::count())->toBe(1)->and($p->fresh()->status)->toBe(StatusPersetujuan::Terpakai);
});

it('jalur lain tidak lolos: pemanggilan langsung service tanpa persetujuan gagal walau tombol UI disembunyikan', function () {
    $kas = app(KasService::class);
    $data = fn (string $kat, int $keluar) => ['tanggal' => '2026-12-02', 'kas_kategori_id' => KasKategori::where('nama', $kat)->value('id'),
        'uraian' => 'x', 'masuk' => 0, 'keluar' => $keluar, 'akun' => AkunKas::Tunai];

    foreach (['Setoran Yayasan' => JenisPersetujuan::SetoranYayasan, 'Pengadaan' => JenisPersetujuan::Pengadaan, 'Perbaikan' => JenisPersetujuan::Perbaikan] as $kat => $jenis) {
        expect(pnpGagal(fn () => $kas->catat($data($kat, 100000)))->jenis)->toBe($jenis);
        expect(pnpGagal(fn () => $kas->catatKeluar(pnpTgl(), $kat, 'x', 100000, AkunKas::Tunai))->jenis)->toBe($jenis);
    }
    // Uang duka lewat kas langsung pun tetap terkena (selain ditolak validasi kategori kasus).
    $k = pnpKasus();
    pnpGagal(fn () => $kas->catatKeluar(pnpTgl(), 'Uang Duka', 'x', 1100000, AkunKas::Tunai, $k->id));

    // Kategori yang tidak dipetakan tetap bebas.
    $kas->catat($data('Honor', 100000));
    expect(KasTransaksi::count())->toBe(1);
});

it('kas gagal ditulis maka persetujuan tetap disetujui', function () {
    $k = pnpKasus();
    $p = persetujuanDisetujuiUji(JenisPersetujuan::UangDuka, 1100000, $k);
    KasTransaksi::creating(function () {
        throw new RuntimeException('penulisan kas gagal');
    });

    $tertangkap = null;
    try {
        app(KasusBiayaService::class)->bayarUangDuka($k, pnpTgl(), AkunKas::Bsi);
    } catch (RuntimeException $e) {
        $tertangkap = $e;
    }

    expect($tertangkap?->getMessage())->toBe('penulisan kas gagal')
        ->and($tertangkap)->not->toBeInstanceOf(PersetujuanDiperlukanException::class)
        ->and($p->fresh()->status)->toBe(StatusPersetujuan::Disetujui)
        ->and($p->fresh()->terpakai_pada)->toBeNull()
        ->and(KasTransaksi::count())->toBe(0);
});

// ---------- Koreksi & hapus kas ----------

it('koreksi dan hapus tidak menyentuh saldo bila tidak ada persetujuan', function () {
    $admin = pnpPengguna();
    $t = pnpKasManual();
    $saldo = pnpSaldo();
    $kas = app(KasService::class);

    $e = pnpGagal(fn () => $kas->koreksi($t, ['keluar' => 50000], $admin));
    expect($e->jenis)->toBe(JenisPersetujuan::KoreksiKas)->and($e->jumlah)->toBe(200000)->and($e->subjek?->is($t))->toBeTrue();
    pnpGagal(fn () => $kas->hapus($t, $admin));

    expect(pnpSaldo())->toBe($saldo)->and($t->fresh()->keluar)->toBe(200000)->and($t->fresh()->trashed())->toBeFalse();
});

it('koreksi dan hapus ditolak bila persetujuannya ditolak Pimpinan', function () {
    $admin = pnpPengguna();
    $t = pnpKasManual();
    $svc = app(PersetujuanService::class);
    $p = $svc->ajukan(JenisPersetujuan::KoreksiKas, 200000, 'koreksi', $admin, $t);
    $svc->tolak($p, User::factory()->create(['peran' => Peran::Pimpinan]), 'tidak perlu');
    $saldo = pnpSaldo();

    pnpGagal(fn () => app(KasService::class)->koreksi($t, ['keluar' => 50000], $admin, $p->id));
    pnpGagal(fn () => app(KasService::class)->hapus($t, $admin, $p->id));
    expect(pnpSaldo())->toBe($saldo)->and($t->fresh()->trashed())->toBeFalse();
});

it('koreksi dan hapus berhasil dengan persetujuan koreksi_kas senilai transaksi asli', function () {
    $admin = pnpPengguna();
    $t = pnpKasManual();
    $kas = app(KasService::class);

    $p1 = persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 200000, $t, 'ubah');
    $hasil = $kas->koreksi($t, ['keluar' => 150000, 'uraian' => 'Beli ATK (koreksi)'], $admin);
    expect($hasil->keluar)->toBe(150000)->and($hasil->uraian)->toBe('Beli ATK (koreksi)')
        ->and($p1->fresh()->status)->toBe(StatusPersetujuan::Terpakai);

    // Jumlah hapus = nilai baris saat ini (150.000).
    $p2 = persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 150000, $t, 'hapus');
    $kas->hapus($t->fresh(), $admin, $p2->id);
    expect(KasTransaksi::withTrashed()->find($t->id)->trashed())->toBeTrue()
        ->and($p2->fresh()->status)->toBe(StatusPersetujuan::Terpakai);
});

it('koreksi menjalankan ulang validasi kas', function () {
    $admin = pnpPengguna();
    nonaktifkanPersetujuanUji(JenisPersetujuan::KoreksiKas);
    $t = pnpKasManual();
    $kas = app(KasService::class);

    expect(fn () => $kas->koreksi($t, ['masuk' => 100], $admin))->toThrow(InvalidArgumentException::class);
    expect(fn () => $kas->koreksi($t, ['kas_kategori_id' => KasKategori::where('nama', 'Uang Duka')->value('id')], $admin))
        ->toThrow(InvalidArgumentException::class);
    expect(fn () => $kas->koreksi($t, ['kas_kategori_id' => KasKategori::where('nama', 'Iuran')->value('id'), 'masuk' => 200000, 'keluar' => 0], $admin))
        ->toThrow(InvalidArgumentException::class);
    expect($t->fresh()->keluar)->toBe(200000);

    // Pengaturan koreksi_kas dimatikan: koreksi sah langsung jalan tanpa persetujuan.
    $kas->koreksi($t, ['keluar' => 1000], $admin);
    expect($t->fresh()->keluar)->toBe(1000)->and(Persetujuan::count())->toBe(0);
});

it('koreksi dan hapus menjaga aturan baris turunan dan peran', function () {
    nonaktifkanPersetujuanUji(JenisPersetujuan::KoreksiKas);
    $admin = pnpPengguna();
    $kas = app(KasService::class);

    $milikKasus = pnpKasManual(100000, 'TPU', ['kasus_id' => pnpKasus()->id]);
    expect(fn () => $kas->koreksi($milikKasus, ['keluar' => 1], $admin))->toThrow(LogicException::class);

    $b = Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah']);
    nonaktifkanPersetujuanUji(JenisPersetujuan::Pengadaan);
    $m = app(StokService::class)->catat($b, JenisMutasi::Masuk, 1, pnpTgl(), null, 1000, AkunKas::Tunai, true);
    expect(fn () => $kas->hapus($m->kasTransaksi, $admin))->toThrow(LogicException::class);
    expect($m->kasTransaksi->fresh()->trashed())->toBeFalse();

    $staff = User::factory()->create(['peran' => Peran::Staff]);
    expect(fn () => $kas->hapus(pnpKasManual(), $staff))->toThrow(LogicException::class);
});

// ---------- Hal selain uang tidak tertahan ----------

it('status kasus, paket, dan tutup tetap jalan tanpa persetujuan', function () {
    pnpPengguna();
    $k = pnpKasus();
    $svc = app(KasusService::class);

    $svc->ubahStatus($k, StatusKasus::Pengurusan);
    $svc->siapkanPaket($k);
    $svc->ubahStatus($k, StatusKasus::Dimakamkan);
    $svc->tutup($k->fresh(), KeputusanTunggakan::TidakAda, 'Tanpa tunggakan');

    expect($k->fresh()->status)->toBe(StatusKasus::Ditutup)
        ->and($k->fresh()->uangDukaDibayar())->toBeFalse()
        ->and(Persetujuan::count())->toBe(0);

    // Uang duka masih bisa dibayar setelah ditutup, asalkan ada persetujuan.
    persetujuanDisetujuiUji(JenisPersetujuan::UangDuka, 1100000, $k);
    app(KasusBiayaService::class)->bayarUangDuka($k, pnpTgl(), AkunKas::Bsi);
    expect($k->fresh()->uangDukaDibayar())->toBeTrue();
});

// ---------- UI ----------

it('tombol bayar uang duka tanpa persetujuan menampilkan notifikasi dengan tombol Ajukan persetujuan', function () {
    pnpPengguna();
    $k = pnpKasus();

    Livewire::test(BiayaRelationManager::class, ['ownerRecord' => $k, 'pageClass' => ViewKasus::class])
        ->callTableAction('bayarUangDuka', data: ['bukti' => buktiUji(), 'tanggal' => '2026-12-02', 'akun' => 'bsi']);

    expect(KasTransaksi::count())->toBe(0);
    $n = pnpNotifikasiTerakhir();
    $aksi = collect($n['actions'] ?? [])->firstWhere('name', 'ajukan');
    expect($n['status'])->toBe('danger')
        ->and($n['body'])->toContain('Ajukan persetujuan')
        ->and($aksi['label'])->toBe('Ajukan persetujuan')
        ->and($aksi['event'])->toBe('ajukan-persetujuan')
        ->and($aksi['eventData'])->toMatchArray([
            'jenis' => 'uang_duka', 'jumlah' => 1100000, 'subjekType' => Kasus::class, 'subjekId' => $k->id,
        ])
        ->and($aksi['eventData']['uraian'])->toContain($k->nomor);
});

it('komponen Ajukan persetujuan membuat pengajuan dengan subjek yang sama dan tidak menggandakan', function () {
    $staff = pnpPengguna(Peran::Staff);
    $k = pnpKasus();
    $args = ['jenis' => 'uang_duka', 'jumlah' => 1100000, 'uraian' => "Uang duka {$k->nomor}", 'subjekType' => Kasus::class, 'subjekId' => $k->id];

    Livewire::test(AjukanPersetujuan::class)->dispatch('ajukan-persetujuan', ...$args);
    Livewire::test(AjukanPersetujuan::class)->dispatch('ajukan-persetujuan', ...$args);

    $p = Persetujuan::sole();
    expect($p->status)->toBe(StatusPersetujuan::Menunggu)
        ->and($p->jenis)->toBe(JenisPersetujuan::UangDuka)
        ->and($p->jumlah)->toBe(1100000)
        ->and($p->kasus_id)->toBe($k->id)
        ->and($p->subjek->is($k))->toBeTrue()
        ->and($p->diajukan_oleh)->toBe($staff->id);
});

it('uraian dari peramban diganti uraian server bila ada subjek', function () {
    pnpPengguna();
    $t = pnpKasManual(200000);
    Livewire::test(AjukanPersetujuan::class)->dispatch('ajukan-persetujuan', jenis: 'koreksi_kas', jumlah: 200000,
        uraian: 'Koreksi salah ketik ATK 3 Des', subjekType: KasTransaksi::class, subjekId: $t->id, tindakan: 'ubah');

    $u = Persetujuan::sole()->uraian;
    expect($u)->not->toContain('salah ketik ATK')
        ->and($u)->toBe(TawarkanPersetujuan::uraianUntuk(JenisPersetujuan::KoreksiKas, 200000, $t, 'ubah'))
        ->and($u)->toContain('Beli ATK')->toContain('Rp200.000');

    Persetujuan::query()->delete();
    $k = pnpKasus();
    Livewire::test(AjukanPersetujuan::class)->dispatch('ajukan-persetujuan', jenis: 'uang_duka', jumlah: 1100000,
        uraian: 'Koreksi salah ketik ATK 3 Des', subjekType: Kasus::class, subjekId: $k->id);

    $u = Persetujuan::sole()->uraian;
    expect($u)->not->toContain('salah ketik ATK')->toContain($k->nomor)->toContain($k->nama_almarhum);
});

it('uraian kosong dari peramban tetap diganti uraian server', function () {
    pnpPengguna();
    $t = pnpKasManual(200000);
    Livewire::test(AjukanPersetujuan::class)->dispatch('ajukan-persetujuan', jenis: 'koreksi_kas', jumlah: 200000,
        uraian: '  ', subjekType: KasTransaksi::class, subjekId: $t->id, tindakan: 'ubah');

    expect(Persetujuan::sole()->uraian)->toBe(TawarkanPersetujuan::uraianUntuk(JenisPersetujuan::KoreksiKas, 200000, $t, 'ubah'));
});

it('tanpa subjek uraian ketikan tetap dipakai', function () {
    pnpPengguna();
    Livewire::test(AjukanPersetujuan::class)->dispatch('ajukan-persetujuan', jenis: 'setoran_yayasan', jumlah: 500000,
        uraian: 'Setoran infaq Yayasan Desember');

    expect(Persetujuan::sole()->uraian)->toBe('Setoran infaq Yayasan Desember');
});

it('komponen Ajukan persetujuan menolak subjek asing dan peran Pimpinan', function () {
    pnpPengguna(Peran::Staff);
    $u = User::factory()->create();

    Livewire::test(AjukanPersetujuan::class)
        ->dispatch('ajukan-persetujuan', jenis: 'pengadaan', jumlah: 1000, uraian: 'x', subjekType: User::class, subjekId: $u->id)
        ->assertForbidden();

    pnpPengguna(Peran::Pimpinan);
    Livewire::test(AjukanPersetujuan::class)
        ->dispatch('ajukan-persetujuan', jenis: 'pengadaan', jumlah: 1000, uraian: 'x')
        ->assertForbidden();

    expect(Persetujuan::count())->toBe(0);
});

it('form kas baru setoran yayasan tanpa persetujuan tidak tersimpan dan menawarkan pengajuan', function () {
    pnpPengguna();

    Livewire::test(CreateKasTransaksi::class)
        ->fillForm(['bukti' => buktiUji(), 'tanggal' => '2026-12-02', 'kas_kategori_id' => KasKategori::where('nama', 'Setoran Yayasan')->value('id'),
            'uraian' => 'Setor Desember', 'akun' => 'bsi', 'masuk' => 0, 'keluar' => 2000000])
        ->call('create');

    expect(KasTransaksi::count())->toBe(0);
    $aksi = collect(pnpNotifikasiTerakhir()['actions'] ?? [])->firstWhere('name', 'ajukan');
    expect($aksi['eventData'])->toMatchArray(['jenis' => 'setoran_yayasan', 'jumlah' => 2000000, 'subjekType' => null, 'uraian' => 'Setor Desember']);
});

it('halaman ubah kas menyimpan lewat koreksi dan butuh persetujuan', function () {
    pnpPengguna();
    $t = pnpKasManual();

    Livewire::test(EditKasTransaksi::class, ['record' => $t->id])->fillForm(['keluar' => 50000])->call('save');
    expect($t->fresh()->keluar)->toBe(200000);
    expect(collect(pnpNotifikasiTerakhir()['actions'] ?? [])->firstWhere('name', 'ajukan')['eventData'])
        ->toMatchArray(['jenis' => 'koreksi_kas', 'jumlah' => 200000, 'subjekType' => KasTransaksi::class, 'subjekId' => $t->id]);

    persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 200000, $t, 'ubah');
    Livewire::test(EditKasTransaksi::class, ['record' => $t->id])->fillForm(['keluar' => 50000])->call('save')->assertHasNoFormErrors();
    expect($t->fresh()->keluar)->toBe(50000);
});

it('hapus kas dari tabel dan halaman ubah lewat hapus dan butuh persetujuan', function () {
    pnpPengguna();
    $t = pnpKasManual();

    Livewire::test(ListKasTransaksi::class)->callTableAction('delete', $t);
    Livewire::test(EditKasTransaksi::class, ['record' => $t->id])->callAction('delete');
    expect($t->fresh()->trashed())->toBeFalse();

    persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 200000, $t, 'hapus');
    Livewire::test(ListKasTransaksi::class)->callTableAction('delete', $t);
    expect(KasTransaksi::withTrashed()->find($t->id)->trashed())->toBeTrue();

    $u = pnpKasManual(30000);
    persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 30000, $u, 'hapus');
    Livewire::test(EditKasTransaksi::class, ['record' => $u->id])->callAction('delete');
    expect(KasTransaksi::withTrashed()->find($u->id)->trashed())->toBeTrue();
});

it('tombol masuk stok dan selesaikan perbaikan tanpa persetujuan menawarkan pengajuan', function () {
    pnpPengguna(Peran::Staff);
    $b = Bahan::create(['nama' => 'Kain kafan', 'satuan' => 'meter']);

    Livewire::test(ListBahan::class)->callTableAction('masuk', $b, ['bukti' => buktiUji(), 'jumlah' => 5, 'tanggal' => '2026-12-02', 'harga_total' => 400000, 'catat_kas' => true, 'akun' => 'bsi']);
    expect(MutasiStok::count())->toBe(0);
    expect(collect(pnpNotifikasiTerakhir()['actions'] ?? [])->firstWhere('name', 'ajukan')['eventData'])
        ->toMatchArray(['jenis' => 'pengadaan', 'jumlah' => 400000, 'subjekType' => Bahan::class, 'subjekId' => $b->id]);

    $p = pnpPerbaikan();
    Livewire::test(ListPerbaikan::class)->callTableAction('selesaikan', $p, ['bukti' => buktiUji(), 'catat_kas' => true, 'akun' => 'bsi']);
    expect($p->fresh()->status)->toBe(StatusPerbaikan::Dikerjakan);
    expect(collect(pnpNotifikasiTerakhir()['actions'] ?? [])->firstWhere('name', 'ajukan')['eventData'])
        ->toMatchArray(['jenis' => 'perbaikan', 'jumlah' => 150000, 'subjekType' => Perbaikan::class, 'subjekId' => $p->id]);
});

it('pendengar Ajukan persetujuan terpasang di halaman panel', function () {
    pnpPengguna();

    $this->get(KasTransaksiResource::getUrl('index'))
        ->assertOk()
        ->assertSeeLivewire(AjukanPersetujuan::class);
});

// ---------- Perbaikan temuan review (R7, R8) ----------

it('koreksi menaikkan nilai butuh persetujuan senilai hasil koreksi', function () {
    $admin = pnpPengguna();
    $t = pnpKasManual(1000);
    $kas = app(KasService::class);

    $kecil = persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 1000, $t, 'ubah');
    pnpGagal(fn () => $kas->koreksi($t, ['keluar' => 5000000], $admin));
    expect($t->fresh()->keluar)->toBe(1000)->and($kecil->fresh()->status)->toBe(StatusPersetujuan::Disetujui);

    $besar = persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 5000000, $t, 'ubah');
    $kas->koreksi($t, ['keluar' => 5000000], $admin, $besar->id);
    expect($t->fresh()->keluar)->toBe(5000000)->and($besar->fresh()->status)->toBe(StatusPersetujuan::Terpakai);
});

it('koreksi menurunkan nilai cukup dengan persetujuan senilai transaksi asli', function () {
    $admin = pnpPengguna();
    $t = pnpKasManual(200000);
    $p = persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 200000, $t, 'ubah');

    app(KasService::class)->koreksi($t, ['keluar' => 100000], $admin);
    expect($t->fresh()->keluar)->toBe(100000)->and($p->fresh()->status)->toBe(StatusPersetujuan::Terpakai);
});

it('koreksi memindah baris ke kategori berpersetujuan ditolak', function () {
    $admin = pnpPengguna();
    $t = pnpKasManual(1, 'Honor');
    persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 50000000, $t, 'ubah');
    $saldo = pnpSaldo();

    foreach (['Setoran Yayasan', 'Pengadaan', 'Perbaikan'] as $kat) {
        expect(fn () => app(KasService::class)->koreksi($t, ['kas_kategori_id' => KasKategori::where('nama', $kat)->value('id'), 'keluar' => 50000000], $admin))
            ->toThrow(LogicException::class, 'catat ulang');
    }
    expect($t->fresh()->kategori->nama)->toBe('Honor')->and(pnpSaldo())->toBe($saldo)
        ->and(Persetujuan::where('status', StatusPersetujuan::Terpakai->value)->count())->toBe(0);

    // Lewat halaman ubah pun ditolak dengan notifikasi.
    Livewire::test(EditKasTransaksi::class, ['record' => $t->id])
        ->fillForm(['kas_kategori_id' => KasKategori::where('nama', 'Setoran Yayasan')->value('id'), 'keluar' => 50000000])
        ->call('save');
    expect($t->fresh()->kategori->nama)->toBe('Honor');
});

it('hapus mutasi berkas gagal tanpa persetujuan dan berhasil dengan persetujuan', function () {
    nonaktifkanPersetujuanUji(JenisPersetujuan::Pengadaan);
    $b = Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah']);
    $stok = app(StokService::class);
    $m = $stok->catat($b, JenisMutasi::Masuk, 3, pnpTgl(), null, 90000, AkunKas::Tunai, true);
    $saldo = pnpSaldo();

    $e = pnpGagal(fn () => $stok->hapus($m));
    expect($e->jenis)->toBe(JenisPersetujuan::KoreksiKas)->and($e->jumlah)->toBe(90000)->and($e->subjek?->is($m->kasTransaksi))->toBeTrue()
        ->and(pnpSaldo())->toBe($saldo)->and(MutasiStok::count())->toBe(1)->and($b->fresh()->stok())->toBe(3);

    $p = persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 90000, $m->kasTransaksi, 'hapus');
    $stok->hapus($m, $p->id);
    expect(MutasiStok::count())->toBe(0)->and(KasTransaksi::count())->toBe(0)
        ->and($p->fresh()->status)->toBe(StatusPersetujuan::Terpakai);

    // Mutasi tanpa kas tidak butuh persetujuan.
    $tanpaKas = $stok->catat($b, JenisMutasi::Masuk, 2, pnpTgl());
    $stok->hapus($tanpaKas);
    expect(MutasiStok::count())->toBe(0);
});

it('hapus perbaikan berkas gagal tanpa persetujuan dan berhasil dengan persetujuan', function () {
    nonaktifkanPersetujuanUji(JenisPersetujuan::Perbaikan);
    $svc = app(PerbaikanService::class);
    $p = $svc->ubahStatus(pnpPerbaikan(), StatusPerbaikan::Selesai, AkunKas::Bsi, true);
    $saldo = pnpSaldo();

    $e = pnpGagal(fn () => $svc->hapus($p));
    expect($e->jenis)->toBe(JenisPersetujuan::KoreksiKas)->and($e->jumlah)->toBe(150000)
        ->and(pnpSaldo())->toBe($saldo)->and(Perbaikan::count())->toBe(1)->and(KasTransaksi::count())->toBe(1);

    $ok = persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 150000, $p->kasTransaksi, 'hapus');
    $svc->hapus($p);
    expect(Perbaikan::count())->toBe(0)->and(KasTransaksi::count())->toBe(0)
        ->and($ok->fresh()->status)->toBe(StatusPersetujuan::Terpakai);

    $tanpaKas = pnpPerbaikan();
    $svc->hapus($tanpaKas);
    expect(Perbaikan::count())->toBe(0)->and(Persetujuan::where('status', 'disetujui')->count())->toBe(0);
});

it('tombol hapus perbaikan dan mutasi tanpa persetujuan menawarkan pengajuan', function () {
    pnpPengguna();
    nonaktifkanPersetujuanUji(JenisPersetujuan::Perbaikan, JenisPersetujuan::Pengadaan);
    $p = app(PerbaikanService::class)->ubahStatus(pnpPerbaikan(), StatusPerbaikan::Selesai, AkunKas::Bsi, true);

    Livewire::test(ListPerbaikan::class)->callTableAction('delete', $p);
    Livewire::test(EditPerbaikan::class, ['record' => $p->id])->callAction('delete');
    expect(Perbaikan::count())->toBe(1);
    expect(collect(pnpNotifikasiTerakhir()['actions'] ?? [])->firstWhere('name', 'ajukan')['eventData'])
        ->toMatchArray(['jenis' => 'koreksi_kas', 'jumlah' => 150000, 'subjekType' => KasTransaksi::class, 'subjekId' => $p->kas_transaksi_id]);

    $b = Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah']);
    $m = app(StokService::class)->catat($b, JenisMutasi::Masuk, 1, pnpTgl(), null, 5000, AkunKas::Tunai, true);
    Livewire::test(ListMutasiStok::class)->callTableAction('delete', $m);
    expect(MutasiStok::count())->toBe(1);
    expect(collect(pnpNotifikasiTerakhir()['actions'] ?? [])->firstWhere('name', 'ajukan')['eventData'])
        ->toMatchArray(['jenis' => 'koreksi_kas', 'jumlah' => 5000, 'subjekId' => $m->kas_transaksi_id]);
});

it('koreksi kas yang masih butuh persetujuan tetap di halaman ubah, sesudah disetujui kembali ke daftar', function () {
    pnpPengguna();
    $t = pnpKasManual();

    Livewire::test(EditKasTransaksi::class, ['record' => $t->id])->fillForm(['keluar' => 50000])->call('save')->assertNoRedirect();

    persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 200000, $t, 'ubah');
    Livewire::test(EditKasTransaksi::class, ['record' => $t->id])->fillForm(['keluar' => 50000])->call('save')
        ->assertRedirect(KasTransaksiResource::getUrl('index', ['tableFilters' => ['jenis' => ['value' => 'keluar']]]));
});

it('buat uang keluar kembali ke daftar uang keluar', function () {
    pnpPengguna();

    Livewire::test(CreateKasTransaksi::class)
        ->fillForm(['bukti' => buktiUji(), 'tanggal' => '2026-12-02', 'kas_kategori_id' => KasKategori::where('nama', 'Honor')->value('id'), 'uraian' => 'Honor uji', 'akun' => 'tunai', 'masuk' => 0, 'keluar' => 50000])
        ->call('create')->assertHasNoFormErrors()
        ->assertRedirect(KasTransaksiResource::getUrl('index', ['tableFilters' => ['jenis' => ['value' => 'keluar']]]));
});
