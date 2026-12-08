<?php

use App\Enums\AkunKas;
use App\Models\KasTransaksi;
use App\Models\Tagihan;
use App\Models\TarifIuran;
use App\Services\PembayaranService;
use Database\Seeders\TarifIuranSeeder;

beforeEach(fn () => $this->seed(TarifIuranSeeder::class));

it('pecah_memisahkan_komponen_sesuai_tarif', function (int $tahun, int $jumlah, array $harapan) {
    $hasil = (new PembayaranService)->pecah(TarifIuran::untukTahun($tahun), $jumlah);

    expect([$hasil['iuran'], $hasil['infaq_yayasan'], $hasil['infaq_pb']])->toBe($harapan);
})->with([
    'standar 2019' => [2019, 125000, [115000, 6000, 4000]],
    'lebih bayar jadi infaq pb' => [2019, 150000, [115000, 6000, 29000]],
    'kurang bayar' => [2019, 50000, [40000, 6000, 4000]],
    'tarif 2018' => [2018, 100000, [90000, 6000, 4000]],
    'lebih kecil dari infaq' => [2019, 8000, [0, 6000, 2000]],
    'nol' => [2019, 0, [0, 0, 0]],
]);

it('catat_biasa_membuat_satu_kas_masuk_senilai_jumlah', function () {
    $tagihan = Tagihan::factory()->create(['tahun' => 2019, 'jumlah' => 125000]);
    $service = new PembayaranService;
    $pecahan = $service->pecah(TarifIuran::untukTahun(2019), 125000);

    $p = $service->catat($tagihan, now()->parse('2024-03-01'), $pecahan, AkunKas::Bsi, 2, 'cicil');

    expect($p->jumlah)->toBe(125000)->and($p->dari_impor)->toBeFalse();
    $kas = KasTransaksi::all();
    expect($kas)->toHaveCount(1);
    $k = $kas->first();
    expect($k->masuk)->toBe(125000)->and($k->keluar)->toBe(0)
        ->and($k->akun)->toBe(AkunKas::Bsi)
        ->and($k->pembayaran_id)->toBe($p->id)
        ->and($k->anggota_id)->toBe($tagihan->anggota_id)
        ->and($k->kategori->nama)->toBe('Iuran')
        ->and($k->uraian)->toContain('2019')->toContain($tagihan->anggota->nama);
});

it('catat_dari_impor_tidak_membuat_kas', function () {
    $tagihan = Tagihan::factory()->create(['tahun' => 2019, 'jumlah' => 125000]);
    $service = new PembayaranService;

    $p = $service->catat($tagihan, now(), $service->pecah(TarifIuran::untukTahun(2019), 125000), AkunKas::Lama, dariImpor: true);

    expect($p->dari_impor)->toBeTrue()->and(KasTransaksi::count())->toBe(0);
});

it('cicilan_dua_tahap_baru_lunas_setelah_total_125000', function () {
    $tagihan = Tagihan::factory()->create(['tahun' => 2019, 'jumlah' => 125000]);
    $service = new PembayaranService;
    $tarif = TarifIuran::untukTahun(2019);

    $service->catat($tagihan, now(), $service->pecah($tarif, 50000), AkunKas::Tunai, 1);
    expect($tagihan->terbayar())->toBe(50000)->and($tagihan->sisa())->toBe(75000)->and($tagihan->lunas())->toBeFalse();

    $service->catat($tagihan, now(), $service->pecah($tarif, 75000), AkunKas::Tunai, 2);
    expect($tagihan->terbayar())->toBe(125000)->and($tagihan->sisa())->toBe(0)->and($tagihan->lunas())->toBeTrue();
});
