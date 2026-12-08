<?php

use App\Enums\JenisMutasi;
use App\Enums\KeputusanTunggakan;
use App\Enums\Peran;
use App\Enums\StatusAnggota;
use App\Enums\StatusEkonomi;
use App\Enums\StatusKasus;
use App\Enums\StatusKeluarga;
use App\Filament\Resources\TagihanResource\Pages\ListTagihan;
use App\Filament\Resources\WilayahResource;
use App\Models\Anggota;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\KasTransaksi;
use App\Models\Kasus;
use App\Models\KasusItem;
use App\Models\Keluarga;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\KasusService;
use App\Services\LaporanService;
use App\Services\StokService;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function svcTutup(): KasusService
{
    return app(KasusService::class);
}

function anggotaTutupUji(array $o = []): Anggota
{
    return Anggota::factory()->create($o + ['tahun_gabung' => 2010]);
}

function kasusTutupUji(?Anggota $a, string $jenis = 'anggota_utama', ?Keluarga $kel = null, array $o = []): Kasus
{
    $dasar = $a === null ? [] : [
        'jenis_almarhum' => $jenis,
        'anggota_id' => $a->id,
        'keluarga_id' => $kel?->id,
        'wilayah_id' => $a->wilayah_id,
        'uang_duka_nominal' => 1100000,
        'biaya_non_anggota_nominal' => 0,
    ];

    return Kasus::create(kasusDasarFase3($o + $dasar));
}

function keluargaTutupUji(Anggota $a, string $nama, array $o = []): Keluarga
{
    return Keluarga::create($o + ['anggota_id' => $a->id, 'nama' => $nama, 'hubungan' => 'anak']);
}

function tagihanTutupUji(Anggota $a, int $tahun, int $bayar = 0): Tagihan
{
    $t = Tagihan::create(['anggota_id' => $a->id, 'tahun' => $tahun, 'jumlah' => 125000]);
    if ($bayar > 0) {
        Pembayaran::create(['tagihan_id' => $t->id, 'tanggal' => "{$tahun}-03-01", 'iuran' => $bayar]);
    }

    return $t;
}

