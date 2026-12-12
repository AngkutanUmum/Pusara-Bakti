<?php

use App\Enums\AkunKas;
use App\Enums\JenisPersetujuan;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\KasTransaksi;
use App\Models\Perbaikan;
use App\Services\LaporanService;
use Database\Seeders\KasKategoriSeeder;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->seed(KasKategoriSeeder::class);
    KasTransaksi::factory()->create(['tanggal' => '2026-11-30', 'masuk' => 1000000, 'akun' => AkunKas::Bsi, 'uraian' => 'Modal awal uji']);
    // Belanja perbaikan dan pengadaan lewat persetujuan (lihat PengadaanTest); di sini hanya dampaknya ke laporan.
    belanjaUji(JenisPersetujuan::Perbaikan, Aset::create(['nama' => 'Tenda', 'jumlah' => 5, 'jumlah_rusak' => 2]), 150000, 1);
    belanjaUji(JenisPersetujuan::Pengadaan, Bahan::create(['nama' => 'Sabun', 'satuan' => 'buah']), 200000, 10);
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
