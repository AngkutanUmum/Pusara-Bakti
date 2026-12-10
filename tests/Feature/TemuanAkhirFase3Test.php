<?php

use App\Enums\AkunKas;
use App\Enums\JenisMutasi;
use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Filament\Resources\AnggotaResource\Pages\EditAnggota;
use App\Filament\Resources\AnggotaResource\RelationManagers\KeluargaRelationManager;
use App\Filament\Resources\KasTransaksiResource;
use App\Filament\Resources\KasTransaksiResource\Pages\CreateKasTransaksi;
use App\Filament\Resources\KasTransaksiResource\Pages\EditKasTransaksi;
use App\Filament\Resources\KasTransaksiResource\Pages\ListKasTransaksi;
use App\Filament\Resources\KasusResource\Pages\PenutupanKasus;
use App\Filament\Resources\KasusResource\Pages\ViewKasus;
use App\Filament\Resources\KasusResource\RelationManagers\BiayaRelationManager;
use App\Filament\Resources\MutasiStokResource\Pages\ListMutasiStok;
use App\Filament\Resources\PemakaianAsetResource\Pages\ListPemakaianAset;
use App\Models\Anggota;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Kasus;
use App\Models\KasusItem;
use App\Models\Keluarga;
use App\Models\MutasiStok;
use App\Models\PemakaianAset;
use App\Models\User;
use App\Services\KasService;
use App\Services\KasusBiayaService;
use App\Services\KasusService;
use App\Services\StokService;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\PengaturanSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([PengaturanSeeder::class, KasKategoriSeeder::class]);
    KasKategori::create(['nama' => 'Honor', 'jenis' => 'keluar']); // kategori buatan pengguna (tidak lagi bawaan seeder)
});

function fa3Masuk(Peran $peran): User
{
    $u = User::factory()->create(['peran' => $peran]);
    test()->actingAs($u);

    return $u;
}

function fa3KasusAnggota(array $o = []): Kasus
{
    $a = Anggota::factory()->create();

    return Kasus::create(kasusDasarFase3($o + [
        'jenis_almarhum' => 'anggota_utama', 'anggota_id' => $a->id, 'wilayah_id' => $a->wilayah_id,
        'uang_duka_nominal' => 1100000, 'biaya_non_anggota_nominal' => 0,
    ]));
}

function fa3Kategori(string $nama): KasKategori
{
    return KasKategori::where('nama', $nama)->firstOrFail();
}

// ---------- I-1 ----------

it('i1_kas_milik_kasus_tidak_bisa_diubah_di_menu_kas_tetapi_bisa_dihapus_admin', function () {
    $admin = fa3Masuk(Peran::AdminBendahara);
    $k = fa3KasusAnggota();
    setujuiBayarKasusUji($k);
    $kas = app(KasusBiayaService::class)->bayarUangDuka($k, Carbon::parse('2026-12-02'), AkunKas::Tunai);
    $biasa = app(KasService::class)->catatKeluar(Carbon::parse('2026-12-02'), 'Honor', 'x', 1000, AkunKas::Tunai);

    expect($admin->can('update', $kas))->toBeFalse()
        ->and($admin->can('delete', $kas))->toBeTrue()
        ->and($admin->can('update', $biasa))->toBeTrue();

    Livewire::test(ListKasTransaksi::class)->assertTableActionHidden('edit', $kas)->assertTableActionVisible('delete', $kas);
    $this->get(KasTransaksiResource::getUrl('edit', ['record' => $kas]))->assertForbidden();
});

it('i1_kategori_kasus_tidak_bisa_dicatat_manual_tanpa_kasus', function (string $nama, int $masuk, int $keluar) {
    $kas = app(KasService::class);
    $kat = fa3Kategori($nama);
    $k = fa3KasusAnggota();

    expect($kas->validasi($masuk, $keluar, $kat))->toContain('halaman kasus')
        ->and($kas->validasi($masuk, $keluar, $kat, kasusId: $k->id))->toBeNull()
        ->and(fn () => $kas->catat(['tanggal' => '2026-12-02', 'kas_kategori_id' => $kat->id, 'uraian' => 'x',
            'masuk' => $masuk, 'keluar' => $keluar, 'akun' => AkunKas::Tunai]))->toThrow(InvalidArgumentException::class);

    fa3Masuk(Peran::AdminBendahara);
    Livewire::test(CreateKasTransaksi::class)
        // Uang Duka sengaja tampil (dibayar lewat kasus yang dipilih); kategori kasus lain tetap tersembunyi.
        ->assertFormFieldExists('kas_kategori_id', fn ($f) => in_array($nama, $f->getOptions(), true) === ($nama === 'Uang Duka'))
        ->fillForm(['bukti' => buktiUji(), 'tanggal' => '2026-12-02', 'kas_kategori_id' => $kat->id, 'uraian' => 'x', 'akun' => 'tunai', 'masuk' => $masuk, 'keluar' => $keluar])
        ->call('create')
        ->assertHasFormErrors();
    expect(KasTransaksi::count())->toBe(0);
})->with([
    ['Uang Duka', 0, 1100000],
    ['Santunan Tidak Mampu', 0, 500000],
    ['Biaya Pemakaman Non-Anggota', 1500000, 0],
]);

