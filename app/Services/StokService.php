<?php

namespace App\Services;

use App\Enums\JenisMutasi;
use App\Models\Bahan;
use App\Models\MutasiStok;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StokService
{
    public function __construct(private KasService $kas) {}

    /**
     * Mutasi stok tanpa uang (sumbangan, koreksi, pemakaian kasus). Pembelian berbiaya lewat persetujuan pengadaan
     * (PengadaanService::catatBelanja), yang mengisi kas_transaksi_id.
     */
    public function catat(
        Bahan $bahan,
        JenisMutasi $jenis,
        int $jumlah,
        CarbonInterface $tanggal,
        ?string $keterangan = null,
        ?int $kasusId = null,
        ?int $kasTransaksiId = null,
    ): MutasiStok {
        if ($jumlah < 1) {
            throw ValidationException::withMessages(['jumlah' => 'Jumlah minimal 1.']);
        }

        return DB::transaction(function () use ($bahan, $jenis, $jumlah, $tanggal, $keterangan, $kasusId, $kasTransaksiId) {
            $b = Bahan::whereKey($bahan->id)->lockForUpdate()->firstOrFail();

            if ($jenis === JenisMutasi::Keluar && $jumlah > $b->stok()) {
                throw ValidationException::withMessages(['jumlah' => "Stok {$b->nama} hanya {$b->stok()}."]);
            }

            return MutasiStok::create([
                'bahan_id' => $b->id,
                'tanggal' => $tanggal->toDateString(),
                'jenis' => $jenis,
                'jumlah' => $jumlah,
                'keterangan' => $keterangan,
                'kas_transaksi_id' => $kasTransaksiId,
                'kasus_id' => $kasusId,
            ]);
        });
    }

    /** Kas pembelian yang ikut terhapus memakai persetujuan koreksi_kas (KasService::hapusTurunan). */
    public function hapus(MutasiStok $m, ?int $persetujuanId = null): void
    {
        DB::transaction(function () use ($m, $persetujuanId) {
            $b = Bahan::whereKey($m->bahan_id)->lockForUpdate()->firstOrFail();
            $m = MutasiStok::whereKey($m->id)->first();
            if ($m === null) {
                return;
            }
            if ($m->kasus_id !== null) {
                throw ValidationException::withMessages(['jumlah' => 'Mutasi ini milik kasus dan tidak bisa dihapus di sini.']);
            }

            if ($m->jenis === JenisMutasi::Masuk && $b->stok() - $m->jumlah < 0) {
                throw ValidationException::withMessages(['jumlah' => "Tidak bisa dihapus: stok {$b->nama} akan menjadi negatif."]);
            }

            if ($m->kasTransaksi !== null) {
                $this->kas->hapusTurunan($m->kasTransaksi, $persetujuanId);
            }
            $m->delete();
        });
    }
}
