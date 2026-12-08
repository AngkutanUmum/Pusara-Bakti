<?php

use App\Enums\JenisMutasi;
use App\Enums\StatusPerbaikan;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\Kasus;
use App\Models\KasusItem;
use App\Models\MutasiStok;
use App\Models\Perbaikan;
use App\Services\KasusService;
use App\Services\StokService;
use Illuminate\Validation\ValidationException;

function itemBerangkatUji(array $aset = [], int $dibawa = 2, string $sumber = 'gudang'): array
{
    $a = Aset::create($aset + ['nama' => 'Keranda', 'jumlah' => 5]);
    $k = Kasus::create(kasusDasarFase3());
    $i = KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'aset', 'aset_id' => $a->id, 'tahap' => 'pengantaran', 'sumber' => $sumber, 'jumlah_rencana' => $dibawa]);
    app(KasusService::class)->berangkat($k);

    return [$k, $a, $i->fresh()];
}

function itemBahanBerangkatUji(int $stok, int $dibawa): array
{
    $b = Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah']);
    if ($stok > 0) {
        app(StokService::class)->catat($b, JenisMutasi::Masuk, $stok, now(), 'awal');
    }
    $k = Kasus::create(kasusDasarFase3());
    $i = KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'bahan', 'bahan_id' => $b->id, 'tahap' => 'memandikan', 'sumber' => 'gudang', 'jumlah_rencana' => $dibawa]);
    app(KasusService::class)->berangkat($k);

    return [$k, $b, $i->fresh()];
}

it('semua_kembali_baik_menutup_pemakaian_dengan_tanggal_kembali', function () {
    [, $a, $i] = itemBerangkatUji();
    app(KasusService::class)->catatPengembalianAset($i, 2, 0, 0);

    expect($i->fresh()->jumlah_baik)->toBe(2)->and($i->fresh()->jumlah_rusak)->toBe(0)->and($i->fresh()->jumlah_hilang)->toBe(0)
        ->and($i->pemakaianAset->fresh()->tanggal_kembali->toDateString())->toBe(today()->toDateString())
        ->and($a->fresh()->jumlah)->toBe(5);
});

it('jumlah_tidak_sama_dengan_dibawa_ditolak', function () {
    [, , $i] = itemBerangkatUji();
    expect(fn () => app(KasusService::class)->catatPengembalianAset($i, 1, 0, 0))->toThrow(ValidationException::class);
    expect($i->fresh()->jumlah_baik)->toBeNull()->and($i->pemakaianAset->fresh()->tanggal_kembali)->toBeNull();
});

it('rusak_menambah_jumlah_rusak_dan_membuat_perbaikan_direncanakan', function () {
    [$k, $a, $i] = itemBerangkatUji();
    app(KasusService::class)->catatPengembalianAset($i, 1, 1, 0);

    $p = Perbaikan::first();
    expect($a->fresh()->jumlah_rusak)->toBe(1)
        ->and($p->aset_id)->toBe($a->id)->and($p->uraian)->toBe("Rusak saat kasus {$k->nomor}")
        ->and($p->jumlah_unit)->toBe(1)->and($p->status)->toBe(StatusPerbaikan::Direncanakan)
        ->and($p->tanggal->toDateString())->toBe(today()->toDateString());
});

it('hilang_mengurangi_jumlah_aset', function () {
    [, $a, $i] = itemBerangkatUji();
    app(KasusService::class)->catatPengembalianAset($i, 1, 0, 1);

    expect($a->fresh()->jumlah)->toBe(4)->and($i->fresh()->jumlah_hilang)->toBe(1)
        ->and(Perbaikan::count())->toBe(0);
});

it('pinjam_luar_hanya_menerima_baik_dan_tidak_mengubah_aset', function () {
    [, $a, $i] = itemBerangkatUji([], 2, 'pinjam_luar');
    // pinjam_luar tidak membuat pemakaian; jumlah_dibawa tetap diisi saat berangkat.
    expect(fn () => app(KasusService::class)->catatPengembalianAset($i, 1, 1, 0))->toThrow(ValidationException::class);
    expect(fn () => app(KasusService::class)->catatPengembalianAset($i, 1, 0, 1))->toThrow(ValidationException::class);

    app(KasusService::class)->catatPengembalianAset($i, 2, 0, 0);
    expect($i->fresh()->jumlah_baik)->toBe(2)->and($a->fresh()->jumlah)->toBe(5)->and($a->fresh()->jumlah_rusak)->toBe(0)
        ->and(Perbaikan::count())->toBe(0);
});

it('aset_tanpa_lacak_kondisi_menolak_rusak', function () {
    [, $a, $i] = itemBerangkatUji(['nama' => 'Ambulans', 'jumlah' => 2, 'lacak_kondisi' => false], 1);
    expect(fn () => app(KasusService::class)->catatPengembalianAset($i, 0, 1, 0))->toThrow(ValidationException::class);
    expect(Perbaikan::count())->toBe(0)->and($i->fresh()->jumlah_baik)->toBeNull();
});

it('pengembalian_dua_kali_ditolak', function () {
    [, $a, $i] = itemBerangkatUji();
    app(KasusService::class)->catatPengembalianAset($i, 1, 0, 1);
    expect(fn () => app(KasusService::class)->catatPengembalianAset($i, 1, 0, 1))->toThrow(LogicException::class);
    expect($a->fresh()->jumlah)->toBe(4);
});

