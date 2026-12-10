<?php

namespace App\Services;

use App\Enums\StatusAkunAnggota;
use App\Enums\StatusAnggota;
use App\Exceptions\AkunAnggotaException;
use App\Models\AkunAnggota;
use App\Models\Anggota;
use App\Models\User;
use App\Support\NomorWa;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

class AkunAnggotaService
{
    private const PESAN_DAFTAR = 'nomor belum terdaftar atau sudah dipakai, hubungi pengurus';

    private const PESAN_MASUK = 'Nomor WA atau sandi salah.';

    private const MAKS_GAGAL = 5;

    private const MENIT_KUNCI = 15;

    /** Hash bcrypt (cost 12) yang tidak cocok dengan sandi apa pun; hanya untuk menyamakan waktu jawab. Costnya harus selalu sama dengan BCRYPT_ROUNDS, jika tidak selisih waktu jawab kembali. */
    private const HASH_PALSU = '$2y$12$aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

    public function daftar(string $noWa, string $sandi): AkunAnggota
    {
        $this->periksaSandi($sandi);
        $no = NomorWa::normalisasi($noWa) ?? throw new AkunAnggotaException(self::PESAN_DAFTAR);

        return $this->tanpaGalatUnik(self::PESAN_DAFTAR, fn () => DB::transaction(function () use ($no, $sandi) {
            $anggota = Anggota::where('no_wa', $no)->lockForUpdate()->first();

            if (! $anggota || $anggota->status !== StatusAnggota::Aktif
                || AkunAnggota::where('anggota_id', $anggota->id)->exists()) {
                throw new AkunAnggotaException(self::PESAN_DAFTAR);
            }
            AkunAnggota::lepasNomorBasi($no, $anggota->id);

            return AkunAnggota::create([
                'anggota_id' => $anggota->id,
                'no_wa' => $no,
                'password' => $sandi,
                'status' => StatusAkunAnggota::Menunggu,
            ]);
        }));
    }

    /** Menyetujui pendaftaran, atau mengaktifkan kembali akun yang ditolak/diblokir; anggotanya harus Aktif. */
    public function setujui(AkunAnggota $akun, User $oleh): void
    {
        DB::transaction(function () use ($akun, $oleh) {
            $akun = AkunAnggota::whereKey($akun->id)->lockForUpdate()->firstOrFail();

            if (! in_array($akun->status, [StatusAkunAnggota::Menunggu, StatusAkunAnggota::Ditolak, StatusAkunAnggota::Diblokir], true)) {
                throw new AkunAnggotaException('Akun ini sudah aktif.');
            }
            if ($akun->anggota()->first()?->status !== StatusAnggota::Aktif) {
                throw new AkunAnggotaException('Akun tidak bisa diaktifkan karena anggotanya tidak berstatus Aktif.');
            }

            $akun->update([
                'status' => StatusAkunAnggota::Aktif,
                'disetujui_oleh' => $oleh->id,
                'disetujui_pada' => now(),
            ]);
        });
    }

    /** Pelaku tercatat lewat audit (owen-it/laravel-auditing), tidak perlu parameter pengguna. */
    public function tolak(AkunAnggota $akun): void
    {
        $this->ubahStatus($akun, StatusAkunAnggota::Ditolak);
    }

    public function blokir(AkunAnggota $akun): void
    {
        $this->ubahStatus($akun, StatusAkunAnggota::Diblokir);
    }

    /**
     * 5 sandi salah untuk satu nomor dari satu alamat IP → nomor itu terkunci 15 menit untuk IP tersebut saja,
     * sehingga orang lain yang tahu nomor WA tidak bisa mengunci pemilik akun dari perangkatnya sendiri.
     */
    public function masuk(string $noWa, string $sandi, ?string $ip = null): AkunAnggota
    {
        $no = NomorWa::normalisasi($noWa) ?? throw new AkunAnggotaException(self::PESAN_MASUK);
        $kunci = 'masuk-anggota:'.$no.'|'.($ip ?? request()->ip());

        if (RateLimiter::tooManyAttempts($kunci, self::MAKS_GAGAL)) {
            throw new AkunAnggotaException('Terlalu banyak salah. Coba lagi dalam '.max(1, (int) ceil(RateLimiter::availableIn($kunci) / 60)).' menit.');
        }

        $akun = AkunAnggota::where('no_wa', $no)->first();
        // Nomor tak terdaftar tetap menjalankan bcrypt: waktu jawab sama, jadi tidak membocorkan nomor yang punya akun.
        if (! Hash::check($sandi, $akun?->password ?? self::HASH_PALSU) || ! $akun) {
            RateLimiter::hit($kunci, self::MENIT_KUNCI * 60);

            throw new AkunAnggotaException(self::PESAN_MASUK);
        }

        if ($akun->status !== StatusAkunAnggota::Aktif) {
            throw new AkunAnggotaException($akun->status === StatusAkunAnggota::Menunggu
                ? 'Akun menunggu persetujuan pengurus.'
                : 'Akun tidak dapat dipakai, hubungi pengurus.');
        }
        if ($akun->anggota()->first()?->status !== StatusAnggota::Aktif) {
            throw new AkunAnggotaException('Akun tidak dapat dipakai, hubungi pengurus.');
        }

        RateLimiter::clear($kunci);
        $akun->update(['login_terakhir' => now()]);

        return $akun;
    }

