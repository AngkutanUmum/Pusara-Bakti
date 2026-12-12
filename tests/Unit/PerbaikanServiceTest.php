<?php

use App\Enums\AkunKas;
use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Enums\StatusPerbaikan;
use App\Models\Aset;
use App\Models\KasTransaksi;
use App\Models\Perbaikan;
use App\Models\User;
use App\Services\KasService;
use App\Services\PengadaanService;
use App\Services\PerbaikanService;
use Database\Seeders\KasKategoriSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => $this->seed(KasKategoriSeeder::class));

function buatPerbaikan(array $o = [], array $aset = []): Perbaikan
{
    $a = Aset::create($aset + ['nama' => 'Tenda', 'jumlah' => 5, 'jumlah_rusak' => 2]);

    return Perbaikan::create($o + ['aset_id' => $a->id, 'tanggal' => '2026-12-01', 'uraian' => 'Ganti rangka',
        'jumlah_unit' => 1, 'status' => StatusPerbaikan::SedangDiperbaiki]);
}

it('selesai_dua_kali_tidak_mengurangi_rusak_dua_kali', function () {
    $p = buatPerbaikan();
    app(PerbaikanService::class)->selesai($p);
    app(PerbaikanService::class)->selesai($p);

    expect($p->aset->fresh()->jumlah_rusak)->toBe(1)->and($p->fresh()->status)->toBe(StatusPerbaikan::Selesai);
});

it('selesai_mengurangi_jumlah_rusak_minimal_nol', function () {
    $p = buatPerbaikan(['jumlah_unit' => 3]);

    app(PerbaikanService::class)->selesai($p);

    expect($p->aset->fresh()->jumlah_rusak)->toBe(0);
});

it('hapus_perbaikan_berbiaya_mengembalikan_saldo_kas_dengan_persetujuan_koreksi', function () {
    $a = Aset::create(['nama' => 'Tenda', 'jumlah' => 5, 'jumlah_rusak' => 2]);
    $setuju = persetujuanDisetujuiUji(JenisPersetujuan::Perbaikan, 150000, $a);
    $setuju->update(['jumlah_barang' => 1]);
    app(PengadaanService::class)->catatBelanja($setuju->fresh(), now(), AkunKas::Bsi, 150000,
        User::factory()->create(['peran' => Peran::AdminBendahara]));
    $p = $a->perbaikan()->sole();
    expect(app(KasService::class)->saldo())->toBe(-150000);
    persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 150000, $p->kasTransaksi, 'hapus');

    app(PerbaikanService::class)->hapus($p);

    expect(app(KasService::class)->saldo())->toBe(0)
        ->and(Perbaikan::count())->toBe(0)
        ->and(KasTransaksi::count())->toBe(0)
        ->and(KasTransaksi::withTrashed()->count())->toBe(1);
});

it('ambulans_tidak_bisa_diperbaiki', function () {
    buatPerbaikan([], ['nama' => 'Ambulans', 'jumlah' => 1, 'jumlah_rusak' => 0, 'lacak_kondisi' => false]);
})->throws(ValidationException::class);
