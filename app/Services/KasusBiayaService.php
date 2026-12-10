<?php

namespace App\Services;

use App\Enums\AkunKas;
use App\Enums\JenisAlmarhum;
use App\Enums\JenisKas;
use App\Enums\StatusEkonomi;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Kasus;
use App\Support\Rupiah;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;

/**
 * Biaya kasus. Setiap metode: transaksi, kunci baris kasus sebagai query PERTAMA
 * (MySQL REPEATABLE READ: snapshot baru diambil setelah kunci, jadi pembacaan
 * "sudah dibayar?" melihat kas yang baru di-commit transaksi lain), lalu pakai
 * instance terkunci itu. Klik ganda / dua petugas = tepat satu baris kas.
 * Kasus ditutup tetap boleh dibayar/diterima/dicatat biayanya.
 * Persetujuan Pimpinan (uang duka, santunan, Pengadaan) diperiksa oleh KasService::catat di transaksi yang sama,
 * dengan subjek kasus ini; $persetujuanId opsional (tanpa id, dicari otomatis).
 */
class KasusBiayaService
{
    public function __construct(private KasService $kas) {}

    public function bayarUangDuka(Kasus $k, CarbonInterface $tanggal, AkunKas $akun, ?int $persetujuanId = null, ?string $bukti = null): KasTransaksi
    {
        return DB::transaction(function () use ($k, $tanggal, $akun, $persetujuanId, $bukti) {
            $k = Kasus::lockForUpdate()->findOrFail($k->id);
            if ($k->jenis_almarhum === JenisAlmarhum::BukanAnggota) {
                throw ValidationException::withMessages(['jenis_almarhum' => 'Almarhum bukan anggota tidak mendapat uang duka.']);
            }
            if ((int) $k->uang_duka_nominal <= 0) {
                throw ValidationException::withMessages(['uang_duka_nominal' => 'Nominal uang duka harus lebih dari 0.']);
            }
            if ($k->uangDukaDibayar()) {
                throw new LogicException('Uang duka kasus ini sudah dibayar.');
            }

            return $this->kas->catatKeluar($tanggal, 'Uang Duka', "Uang duka {$k->nama_almarhum} ({$k->nomor})", (int) $k->uang_duka_nominal, $akun, $k->id, $persetujuanId, $k, $bukti);
        });
    }

    /** Ubah manual nominal uang duka (spesifikasi §6), hanya selama belum dibayar. */
    public function ubahUangDuka(Kasus $k, int $nominal): Kasus
    {
        return DB::transaction(function () use ($k, $nominal) {
            $k = Kasus::lockForUpdate()->findOrFail($k->id);
            if ($k->jenis_almarhum === JenisAlmarhum::BukanAnggota) {
                throw ValidationException::withMessages(['jenis_almarhum' => 'Almarhum bukan anggota tidak mendapat uang duka.']);
            }
            if ($nominal <= 0) {
                throw ValidationException::withMessages(['uang_duka_nominal' => 'Nominal uang duka harus lebih dari 0.']);
            }
            if ($k->uangDukaDibayar()) {
                throw new LogicException('Uang duka kasus ini sudah dibayar, jadi nominalnya tidak bisa diubah.');
            }
            $k->update(['uang_duka_nominal' => $nominal]);

            return $k;
        });
    }

