<?php

namespace App\Import;

use App\Enums\AkunKas;
use App\Models\Anggota;
use App\Models\KasTransaksi;
use App\Models\Tagihan;
use App\Models\TarifIuran;
use App\Services\PembayaranService;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;

/** Membaca berkas impor iuran dan memeriksa formatnya; belum menyimpan apa pun. */
class ImporIuran
{
    public const KATA_KUNCI_WAJIB = ['Nama', 'RW', 'RT', 'Tahun', 'Tanggal', 'Jumlah'];

    public const KATA_KUNCI_OPSIONAL = ['Akun', 'Keterangan']; // rincian infaq dihitung dari tarif (yayasan dulu)

    public const MAKS_BARIS = 2000;

    /** Periksa ulang lalu catat semua baris dalam satu transaksi; berkas bermasalah tidak menulis apa pun. */
    public static function impor(string $path, AkunKas $akunBawaan): HasilPeriksaIuran
    {
        $hasil = self::periksa($path, $akunBawaan);
        if (! $hasil->bisaImpor()) {
            return $hasil;
        }

        DB::transaction(function () use ($hasil) {
            $layanan = app(PembayaranService::class);
            foreach ($hasil->baris as $b) {
                $a = Anggota::findOrFail($b['anggota_id']);
                $tagihan = Tagihan::firstOrCreate(['anggota_id' => $a->id, 'tahun' => $b['tahun']], ['kartu_keluarga_id' => $a->kartu_keluarga_id]);
                // Satu baris berkas = satu pembayaran untuk tagihan orang itu di tahun itu; kelebihan jadi Infaq.
                $layanan->bayar($a->kartuKeluarga, $b['tanggal'], $b['jumlah'], $b['akun'], $b['keterangan'], tagihan: collect([$tagihan]));
            }
        });

        return $hasil;
    }

