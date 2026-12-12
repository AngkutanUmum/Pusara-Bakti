<?php

namespace App\Services;

use App\Enums\AkunKas;
use App\Enums\JenisMutasi;
use App\Enums\JenisPersetujuan;
use App\Enums\StatusPersetujuan;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\KasTransaksi;
use App\Models\Persetujuan;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Pengadaan & perbaikan berbiaya (ERD Inventaris): diajukan dengan barang (subjek) + jumlah_barang, disetujui pimpinan,
 * lalu bendahara mencatat belanja di kas. Saat itu juga barang bertambah: bahan lewat mutasi masuk, aset lewat
 * aset.jumlah; perbaikan membuat baris perbaikan sedang diperbaiki. Semua dalam satu transaksi.
 */
class PengadaanService
{
    public function __construct(private KasService $kas, private StokService $stok, private PerbaikanService $perbaikan) {}

    public function catatBelanja(Persetujuan $p, CarbonInterface $tanggal, AkunKas $akun, int $nominal, User $oleh, ?string $bukti = null): KasTransaksi
    {
        if (! $oleh->bisaKelolaKas()) {
            throw new LogicException('Hanya Admin/Bendahara yang mencatat belanja di kas.');
        }

        return DB::transaction(function () use ($p, $tanggal, $akun, $nominal, $bukti) {
            $p = Persetujuan::whereKey($p->id)->lockForUpdate()->firstOrFail();
            $jenis = $p->jenis;
            if (! in_array($jenis, [JenisPersetujuan::Pengadaan, JenisPersetujuan::Perbaikan], true) || $p->status !== StatusPersetujuan::Disetujui) {
                throw ValidationException::withMessages(['persetujuan' => 'Belanja hanya untuk pengadaan/perbaikan yang sudah disetujui dan belum dipakai.']);
            }
            $barang = $p->subjek;
            $jumlahBarang = (int) $p->jumlah_barang;
            if (! ($barang instanceof Aset || $barang instanceof Bahan) || $jumlahBarang < 1
                || ($jenis === JenisPersetujuan::Perbaikan && ! $barang instanceof Aset)) {
                throw ValidationException::withMessages(['persetujuan' => 'Pengajuan ini tidak menyebut barang dan jumlahnya.']);
            }

            // KasService::catat memakai persetujuan ini (cek nominal <= disetujui, status jadi terpakai).
            $kategori = $jenis === JenisPersetujuan::Pengadaan ? 'Pengadaan' : 'Perbaikan';
            $uraian = ($jenis === JenisPersetujuan::Pengadaan ? 'Pembelian' : 'Perbaikan')." {$barang->nama} ({$jumlahBarang})";
            $kas = $this->kas->catatKeluar($tanggal, $kategori, $uraian, $nominal, $akun, null, $p->id, $barang, $bukti);

            match (true) {
                $jenis === JenisPersetujuan::Perbaikan => $this->perbaikan->catat($barang, $jumlahBarang, $p->uraian, $tanggal, $kas->id),
                $barang instanceof Bahan => $this->stok->catat($barang, JenisMutasi::Masuk, $jumlahBarang, $tanggal, "Pembelian ({$p->uraian})", kasTransaksiId: $kas->id),
                default => tap(Aset::whereKey($barang->id)->lockForUpdate()->firstOrFail(), fn (Aset $a) => $a->update(['jumlah' => $a->jumlah + $jumlahBarang])),
            };

            return $kas;
        });
    }
}
