<?php

use App\Enums\JenisMutasi;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\Kasus;
use App\Models\KasusItem;
use App\Models\PaketItem;
use App\Models\PemakaianAset;
use App\Services\KasusService;
use App\Services\PemakaianAsetService;
use App\Services\StokService;
use Illuminate\Validation\ValidationException;

function kasusPaketUji(array $o = []): Kasus
{
    return Kasus::create(kasusDasarFase3($o));
}

function paketUji(array $o = []): PaketItem
{
    return PaketItem::create($o + ['jenis' => 'bahan', 'tahap' => 'pengantaran', 'jumlah' => 1, 'aktif' => true]);
}

function svcPaket(): KasusService
{
    return app(KasusService::class);
}

it('siapkanPaket_laki_memakai_jumlah_laki_dan_perempuan_jumlah_perempuan', function () {
    $b = Bahan::create(['nama' => 'Kain Kafan', 'satuan' => 'meter']);
    paketUji(['bahan_id' => $b->id, 'tahap' => 'mengkafani', 'jumlah' => 5, 'jumlah_laki' => 7, 'jumlah_perempuan' => 9]);

    $l = kasusPaketUji(['jenis_kelamin' => 'L']);
    $p = kasusPaketUji(['jenis_kelamin' => 'P']);

    expect(svcPaket()->siapkanPaket($l))->toBe(1)
        ->and($l->items()->first()->jumlah_rencana)->toBe(7);
    svcPaket()->siapkanPaket($p);
    expect($p->items()->first()->jumlah_rencana)->toBe(9)
        ->and($p->items()->first()->sumber->value)->toBe('gudang');
});

it('tahap_memandikan_dilewati_bila_pb_memandikan_false', function () {
    $b = Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah']);
    paketUji(['bahan_id' => $b->id, 'tahap' => 'memandikan']);
    $k = kasusPaketUji(['pb_memandikan' => false]);

    expect(svcPaket()->siapkanPaket($k))->toBe(0);
});

it('tahap_mengkafani_dilewati_bila_pb_mengkafani_false', function () {
    $b = Bahan::create(['nama' => 'Kapas', 'satuan' => 'buah']);
    paketUji(['bahan_id' => $b->id, 'tahap' => 'mengkafani']);
    $k = kasusPaketUji(['pb_mengkafani' => false]);

    expect(svcPaket()->siapkanPaket($k))->toBe(0);
});

it('persiapan_area_dilewati_bila_pemandian_di_masjid', function () {
    $b = Bahan::create(['nama' => 'Terpal', 'satuan' => 'buah']);
    paketUji(['bahan_id' => $b->id, 'tahap' => 'persiapan_area']);

    expect(svcPaket()->siapkanPaket(kasusPaketUji(['lokasi_pemandian' => 'masjid'])))->toBe(0)
        ->and(svcPaket()->siapkanPaket(kasusPaketUji(['lokasi_pemandian' => 'rumah_duka'])))->toBe(1);
});

it('tandu_hanya_bila_butuh_tandu', function () {
    $b = Bahan::create(['nama' => 'Tandu', 'satuan' => 'buah']);
    paketUji(['bahan_id' => $b->id, 'tahap' => 'evakuasi']);

    expect(svcPaket()->siapkanPaket(kasusPaketUji(['butuh_tandu' => false])))->toBe(0)
        ->and(svcPaket()->siapkanPaket(kasusPaketUji(['butuh_tandu' => true])))->toBe(1);
});

it('siapkanPaket_dua_kali_ditolak', function () {
    $b = Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah']);
    paketUji(['bahan_id' => $b->id]);
    $k = kasusPaketUji();
    svcPaket()->siapkanPaket($k);

    expect(fn () => svcPaket()->siapkanPaket($k))->toThrow(LogicException::class);
});

it('ubahItem_dan_hapusItem_ditolak_setelah_berangkat', function () {
    $b = Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah']);
    paketUji(['bahan_id' => $b->id, 'jumlah' => 2]);
    $k = kasusPaketUji();
    svcPaket()->siapkanPaket($k);
    $i = $k->items()->first();

    $i = svcPaket()->ubahItem($i, ['jumlah_rencana' => 4, 'sumber' => 'pinjam_luar']);
    expect($i->jumlah_rencana)->toBe(4)->and($i->sumber->value)->toBe('pinjam_luar');
    expect(fn () => svcPaket()->ubahItem($i, ['jumlah_rencana' => -1]))->toThrow(ValidationException::class);

    svcPaket()->berangkat($k);
    $i = $i->fresh();
    expect(fn () => svcPaket()->ubahItem($i, ['jumlah_rencana' => 1]))->toThrow(LogicException::class)
        ->and(fn () => svcPaket()->hapusItem($i))->toThrow(LogicException::class);
});

it('hapusItem_menghapus_sebelum_berangkat', function () {
    $b = Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah']);
    paketUji(['bahan_id' => $b->id]);
    $k = kasusPaketUji();
    svcPaket()->siapkanPaket($k);
    svcPaket()->hapusItem($k->items()->first());

    expect($k->items()->count())->toBe(0);
});