it('i1_baris_kas_ubah_ke_kategori_kasus_ditolak', function () {
    fa3Masuk(Peran::AdminBendahara);
    $biasa = app(KasService::class)->catatKeluar(Carbon::parse('2026-12-02'), 'Honor', 'x', 1000, AkunKas::Tunai);

    Livewire::test(EditKasTransaksi::class, ['record' => $biasa->id])
        ->fillForm(['kas_kategori_id' => fa3Kategori('Uang Duka')->id])
        ->call('save')
        ->assertHasFormErrors();
    expect($biasa->fresh()->kategori->nama)->toBe('Honor');
});

it('i1_baris_uang_duka_hasil_impor_tetap_bisa_diubah', function () {
    fa3Masuk(Peran::AdminBendahara);
    $ud = fa3Kategori('Uang Duka');
    $baris = KasTransaksi::create(['tanggal' => '2020-05-01', 'kas_kategori_id' => $ud->id, 'uraian' => 'Santunan Bp X',
        'masuk' => 0, 'keluar' => 1000000, 'akun' => AkunKas::Lama, 'sumber' => '2020!12']);
    // Koreksi menaikkan nilai ke 1.100.000 → persetujuan harus senilai hasil koreksi.
    persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 1100000, $baris, 'ubah');

    Livewire::test(EditKasTransaksi::class, ['record' => $baris->id])
        ->assertFormFieldExists('kas_kategori_id', fn ($f) => in_array('Uang Duka', $f->getOptions(), true))
        ->fillForm(['tanggal' => '2020-05-03', 'keluar' => 1100000])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($baris->fresh()->tanggal->toDateString())->toBe('2020-05-03')
        ->and($baris->fresh()->keluar)->toBe(1100000);
});

it('i1_pulihkan_kas_uang_duka_ditolak_bila_kasus_sudah_punya_penggantinya', function () {
    $admin = fa3Masuk(Peran::AdminBendahara);
    $k = fa3KasusAnggota(['status_ekonomi' => 'tidak_mampu', 'santunan_nominal' => 500000]);
    $svc = app(KasusBiayaService::class);
    // Dua kali bayar uang duka dan santunan → dua persetujuan masing-masing.
    setujuiBayarKasusUji($k);
    setujuiBayarKasusUji($k);

    $lama = $svc->bayarUangDuka($k, today(), AkunKas::Tunai);
    $lama->delete();
    expect($admin->can('restore', $lama))->toBeTrue();

    $svc->bayarUangDuka($k->fresh(), today(), AkunKas::Tunai);
    expect($admin->can('restore', $lama->fresh()))->toBeFalse();

    $s = $svc->bayarSantunan($k->fresh(), today(), AkunKas::Tunai);
    $s->delete();
    expect($admin->can('restore', $s->fresh()))->toBeTrue();
    $svc->bayarSantunan($k->fresh(), today(), AkunKas::Tunai);
    expect($admin->can('restore', $s->fresh()))->toBeFalse();

    // Kas biasa tetap boleh dipulihkan.
    $biasa = app(KasService::class)->catatKeluar(today(), 'Honor', 'x', 1000, AkunKas::Tunai);
    $biasa->delete();
    expect($admin->can('restore', $biasa->fresh()))->toBeTrue();
});

// ---------- I-2 ----------