function galatTutup(callable $f): array
{
    try {
        $f();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    throw new RuntimeException('ValidationException tidak dilempar.');
}

it('tunggakan_menampilkan_tagihan_belum_lunas', function () {
    $a = anggotaTutupUji();
    tagihanTutupUji($a, 2025);
    tagihanTutupUji($a, 2023, 125000);
    tagihanTutupUji($a, 2024, 50000);
    $istri = keluargaTutupUji($a, 'Bu Siti', ['hubungan' => 'istri']);

    $t = svcTutup()->tunggakan(kasusTutupUji($a));
    expect($t['tagihan']->pluck('tahun')->all())->toBe([2024, 2025]);

    // Kasus keluarga: tunggakan tetap milik KK.
    $tk = svcTutup()->tunggakan(kasusTutupUji($a, 'keluarga', $istri));
    expect($tk['tagihan']->pluck('tahun')->all())->toBe([2024, 2025]);

    $tb = svcTutup()->tunggakan(kasusTutupUji(null));
    expect($tb['tagihan'])->toBeEmpty()->and($tb['berpotensi_hilang_hak'])->toBeFalse();
});

it('berpotensi_hilang_hak_bila_dua_tahun_sebelum_kematian_tidak_dibayar', function () {
    $a = anggotaTutupUji();
    tagihanTutupUji($a, 2024);
    tagihanTutupUji($a, 2025);

    // tanggal_meninggal 2026-12-01 -> T = 2026, cek 2025 dan 2024.
    expect(svcTutup()->tunggakan(kasusTutupUji($a))['berpotensi_hilang_hak'])->toBeTrue();
});

it('tidak_berpotensi_bila_salah_satu_tahun_ada_pembayaran', function () {
    $a = anggotaTutupUji();
    tagihanTutupUji($a, 2024, 10000);
    tagihanTutupUji($a, 2025);

    expect(svcTutup()->tunggakan(kasusTutupUji($a))['berpotensi_hilang_hak'])->toBeFalse();
});

it('tidak_berpotensi_bila_tagihan_salah_satu_tahun_tidak_ada', function () {
    $a = anggotaTutupUji();
    tagihanTutupUji($a, 2025);

    expect(svcTutup()->tunggakan(kasusTutupUji($a))['berpotensi_hilang_hak'])->toBeFalse();
});

it('tutup_anggota_utama_menutup_anggota_dan_mengisi_tanggal_meninggal', function () {
    $u = User::factory()->create();
    $this->actingAs($u);
    $a = anggotaTutupUji();
    $k = kasusTutupUji($a);

    $hasil = svcTutup()->tutup($k, KeputusanTunggakan::TidakAda, 'Tidak ada tunggakan');

    $a->refresh();
    $k->refresh();
    expect($a->status)->toBe(StatusAnggota::Meninggal)
        ->and($a->tanggal_meninggal->toDateString())->toBe('2026-12-01')
        ->and($hasil->id)->toBe($k->id)
        ->and($k->status)->toBe(StatusKasus::Ditutup)
        ->and($k->ditutup_pada)->not->toBeNull()
        ->and($k->keputusan_tunggakan)->toBe(KeputusanTunggakan::TidakAda)
        ->and($k->catatan_tunggakan)->toBe('Tidak ada tunggakan');

    $log = $k->statusLog()->where('status', StatusKasus::Ditutup->value)->get();
    expect($log)->toHaveCount(1)->and($log[0]->user_id)->toBe($u->id)->and($log[0]->catatan)->toBe('Tidak ada tunggakan');
});

it('tutup_keluarga_menutup_keluarga_saja_dan_anggota_tetap_aktif', function () {
    $a = anggotaTutupUji();
    $istri = keluargaTutupUji($a, 'Bu Siti', ['hubungan' => 'istri']);
    $anak = keluargaTutupUji($a, 'Andi');

    svcTutup()->tutup(kasusTutupUji($a, 'keluarga', $istri), KeputusanTunggakan::TidakAda);

    expect($istri->fresh()->status)->toBe(StatusKeluarga::Meninggal)
        ->and($istri->fresh()->tanggal_meninggal->toDateString())->toBe('2026-12-01')
        ->and($anak->fresh()->status)->toBe(StatusKeluarga::Aktif)
        ->and($a->fresh()->status)->toBe(StatusAnggota::Aktif)
        ->and($a->fresh()->tanggal_meninggal)->toBeNull()
        ->and(Anggota::count())->toBe(1);
});

it('tutup_bukan_anggota_tidak_menyentuh_data_anggota', function () {
    $a = anggotaTutupUji();
    keluargaTutupUji($a, 'Andi');
    $sebelum = $a->fresh()->updated_at;

    $k = svcTutup()->tutup(kasusTutupUji(null), KeputusanTunggakan::TidakAda);

    expect($k->fresh()->status)->toBe(StatusKasus::Ditutup)
        ->and($a->fresh()->status)->toBe(StatusAnggota::Aktif)
        ->and($a->fresh()->updated_at->equalTo($sebelum))->toBeTrue()
        ->and(Anggota::count())->toBe(1)
        ->and(Keluarga::first()->status)->toBe(StatusKeluarga::Aktif);
});

it('tutup_ditolak_bila_item_aset_belum_dikembalikan', function () {
    $tenda = Aset::create(['nama' => 'Tenda', 'jumlah' => 2]);
    $kursi = Aset::create(['nama' => 'Kursi', 'jumlah' => 50]);
    $k = kasusTutupUji(null);
    $gudang = KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'aset', 'aset_id' => $tenda->id, 'tahap' => 'pengantaran', 'sumber' => 'gudang', 'jumlah_rencana' => 1]);
    $luar = KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'aset', 'aset_id' => $kursi->id, 'tahap' => 'pengantaran', 'sumber' => 'pinjam_luar', 'jumlah_rencana' => 10]);
    KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'aset', 'aset_id' => $kursi->id, 'tahap' => 'pengantaran', 'sumber' => 'gudang', 'jumlah_rencana' => 0]);
    svcTutup()->berangkat($k);

    $e = galatTutup(fn () => svcTutup()->tutup($k, KeputusanTunggakan::TidakAda));
    expect($e)->toHaveKey('item_aset')->and($e['item_aset'][0])->toContain('Tenda')->toContain('Kursi')
        ->and($k->fresh()->status)->toBe(StatusKasus::Dilaporkan);

    svcTutup()->catatPengembalianAset($gudang, 1, 0, 0);
    $e = galatTutup(fn () => svcTutup()->tutup($k, KeputusanTunggakan::TidakAda));
    expect($e['item_aset'][0])->toContain('Kursi')->not->toContain('Tenda');

    // Item dengan jumlah_dibawa 0 tidak perlu dicatat.
    svcTutup()->catatPengembalianAset($luar, 10, 0, 0);
    expect(svcTutup()->tutup($k, KeputusanTunggakan::TidakAda)->fresh()->status)->toBe(StatusKasus::Ditutup);
});

