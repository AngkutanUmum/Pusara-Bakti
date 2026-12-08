<?php

use App\Enums\JenisMutasi;
use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Enums\StatusAnggota;
use App\Enums\StatusEkonomi;
use App\Enums\StatusKasus;
use App\Filament\Resources\KasusResource\Pages\PenutupanKasus;
use App\Filament\Resources\KasusResource\Pages\ViewKasus;
use App\Filament\Resources\KasusResource\RelationManagers\BiayaRelationManager;
use App\Filament\Resources\KasusResource\RelationManagers\ItemRelationManager;
use App\Models\Anggota;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\KasTransaksi;
use App\Models\Kasus;
use App\Models\KasusItem;
use App\Models\Keluarga;
use App\Models\PaketItem;
use App\Models\Tagihan;
use App\Models\User;
use App\Services\KasusService;
use App\Services\StokService;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\PengaturanSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([PengaturanSeeder::class, KasKategoriSeeder::class]);
});

function masukDetailSebagai(Peran $peran): User
{
    $u = User::factory()->create(['peran' => $peran]);
    test()->actingAs($u);

    return $u;
}

function kasusDetailUji(array $o = [], ?Anggota $a = null): Kasus
{
    $dasar = $a === null ? [] : [
        'jenis_almarhum' => 'anggota_utama', 'anggota_id' => $a->id, 'wilayah_id' => $a->wilayah_id,
        'uang_duka_nominal' => 1100000, 'biaya_non_anggota_nominal' => 0,
    ];

    return Kasus::create(kasusDasarFase3($o + $dasar));
}

function rmItem(Kasus $k)
{
    return Livewire::test(ItemRelationManager::class, ['ownerRecord' => $k, 'pageClass' => ViewKasus::class]);
}

function rmBiaya(Kasus $k)
{
    return Livewire::test(BiayaRelationManager::class, ['ownerRecord' => $k, 'pageClass' => ViewKasus::class]);
}

function itemDetailAset(Kasus $k, int $jumlah, int $rencana, string $sumber = 'gudang'): KasusItem
{
    $a = Aset::create(['nama' => 'Keranda '.uniqid(), 'jumlah' => $jumlah]);

    return KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'aset', 'aset_id' => $a->id, 'tahap' => 'pengantaran', 'sumber' => $sumber, 'jumlah_rencana' => $rencana]);
}

it('staff_bisa_menyiapkan_paket_dan_berangkat', function () {
    masukDetailSebagai(Peran::Staff);
    $a = Aset::create(['nama' => 'Keranda', 'jumlah' => 3]);
    PaketItem::create(['jenis' => 'aset', 'aset_id' => $a->id, 'tahap' => 'pengantaran', 'jumlah' => 1, 'aktif' => true]);
    $k = kasusDetailUji();

    rmItem($k)->assertTableActionVisible('siapkanPaket')->assertTableActionHidden('berangkat')
        ->callTableAction('siapkanPaket');
    expect($k->items()->count())->toBe(1);

    rmItem($k)->assertTableActionHidden('siapkanPaket')->assertTableActionVisible('berangkat')
        ->callTableAction('berangkat');
    expect($k->items()->first()->jumlah_dibawa)->toBe(1);

    $item = $k->items()->first();
    rmItem($k)->assertTableActionHidden('berangkat')->assertTableActionHidden('ubah', $item)->assertTableActionHidden('hapus', $item);
});

it('kekurangan_aset_ditampilkan_dan_bisa_dialihkan_ke_pinjam_luar', function () {
    masukDetailSebagai(Peran::Staff);
    $k = kasusDetailUji();
    $i = itemDetailAset($k, 1, 3);

    rmItem($k)->assertSee('Kekurangan')->assertSee('Keranda')
        ->assertTableActionVisible('pinjamLuar', $i)
        ->callTableAction('pinjamLuar', $i);
    expect($i->fresh()->sumber->value)->toBe('pinjam_luar');

    rmItem($k)->assertTableActionHidden('pinjamLuar', $i);

    $j = itemDetailAset($k, 1, 3);
    rmItem($k)->callTableAction('ubah', $j, ['jumlah_rencana' => 1, 'sumber' => 'gudang']);
    expect($j->fresh()->jumlah_rencana)->toBe(1);
});

