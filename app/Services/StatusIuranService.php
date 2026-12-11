<?php

namespace App\Services;

use App\Enums\StatusAnggota;
use App\Models\Anggota;
use App\Models\Tagihan;

/**
 * Status keanggotaan otomatis dari tunggakan: menunggak di dua tahun berbeda (tagihan tahun sebelum tahun berjalan
 * yang masih bersisa, diputihkan dianggap lunas) -> tidak_aktif. Aktif lagi hanya untuk anggota yang tagihannya baru
 * dibayar/diputihkan, agar "tidak aktif" yang diset pengurus (mis. pindah) tidak berubah sendiri.
 */
class StatusIuranService
{
    public const BATAS_TAHUN = 2;

    /** @param  iterable<Anggota>  $anggota */
    public function perbarui(iterable $anggota, bool $bolehAktifkan = false): void
    {
        foreach ($anggota as $a) {
            $menunggak = $this->tahunMenunggak($a) >= self::BATAS_TAHUN;
            if ($menunggak && $a->status_keanggotaan === StatusAnggota::Aktif) {
                $a->update(['status_keanggotaan' => StatusAnggota::TidakAktif]);
            } elseif (! $menunggak && $bolehAktifkan && $a->status_keanggotaan === StatusAnggota::TidakAktif && ! $a->meninggal()) {
                $a->update(['status_keanggotaan' => StatusAnggota::Aktif]);
            }
        }
    }

    /** Dijalankan sebelum tagihan tahunan dibuat: hanya menonaktifkan. */
    public function perbaruiSemua(): void
    {
        $tahun = (int) now()->year;
        // Per id: anggota yang dinonaktifkan keluar dari filter, offset akan melompati sisanya.
        Anggota::aktifHidup()
            ->has('tagihan', '>=', self::BATAS_TAHUN, 'and', fn ($q) => $q->where('tahun', '<', $tahun)->whereNull('diputihkan_pada'))
            ->lazyById()
            ->each(fn (Anggota $a) => $this->perbarui([$a]));
    }

    private function tahunMenunggak(Anggota $a): int
    {
        return Tagihan::denganTerbayar()->where('anggota_id', $a->id)->where('tahun', '<', (int) now()->year)->get()
            ->filter(fn (Tagihan $t) => $t->sisa() > 0)->count();
    }
}