it('tutup_ditolak_bila_bahan_belum_dikonfirmasi', function () {
    $b = Bahan::create(['nama' => 'Kapas', 'satuan' => 'bungkus']);
    app(StokService::class)->catat($b, JenisMutasi::Masuk, 5, now(), 'awal');
    $k = kasusTutupUji(null);
    $i = KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'bahan', 'bahan_id' => $b->id, 'tahap' => 'memandikan', 'sumber' => 'gudang', 'jumlah_rencana' => 2]);
    svcTutup()->berangkat($k);

    $e = galatTutup(fn () => svcTutup()->tutup($k, KeputusanTunggakan::TidakAda));
    expect($e)->toHaveKey('item_bahan')->and($e['item_bahan'][0])->toContain('Kapas')
        ->and($k->fresh()->status)->toBe(StatusKasus::Dilaporkan);

    svcTutup()->catatBahanTerpakai($i, 1);
    expect(svcTutup()->tutup($k, KeputusanTunggakan::TidakAda)->fresh()->status)->toBe(StatusKasus::Ditutup);
});

it('tutup_keputusan_tidak_ada_ditolak_bila_ada_tunggakan', function () {
    $a = anggotaTutupUji();
    tagihanTutupUji($a, 2025);
    $k = kasusTutupUji($a);

    $e = galatTutup(fn () => svcTutup()->tutup($k, KeputusanTunggakan::TidakAda));
    expect($e)->toHaveKey('keputusan_tunggakan')->and($a->fresh()->status)->toBe(StatusAnggota::Aktif)
        ->and($k->fresh()->status)->toBe(StatusKasus::Dilaporkan);
});

it('semua_prasyarat_yang_belum_terpenuhi_dilaporkan_sekaligus', function () {
    $a = anggotaTutupUji();
    keluargaTutupUji($a, 'Andi');
    tagihanTutupUji($a, 2025);
    $aset = Aset::create(['nama' => 'Tenda', 'jumlah' => 2]);
    $k = kasusTutupUji($a);
    KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'aset', 'aset_id' => $aset->id, 'tahap' => 'pengantaran', 'sumber' => 'gudang', 'jumlah_rencana' => 1]);
    svcTutup()->berangkat($k);

    $e = galatTutup(fn () => svcTutup()->tutup($k, KeputusanTunggakan::TidakAda));
    expect(array_keys($e))->toEqualCanonicalizing(['item_aset', 'keputusan_tunggakan', 'penerus']);
});

it('tutup_kepala_kk_dengan_keluarga_hidup_tanpa_penerus_ditolak', function () {
    $a = anggotaTutupUji();
    keluargaTutupUji($a, 'Andi');
    $k = kasusTutupUji($a);

    $e = galatTutup(fn () => svcTutup()->tutup($k, KeputusanTunggakan::TidakAda));
    expect($e)->toHaveKey('penerus')
        ->and($a->fresh()->status)->toBe(StatusAnggota::Aktif)
        ->and($k->fresh()->status)->toBe(StatusKasus::Dilaporkan);
});

it('tutup_penerus_bukan_keluarga_kk_itu_ditolak', function () {
    $a = anggotaTutupUji();
    keluargaTutupUji($a, 'Andi');
    $mati = keluargaTutupUji($a, 'Budi', ['status' => StatusKeluarga::Meninggal]);
    $lain = keluargaTutupUji(anggotaTutupUji(), 'Orang Lain');
    $k = kasusTutupUji($a);

    expect(galatTutup(fn () => svcTutup()->tutup($k, KeputusanTunggakan::TidakAda, null, $lain)))->toHaveKey('penerus');
    expect(galatTutup(fn () => svcTutup()->tutup($k, KeputusanTunggakan::TidakAda, null, $mati)))->toHaveKey('penerus');
    expect($a->fresh()->status)->toBe(StatusAnggota::Aktif)->and(Anggota::count())->toBe(2);
});