it('tombol_bayar_uang_duka_hanya_untuk_admin', function () {
    $k = kasusDetailUji([], Anggota::factory()->create());

    masukDetailSebagai(Peran::Staff);
    rmBiaya($k)->assertTableActionHidden('bayarUangDuka');
    masukDetailSebagai(Peran::AdminBendahara);
    setujuiBayarKasusUji($k);
    rmBiaya($k)->assertTableActionVisible('bayarUangDuka')
        ->callTableAction('bayarUangDuka', data: ['bukti' => buktiUji(), 'tanggal' => '2026-12-02', 'akun' => 'bsi'])
        ->assertHasNoTableActionErrors();

    $kas = KasTransaksi::where('kasus_id', $k->id)->first();
    expect($kas->keluar)->toBe(1100000)->and($kas->akun->value)->toBe('bsi');
    rmBiaya($k)->assertTableActionHidden('bayarUangDuka');
});

it('tombol_bayar_santunan_hanya_untuk_admin_dan_kasus_tidak_mampu', function () {
    $biasa = kasusDetailUji([], Anggota::factory()->create());
    $tm = kasusDetailUji([], Anggota::factory()->create(['status_ekonomi' => StatusEkonomi::TidakMampu]));
    $tm->update(['status_ekonomi' => 'tidak_mampu', 'santunan_nominal' => 500000]);

    masukDetailSebagai(Peran::Staff);
    rmBiaya($tm)->assertTableActionHidden('bayarSantunan')->assertTableActionHidden('tetapkanSantunan');
    masukDetailSebagai(Peran::AdminBendahara);
    rmBiaya($biasa)->assertTableActionHidden('bayarSantunan');
    persetujuanDisetujuiUji(JenisPersetujuan::Santunan, 500000, $tm);
    rmBiaya($tm)->assertTableActionVisible('bayarSantunan')
        ->callTableAction('bayarSantunan', data: ['bukti' => buktiUji(), 'tanggal' => '2026-12-02', 'akun' => 'tunai']);
    expect($tm->santunanDibayar())->toBeTrue();
    rmBiaya($tm)->assertTableActionHidden('bayarSantunan');
});

it('staff_bisa_mencatat_biaya_lapangan', function () {
    masukDetailSebagai(Peran::Staff);
    $k = kasusDetailUji();

    rmBiaya($k)->assertTableActionVisible('biayaLapangan')
        ->callTableAction('biayaLapangan', data: ['bukti' => buktiUji(), 'kategori' => 'Ambulans', 'jumlah' => 250000, 'tanggal' => '2026-12-02', 'akun' => 'tunai', 'uraian' => 'Ambulans RS'])
        ->assertHasNoTableActionErrors();

    $kas = KasTransaksi::where('kasus_id', $k->id)->first();
    expect($kas->keluar)->toBe(250000)->and($kas->kategori->nama)->toBe('Ambulans');
    rmBiaya($k)->assertSee('Ambulans RS');
});

it('terima_pembayaran_hanya_untuk_bukan_anggota_dan_admin', function () {
    $bukan = kasusDetailUji();
    $anggota = kasusDetailUji([], Anggota::factory()->create());

    masukDetailSebagai(Peran::Staff);
    rmBiaya($bukan)->assertTableActionHidden('terimaPembayaran');
    masukDetailSebagai(Peran::AdminBendahara);
    rmBiaya($anggota)->assertTableActionHidden('terimaPembayaran');
    rmBiaya($bukan)->assertTableActionVisible('terimaPembayaran')
        ->callTableAction('terimaPembayaran', data: ['bukti' => buktiUji(), 'jumlah' => 1000000, 'tanggal' => '2026-12-02', 'akun' => 'tunai']);
    expect($bukan->biayaNonAnggotaTerbayar())->toBe(1000000);

    // melebihi sisa: galat jadi notifikasi, bukan 500
    rmBiaya($bukan)->callTableAction('terimaPembayaran', data: ['bukti' => buktiUji(), 'jumlah' => 600000, 'tanggal' => '2026-12-02', 'akun' => 'tunai'])
        ->assertNotified();
    expect($bukan->biayaNonAnggotaTerbayar())->toBe(1000000);
});