it('i2_pemakaian_milik_kasus_tidak_bisa_diubah_atau_dihapus', function () {
    $admin = fa3Masuk(Peran::AdminBendahara);
    $a = Aset::create(['nama' => 'Keranda', 'jumlah' => 3]);
    $k = Kasus::create(kasusDasarFase3());
    $p = PemakaianAset::create(['aset_id' => $a->id, 'jumlah' => 1, 'pemakai' => 'x', 'keperluan' => 'y', 'tanggal_mulai' => today()->toDateString(), 'kasus_id' => $k->id]);
    $bebas = PemakaianAset::create(['aset_id' => $a->id, 'jumlah' => 1, 'pemakai' => 'x', 'keperluan' => 'y', 'tanggal_mulai' => today()->toDateString()]);

    expect($admin->can('update', $p))->toBeFalse()->and($admin->can('delete', $p))->toBeFalse()
        ->and($admin->can('update', $bebas))->toBeTrue()->and($admin->can('delete', $bebas))->toBeTrue();

    Livewire::test(ListPemakaianAset::class)
        ->assertTableActionHidden('edit', $p)->assertTableActionHidden('delete', $p)
        ->assertTableActionVisible('edit', $bebas)->assertTableActionVisible('delete', $bebas);
});

it('i2_pengembalian_aset_tetap_jalan_bila_pemakaiannya_terhapus', function () {
    $a = Aset::create(['nama' => 'Keranda', 'jumlah' => 5]);
    $k = Kasus::create(kasusDasarFase3());
    $i = KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'aset', 'aset_id' => $a->id, 'tahap' => 'pengantaran', 'sumber' => 'gudang', 'jumlah_rencana' => 2]);
    app(KasusService::class)->berangkat($k);
    $i = $i->fresh();
    PemakaianAset::find($i->pemakaian_aset_id)->delete();

    app(KasusService::class)->catatPengembalianAset($i, 2, 0, 0);
    expect($i->fresh()->jumlah_baik)->toBe(2);
});

// ---------- I-3 ----------

it('i3_bahan_dikunci_sebelum_kasus_dibaca_saat_catat_bahan_terpakai', function () {
    $b = Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah']);
    app(StokService::class)->catat($b, JenisMutasi::Masuk, 5, now(), 'awal');
    $k = Kasus::create(kasusDasarFase3());
    $i = KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'bahan', 'bahan_id' => $b->id, 'tahap' => 'memandikan', 'sumber' => 'gudang', 'jumlah_rencana' => 3]);
    app(KasusService::class)->berangkat($k);

    DB::enableQueryLog();
    app(KasusService::class)->catatBahanTerpakai($i->fresh(), 2);
    $q = collect(DB::getQueryLog())->pluck('query')->values();
    DB::disableQueryLog();

    $bahan = $q->search(fn ($s) => preg_match('/from "bahan"/', $s));
    $kasus = $q->search(fn ($s) => preg_match('/from "kasus"/', $s));
    expect($bahan)->not->toBeFalse()->and($kasus)->not->toBeFalse()->and($bahan)->toBeLessThan($kasus)
        ->and($b->stok())->toBe(3)->and($i->fresh()->jumlah_terpakai)->toBe(2);
});

// ---------- I-4 ----------

it('i4_ubah_nominal_uang_duka_lewat_service', function () {
    $k = fa3KasusAnggota();
    $svc = app(KasusBiayaService::class);

    $svc->ubahUangDuka($k, 1250000);
    expect($k->fresh()->uang_duka_nominal)->toBe(1250000);

    expect(fn () => $svc->ubahUangDuka($k, 0))->toThrow(ValidationException::class);
    expect(fn () => $svc->ubahUangDuka(Kasus::create(kasusDasarFase3()), 100000))->toThrow(ValidationException::class);

    setujuiBayarKasusUji($k);
    $svc->bayarUangDuka($k->fresh(), today(), AkunKas::Tunai);
    expect(fn () => $svc->ubahUangDuka($k, 900000))->toThrow(LogicException::class);
    expect($k->fresh()->uang_duka_nominal)->toBe(1250000)
        ->and(KasTransaksi::where('kasus_id', $k->id)->value('keluar'))->toBe(1250000);
});

