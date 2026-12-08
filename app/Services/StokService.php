<?php

namespace App\Services;

use App\Enums\AkunKas;
use App\Enums\JenisMutasi;
use App\Models\Bahan;
use App\Models\MutasiStok;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class StokService
{
    public function __construct(private KasService $kas) {}

    public function catat(
        Bahan $bahan,
        JenisMutasi $jenis,
        int $jumlah,
        CarbonInterface $tanggal,
        ?string $keterangan = null,
        ?int $hargaTotal = null,
        ?AkunKas $akun = null,
        bool $catatKas = false,
        ?int $kasusId = null,
        ?int $persetujuanId = null,
        ?string $bukti = null,
    ): MutasiStok {
        if ($jumlah < 1) {
            throw ValidationException::withMessages(['jumlah' => 'Jumlah minimal 1.']);
        }
        if ($catatKas) {
            if ($jenis !== JenisMutasi::Masuk) {
                throw new InvalidArgumentException('Hanya pembelian (masuk) yang bisa dicatat ke kas.');
            }
            if ($hargaTotal === null || $hargaTotal < 1) {
                throw new InvalidArgumentException('Isi harga total untuk mencatat ke kas.');
            }
            if ($akun === null) {
                throw new InvalidArgumentException('Pilih akun kas untuk mencatat pembelian.');
            }
        }

        return DB::transaction(function () use ($bahan, $jenis, $jumlah, $tanggal, $keterangan, $hargaTotal, $akun, $catatKas, $kasusId, $persetujuanId, $bukti) {
            $b = Bahan::whereKey($bahan->id)->lockForUpdate()->firstOrFail();

            if ($jenis === JenisMutasi::Keluar && $jumlah > $b->stok()) {
                throw ValidationException::withMessages(['jumlah' => "Stok {$b->nama} hanya {$b->stok()}."]);
            }

            $kasKasId = $catatKas
                ? $this->kas->catatKeluar($tanggal, 'Pengadaan', "Pembelian {$b->nama}", $hargaTotal, $akun, null, $persetujuanId, $b, $bukti)->id
                : null;

            return MutasiStok::create([
                'bahan_id' => $b->id,
                'tanggal' => $tanggal->toDateString(),
                'jenis' => $jenis,
                'jumlah' => $jumlah,
                'harga_total' => $hargaTotal,
                'keterangan' => $keterangan,
                'kas_transaksi_id' => $kasKasId,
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
