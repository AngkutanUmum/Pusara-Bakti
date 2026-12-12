<?php

namespace App\Services;

use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Enums\StatusPersetujuan;
use App\Exceptions\PersetujuanDiperlukanException;
use App\Exceptions\PersetujuanException as Galat;
use App\Models\PengaturanPersetujuan;
use App\Models\Persetujuan;
use App\Models\Tagihan;
use App\Models\User;
use App\Support\Rupiah;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use LogicException;

class PersetujuanService
{
    /** uang_duka/santunan selalu wajib; lainnya: wajib && jumlah > batas_nominal; baris hilang → wajib (gagal tertutup). */
    public function perluPersetujuan(JenisPersetujuan $jenis, int $jumlah): bool
    {
        return $this->perlu($jenis, $jumlah, false);
    }

    /** $kunci: baca pengaturan dengan shared lock (dipakai di dalam transaksi `pakai`, agar MySQL membaca nilai terbaru). */
    private function perlu(JenisPersetujuan $jenis, int $jumlah, bool $kunci): bool
    {
        if ($jenis->selaluWajib()) {
            return true;
        }

        $atur = PengaturanPersetujuan::where('jenis', $jenis->value)->when($kunci, fn ($q) => $q->sharedLock())->first();

        return $atur === null || ($atur->wajib && $jumlah > $atur->batas_nominal);
    }

    public function ajukan(JenisPersetujuan $jenis, int $jumlah, string $uraian, User $oleh, ?Model $subjek = null, ?string $tindakan = null, ?int $jumlahBarang = null): Persetujuan
    {
        if ($jumlah <= 0) {
            throw new Galat('Jumlah harus lebih dari 0.');
        }
        if (trim($uraian) === '') {
            throw new Galat('Uraian wajib diisi.');
        }

        return Persetujuan::create([
            'jenis' => $jenis,
            'status' => StatusPersetujuan::Menunggu,
            'jumlah' => $jumlah,
            'uraian' => trim($uraian),
            'subjek_type' => $subjek?->getMorphClass(),
            'subjek_id' => $subjek?->getKey(),
            'tindakan' => $jenis === JenisPersetujuan::KoreksiKas ? $tindakan : null,
            // Pengadaan: jumlah barang dibeli; perbaikan: jumlah unit diperbaiki.
            'jumlah_barang' => in_array($jenis, [JenisPersetujuan::Pengadaan, JenisPersetujuan::Perbaikan], true) ? $jumlahBarang : null,
            'diajukan_oleh' => $oleh->id,
            'diajukan_pada' => now(),
        ]);
    }

    public function setujui(Persetujuan $p, User $pimpinan, ?string $catatan = null): void
    {
        $this->pastikanPimpinan($pimpinan);

        DB::transaction(function () use ($p, $pimpinan, $catatan) {
            $p = $this->kunci($p, StatusPersetujuan::Menunggu, 'Pengajuan ini sudah diputuskan atau dibatalkan.');
            $p->update([
                'status' => StatusPersetujuan::Disetujui,
                'diputuskan_oleh' => $pimpinan->id,
                'diputuskan_pada' => now(),
                'catatan_keputusan' => filled($catatan) ? trim($catatan) : null,
            ]);
            if ($p->jenis === JenisPersetujuan::Pemutihan) {
                $this->terapkanPemutihan($p);
            }
        });
    }

    /**
     * Pemutihan diterapkan begitu disetujui (keputusan pengguna 2026-12-11): tagihan almarhum (subjek) yang masih bersisa
     * saat ini dianggap lunas tanpa uang masuk; yang sudah dibayar setelah pengajuan tidak ikut. Persetujuan jadi terpakai.
     */
    private function terapkanPemutihan(Persetujuan $p): void
    {
        $tagihan = Tagihan::denganTerbayar()->where('anggota_id', $p->subjek_id)->lockForUpdate()->get()
            ->filter(fn (Tagihan $t) => $t->sisa() > 0);
        foreach ($tagihan as $t) {
            $t->update(['diputihkan_pada' => now(), 'diputihkan_persetujuan_id' => $p->id]);
        }
        $p->update(['status' => StatusPersetujuan::Terpakai]);
    }

    public function tolak(Persetujuan $p, User $pimpinan, string $catatan): void
    {
        $this->pastikanPimpinan($pimpinan);
        if (trim($catatan) === '') {
            throw new Galat('Catatan penolakan wajib diisi.');
        }

        DB::transaction(function () use ($p, $pimpinan, $catatan) {
            $this->kunci($p, StatusPersetujuan::Menunggu, 'Pengajuan ini sudah diputuskan atau dibatalkan.')->update([
                'status' => StatusPersetujuan::Ditolak,
                'diputuskan_oleh' => $pimpinan->id,
                'diputuskan_pada' => now(),
                'catatan_keputusan' => trim($catatan),
            ]);
        });
    }

    /** Pemohon membatalkan yang `menunggu`; Admin (bisaKelolaKas) juga membatalkan yang `disetujui` dan belum terpakai. */
    public function batalkan(Persetujuan $p, User $oleh): void
    {
        DB::transaction(function () use ($p, $oleh) {
            $p = Persetujuan::whereKey($p->id)->lockForUpdate()->firstOrFail();

            $boleh = match ($p->status) {
                StatusPersetujuan::Menunggu => $p->diajukan_oleh === $oleh->id,
                StatusPersetujuan::Disetujui => $oleh->bisaKelolaKas(),
                default => throw new Galat('Pengajuan berstatus '.$p->status->label().' tidak dapat dibatalkan.'),
            };
            if (! $boleh) {
                throw new Galat($p->status === StatusPersetujuan::Menunggu
                    ? 'Hanya pemohon yang dapat membatalkan pengajuan yang masih menunggu.'
                    : 'Hanya Admin yang dapat membatalkan persetujuan yang belum terpakai.');
            }

            $p->update(['status' => StatusPersetujuan::Dibatalkan]);
        });
    }

