<?php

use App\Enums\JenisMutasi;
use App\Enums\StatusKasus;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\Kasus;
use App\Services\KasusService;
use App\Services\StokService;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\PengaturanSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed([PengaturanSeeder::class, KasKategoriSeeder::class]);
    $this->keranda = Aset::create(['nama' => 'Keranda', 'jumlah' => 2]);
    $this->ambulans = Aset::create(['nama' => 'Ambulans', 'jumlah' => 1, 'lacak_kondisi' => false]);
    $this->kafan = Bahan::create(['nama' => 'Kain kafan']);
    app(StokService::class)->catat($this->kafan, JenisMutasi::Masuk, 10, now());
});

function kasusBarang(array $barang, array $o = []): Kasus
{
    return app(KasusService::class)->buat($o + [
        'nama_almarhum' => 'Almarhum', 'jenis_kelamin' => 'L', 'tanggal_meninggal' => '2026-12-01', 'tanggal_lapor' => '2026-12-01',
        'pelapor_nama' => 'P', 'pelapor_kontak' => '0800', 'lokasi_wafat' => 'rumah', 'lokasi_pemandian' => 'rumah_duka',
        'makam_jenis' => 'tpu_rekanan', 'lokasi_makam' => 'TPU', 'barang' => $barang,
    ]);
}

it('kasus baru hanya menyimpan barang yang jumlahnya diisi; ambulans ikut otomatis bila dibutuhkan', function () {
    $k = kasusBarang(["aset:{$this->keranda->id}" => 1, "bahan:{$this->kafan->id}" => '3', 'bahan:999' => 0, "aset:{$this->ambulans->id}" => ''],
        ['butuh_ambulans' => true]);

    $items = $k->items()->orderBy('id')->get();
    expect($items->map(fn ($i) => [$i->namaBarang(), $i->jumlah, $i->sumber->value])->all())->toBe([
        ['Keranda', 1, 'gudang'], ['Kain kafan', 3, 'gudang'], ['Ambulans', 1, 'gudang'],
    ]);
});

it('berangkat saat status pengiriman: aset gudang tercatat di pemakaian; aset kurang menolak perubahan status', function () {
    $k = kasusBarang(["aset:{$this->keranda->id}" => 2]);
    app(KasusService::class)->ubahStatus($k, StatusKasus::Pengiriman);

    $i = $k->items()->sole();
    expect($i->pemakaian_aset_id)->not->toBeNull()
        ->and($i->pemakaianAset->kasus->is($k))->toBeTrue()
        ->and($this->keranda->fresh()->tersedia())->toBe(0)
        ->and(app(KasusService::class)->sudahBerangkat($k->fresh()))->toBeTrue();

    $k2 = kasusBarang(["aset:{$this->keranda->id}" => 1]);
    expect(fn () => app(KasusService::class)->ubahStatus($k2, StatusKasus::Dimakamkan))->toThrow(ValidationException::class, 'tidak mencukupi');
    expect($k2->fresh()->status)->toBe(StatusKasus::Dilaporkan);
});

it('penilaian penutupan: aset rusak/hilang (baik dihitung), bahan terpakai; tutup menunggu semua dinilai', function () {
    $k = kasusBarang(["aset:{$this->keranda->id}" => 2, "bahan:{$this->kafan->id}" => 4]);
    app(KasusService::class)->ubahStatus($k, StatusKasus::Dimakamkan);
    [$aset, $bahan] = $k->items()->orderBy('id')->get()->all();

    expect(fn () => app(KasusService::class)->tutup($k))->toThrow(ValidationException::class);

    app(KasusService::class)->catatPengembalianAset($aset, 1, 0);
    app(KasusService::class)->catatBahanTerpakai($bahan, 3);

    expect($aset->fresh()->jumlahBaik())->toBe(1)
        ->and($this->keranda->fresh()->jumlah_rusak)->toBe(1)
        ->and($this->keranda->fresh()->perbaikan()->count())->toBe(0) // perbaikan diajukan terpisah
        ->and($aset->fresh()->pemakaianAset->tanggal_kembali)->not->toBeNull()
        ->and($this->kafan->fresh()->stok())->toBe(7);

    app(KasusService::class)->tutup($k);
    expect($k->fresh()->status)->toBe(StatusKasus::Ditutup);
    expect(fn () => app(KasusService::class)->catatPengembalianAset($aset, 3, 0))->toThrow(LogicException::class);
});

it('rusak + hilang tidak boleh melebihi jumlah dibawa; pinjam luar hanya kembali baik', function () {
    $k = kasusBarang(["aset:{$this->keranda->id}" => 1]);
    $k->items()->sole()->update(['sumber' => 'pinjam_luar']);
    app(KasusService::class)->ubahStatus($k, StatusKasus::Dimakamkan);
    $i = $k->items()->sole();

    expect(fn () => app(KasusService::class)->catatPengembalianAset($i, 1, 1))->toThrow(ValidationException::class)
        ->and(fn () => app(KasusService::class)->catatPengembalianAset($i, 1, 0))->toThrow(ValidationException::class);
    app(KasusService::class)->catatPengembalianAset($i, 0, 0);
    expect($i->fresh()->jumlahBaik())->toBe(1)->and($this->keranda->fresh()->jumlah_rusak)->toBe(0);
});