it('pimpinan_tidak_melihat_aksi_apa_pun', function () {
    $k = kasusDetailUji([], Anggota::factory()->create(['status_ekonomi' => StatusEkonomi::TidakMampu]));
    $k->update(['status_ekonomi' => 'tidak_mampu', 'santunan_nominal' => 500000]);
    $i = itemDetailAset($k, 1, 3);
    masukDetailSebagai(Peran::Pimpinan);

    $r = rmItem($k);
    foreach (['siapkanPaket', 'berangkat'] as $a) {
        $r->assertTableActionHidden($a);
    }
    foreach (['ubah', 'hapus', 'pinjamLuar'] as $a) {
        $r->assertTableActionHidden($a, $i);
    }
    $r = rmBiaya($k);
    foreach (['bayarUangDuka', 'bayarSantunan', 'tetapkanSantunan', 'terimaPembayaran', 'biayaLapangan'] as $a) {
        $r->assertTableActionHidden($a);
    }
    Livewire::test(ViewKasus::class, ['record' => $k->getKey()])->assertActionHidden('penutupan');
});

/** Kasus anggota utama yang sudah berangkat dengan satu aset dan satu bahan. */
function kasusSiapTutupDetail(?Anggota $a = null): array
{
    $a ??= Anggota::factory()->create(['tahun_gabung' => 2010]);
    $k = kasusDetailUji(['tanggal_meninggal' => '2026-12-01'], $a);
    $aset = Aset::create(['nama' => 'Keranda', 'jumlah' => 5]);
    $bahan = Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah', 'stok_minimum' => 10]);
    app(StokService::class)->catat($bahan, JenisMutasi::Masuk, 12, now(), 'awal');
    $ia = KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'aset', 'aset_id' => $aset->id, 'tahap' => 'pengantaran', 'sumber' => 'gudang', 'jumlah_rencana' => 2]);
    $ib = KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'bahan', 'bahan_id' => $bahan->id, 'tahap' => 'memandikan', 'sumber' => 'gudang', 'jumlah_rencana' => 4]);
    app(KasusService::class)->berangkat($k);

    return [$k, $a, $ia->fresh(), $ib->fresh(), $bahan];
}

it('tutup_menampilkan_pesan_prasyarat_yang_belum_terpenuhi', function () {
    masukDetailSebagai(Peran::Staff);
    [$k, $a] = kasusSiapTutupDetail();
    Keluarga::create(['anggota_id' => $a->id, 'nama' => 'Anak', 'hubungan' => 'anak']);

    // isian dikosongkan: tidak ada yang dicatat, keputusan tunggakan dan penerus kosong
    Livewire::test(PenutupanKasus::class, ['record' => $k->getKey()])
        ->set('data.aset', [])->set('data.bahan', [])
        ->call('tutup')
        ->assertNotified()
        ->assertSee('Pengembalian aset belum dicatat')
        ->assertSee('Jumlah bahan terpakai belum dikonfirmasi')
        ->assertSee('pilih penerus KK');
    expect($k->fresh()->status)->not->toBe(StatusKasus::Ditutup);
});