it('i4_aksi_ubah_nominal_uang_duka_hanya_untuk_admin_dan_sebelum_dibayar', function () {
    $k = fa3KasusAnggota();
    $bukan = Kasus::create(kasusDasarFase3());
    $rm = fn (Kasus $x) => Livewire::test(BiayaRelationManager::class, ['ownerRecord' => $x, 'pageClass' => ViewKasus::class]);

    fa3Masuk(Peran::Staff);
    $rm($k)->assertTableActionHidden('ubahUangDuka');
    fa3Masuk(Peran::Pimpinan);
    $rm($k)->assertTableActionHidden('ubahUangDuka');

    fa3Masuk(Peran::AdminBendahara);
    $rm($bukan)->assertTableActionHidden('ubahUangDuka');
    $rm($k)->assertTableActionVisible('ubahUangDuka')
        ->callTableAction('ubahUangDuka', data: ['uang_duka_nominal' => 1300000])
        ->assertHasNoTableActionErrors();
    expect($k->fresh()->uang_duka_nominal)->toBe(1300000);
    setujuiBayarKasusUji($k);

    $rm($k)->callTableAction('bayarUangDuka', data: ['bukti' => buktiUji(), 'tanggal' => '2026-12-02', 'akun' => 'tunai']);
    $rm($k->fresh())->assertTableActionHidden('ubahUangDuka');
    expect(KasTransaksi::where('kasus_id', $k->id)->value('keluar'))->toBe(1300000);
});

// ---------- I-5 ----------

it('i5_mutasi_keluar_milik_kasus_tidak_bisa_dihapus', function () {
    $admin = fa3Masuk(Peran::AdminBendahara);
    $b = Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah']);
    app(StokService::class)->catat($b, JenisMutasi::Masuk, 5, now(), 'awal');
    $k = Kasus::create(kasusDasarFase3());
    $m = app(StokService::class)->catat($b, JenisMutasi::Keluar, 2, now(), "Kasus {$k->nomor}", null, null, false, $k->id);
    $biasa = MutasiStok::where('kasus_id', null)->first();

    expect($admin->can('delete', $m))->toBeFalse()->and($admin->can('delete', $biasa))->toBeTrue();
    Livewire::test(ListMutasiStok::class)->assertTableActionHidden('delete', $m);

    expect(fn () => app(StokService::class)->hapus($m))->toThrow(ValidationException::class);
    expect(MutasiStok::find($m->id))->not->toBeNull()->and($b->stok())->toBe(3);
});

// ---------- T5 ----------

it('t5_pesan_kelebihan_bayar_memakai_rp', function () {
    $k = Kasus::create(kasusDasarFase3());
    try {
        app(KasusBiayaService::class)->terimaBiayaNonAnggota($k, 2000000, today(), AkunKas::Tunai);
        $this->fail('harus ditolak');
    } catch (ValidationException $e) {
        expect($e->errors()['jumlah'][0])->toContain('(Rp1.500.000)');
    }
});

// ---------- M-2 ----------

it('m2_gagal_tutup_setelah_item_tersimpan_memberi_tahu_item_sudah_tersimpan', function () {
    fa3Masuk(Peran::Staff);
    $a = Anggota::factory()->create(['tahun_gabung' => 2010]);
    $k = Kasus::create(kasusDasarFase3([
        'jenis_almarhum' => 'anggota_utama', 'anggota_id' => $a->id, 'wilayah_id' => $a->wilayah_id,
        'uang_duka_nominal' => 1100000, 'biaya_non_anggota_nominal' => 0,
    ]));
    Keluarga::create(['anggota_id' => $a->id, 'nama' => 'Anak', 'hubungan' => 'anak']); // butuh penerus -> tutup gagal
    $aset = Aset::create(['nama' => 'Keranda', 'jumlah' => 5]);
    $i = KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'aset', 'aset_id' => $aset->id, 'tahap' => 'pengantaran', 'sumber' => 'gudang', 'jumlah_rencana' => 1]);
    app(KasusService::class)->berangkat($k);

    Livewire::test(PenutupanKasus::class, ['record' => $k->getKey()])->call('tutup');

    expect($i->fresh()->jumlah_baik)->toBe(1);
    $body = collect(session('filament.notifications'))->pluck('body')->implode("\n");
    expect($body)->toContain('sudah tersimpan');
});

// ---------- M-3 ----------

it('m3_daftar_keluarga_menampilkan_status', function () {
    fa3Masuk(Peran::AdminBendahara);
    $a = Anggota::factory()->create();
    Keluarga::create(['anggota_id' => $a->id, 'nama' => 'Hidup', 'hubungan' => 'anak']);
    Keluarga::create(['anggota_id' => $a->id, 'nama' => 'Wafat', 'hubungan' => 'istri', 'status' => 'meninggal']);

    Livewire::test(KeluargaRelationManager::class, ['ownerRecord' => $a, 'pageClass' => EditAnggota::class])
        ->assertTableColumnExists('status')
        ->assertSee('Meninggal')->assertSee('Aktif');
});