it('periksaKetersediaan_melaporkan_kekurangan_aset_dan_bahan', function () {
    $a = Aset::create(['nama' => 'Keranda', 'jumlah' => 1]);
    $b = Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah']);
    app(StokService::class)->catat($b, JenisMutasi::Masuk, 2, now(), 'awal');
    $k = kasusPaketUji();
    $ia = KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'aset', 'aset_id' => $a->id, 'tahap' => 'pengantaran', 'sumber' => 'gudang', 'jumlah_rencana' => 2]);
    $ib = KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'bahan', 'bahan_id' => $b->id, 'tahap' => 'memandikan', 'sumber' => 'gudang', 'jumlah_rencana' => 5]);
    KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'aset', 'aset_id' => $a->id, 'tahap' => 'pengantaran', 'sumber' => 'pinjam_luar', 'jumlah_rencana' => 9]);

    $r = collect(svcPaket()->periksaKetersediaan($k));

    expect($r)->toHaveCount(2)
        ->and($r->firstWhere('item_id', $ia->id))->toBe(['item_id' => $ia->id, 'nama' => 'Keranda', 'jenis' => 'aset', 'butuh' => 2, 'tersedia' => 1])
        ->and($r->firstWhere('item_id', $ib->id)['tersedia'])->toBe(2);
});

function itemAsetUji(Kasus $k, Aset $a, int $n, string $sumber = 'gudang'): KasusItem
{
    return KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'aset', 'aset_id' => $a->id, 'tahap' => 'pengantaran', 'sumber' => $sumber, 'jumlah_rencana' => $n]);
}

it('berangkat_membuat_pemakaian_aset_dengan_kasus_id', function () {
    $a = Aset::create(['nama' => 'Keranda', 'jumlah' => 2]);
    $k = kasusPaketUji();
    $i = itemAsetUji($k, $a, 1);

    svcPaket()->berangkat($k);

    $p = PemakaianAset::first();
    expect($p->kasus_id)->toBe($k->id)->and($p->pemakai)->toBe($k->nomor)->and($p->keperluan)->toBe("Kasus {$k->nomor}")
        ->and($i->fresh()->pemakaian_aset_id)->toBe($p->id)->and($i->fresh()->jumlah_dibawa)->toBe(1);
});

it('berangkat_tidak_mengubah_stok_bahan', function () {
    $b = Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah']);
    app(StokService::class)->catat($b, JenisMutasi::Masuk, 10, now(), 'awal');
    $k = kasusPaketUji();
    $i = KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'bahan', 'bahan_id' => $b->id, 'tahap' => 'memandikan', 'sumber' => 'gudang', 'jumlah_rencana' => 4]);

    svcPaket()->berangkat($k);

    expect($b->stok())->toBe(10)->and($i->fresh()->jumlah_dibawa)->toBe(4)->and($b->stokTersedia())->toBe(6);
});

it('stokTersedia_mengurangi_jumlah_dibawa_kasus_belum_ditutup', function () {
    $b = Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah']);
    app(StokService::class)->catat($b, JenisMutasi::Masuk, 10, now(), 'awal');
    $buka = kasusPaketUji();
    $tutup = kasusPaketUji(['status' => 'ditutup']);
    $hapus = kasusPaketUji();
    foreach ([[$buka, 3], [$tutup, 5], [$hapus, 2]] as [$k, $n]) {
        KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'bahan', 'bahan_id' => $b->id, 'tahap' => 'memandikan', 'sumber' => 'gudang', 'jumlah_rencana' => $n, 'jumlah_dibawa' => $n]);
    }
    $hapus->delete();

    expect($b->stokTersedia())->toBe(7);
});

it('berangkat_menolak_bila_aset_gudang_kurang_dan_tidak_menulis_apa_pun', function () {
    $ok = Aset::create(['nama' => 'Kursi', 'jumlah' => 10]);
    $kurang = Aset::create(['nama' => 'Keranda', 'jumlah' => 1]);
    $b = Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah']);
    $k = kasusPaketUji();
    $i1 = itemAsetUji($k, $ok, 3);
    itemAsetUji($k, $kurang, 2);
    $ib = KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'bahan', 'bahan_id' => $b->id, 'tahap' => 'memandikan', 'sumber' => 'gudang', 'jumlah_rencana' => 1]);

    try {
        svcPaket()->berangkat($k);
        $this->fail('harus ditolak');
    } catch (ValidationException $e) {
        $pesan = implode(' ', collect($e->errors())->flatten()->all());
        expect($pesan)->toContain('Keranda')->toContain('2')->toContain('1')->toContain('pinjam_luar');
    }

    expect(PemakaianAset::count())->toBe(0)->and($i1->fresh()->jumlah_dibawa)->toBe(0)->and($ib->fresh()->jumlah_dibawa)->toBe(0);
});

