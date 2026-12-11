<?php

use App\Models\Anggota;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Tagihan;
use App\Models\TarifIuran;

beforeEach(function () {
    TarifIuran::updateOrCreate(['tahun' => 2024], ['nominal' => 125000, 'infaq_yayasan' => 6000]);
    $this->t = Tagihan::factory()->create(['tahun' => 2024]);
    $this->iuran = KasKategori::firstOrCreate(['nama' => 'Iuran']);
});

it('nominal tagihan mengikuti tarif tahun itu, juga setelah tarif diubah', function () {
    expect($this->t->nominal())->toBe(125000)
        ->and($this->t->tarif->infaqPb())->toBe(119000);

    TarifIuran::where('tahun', 2024)->update(['nominal' => 150000]);

    expect($this->t->fresh()->nominal())->toBe(150000)->and($this->t->fresh()->sisa())->toBe(150000);
});

it('terbayar adalah jumlah kas masuk bertagihan ini, baris terhapus tidak dihitung', function () {
    $baris = fn (int $n) => KasTransaksi::create(['tanggal' => '2024-03-01', 'kas_kategori_id' => $this->iuran->id, 'uraian' => 'x',
        'masuk' => $n, 'keluar' => 0, 'akun' => 'tunai', 'tagihan_id' => $this->t->id]);
    $baris(100000);
    $baris(25000)->delete();

    expect($this->t->terbayar())->toBe(100000)
        ->and($this->t->sisa())->toBe(25000)
        ->and($this->t->lunas())->toBeFalse()
        ->and(Tagihan::denganTerbayar()->find($this->t->id)->terbayar())->toBe(100000);

    $baris(25000);
    expect($this->t->fresh()->lunas())->toBeTrue();
});

it('tagihan mencatat KK anggota saat dibuat', function () {
    $a = Anggota::factory()->create();

    expect(Tagihan::factory()->create(['anggota_id' => $a->id, 'tahun' => 2024])->kartu_keluarga_id)->toBe($a->kartu_keluarga_id);
});