    /**
     * Memakai satu persetujuan untuk transaksi uang. WAJIB dipanggil di dalam DB::transaction
     * pemanggil (bersama penulisan kas): penandaan `terpakai` ikut di-rollback bila penulisan gagal,
     * dan kunci baris bertahan sampai pemanggil commit. Tanpa transaksi aktif → LogicException.
     *
     * Mengembalikan null bila jenis/jumlah ini tidak perlu persetujuan.
     *
     * @throws PersetujuanDiperlukanException pada setiap kegagalan (tidak ada, tidak cocok, jumlah lebih, sudah terpakai)
     */
    public function pakai(JenisPersetujuan $jenis, int $jumlah, ?int $persetujuanId, ?Model $subjek, ?string $tindakan = null): ?Persetujuan
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('PersetujuanService::pakai harus dipanggil di dalam transaksi database.');
        }
        if (! $this->perlu($jenis, $jumlah, true)) {
            return null;
        }

        $gagal = fn (string $pesan) => new PersetujuanDiperlukanException($pesan, $jenis, $jumlah, $subjek, $jenis === JenisPersetujuan::KoreksiKas ? $tindakan : null);
        // Koreksi kas: persetujuan untuk "ubah" tidak boleh dipakai untuk "hapus", dan sebaliknya.
        $tindakanCocok = $jenis !== JenisPersetujuan::KoreksiKas;
        $rp = fn (int $n) => Rupiah::format($n);

        if ($persetujuanId !== null) {
            $p = Persetujuan::whereKey($persetujuanId)->lockForUpdate()->first()
                ?? throw $gagal('Persetujuan yang dipilih tidak ditemukan.');

            if ($p->status !== StatusPersetujuan::Disetujui) {
                throw $gagal('Persetujuan yang dipilih berstatus '.$p->status->label().', bukan Disetujui.');
            }
            if ($p->jenis !== $jenis) {
                throw $gagal("Persetujuan yang dipilih untuk {$p->jenis->label()}, bukan {$jenis->label()}.");
            }
            if ($p->subjek_type !== $subjek?->getMorphClass() || (string) $p->subjek_id !== (string) $subjek?->getKey()) {
                throw $gagal('Persetujuan yang dipilih untuk objek lain.');
            }
            if (! $tindakanCocok && $p->tindakan !== $tindakan) {
                throw $gagal('Persetujuan yang dipilih untuk tindakan lain ('.($p->tindakan ?? '-').'), bukan '.$tindakan.'.');
            }
            if ($jumlah > $p->jumlah) {
                throw $gagal("Jumlah {$rp($jumlah)} melebihi jumlah yang disetujui ({$rp($p->jumlah)}).");
            }
        } else {
            $p = Persetujuan::where('jenis', $jenis->value)
                ->where('status', StatusPersetujuan::Disetujui->value)
                ->where('jumlah', '>=', $jumlah)
                ->where('subjek_type', $subjek?->getMorphClass())
                ->where('subjek_id', $subjek?->getKey())
                ->when(! $tindakanCocok, fn ($q) => $q->where('tindakan', $tindakan))
                // Pakai yang terkecil yang cukup agar persetujuan besar tetap tersedia untuk transaksi besar.
                ->orderBy('jumlah')
                ->orderBy('id')
                ->lockForUpdate()
                ->first()
                ?? throw $gagal("Transaksi {$jenis->label()} sebesar {$rp($jumlah)} perlu persetujuan Pimpinan. Ajukan persetujuan dulu.");
        }

        $p->update(['status' => StatusPersetujuan::Terpakai]);

        return $p;
    }

    /** Hanya Admin. uang_duka/santunan tidak dapat dimatikan. Berlaku untuk pemeriksaan berikutnya. */
    public function ubahPengaturan(JenisPersetujuan $jenis, bool $wajib, int $batasNominal, User $oleh): void
    {
        if (! $oleh->bisaKelolaKas()) {
            throw new Galat('Hanya Admin yang dapat mengubah pengaturan persetujuan.');
        }
        if ($jenis->selaluWajib() && ! $wajib) {
            throw new Galat("Persetujuan {$jenis->label()} selalu wajib dan tidak dapat dimatikan.");
        }
        if ($batasNominal < 0) {
            throw new Galat('Batas nominal tidak boleh negatif.');
        }

        DB::transaction(function () use ($jenis, $wajib, $batasNominal) {
            $atur = PengaturanPersetujuan::where('jenis', $jenis->value)->lockForUpdate()->first()
                ?? new PengaturanPersetujuan(['jenis' => $jenis]);
            $atur->fill(['wajib' => $wajib, 'batas_nominal' => $batasNominal])->save();
        });
    }

    private function pastikanPimpinan(User $u): void
    {
        if ($u->peran !== Peran::Pimpinan) {
            throw new Galat('Hanya Pimpinan yang dapat menyetujui atau menolak pengajuan.');
        }
    }

    private function kunci(Persetujuan $p, StatusPersetujuan $harus, string $pesan): Persetujuan
    {
        $p = Persetujuan::whereKey($p->id)->lockForUpdate()->firstOrFail();
        if ($p->status !== $harus) {
            throw new Galat($pesan);
        }

        return $p;
    }
}
