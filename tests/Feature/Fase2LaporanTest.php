<?php

use App\Enums\AkunKas;
use App\Enums\JenisMutasi;
use App\Enums\JenisPersetujuan;
use App\Enums\StatusPerbaikan;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\KasTransaksi;
use App\Models\Perbaikan;
use App\Services\LaporanService;
use App\Services\PerbaikanService;
use App\Services\StokService;
use Database\Seeders\KasKategoriSeeder;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->seed(KasKategoriSeeder::class);
    KasTransaksi::factory()->create(['tanggal' => '2026-11-30', 'masuk' => 1000000, 'akun' => AkunKas::Bsi, 'uraian' => 'Modal awal uji']);
    // Persetujuan Pimpinan bukan pokok tes laporan ini (lihat PenegakanPersetujuanTest).
    nonaktifkanPersetujuanUji(JenisPersetujuan::Perbaikan, JenisPersetujuan::Pengadaan);

    $aset = Aset::create(['nama' => 'Tenda', 'jumlah' => 5, 'jumlah_rusak' => 2]);
    $p = Perbaikan::create(['aset_id' => $aset->id, 'tanggal' => '2026-12-01', 'uraian' => 'Ganti rangka',
        'jumlah_unit' => 1, 'biaya' => 150000, 'status' => StatusPerbaikan::Dikerjakan]);
    app(PerbaikanService::class)->ubahStatus($p, StatusPerbaikan::Selesai, AkunKas::Bsi, true);

    $bahan = Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah']);
    app(StokService::class)->catat($bahan, JenisMutasi::Masuk, 10, Carbon::parse('2026-12-02'), 'beli', 200000, AkunKas::Bsi, true);
});

function ringkasanDesember(): array
{
    return app(LaporanService::class)->ringkasan(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'));
}

it('laporan_memuat_kategori_perbaikan_dan_pengadaan_di_pengeluaran', function () {
    expect(ringkasanDesember()['pengeluaran'])->toMatchArray(['Perbaikan' => 150000, 'Pengadaan' => 200000]);
});

it('saldo_akhir_berkurang_senilai_keduanya', function () {
    expect(ringkasanDesember()['saldo_akhir'])->toBe(1000000 - 150000 - 200000);
});
