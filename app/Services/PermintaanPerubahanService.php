<?php

namespace App\Services;

use App\Enums\JenisPerubahan;
use App\Enums\StatusPermintaan;
use App\Exceptions\PermintaanPerubahanException as Galat;
use App\Models\AkunAnggota;
use App\Models\Anggota;
use App\Models\Keluarga;
use App\Models\PermintaanPerubahan;
use App\Models\User;
use App\Support\NomorWa;
use Illuminate\Support\Facades\DB;

class PermintaanPerubahanService
{
    public const MAKS_MENUNGGU = 3;

    public function ajukan(Anggota $a, JenisPerubahan $jenis, array $data, ?int $keluargaId = null, ?string $catatan = null): PermintaanPerubahan
    {
        return DB::transaction(function () use ($a, $jenis, $data, $keluargaId, $catatan) {
            // Kunci anggota lebih dulu agar batas maksimal berlaku di bawah akses bersamaan.
            Anggota::whereKey($a->id)->lockForUpdate()->firstOrFail();

            if (PermintaanPerubahan::where('anggota_id', $a->id)->where('status', StatusPermintaan::Menunggu->value)->count() >= self::MAKS_MENUNGGU) {
                throw new Galat('Sudah ada '.self::MAKS_MENUNGGU.' permintaan yang menunggu. Tunggu pengurus menanganinya dulu.');
            }

            if ($jenis === JenisPerubahan::UbahKeluarga) {
                $this->keluargaMilik($a->id, $keluargaId);
            } else {
                $keluargaId = null;
            }

            return PermintaanPerubahan::create([
                'anggota_id' => $a->id,
                'jenis' => $jenis,
                'keluarga_id' => $keluargaId,
                'data' => $this->bersihkan($jenis, $data),
                'catatan' => $catatan,
                'status' => StatusPermintaan::Menunggu,
            ]);
        });
    }

    public function setujui(PermintaanPerubahan $p, User $oleh): void
    {
        DB::transaction(function () use ($p, $oleh) {
            $p = $this->kunciMenunggu($p);
            $a = Anggota::whereKey($p->anggota_id)->lockForUpdate()->firstOrFail();
            $data = $p->data ?? [];

            match ($p->jenis) {
                JenisPerubahan::UbahKontak => $this->terapkanKontak($a, $data),
                JenisPerubahan::TambahKeluarga => Keluarga::create([
                    'anggota_id' => $a->id, 'nama' => $data['nama'], 'hubungan' => $data['hubungan'],
                ]),
                JenisPerubahan::UbahKeluarga => $this->keluargaMilik($a->id, $p->keluarga_id)->update(
                    array_intersect_key($data, array_flip(['nama', 'hubungan']))
                ),
                JenisPerubahan::Lainnya => null,
            };

            $p->update(['status' => StatusPermintaan::Disetujui, 'ditangani_oleh' => $oleh->id, 'ditangani_pada' => now()]);
        });
    }

    public function tolak(PermintaanPerubahan $p, User $oleh, string $catatan): void
    {
        if (trim($catatan) === '') {
            throw new Galat('Catatan penolakan wajib diisi.');
        }

        DB::transaction(function () use ($p, $oleh, $catatan) {
            $this->kunciMenunggu($p)->update([
                'status' => StatusPermintaan::Ditolak, 'ditangani_oleh' => $oleh->id,
                'ditangani_pada' => now(), 'catatan_penanganan' => trim($catatan),
            ]);
        });
    }

    private function kunciMenunggu(PermintaanPerubahan $p): PermintaanPerubahan
    {
        $p = PermintaanPerubahan::whereKey($p->id)->lockForUpdate()->firstOrFail();
        if ($p->status !== StatusPermintaan::Menunggu) {
            throw new Galat('Permintaan ini sudah ditangani.');
        }

        return $p;
    }

    private function keluargaMilik(int $anggotaId, ?int $keluargaId): Keluarga
    {
        $k = $keluargaId ? Keluarga::where('anggota_id', $anggotaId)->find($keluargaId) : null;

        return $k ?? throw new Galat('Anggota keluarga tidak ditemukan pada KK ini.');
    }

    private function terapkanKontak(Anggota $a, array $data): void
    {
        $ubah = [];

        if (filled($data['no_wa'] ?? null)) {
            $no = NomorWa::normalisasi($data['no_wa']) ?? throw new Galat('Nomor WA tidak valid.');
            if ($no !== $a->no_wa) {
                $dipakai = Anggota::where('no_wa', $no)->where('id', '!=', $a->id)->exists()
                    || AkunAnggota::nomorDipakaiAnggotaAktifLain($no, $a->id);
                if ($dipakai) {
                    throw new Galat("Nomor {$no} sudah dipakai KK lain, jadi permintaan ini tidak bisa disetujui.");
                }
                $ubah['no_wa'] = $no;
            }
        }
        if (filled($data['alamat'] ?? null)) {
            $ubah['alamat'] = $data['alamat'];
        }

        // Nomor login akun ikut tersinkron lewat hook Anggota::saved.
        if ($ubah) {
            $a->update($ubah);
        }
    }

    /** Hanya kolom yang relevan untuk jenisnya yang disimpan; isian wajib dan nomor valid diperiksa. */
    private function bersihkan(JenisPerubahan $jenis, array $data): array
    {
        $ambil = fn (array $kunci) => array_filter(
            array_map(fn ($v) => is_string($v) ? trim($v) : $v, array_intersect_key($data, array_flip($kunci))),
            fn ($v) => filled($v),
        );

        switch ($jenis) {
            case JenisPerubahan::UbahKontak:
                $d = $ambil(['no_wa', 'alamat']);
                if (! $d) {
                    throw new Galat('Isi nomor WA atau alamat baru.');
                }
                if (isset($d['no_wa']) && NomorWa::normalisasi($d['no_wa']) === null) {
                    throw new Galat('Nomor WA tidak valid.');
                }

                return $d;
            case JenisPerubahan::TambahKeluarga:
                $d = $ambil(['nama', 'hubungan']);
                if (count($d) < 2) {
                    throw new Galat('Nama dan hubungan wajib diisi.');
                }

                return $d;
            case JenisPerubahan::UbahKeluarga:
                $d = $ambil(['nama', 'hubungan']);
                if (! $d) {
                    throw new Galat('Isi nama atau hubungan baru.');
                }

                return $d;
            default:
                return [];
        }
    }
}