it('berangkat_menjumlahkan_item_dengan_aset_sama', function () {
    $a = Aset::create(['nama' => 'Keranda', 'jumlah' => 1]);
    $k = kasusPaketUji();
    itemAsetUji($k, $a, 1);
    itemAsetUji($k, $a, 1);

    expect(fn () => svcPaket()->berangkat($k))->toThrow(ValidationException::class);
    expect(PemakaianAset::count())->toBe(0);
});

it('berangkat_pinjam_luar_tidak_membuat_pemakaian', function () {
    $a = Aset::create(['nama' => 'Keranda', 'jumlah' => 1]);
    $k = kasusPaketUji();
    $i = itemAsetUji($k, $a, 3, 'pinjam_luar');

    svcPaket()->berangkat($k);

    expect(PemakaianAset::count())->toBe(0)->and($i->fresh()->jumlah_dibawa)->toBe(3)->and($i->fresh()->pemakaian_aset_id)->toBeNull();
});

it('kematian_ganda_keranda_tunggal_kasus_kedua_harus_pinjam_luar', function () {
    $a = Aset::create(['nama' => 'Keranda', 'jumlah' => 1]);
    $k1 = kasusPaketUji();
    $k2 = kasusPaketUji();
    $i2 = itemAsetUji($k2, $a, 1);
    itemAsetUji($k1, $a, 1);

    svcPaket()->berangkat($k1);
    expect(fn () => svcPaket()->berangkat($k2))->toThrow(ValidationException::class);

    svcPaket()->ubahItem($i2, ['sumber' => 'pinjam_luar']);
    svcPaket()->berangkat($k2);

    expect(PemakaianAset::count())->toBe(1)->and($i2->fresh()->jumlah_dibawa)->toBe(1);
});

it('berangkat_dua_kali_ditolak', function () {
    $a = Aset::create(['nama' => 'Keranda', 'jumlah' => 5]);
    $k = kasusPaketUji();
    itemAsetUji($k, $a, 1);
    svcPaket()->berangkat($k);

    expect(fn () => svcPaket()->berangkat($k))->toThrow(LogicException::class);
    expect(PemakaianAset::count())->toBe(1);
});

it('berangkat_tanpa_item_atau_kasus_ditutup_ditolak', function () {
    expect(fn () => svcPaket()->berangkat(kasusPaketUji()))->toThrow(ValidationException::class);

    $a = Aset::create(['nama' => 'Keranda', 'jumlah' => 5]);
    $k = kasusPaketUji(['status' => 'ditutup']);
    itemAsetUji($k, $a, 1);
    expect(fn () => svcPaket()->berangkat($k))->toThrow(LogicException::class);
});

it('parameter_kasusId_tersimpan_di_pemakaian_dan_mutasi', function () {
    $k = kasusPaketUji();
    $a = Aset::create(['nama' => 'Kursi', 'jumlah' => 5]);
    $b = Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah']);

    $p = app(PemakaianAsetService::class)->catat($a, 1, 'x', 'y', now(), null, $k->id);
    $m = app(StokService::class)->catat($b, JenisMutasi::Masuk, 3, now(), 'z', null, null, false, $k->id);

    expect($p->fresh()->kasus_id)->toBe($k->id)->and($m->fresh()->kasus_id)->toBe($k->id);
});

it('berangkat_menolak_bila_total_rencana_nol_dan_sudahBerangkat_publik', function () {
    $a = Aset::create(['nama' => 'Keranda', 'jumlah' => 5]);
    $k = kasusPaketUji();
    $i = itemAsetUji($k, $a, 0);

    expect(fn () => svcPaket()->berangkat($k))->toThrow(ValidationException::class)
        ->and(svcPaket()->sudahBerangkat($k))->toBeFalse();

    svcPaket()->ubahItem($i, ['jumlah_rencana' => 1]);
    svcPaket()->berangkat($k);
    expect(svcPaket()->sudahBerangkat($k))->toBeTrue();
});

it('stokTersedia_abaikan_pinjam_luar_dan_item_terhapus', function () {
    $b = Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah']);
    app(StokService::class)->catat($b, JenisMutasi::Masuk, 10, now(), 'awal');
    $k = kasusPaketUji();
    foreach ([['pinjam_luar', 4], ['gudang', 2], ['gudang', 3]] as $n => [$sumber, $j]) {
        $it = KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'bahan', 'bahan_id' => $b->id, 'tahap' => 'memandikan', 'sumber' => $sumber, 'jumlah_rencana' => $j, 'jumlah_dibawa' => $j]);
        if ($n === 2) {
            $it->delete();
        }
    }

    expect($b->stokTersedia())->toBe(8);
});

it('ubahItem_menolak_jumlah_bukan_bilangan_bulat', function () {
    $b = Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah']);
    $k = kasusPaketUji();
    $i = KasusItem::create(['kasus_id' => $k->id, 'jenis' => 'bahan', 'bahan_id' => $b->id, 'tahap' => 'memandikan', 'sumber' => 'gudang', 'jumlah_rencana' => 1]);

    expect(fn () => svcPaket()->ubahItem($i, ['jumlah_rencana' => '1.5']))->toThrow(ValidationException::class);
});