    /** @return array{sandi:string, tautan:string} */
    public function resetSandi(AkunAnggota $akun, User $oleh): array
    {
        return DB::transaction(function () use ($akun) {
            $akun = AkunAnggota::whereKey($akun->id)->lockForUpdate()->firstOrFail();
            if (! $akun->no_wa) {
                throw new AkunAnggotaException('Akun ini belum punya nomor WA. Isi nomor WA anggota lebih dulu.');
            }
            $sandi = Str::password(10, symbols: false);
            $akun->update([
                'password' => $sandi,
                'wajib_ganti_sandi' => true,
                'minta_reset_pada' => null,
            ]);

            return ['sandi' => $sandi, 'tautan' => $this->tautanSandi($akun->no_wa, $sandi)];
        });
    }

    /** @return array{sandi:string, tautan:string} */
    public function buatAkun(Anggota $anggota, User $oleh): array
    {
        return $this->tanpaGalatUnik('Nomor WA anggota ini masih dipakai akun lain. Periksa daftar akun anggota.', fn () => DB::transaction(function () use ($anggota, $oleh) {
            $anggota = Anggota::whereKey($anggota->id)->lockForUpdate()->firstOrFail();

            if (! $anggota->no_wa) {
                throw new AkunAnggotaException('Anggota ini belum punya nomor WA. Isi nomornya lebih dulu.');
            }
            if (AkunAnggota::where('anggota_id', $anggota->id)->exists()) {
                throw new AkunAnggotaException('Anggota ini sudah punya akun.');
            }
            AkunAnggota::lepasNomorBasi($anggota->no_wa, $anggota->id);

            $sandi = Str::password(10, symbols: false);
            AkunAnggota::create([
                'anggota_id' => $anggota->id,
                'no_wa' => $anggota->no_wa,
                'password' => $sandi,
                'status' => StatusAkunAnggota::Aktif,
                'disetujui_oleh' => $oleh->id,
                'disetujui_pada' => now(),
                'wajib_ganti_sandi' => true,
            ]);

            return ['sandi' => $sandi, 'tautan' => $this->tautanSandi($anggota->no_wa, $sandi)];
        }));
    }

    /**
     * Pemeriksaan di atas mencegah hampir semua bentrok nomor; sisanya (data lama atau dua permintaan bersamaan)
     * ditangkap dari indeks unik dan dijadikan pesan, bukan galat 500.
     *
     * @template T
     *
     * @param  callable(): T  $aksi
     * @return T
     */
    private function tanpaGalatUnik(string $pesan, callable $aksi): mixed
    {
        try {
            return $aksi();
        } catch (UniqueConstraintViolationException) {
            throw new AkunAnggotaException($pesan);
        }
    }

    public function gantiSandi(AkunAnggota $akun, string $sandiBaru): void
    {
        $this->periksaSandi($sandiBaru);

        DB::transaction(function () use ($akun, $sandiBaru) {
            AkunAnggota::whereKey($akun->id)->lockForUpdate()->firstOrFail()
                ->update(['password' => $sandiBaru, 'wajib_ganti_sandi' => false]);
        });
    }

    private function ubahStatus(AkunAnggota $akun, StatusAkunAnggota $baru): void
    {
        DB::transaction(function () use ($akun, $baru) {
            AkunAnggota::whereKey($akun->id)->lockForUpdate()->firstOrFail()->update(['status' => $baru]);
        });
    }

    private function periksaSandi(string $sandi): void
    {
        if (mb_strlen($sandi) < 8) {
            throw new AkunAnggotaException('Sandi minimal 8 karakter.');
        }
    }

    private function tautanSandi(string $noWa, string $sandi): string
    {
        return NomorWa::tautan($noWa, "Sandi sementara akun Pusara Bakti Anda: {$sandi}. Silakan masuk dan segera ganti sandi.");
    }
}