it('tutup_kepala_kk_tanpa_keluarga_hidup_tidak_butuh_penerus', function () {
    $a = anggotaTutupUji();
    $mati = keluargaTutupUji($a, 'Budi', ['status' => StatusKeluarga::Meninggal]);
    $hapus = keluargaTutupUji($a, 'Cici');
    $hapus->delete();
    $k = kasusTutupUji($a);

    // Penerus yang tidak diperlukan ditolak.
    expect(galatTutup(fn () => svcTutup()->tutup($k, KeputusanTunggakan::TidakAda, null, $mati)))->toHaveKey('penerus');

    svcTutup()->tutup($k, KeputusanTunggakan::TidakAda);
    expect($a->fresh()->status)->toBe(StatusAnggota::Meninggal)->and(Anggota::count())->toBe(1);
});

it('penerus_membuat_anggota_baru_dengan_pewaris_dari_id_dan_status_ekonomi_tersalin', function () {
    $a = anggotaTutupUji([
        'status_ekonomi' => StatusEkonomi::TidakMampu,
        'status_ekonomi_oleh' => 'Pak RT',
        'status_ekonomi_tanggal' => '2025-06-01',
        'tahun_gabung' => 2012,
    ]);
    $istri = keluargaTutupUji($a, 'Bu Siti', ['hubungan' => 'istri']);
    $k = kasusTutupUji($a);

    svcTutup()->tutup($k, KeputusanTunggakan::TidakAda, null, $istri);

    $baru = Anggota::where('pewaris_dari_id', $a->id)->sole();
    expect($baru->nama)->toBe('Bu Siti')
        ->and($baru->wilayah_id)->toBe($a->wilayah_id)
        ->and($baru->status)->toBe(StatusAnggota::Aktif)
        ->and($baru->status_ekonomi)->toBe(StatusEkonomi::TidakMampu)
        ->and($baru->status_ekonomi_oleh)->toBe('Pak RT')
        ->and($baru->status_ekonomi_tanggal->toDateString())->toBe('2025-06-01')
        ->and($baru->tahun_gabung)->toBe(2012)
        ->and($baru->nama_normal)->toBeNull()
        ->and(Keluarga::find($istri->id))->toBeNull()
        ->and(Keluarga::withTrashed()->find($istri->id)->trashed())->toBeTrue()
        ->and($a->fresh()->status)->toBe(StatusAnggota::Meninggal);
});

it('keluarga_hidup_lain_pindah_ke_anggota_baru', function () {
    $a = anggotaTutupUji();
    $istri = keluargaTutupUji($a, 'Bu Siti', ['hubungan' => 'istri']);
    $anak1 = keluargaTutupUji($a, 'Andi');
    $anak2 = keluargaTutupUji($a, 'Ani');
    $mati = keluargaTutupUji($a, 'Budi', ['status' => StatusKeluarga::Meninggal]);
    $hapus = keluargaTutupUji($a, 'Cici');
    $hapus->delete();

    svcTutup()->tutup(kasusTutupUji($a), KeputusanTunggakan::TidakAda, null, $istri);

    $baru = Anggota::where('pewaris_dari_id', $a->id)->sole();
    expect($anak1->fresh()->anggota_id)->toBe($baru->id)
        ->and($anak2->fresh()->anggota_id)->toBe($baru->id)
        ->and($mati->fresh()->anggota_id)->toBe($a->id)
        ->and(Keluarga::withTrashed()->find($hapus->id)->anggota_id)->toBe($a->id)
        ->and(Keluarga::withTrashed()->find($istri->id)->anggota_id)->toBe($a->id);
});