it('pengembalian_ditolak_sebelum_berangkat_dan_untuk_item_bahan', function () {
    $a = Aset::create(['nama' => 'Keranda', 'jumlah' => 5]);
    $k = Kasus::create(kasusDasarFase3());
    $i = KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'aset', 'aset_id' => $a->id, 'tahap' => 'pengantaran', 'sumber' => 'gudang', 'jumlah_rencana' => 1]);
    expect(fn () => app(KasusService::class)->catatPengembalianAset($i, 0, 0, 0))->toThrow(LogicException::class);

    [, , $ib] = itemBahanBerangkatUji(5, 2);
    expect(fn () => app(KasusService::class)->catatPengembalianAset($ib, 2, 0, 0))->toThrow(LogicException::class);
});

it('hilang_menjepit_jumlah_rusak_ke_jumlah_aset', function () {
    [, $a, $i] = itemBerangkatUji(['jumlah' => 2, 'jumlah_rusak' => 1], 1);
    app(KasusService::class)->catatPengembalianAset($i, 0, 0, 1);

    expect($a->fresh()->jumlah)->toBe(1)->and($a->fresh()->jumlah_rusak)->toBe(1);
});

it('terpakai_mengurangi_stok_dan_menyimpan_kasus_id', function () {
    [$k, $b, $i] = itemBahanBerangkatUji(10, 4);
    app(KasusService::class)->catatBahanTerpakai($i, 3);

    $m = MutasiStok::where('jenis', JenisMutasi::Keluar->value)->first();
    expect($b->stok())->toBe(7)->and($m->kasus_id)->toBe($k->id)->and($m->keterangan)->toBe("Kasus {$k->nomor}")
        ->and($i->fresh()->jumlah_terpakai)->toBe(3);
});

it('terpakai_nol_tidak_membuat_mutasi', function () {
    [, $b, $i] = itemBahanBerangkatUji(10, 4);
    app(KasusService::class)->catatBahanTerpakai($i, 0);

    expect(MutasiStok::where('jenis', JenisMutasi::Keluar->value)->count())->toBe(0)->and($b->stok())->toBe(10)
        ->and($i->fresh()->jumlah_terpakai)->toBe(0);
});

it('terpakai_lebih_dari_dibawa_ditolak', function () {
    [, $b, $i] = itemBahanBerangkatUji(10, 4);
    expect(fn () => app(KasusService::class)->catatBahanTerpakai($i, 5))->toThrow(ValidationException::class);
    expect(fn () => app(KasusService::class)->catatBahanTerpakai($i, -1))->toThrow(ValidationException::class);
    expect($b->stok())->toBe(10);
});

it('terpakai_melebihi_stok_sistem_ditolak_dengan_pesan_koreksi_stok_dan_stok_tetap', function () {
    [, $b, $i] = itemBahanBerangkatUji(2, 4);
    try {
        app(KasusService::class)->catatBahanTerpakai($i, 3);
        $this->fail('Seharusnya ditolak.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('jumlah_terpakai')
            ->and($e->errors()['jumlah_terpakai'][0])->toContain('koreksi stok dulu')->toContain('hanya 2');
    }
    expect($b->stok())->toBe(2)->and($i->fresh()->jumlah_terpakai)->toBeNull();
});

it('sisa_utuh_tidak_mengurangi_stok', function () {
    [, $b, $i] = itemBahanBerangkatUji(10, 5);
    app(KasusService::class)->catatBahanTerpakai($i, 2);

    expect($b->stok())->toBe(8);
});

it('terpakai_dua_kali_ditolak', function () {
    [, $b, $i] = itemBahanBerangkatUji(10, 5);
    app(KasusService::class)->catatBahanTerpakai($i, 2);
    expect(fn () => app(KasusService::class)->catatBahanTerpakai($i, 2))->toThrow(LogicException::class);
    expect($b->stok())->toBe(8);
});

it('hilang_dan_rusak_menandai_audit_aset_dengan_nomor_kasus', function () {
    [$k, $a, $i] = itemBerangkatUji();
    app(KasusService::class)->catatPengembalianAset($i, 0, 1, 1);

    $tags = $a->audits()->latest('id')->first()->tags;
    expect($tags)->toContain($k->nomor);
});

it('pemakaian_yang_sudah_dikembalikan_manual_tidak_memblokir_pengembalian', function () {
    [, $a, $i] = itemBerangkatUji();
    $i->pemakaianAset->update(['tanggal_kembali' => today()->toDateString()]);

    app(KasusService::class)->catatPengembalianAset($i, 1, 0, 1);

    expect($i->fresh()->jumlah_hilang)->toBe(1)->and($a->fresh()->jumlah)->toBe(4);
});

it('item_dibawa_nol_dilewati_tanpa_menyentuh_aset', function () {
    $a = Aset::create(['nama' => 'Keranda', 'jumlah' => 5]);
    $k = Kasus::create(kasusDasarFase3());
    $nol = KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'aset', 'aset_id' => $a->id, 'tahap' => 'pengantaran', 'sumber' => 'gudang', 'jumlah_rencana' => 0]);
    KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'aset', 'aset_id' => $a->id, 'tahap' => 'pengantaran', 'sumber' => 'gudang', 'jumlah_rencana' => 1]);
    app(KasusService::class)->berangkat($k);

    app(KasusService::class)->catatPengembalianAset($nol->fresh(), 0, 0, 0);

    expect($nol->fresh()->jumlah_baik)->toBe(0)->and($a->fresh()->jumlah)->toBe(5)->and(Perbaikan::count())->toBe(0);
});
