<?php

namespace App\Services;

use App\Enums\AkunKas;
use App\Enums\StatusPerbaikan;
use App\Models\Aset;
use App\Models\Perbaikan;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

class PerbaikanService
{
    public function __construct(private KasService $kas) {}

    public function ubahStatus(Perbaikan $p, StatusPerbaikan $baru, ?AkunKas $akun = null, bool $catatKas = false, ?int $persetujuanId = null, ?string $bukti = null): Perbaikan
    {
        if ($catatKas && $akun === null) {
            throw new InvalidArgumentException('Pilih akun kas untuk mencatat biaya perbaikan.');
        }

        return DB::transaction(function () use ($p, $baru, $akun, $catatKas, $persetujuanId, $bukti) {
            $p = Perbaikan::whereKey($p->id)->lockForUpdate()->firstOrFail();

            if ($p->status === StatusPerbaikan::Selesai) {
                if ($baru !== StatusPerbaikan::Selesai) {
                    throw new LogicException('Perbaikan yang sudah selesai tidak bisa diubah statusnya.');
                }

                return $p;
            }

            if ($baru !== StatusPerbaikan::Selesai) {
                $p->update(['status' => $baru]);

                return $p;
            }

            $aset = Aset::whereKey($p->aset_id)->lockForUpdate()->firstOrFail();
            $aset->update(['jumlah_rusak' => max(0, $aset->jumlah_rusak - $p->jumlah_unit)]);

            $data = ['status' => StatusPerbaikan::Selesai];
            if ($catatKas && $p->biaya > 0 && $p->kas_transaksi_id === null) {
                $data['kas_transaksi_id'] = $this->kas->catatKeluar(
                    $p->tanggal, 'Perbaikan', "Perbaikan {$aset->nama}: {$p->uraian}", (int) $p->biaya, $akun, null, $persetujuanId, $p, $bukti,
                )->id;
            }
            $p->update($data);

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