it('dibebankan_penerus_memindahkan_semua_tagihan_belum_lunas_lintas_tahun_dan_riwayat_lunas_tetap', function () {
    $tahun = today()->year;
    $a = anggotaTutupUji();
    $istri = keluargaTutupUji($a, 'Bu Siti', ['hubungan' => 'istri']);
    $lama = tagihanTutupUji($a, $tahun - 1);
    $lunasLama = tagihanTutupUji($a, $tahun - 2, 125000);
    $berjalan = tagihanTutupUji($a, $tahun, 25000);
    $k = kasusTutupUji($a);

    svcTutup()->tutup($k, KeputusanTunggakan::DibebankanPenerus, null, $istri);

    $baru = Anggota::where('pewaris_dari_id', $a->id)->sole();
    expect($berjalan->fresh()->anggota_id)->toBe($baru->id)
        ->and($berjalan->fresh()->terbayar())->toBe(25000)
        ->and($berjalan->fresh()->pembayaran()->sole()->tagihan_id)->toBe($berjalan->id)
        ->and($lama->fresh()->anggota_id)->toBe($baru->id)
        ->and($lama->fresh()->sisa())->toBe(125000)
        ->and($lunasLama->fresh()->anggota_id)->toBe($a->id)
        ->and($k->fresh()->keputusan_tunggakan)->toBe(KeputusanTunggakan::DibebankanPenerus);
});

it('tagihan_tahun_berjalan_yang_sudah_lunas_tetap_pada_anggota_lama', function () {
    $a = anggotaTutupUji();
    $istri = keluargaTutupUji($a, 'Bu Siti', ['hubungan' => 'istri']);
    $lunas = tagihanTutupUji($a, today()->year, 125000);

    svcTutup()->tutup(kasusTutupUji($a), KeputusanTunggakan::TidakAda, null, $istri);

    expect($lunas->fresh()->anggota_id)->toBe($a->id);
});

it('kegagalan_di_tengah_tutup_tidak_meninggalkan_efek_parsial', function () {
    $a = anggotaTutupUji();
    $istri = keluargaTutupUji($a, 'Bu Siti', ['hubungan' => 'istri']);
    $anak = keluargaTutupUji($a, 'Andi');
    $berjalan = tagihanTutupUji($a, today()->year);
    $k = kasusTutupUji($a);

    // Paksa kegagalan nyata saat kasus disimpan sebagai ditutup (setelah anggota ditutup dan penerus dibuat).
    Kasus::saving(function (Kasus $x) use ($a) {
        if ($x->status === StatusKasus::Ditutup) {
            expect(Anggota::find($a->id)->status)->toBe(StatusAnggota::Meninggal);
            throw new RuntimeException('gagal di tengah');
        }
    });

    expect(fn () => svcTutup()->tutup($k, KeputusanTunggakan::DibebankanPenerus, null, $istri))->toThrow(RuntimeException::class, 'gagal di tengah');

    expect($a->fresh()->status)->toBe(StatusAnggota::Aktif)
        ->and($a->fresh()->tanggal_meninggal)->toBeNull()
        ->and($k->fresh()->status)->toBe(StatusKasus::Dilaporkan)
        ->and($k->fresh()->ditutup_pada)->toBeNull()
        ->and($k->statusLog()->count())->toBe(0)
        ->and(Anggota::count())->toBe(1)
        ->and(Keluarga::find($istri->id))->not->toBeNull()
        ->and($anak->fresh()->anggota_id)->toBe($a->id)
        ->and($berjalan->fresh()->anggota_id)->toBe($a->id);
});

it('tutup_dua_kali_ditolak', function () {
    $k = kasusTutupUji(null);
    svcTutup()->tutup($k, KeputusanTunggakan::TidakAda);

    expect(fn () => svcTutup()->tutup($k, KeputusanTunggakan::TidakAda))->toThrow(LogicException::class);
    expect($k->statusLog()->where('status', StatusKasus::Ditutup->value)->count())->toBe(1);
});

it('scopeMenipis_mengembalikan_bahan_menipis_dan_habis', function () {
    $stok = app(StokService::class);
    $buat = function (string $nama, ?int $min, int $masuk) use ($stok) {
        $b = Bahan::create(['nama' => $nama, 'satuan' => 'buah', 'stok_minimum' => $min]);
        if ($masuk > 0) {
            $stok->catat($b, JenisMutasi::Masuk, $masuk, now(), 'awal');
        }

        return $b;
    };
    $buat('TanpaMinimum', null, 0);
    $buat('Aman', 5, 10);
    $buat('Batas', 5, 5);
    $buat('Habis', 5, 0);
    $keluar = $buat('Keluar', 5, 10);
    $stok->catat($keluar, JenisMutasi::Keluar, 7, now(), 'pakai');
    $terhapus = $buat('MasukTerhapus', 5, 3);
    $stok->catat($terhapus, JenisMutasi::Masuk, 10, now(), 'salah');
    $terhapus->mutasi()->latest('id')->first()->delete();

    $scope = Bahan::menipis()->orderBy('nama')->pluck('nama')->all();
    $php = Bahan::all()->filter(fn (Bahan $b) => in_array($b->status(), ['menipis', 'habis'], true))->sortBy('nama')->pluck('nama')->values()->all();

    expect($scope)->toBe(['Batas', 'Habis', 'Keluar', 'MasukTerhapus'])->and($scope)->toBe($php);
});