it('tutup_berhasil_menampilkan_bahan_menipis', function () {
    masukDetailSebagai(Peran::Staff);
    [$k, $a, $ia, $ib, $bahan] = kasusSiapTutupDetail();

    $t = Livewire::test(PenutupanKasus::class, ['record' => $k->getKey()]);
    // default: baik = jumlah_dibawa, terpakai = jumlah_dibawa
    $t->assertSet("data.aset.{$ia->id}.baik", 2)->assertSet("data.bahan.{$ib->id}.terpakai", 4)
        ->set('data.keputusan_tunggakan', 'tidak_ada')
        ->call('tutup')
        ->assertSee('Bahan menipis')->assertSee('Sabun');

    expect($k->fresh()->status)->toBe(StatusKasus::Ditutup)
        ->and($a->fresh()->status)->toBe(StatusAnggota::Meninggal)
        ->and($ia->fresh()->jumlah_baik)->toBe(2)
        ->and($ib->fresh()->jumlah_terpakai)->toBe(4);
});

it('penerus_wajib_dipilih_untuk_kepala_kk_dengan_keluarga_hidup', function () {
    masukDetailSebagai(Peran::Staff);
    [$k, $a] = kasusSiapTutupDetail();
    $anak = Keluarga::create(['anggota_id' => $a->id, 'nama' => 'Anak', 'hubungan' => 'anak']);

    $t = Livewire::test(PenutupanKasus::class, ['record' => $k->getKey()])
        ->assertSee('Penerus KK')
        ->set('data.keputusan_tunggakan', 'tidak_ada')
        ->call('tutup')->assertSee('pilih penerus KK');
    expect($k->fresh()->status)->not->toBe(StatusKasus::Ditutup);

    $t->set('data.penerus_id', $anak->id)->call('tutup');
    expect($k->fresh()->status)->toBe(StatusKasus::Ditutup);
});

it('penerus_tidak_ditawarkan_tanpa_keluarga_hidup_dan_link_penutupan_di_header', function () {
    masukDetailSebagai(Peran::Staff);
    [$k] = kasusSiapTutupDetail();

    Livewire::test(PenutupanKasus::class, ['record' => $k->getKey()])->assertDontSee('Penerus KK');
    Livewire::test(ViewKasus::class, ['record' => $k->getKey()])->assertActionVisible('penutupan');
});

it('ringkasan_biaya_dan_kekurangan_langsung_segar_setelah_aksi', function () {
    masukDetailSebagai(Peran::AdminBendahara);
    $k = kasusDetailUji([], Anggota::factory()->create());
    setujuiBayarKasusUji($k);
    $r = rmBiaya($k)->assertSee('Keluar Rp 0')
        ->callTableAction('bayarUangDuka', data: ['bukti' => buktiUji(), 'tanggal' => '2026-12-02', 'akun' => 'bsi']);
    $r->assertSee('Keluar Rp 1.100.000');

    $k2 = kasusDetailUji();
    $i = itemDetailAset($k2, 1, 3);
    $r = rmItem($k2)->assertSee('Kekurangan')->callTableAction('pinjamLuar', $i);
    $r->assertDontSee('Kekurangan');
});

it('tetapkan_santunan_bisa_dipanggil_admin_dan_hilang_setelah_dibayar', function () {
    masukDetailSebagai(Peran::AdminBendahara);
    $k = kasusDetailUji([], Anggota::factory()->create());
    $k->update(['status_ekonomi' => 'tidak_mampu']);

    rmBiaya($k)->callTableAction('tetapkanSantunan', data: ['santunan_nominal' => 400000]);
    expect($k->fresh()->santunan_nominal)->toBe(400000);
    persetujuanDisetujuiUji(JenisPersetujuan::Santunan, 400000, $k);
    rmBiaya($k)->callTableAction('bayarSantunan', data: ['bukti' => buktiUji(), 'tanggal' => '2026-12-02', 'akun' => 'tunai'])
        ->assertTableActionHidden('tetapkanSantunan');
});

