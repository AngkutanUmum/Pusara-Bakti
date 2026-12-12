<?php

namespace App\Services;

use App\Enums\StatusPerbaikan;
use App\Models\Aset;
use App\Models\Perbaikan;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PerbaikanService
{
    public function __construct(private KasService $kas) {}

    /**
     * Perbaikan manual (tanpa biaya, mis. dikerjakan relawan; keputusan pengguna 2026-12-12). Perbaikan berbiaya
     * dibuat otomatis saat bendahara memakai persetujuan perbaikan (PengadaanService::catatBelanja).
     */
    public function catat(Aset $aset, int $jumlahUnit, string $uraian, CarbonInterface $tanggal, ?int $kasTransaksiId = null): Perbaikan
    {
        return DB::transaction(function () use ($aset, $jumlahUnit, $uraian, $tanggal, $kasTransaksiId) {
            $aset = Aset::whereKey($aset->id)->lockForUpdate()->firstOrFail();
            if (! $aset->lacak_kondisi) {
                throw ValidationException::withMessages(['aset_id' => 'Kondisi aset ini tidak dilacak, jadi perbaikannya tidak bisa dicatat.']);
            }
            $sedang = (int) $aset->perbaikan()->where('status', StatusPerbaikan::SedangDiperbaiki->value)->sum('jumlah_unit');
            if ($jumlahUnit < 1 || $jumlahUnit > $aset->jumlah_rusak - $sedang) {
                throw ValidationException::withMessages(['jumlah_unit' => 'Jumlah unit harus 1 sampai '.max(0, $aset->jumlah_rusak - $sedang)
                    ." (rusak {$aset->jumlah_rusak}, sedang diperbaiki {$sedang})."]);
            }

            return Perbaikan::create([
                'aset_id' => $aset->id, 'tanggal' => $tanggal->toDateString(), 'uraian' => $uraian,
                'jumlah_unit' => $jumlahUnit, 'status' => StatusPerbaikan::SedangDiperbaiki, 'kas_transaksi_id' => $kasTransaksiId,
            ]);
        });
    }

    /** Selesai: jumlah rusak aset berkurang sebanyak unit yang diperbaiki. */
    public function selesai(Perbaikan $p): Perbaikan
    {
        return DB::transaction(function () use ($p) {
            $p = Perbaikan::whereKey($p->id)->lockForUpdate()->firstOrFail();
            if ($p->status === StatusPerbaikan::Selesai) {
                return $p;
            }
            $aset = Aset::whereKey($p->aset_id)->lockForUpdate()->firstOrFail();
            $aset->update(['jumlah_rusak' => max(0, $aset->jumlah_rusak - $p->jumlah_unit)]);
            $p->update(['status' => StatusPerbaikan::Selesai]);

            return $p;
        });
    }

    /** Kas biaya perbaikan yang ikut terhapus memakai persetujuan koreksi_kas (KasService::hapusTurunan). */
    public function hapus(Perbaikan $p, ?int $persetujuanId = null): void
    {
        DB::transaction(function () use ($p, $persetujuanId) {
            $p = Perbaikan::whereKey($p->id)->lockForUpdate()->first();
            if ($p === null) {
                return;
            }
            if ($p->kasTransaksi !== null) {
                $this->kas->hapusTurunan($p->kasTransaksi, $persetujuanId);
            }
            $p->delete();
        });
    }
}