it('kk_dan_istri_meninggal_bersamaan_kedua_kasus_bisa_ditutup', function () {
    $a = anggotaTutupUji();
    $istri = keluargaTutupUji($a, 'Bu Siti', ['hubungan' => 'istri']);
    $anak = keluargaTutupUji($a, 'Andi');
    $kasusIstri = kasusTutupUji($a, 'keluarga', $istri);
    $kasusKk = kasusTutupUji($a);

    svcTutup()->tutup($kasusKk, KeputusanTunggakan::TidakAda, null, $anak);

    $baru = Anggota::where('pewaris_dari_id', $a->id)->sole();
    expect($baru->nama)->toBe('Andi')
        ->and($istri->fresh()->anggota_id)->toBe($a->id)
        ->and(Keluarga::withTrashed()->find($anak->id)->trashed())->toBeTrue();

    svcTutup()->tutup($kasusIstri, KeputusanTunggakan::TidakAda);

    expect($kasusKk->fresh()->status)->toBe(StatusKasus::Ditutup)
        ->and($kasusIstri->fresh()->status)->toBe(StatusKasus::Ditutup)
        ->and($istri->fresh()->status)->toBe(StatusKeluarga::Meninggal)
        ->and($istri->fresh()->tanggal_meninggal->toDateString())->toBe('2026-12-01')
        ->and($a->fresh()->status)->toBe(StatusAnggota::Meninggal);
});

it('keluarga_kasus_terbuka_tidak_bisa_jadi_penerus', function () {
    $a = anggotaTutupUji();
    $istri = keluargaTutupUji($a, 'Bu Siti', ['hubungan' => 'istri']);
    keluargaTutupUji($a, 'Andi');
    kasusTutupUji($a, 'keluarga', $istri);
    $kasusKk = kasusTutupUji($a);

    expect(galatTutup(fn () => svcTutup()->tutup($kasusKk, KeputusanTunggakan::TidakAda, null, $istri)))->toHaveKey('penerus');
    expect($a->fresh()->status)->toBe(StatusAnggota::Aktif)->and(Anggota::count())->toBe(1);
});

it('kk_yang_keluarga_hidupnya_hanya_berkasus_terbuka_tutup_tanpa_penerus', function () {
    $a = anggotaTutupUji();
    $istri = keluargaTutupUji($a, 'Bu Siti', ['hubungan' => 'istri']);
    kasusTutupUji($a, 'keluarga', $istri);
    $kasusKk = kasusTutupUji($a);

    svcTutup()->tutup($kasusKk, KeputusanTunggakan::TidakAda);

    expect($a->fresh()->status)->toBe(StatusAnggota::Meninggal)
        ->and(Anggota::count())->toBe(1)
        ->and($istri->fresh()->anggota_id)->toBe($a->id)
        ->and($istri->fresh()->status)->toBe(StatusKeluarga::Aktif);
});

// --- Aturan tunggakan saat penutupan ---

it('bukan_anggota_hanya_boleh_tidak_ada', function () {
    $k = kasusTutupUji(null, 'anggota_utama', null, ['status_ekonomi' => 'tidak_mampu']);
    foreach ([KeputusanTunggakan::DibebankanPenerus, KeputusanTunggakan::Diputihkan, KeputusanTunggakan::DicatatManual] as $kp) {
        expect(galatTutup(fn () => svcTutup()->tutup($k, $kp, 'catatan')))->toHaveKey('keputusan_tunggakan');
    }

    expect(svcTutup()->tutup($k, KeputusanTunggakan::TidakAda)->fresh()->status)->toBe(StatusKasus::Ditutup);
});