it('tutup_menampilkan_galat_item_dan_prasyarat_lain_sekaligus', function () {
    masukDetailSebagai(Peran::Staff);
    [$k, $a, $ia, $ib] = kasusSiapTutupDetail();
    Keluarga::create(['anggota_id' => $a->id, 'nama' => 'Anak', 'hubungan' => 'anak']);

    Livewire::test(PenutupanKasus::class, ['record' => $k->getKey()])
        ->set("data.aset.{$ia->id}.baik", 1)
        ->call('tutup')
        ->assertSee('harus sama dengan jumlah dibawa')
        ->assertSee('pilih penerus KK');
    expect($k->fresh()->status)->not->toBe(StatusKasus::Ditutup)
        ->and($ib->fresh()->jumlah_terpakai)->toBe(4);
});

it('penutupan_kk_biasa_dengan_penerus_dan_tunggakan_hanya_menawarkan_dibebankan_penerus', function () {
    masukDetailSebagai(Peran::Staff);
    [$k, $a] = kasusSiapTutupDetail();
    Keluarga::create(['anggota_id' => $a->id, 'nama' => 'Anak', 'hubungan' => 'anak']);
    Tagihan::create(['anggota_id' => $a->id, 'tahun' => 2025, 'jumlah' => 125000]);

    $t = Livewire::test(PenutupanKasus::class, ['record' => $k->getKey()])
        ->assertSee('Keputusan tunggakan')
        ->assertSee('Dibebankan ke penerus')
        ->assertDontSee('Diputihkan (tidak mampu)')
        ->assertDontSee('Tetap tercatat belum lunas')
        ->assertSet('data.keputusan_tunggakan', 'dibebankan_penerus');
    expect(array_keys($t->instance()->opsiKeputusan()))->toBe(['dibebankan_penerus']);
});

it('penutupan_kk_tidak_mampu_menawarkan_pemutihan', function () {
    masukDetailSebagai(Peran::Staff);
    [$k, $a] = kasusSiapTutupDetail();
    $k->update(['status_ekonomi' => 'tidak_mampu']);
    Tagihan::create(['anggota_id' => $a->id, 'tahun' => 2025, 'jumlah' => 125000]);

    $t = Livewire::test(PenutupanKasus::class, ['record' => $k->getKey()])
        ->assertSee('Diputihkan (tidak mampu)')
        ->assertSee('Tetap tercatat belum lunas (diselesaikan manual)')
        ->assertDontSee('Dibebankan ke penerus');
    expect(array_keys($t->instance()->opsiKeputusan()))->toBe(['dicatat_manual', 'diputihkan']);

    $t->set('data.keputusan_tunggakan', 'diputihkan')->call('tutup');
    expect($k->fresh()->status)->toBe(StatusKasus::Ditutup)
        ->and(Tagihan::first()->lunas())->toBeTrue();
});

it('penutupan_kasus_keluarga_menampilkan_tunggakan_kk_tanpa_pilihan_keputusan', function () {
    masukDetailSebagai(Peran::Staff);
    $a = Anggota::factory()->create(['tahun_gabung' => 2010]);
    $istri = Keluarga::create(['anggota_id' => $a->id, 'nama' => 'Bu Siti', 'hubungan' => 'istri']);
    Tagihan::create(['anggota_id' => $a->id, 'tahun' => 2025, 'jumlah' => 125000]);
    $k = kasusDetailUji(['jenis_almarhum' => 'keluarga', 'keluarga_id' => $istri->id, 'status_ekonomi' => 'tidak_mampu'], $a);

    Livewire::test(PenutupanKasus::class, ['record' => $k->getKey()])
        ->assertSee('2025: sisa Rp 125.000')
        ->assertDontSee('Keputusan tunggakan')
        ->assertDontSee('Diputihkan (tidak mampu)')
        ->assertSet('data.keputusan_tunggakan', 'tidak_ada')
        ->call('tutup');
    expect($k->fresh()->status)->toBe(StatusKasus::Ditutup)
        ->and(Tagihan::first()->sisa())->toBe(125000);
});