    public static function periksa(string $path, AkunKas $akunBawaan): HasilPeriksaIuran
    {
        try {
            $lembar = IOFactory::createReader('Xlsx')->load($path)->getSheet(0)->toArray(null, true, false, true);
        } catch (\Throwable) {
            return new HasilPeriksaIuran(galat: ['Berkas tidak bisa dibaca sebagai Excel (.xlsx). Pastikan berkas disimpan sebagai .xlsx, lalu unggah lagi.']);
        }

        [$noKepala, $kolom, $ganda] = self::cariKepala($lembar);
        $hilang = array_values(array_diff(self::KATA_KUNCI_WAJIB, array_keys($kolom)));
        if ($hilang !== []) {
            return new HasilPeriksaIuran(galat: ['Kolom wajib tidak ditemukan: '.implode(', ', $hilang)
                .'. Kolom yang diterima: '.implode(', ', [...self::KATA_KUNCI_WAJIB, ...self::KATA_KUNCI_OPSIONAL]).'.']);
        }

        foreach ($ganda as $kata => $huruf) {
            return new HasilPeriksaIuran(galat: ["Kolom {$kata} ditemukan lebih dari sekali (kolom ".implode(' dan ', $huruf)."); sisakan satu kolom {$kata}."]);
        }

        $data = [];
        $noKosong = null;
        $peringatan = [];
        foreach ($lembar as $no => $sel) {
            if ($no <= $noKepala) {
                continue;
            }
            if (self::kosong($sel)) {
                $noKosong ??= $no; // data berhenti di baris kosong pertama
            } elseif ($noKosong !== null) {
                $peringatan[] = "Ada data di bawah baris kosong {$noKosong} yang tidak ikut diperiksa. Hapus baris kosong itu bila data di bawahnya perlu diimpor.";
                break;
            } else {
                $data[$no] = $sel;
            }
        }
        if (count($data) > self::MAKS_BARIS) {
            return new HasilPeriksaIuran(galat: ['Berkas berisi '.count($data).' baris data; paling banyak '.self::MAKS_BARIS.' baris.']);
        }

        // Dimuat sekali per berkas, bukan per baris.
        // Kolom RW berkas berisi nomor RW, atau nama kawasan untuk kawasan tanpa RW (mis. "Sigma").
        // shortcut: RW/RT yang sama di dua kawasan bernomor akan tertukar; tambah kolom Kawasan di berkas bila itu terjadi.
        // Semua orang dicocokkan di lokasi kepala KK-nya (tanggungan tanpa alamat sendiri ikut kepala).
        $area = function (Anggota $a): string {
            ['kawasan' => $kawasan, 'rw' => $rw, 'rt' => $rt] = $a->lokasi();

            return $rw !== null ? self::kunciArea((string) $rw).'|'.self::kunciArea((string) $rt) : self::kunciArea($kawasan).'|';
        };
        $orang = Anggota::with('kartuKeluarga.kepala')->get();
        $wilayah = $orang->map($area)->flip();
        $anggota = $orang->groupBy(fn ($a) => $area($a).'|'.NameNormalizer::normal($a->nama));
        $tagihan = Tagihan::where('tahun', '>=', 2025)->with('tarif')->get()->keyBy(fn ($t) => $t->anggota_id.'|'.$t->tahun);
        $kas = KasTransaksi::whereIn('tagihan_id', $tagihan->pluck('id'))->get(['tagihan_id', 'tanggal', 'masuk', 'kode_pembayaran']);
        $terbayar = $kas->groupBy('tagihan_id')->map->sum('masuk')->all();
        // Duplikat = pembayaran (satu kode) untuk tagihan yang sama, tanggal sama, dan total yang sama.
        $kunciAda = KasTransaksi::whereIn('kode_pembayaran', $kas->pluck('kode_pembayaran')->filter()->unique())->get()
            ->groupBy('kode_pembayaran')
            ->mapWithKeys(fn ($g) => [self::kunci($g->whereNotNull('tagihan_id')->first()?->tagihan_id ?? 0, $g->first()->tanggal, (int) $g->sum('masuk')) => true])
            ->all();

        $galat = $baris = $nonAktif = $lebihBayar = [];
        foreach ($data as $no => $sel) {
            $nilai = fn (string $k) => isset($kolom[$k]) ? ($sel[$kolom[$k]] ?? null) : null;
            $salah = [];
            $err = function (string $pesan) use (&$salah, $no) {
                $salah[] = "Baris {$no}: {$pesan}";
            };

            $tahun = self::bulat($nilai('Tahun'), 1);
            $tahun ?? $err('Tahun harus berupa angka.');

            $tanggal = IndoDate::parse($nilai('Tanggal'));
            if ($tanggal === null) {
                $err('Tanggal tidak terbaca.');
            } elseif ($tanggal->isAfter(now()->endOfDay())) {
                $err('Tanggal tidak boleh di masa depan.');
            }

            $jumlah = self::bulat($nilai('Jumlah'), 1, true);
            $jumlah ?? $err('Jumlah harus bilangan bulat lebih dari 0, misalnya 125000 atau 125.000.');

            $akun = $akunBawaan;
            $teksAkun = mb_strtolower(trim((string) $nilai('Akun')));
            if ($teksAkun !== '') {
                $akun = match ($teksAkun) {
                    'bsi' => AkunKas::Bsi,
                    'tunai' => AkunKas::Tunai,
                    default => null,
                };
                $akun ?? $err('Akun harus BSI atau Tunai.');
                $akun ??= $akunBawaan;
            }

            $keterangan = trim((string) $nilai('Keterangan')) ?: null;

            $tarif = null;
            if ($tahun !== null && $jumlah !== null) {
                $tarif = $tahun >= 2025 ? TarifIuran::untukTahun($tahun) : null;
                if ($tahun < 2025) {
                    $err("Tahun {$tahun} tidak diterima; impor hanya untuk tahun 2025 ke atas.");
                } elseif ($tarif === null) {
                    $err("Tahun {$tahun} belum punya tarif iuran.");
                }
            }

            $anggotaId = null;
            if ($salah === [] && $tarif !== null) {
                $rt = trim((string) $nilai('RT'));
                $rw = trim((string) $nilai('RW'));
                $nama = trim((string) $nilai('Nama'));
                $kunciArea = self::kunciArea($rw).'|'.self::kunciArea($rt);
                $cocok = $anggota->get($kunciArea.'|'.NameNormalizer::normal($nama));
                if (! $wilayah->has($kunciArea)) {
                    $err('Wilayah RW '.$rw.($rt !== '' ? ' RT '.$rt : '').' tidak ditemukan.');
                } elseif (! $cocok) {
                    $err("Nama {$nama} tidak ditemukan di RW {$rw}".($rt !== '' ? " RT {$rt}" : '').'.');
                } elseif ($cocok->count() > 1) {
                    $err("Ada lebih dari satu anggota bernama {$nama} di RW {$rw}".($rt !== '' ? " RT {$rt}" : '').'.');
                } else {
                    $a = $cocok->first();
                    $anggotaId = $a->id;
                    $t = $tagihan->get($a->id.'|'.$tahun);
                    if ($a->tahun_gabung !== null && $tahun < $a->tahun_gabung) {
                        $err("{$a->nama} bergabung tahun {$a->tahun_gabung}, belum wajib iuran {$tahun}.");
                    } elseif ($t?->diputihkan()) {
                        $err("Tagihan {$a->nama} tahun {$tahun} sudah diputihkan.");
                    } else {
                        $kunci = self::kunci($t?->id ?? 'baru'.$a->id.'|'.$tahun, $tanggal, $jumlah);
                        if (isset($kunciAda[$kunci])) {
                            $err("Pembayaran {$a->nama} tahun {$tahun} tanggal {$tanggal->format('d-m-Y')} sebesar {$jumlah} sudah ada (duplikat).");
                        } else {
                            $kunciAda[$kunci] = true;
                            $sudah = $terbayar[$t?->id ?? 'baru'.$a->id.'|'.$tahun] ?? 0;
                            if ($sudah + $jumlah > $tarif->nominal) {
                                $lebihBayar[] = "Baris {$no}: {$a->nama} tahun {$tahun} akan terbayar lebih dari tagihan.";
                            }
                            $terbayar[$t?->id ?? 'baru'.$a->id.'|'.$tahun] = $sudah + $jumlah;
                            if (! $a->aktif()) {
                                $nonAktif[] = "Baris {$no}: {$a->nama} berstatus ".($a->meninggal() ? 'Meninggal' : 'Tidak aktif').'.';
                            }
                        }
                    }
                }
            }

            if ($salah === [] && $tarif !== null) {
                $baris[] = ['baris' => $no, 'anggota_id' => $anggotaId, 'tahun' => $tahun, 'tanggal' => $tanggal,
                    'jumlah' => $jumlah, 'akun' => $akun, 'keterangan' => $keterangan];
            }
            array_push($galat, ...$salah);
        }

        return new HasilPeriksaIuran(galat: $galat, baris: $baris, nonAktif: $nonAktif, lebihBayar: $lebihBayar, peringatan: $peringatan);
    }