it('kasus_keluarga_ditutup_tidak_ada_walau_kk_menunggak_dan_tagihan_tidak_disentuh', function () {
    $a = anggotaTutupUji();
    $istri = keluargaTutupUji($a, 'Bu Siti', ['hubungan' => 'istri']);
    $t = tagihanTutupUji($a, 2025);
    $k = kasusTutupUji($a, 'keluarga', $istri, ['status_ekonomi' => 'tidak_mampu']);

    // Keputusan lain tidak berlaku untuk kasus keluarga.
    expect(galatTutup(fn () => svcTutup()->tutup($k, KeputusanTunggakan::Diputihkan)))->toHaveKey('keputusan_tunggakan');

    svcTutup()->tutup($k, KeputusanTunggakan::TidakAda);

    $t->refresh();
    expect($k->fresh()->status)->toBe(StatusKasus::Ditutup)
        ->and($t->anggota_id)->toBe($a->id)
        ->and($t->sisa())->toBe(125000)
        ->and($t->diputihkan_pada)->toBeNull();
});

it('diputihkan_ditolak_untuk_status_biasa', function () {
    $a = anggotaTutupUji();
    tagihanTutupUji($a, 2025);
    $k = kasusTutupUji($a);

    $e = galatTutup(fn () => svcTutup()->tutup($k, KeputusanTunggakan::Diputihkan, 'putihkan'));
    expect($e)->toHaveKey('keputusan_tunggakan')->and($e['keputusan_tunggakan'][0])->toContain('tidak mampu')
        ->and(Tagihan::first()->diputihkan_pada)->toBeNull();
});

it('diputihkan_untuk_tidak_mampu_melunasi_semua_tagihan_tanpa_kas_dan_tanpa_pindah_ke_penerus', function () {
    $a = anggotaTutupUji();
    $istri = keluargaTutupUji($a, 'Bu Siti', ['hubungan' => 'istri']);
    $t1 = tagihanTutupUji($a, 2024);
    $t2 = tagihanTutupUji($a, 2025, 50000);
    $lunas = tagihanTutupUji($a, 2023, 125000);
    $k = kasusTutupUji($a, 'anggota_utama', null, ['status_ekonomi' => 'tidak_mampu']);
    $kasSebelum = KasTransaksi::count();

    svcTutup()->tutup($k, KeputusanTunggakan::Diputihkan, 'Tidak mampu', $istri);

    $baru = Anggota::where('pewaris_dari_id', $a->id)->sole();
    foreach ([$t1, $t2] as $t) {
        $t->refresh();
        expect($t->sisa())->toBe(0)
            ->and($t->lunas())->toBeTrue()
            ->and($t->diputihkan_pada)->not->toBeNull()
            ->and($t->diputihkan_kasus_id)->toBe($k->id)
            ->and($t->anggota_id)->toBe($a->id);
    }
    expect($t2->terbayar())->toBe(50000)
        ->and($lunas->fresh()->diputihkan_pada)->toBeNull()
        ->and(Tagihan::where('anggota_id', $baru->id)->count())->toBe(0)
        ->and(KasTransaksi::count())->toBe($kasSebelum)
        ->and(svcTutup()->tunggakan($k->fresh())['tagihan'])->toBeEmpty()
        ->and($k->fresh()->keputusan_tunggakan)->toBe(KeputusanTunggakan::Diputihkan);
});

it('dicatat_manual_tanpa_penerus_wajib_catatan_dan_tagihan_tetap_belum_lunas', function () {
    $a = anggotaTutupUji();
    $t = tagihanTutupUji($a, 2025);
    $k = kasusTutupUji($a);

    expect(galatTutup(fn () => svcTutup()->tutup($k, KeputusanTunggakan::DicatatManual)))->toHaveKey('catatan_tunggakan');
    expect(galatTutup(fn () => svcTutup()->tutup($k, KeputusanTunggakan::DicatatManual, '   ')))->toHaveKey('catatan_tunggakan');
    expect(galatTutup(fn () => svcTutup()->tutup($k, KeputusanTunggakan::DibebankanPenerus)))->toHaveKey('keputusan_tunggakan');

    svcTutup()->tutup($k, KeputusanTunggakan::DicatatManual, 'Ditagih ke ahli waris di luar kota');

    $t->refresh();
    expect($k->fresh()->status)->toBe(StatusKasus::Ditutup)
        ->and($k->fresh()->catatan_tunggakan)->toBe('Ditagih ke ahli waris di luar kota')
        ->and($t->sisa())->toBe(125000)
        ->and($t->anggota_id)->toBe($a->id)
        ->and($t->diputihkan_pada)->toBeNull();
});