    public function bayarSantunan(Kasus $k, CarbonInterface $tanggal, AkunKas $akun, ?int $persetujuanId = null, ?string $bukti = null): KasTransaksi
    {
        return DB::transaction(function () use ($k, $tanggal, $akun, $persetujuanId, $bukti) {
            $k = Kasus::lockForUpdate()->findOrFail($k->id);
            if ($k->status_ekonomi !== StatusEkonomi::TidakMampu) {
                throw ValidationException::withMessages(['status_ekonomi' => 'Santunan hanya untuk kasus berstatus tidak mampu.']);
            }
            if ($k->santunan_nominal === null || (int) $k->santunan_nominal <= 0) {
                throw ValidationException::withMessages(['santunan_nominal' => 'Nominal santunan belum ditetapkan.']);
            }
            if ($k->santunanDibayar()) {
                throw new LogicException('Santunan kasus ini sudah dibayar.');
            }

            return $this->kas->catatKeluar($tanggal, 'Santunan Tidak Mampu', "Santunan {$k->nama_almarhum} ({$k->nomor})", (int) $k->santunan_nominal, $akun, $k->id, $persetujuanId, $k, $bukti);
        });
    }

    /** @return list<string> kategori yang boleh dipakai biaya lapangan: kas keluar atau dua arah, bukan jalur khusus. */
    public function saranKategoriLapangan(): array
    {
        return KasKategori::whereNotIn('nama', KasService::KATEGORI_JALUR_KHUSUS)
            ->where(fn ($q) => $q->whereNull('jenis')->orWhere('jenis', JenisKas::Keluar->value))
            ->orderBy('nama')->pluck('nama')->all();
    }

    public function catatBiayaLapangan(Kasus $k, string $kategori, int $jumlah, CarbonInterface $tanggal, AkunKas $akun, ?string $uraian = null, ?int $persetujuanId = null, ?string $bukti = null): KasTransaksi
    {
        // Pakai ejaan kategori yang sudah ada, agar "uang duka" tidak lolos sebagai kategori baru.
        $kategori = KasKategori::cari($kategori)?->nama ?? trim($kategori);
        if ($kategori === '' || in_array($kategori, KasService::KATEGORI_JALUR_KHUSUS, true)) {
            throw new InvalidArgumentException("Kategori \"{$kategori}\" tidak bisa dipakai untuk biaya lapangan.");
        }

        return DB::transaction(function () use ($k, $kategori, $jumlah, $tanggal, $akun, $uraian, $persetujuanId, $bukti) {
            $k = Kasus::lockForUpdate()->findOrFail($k->id);
            // Kategori bebas dibuat saat pertama dipakai, di transaksi yang sama dengan kasnya.
            KasKategori::firstOrCreate(['nama' => $kategori], ['jenis' => JenisKas::Keluar]);

            return $this->kas->catatKeluar($tanggal, $kategori, filled($uraian) ? $uraian : "{$kategori} — {$k->nama_almarhum} ({$k->nomor})", $jumlah, $akun, $k->id, $persetujuanId, $k, $bukti);
        });
    }

    public function terimaBiayaNonAnggota(Kasus $k, int $jumlah, CarbonInterface $tanggal, AkunKas $akun, ?string $bukti = null): KasTransaksi
    {
        return DB::transaction(function () use ($k, $jumlah, $tanggal, $akun, $bukti) {
            $k = Kasus::lockForUpdate()->findOrFail($k->id);
            if ($k->jenis_almarhum !== JenisAlmarhum::BukanAnggota) {
                throw ValidationException::withMessages(['jenis_almarhum' => 'Biaya pemakaman hanya untuk almarhum bukan anggota.']);
            }
            if ($jumlah <= 0) {
                throw ValidationException::withMessages(['jumlah' => 'Jumlah harus lebih dari 0.']);
            }
            $terbayar = $k->biayaNonAnggotaTerbayar();
            if ($terbayar + $jumlah > (int) $k->biaya_non_anggota_nominal) {
                throw ValidationException::withMessages(['jumlah' => 'Jumlah melebihi sisa biaya pemakaman ('.Rupiah::format(max(0, (int) $k->biaya_non_anggota_nominal - $terbayar)).').']);
            }

            return $this->kas->catatMasuk($tanggal, 'Biaya Pemakaman Non-Anggota', "Biaya pemakaman {$k->nama_almarhum} ({$k->nomor})", $jumlah, $akun, $k->id, $bukti);
        });
    }
}
