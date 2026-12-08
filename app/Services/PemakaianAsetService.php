<?php

namespace App\Services;

use App\Models\Aset;
use App\Models\PemakaianAset;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

class PemakaianAsetService
{
    public function catat(Aset $aset, int $jumlah, string $pemakai, string $keperluan, CarbonInterface $mulai, ?string $catatan = null, ?int $kasusId = null): PemakaianAset
    {
        return DB::transaction(function () use ($aset, $jumlah, $pemakai, $keperluan, $mulai, $catatan, $kasusId) {
            // Kunci baris aset agar dua pencatatan bersamaan tidak sama-sama lolos.
            $aset = Aset::whereKey($aset->id)->lockForUpdate()->firstOrFail();

            if ($jumlah < 1) {
                throw ValidationException::withMessages(['jumlah' => 'Jumlah minimal 1.']);
            }
            $sisa = $aset->tersediaMinimum($mulai);
            if ($jumlah > $sisa) {
                throw ValidationException::withMessages([
                    'jumlah' => 'Jumlah melebihi yang tersedia ('.max($sisa, 0).') pada tanggal tersebut atau jadwal sesudahnya.',
                ]);
            }

            return $aset->pemakaian()->create([
                'jumlah' => $jumlah,
                'pemakai' => $pemakai,
                'keperluan' => $keperluan,
                'tanggal_mulai' => $mulai->toDateString(),
                'catatan' => $catatan,
                'kasus_id' => $kasusId,
            ]);
        });
    }

    public function kembalikan(PemakaianAset $p, CarbonInterface $tanggal): PemakaianAset
    {
        return DB::transaction(function () use ($p, $tanggal) {
            $p = PemakaianAset::whereKey($p->id)->lockForUpdate()->firstOrFail();

            if ($p->tanggal_kembali !== null) {
                throw new LogicException('Pemakaian ini sudah dikembalikan.');
            }
            if ($tanggal->toDateString() < $p->tanggal_mulai->toDateString()) {
                throw ValidationException::withMessages(['tanggal_kembali' => 'Tanggal kembali tidak boleh sebelum tanggal mulai.']);
            }

            $p->update(['tanggal_kembali' => $tanggal->toDateString()]);

            return $p;
        });
    }
}