it('dicatat_manual_ditolak_bila_ada_penerus', function () {
    $a = anggotaTutupUji();
    $istri = keluargaTutupUji($a, 'Bu Siti', ['hubungan' => 'istri']);
    tagihanTutupUji($a, 2025);
    $k = kasusTutupUji($a);

    $e = galatTutup(fn () => svcTutup()->tutup($k, KeputusanTunggakan::DicatatManual, 'manual', $istri));
    expect($e)->toHaveKey('keputusan_tunggakan')->and($e)->not->toHaveKey('penerus')
        ->and($a->fresh()->status)->toBe(StatusAnggota::Aktif);
});

it('tanpa_tunggakan_kepala_kk_hanya_tidak_ada', function () {
    $a = anggotaTutupUji();
    $istri = keluargaTutupUji($a, 'Bu Siti', ['hubungan' => 'istri']);
    $k = kasusTutupUji($a, 'anggota_utama', null, ['status_ekonomi' => 'tidak_mampu']);

    expect(galatTutup(fn () => svcTutup()->tutup($k, KeputusanTunggakan::DibebankanPenerus, null, $istri)))->toHaveKey('keputusan_tunggakan');
    expect(galatTutup(fn () => svcTutup()->tutup($k, KeputusanTunggakan::Diputihkan, null, $istri)))->toHaveKey('keputusan_tunggakan');
});

it('opsi_keputusan_sesuai_aturan', function () {
    $a = anggotaTutupUji();
    $biasa = kasusTutupUji($a);
    $tm = kasusTutupUji($a, 'anggota_utama', null, ['status_ekonomi' => 'tidak_mampu']);
    $kel = kasusTutupUji($a, 'keluarga', keluargaTutupUji($a, 'X'), ['status_ekonomi' => 'tidak_mampu']);
    $v = fn (array $o) => array_map(fn (KeputusanTunggakan $x) => $x->value, $o);

    expect($v(svcTutup()->opsiKeputusan($biasa, false, true)))->toBe(['tidak_ada'])
        ->and($v(svcTutup()->opsiKeputusan($biasa, true, true)))->toBe(['dibebankan_penerus'])
        ->and($v(svcTutup()->opsiKeputusan($biasa, true, false)))->toBe(['dicatat_manual'])
        ->and($v(svcTutup()->opsiKeputusan($tm, true, true)))->toBe(['dibebankan_penerus', 'diputihkan'])
        ->and($v(svcTutup()->opsiKeputusan($tm, true, false)))->toBe(['dicatat_manual', 'diputihkan'])
        ->and($v(svcTutup()->opsiKeputusan($kel, true, false)))->toBe(['tidak_ada'])
        ->and(KeputusanTunggakan::DicatatManual->label())->toBe('Tetap tercatat belum lunas (diselesaikan manual)');
});

it('tagihan_diputihkan_dihitung_lunas_oleh_kepatuhan_dan_filter_tagihan', function () {
    $w = Wilayah::factory()->create();
    $a1 = Anggota::factory()->create(['wilayah_id' => $w->id, 'status' => 'meninggal']);
    $putih = Tagihan::create(['anggota_id' => $a1->id, 'tahun' => 2024, 'jumlah' => 125000, 'diputihkan_pada' => now()]);
    $a2 = Anggota::factory()->create(['wilayah_id' => $w->id]);
    $belum = Tagihan::create(['anggota_id' => $a2->id, 'tahun' => 2024, 'jumlah' => 125000]);

    $baris = app(LaporanService::class)->kepatuhan(2024)->firstWhere('wilayah', WilayahResource::labelWilayah($w));
    expect($baris['lunas'])->toBe(1)->and($baris['terdaftar'])->toBe(2);

    $this->actingAs(User::factory()->create(['peran' => Peran::Pimpinan]));
    Livewire::test(ListTagihan::class)
        ->assertSee('Diputihkan')
        ->filterTable('lunas')
        ->assertCanSeeTableRecords([$putih])->assertCanNotSeeTableRecords([$belum])
        ->resetTableFilters()
        ->filterTable('belum_lunas')
        ->assertCanSeeTableRecords([$belum])->assertCanNotSeeTableRecords([$putih]);
});