    /**
     * Baris kepala = baris dengan kata kunci wajib terbanyak (pertama bila sama).
     *
     * @return array{0:int, 1:array<string,string>, 2:array<string,list<string>>} nomor baris, kata kunci => huruf kolom, kata kunci yang cocok di lebih dari satu kolom
     */
    private static function cariKepala(array $lembar): array
    {
        $semua = [...self::KATA_KUNCI_WAJIB, ...self::KATA_KUNCI_OPSIONAL];
        usort($semua, fn ($a, $b) => strlen($b) <=> strlen($a)); // yang panjang dulu

        $terbaik = [0, []];
        foreach ($lembar as $no => $sel) {
            $kolom = [];
            foreach ($sel as $huruf => $isi) {
                $teks = mb_strtolower((string) $isi);
                foreach ($semua as $kata) {
                    if (str_contains($teks, mb_strtolower($kata))) {
                        $kolom[$kata][] = $huruf;
                        break;
                    }
                }
            }
            $cocok = count(array_intersect(self::KATA_KUNCI_WAJIB, array_keys($kolom)));
            if ($cocok > count(array_intersect(self::KATA_KUNCI_WAJIB, array_keys($terbaik[1])))) {
                $terbaik = [$no, $kolom];
            }
        }

        $ganda = array_filter($terbaik[1], fn ($h) => count($h) > 1);

        return [$terbaik[0], array_map(fn ($h) => $h[0], $terbaik[1]), $ganda];
    }

    /** RW/RT tanpa beda huruf besar/kecil; angka dibandingkan sebagai bilangan ("01" = 1 = "1"). */
    private static function kunciArea(?string $v): string
    {
        $v = mb_strtolower(trim((string) $v));

        return ctype_digit($v) ? (string) (int) $v : $v;
    }

    private static function kunci(int|string $tagihan, mixed $tanggal, int $jumlah): string
    {
        return $tagihan.'|'.$tanggal->format('Y-m-d').'|'.$jumlah;
    }

    private static function kosong(array $sel): bool
    {
        return array_filter($sel, fn ($v) => ! self::kosongSel($v)) === [];
    }

    private static function kosongSel(mixed $v): bool
    {
        return $v === null || trim((string) $v) === '';
    }

    /** Bilangan bulat >= $min dari angka Excel atau teks ("125.000", "Rp 125.000"); selain itu null. */
    private static function bulat(mixed $nilai, int $min, bool $titikRibuan = false): ?int
    {
        if (is_int($nilai) || (is_float($nilai) && floor($nilai) === $nilai)) {
            $n = (int) $nilai;
        } elseif (is_string($nilai)) {
            $bersih = preg_replace('/\s+/', '', preg_replace('/^\s*rp/i', '', $nilai));
            // Titik hanya boleh sebagai pemisah ribuan ("125.000"); "125.5" ditolak, tidak ditebak.
            $pola = $titikRibuan ? '/^(\d+|\d{1,3}(\.\d{3})+)$/' : '/^\d+$/';
            if (! preg_match($pola, $bersih)) {
                return null;
            }
            $n = (int) str_replace('.', '', $bersih);
        } else {
            return null;
        }

        return $n >= $min ? $n : null;
    }
}
