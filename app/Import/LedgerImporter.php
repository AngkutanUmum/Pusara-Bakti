<?php

namespace App\Import;

use App\Enums\AkunKas;
use App\Enums\JenisKas;
use App\Models\ImportIssue;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\SaldoAwal;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/**
 * Impor satu sheet buku kas tahunan: satu baris bernominal = satu kas_transaksi akun `lama`, tanpa pembayaran
 * (setoran RT di buku kas sudah gelondongan; pembayaran hasil impor RT tidak membuat kas, jadi tidak ada hitung ganda).
 * Kunci idempoten: kolom `sumber` = "sheet!baris", termasuk baris yang sudah dihapus (soft delete).
 * Tidak menebak: yang ambigu ditulis ke import_issue.
 */
class LedgerImporter
{
    private const BARIS_CARI_KEPALA = 10;

    private const POLA_KEPALA = [
        'tanggal' => '/^(tgl|tanggal)\b/u',
        'uraian' => '/^(uraian|keterangan|ket)\b/u',
        'masuk' => '/\b(masuk|debet|debit|penerimaan|pemasukan)\b/u', // workbook asli: "Uang" + "Masuk Rp."
        'keluar' => '/\b(keluar|kredit|pengeluaran)\b/u',
        'saldo' => '/^saldo\b/u', // saldo berjalan: hasil hitung, tidak diimpor (dibentuk ulang oleh KasService::saldo)
        'no' => '/^(no\.?|nomor|#)$/u', // nomor urut baris
    ];

    private const PEMINDAHAN = 'Pemindahan Antar Akun';

    private string $sheet;

    private int $kas;

    private int $isu;

    public function impor(string $path, string $sheet): ImportHasil
    {
        $this->sheet = $sheet;
        $this->kas = $this->isu = 0;
        $semua = iterator_to_array(SheetReader::baris($path, $sheet), true);

        DB::transaction(function () use ($semua) {
            $kepala = $this->kenaliKepala($semua);
            if ($kepala === null) {
                $this->isu(null, 'kepala_tidak_ditemukan', 'Kepala kolom Tanggal, Uraian, Masuk dan Keluar tidak ditemukan di '
                    .self::BARIS_CARI_KEPALA.' baris pertama; sheet tidak diimpor.');

                return;
            }
            [$barisKepala, $kolom, $asli] = $kepala;

            // Kolom tak dikenal: kepala yang tidak dikenali, plus kolom tanpa kepala yang berisi data di bawahnya.
            $dikenal = array_flip($kolom);
            $kolomLain = array_diff_key($asli, $dikenal);
            foreach ($semua as $no => $sel) {
                $berisi = array_filter($sel, fn ($v) => $this->teks($v) !== null); // sel berisi spasi saja = kosong
                foreach ($no > $barisKepala ? array_diff_key($berisi, $dikenal) : [] as $kol => $_) {
                    $kolomLain[$kol] ??= 'Kolom '.Coordinate::stringFromColumnIndex($kol + 1);
                }
            }
            ksort($kolomLain);

            $this->imporBaris($semua, $barisKepala, $kolom, $kolomLain);

            if ($kolomLain) {
                $daftar = implode(', ', array_map(fn ($kol, $label) => Coordinate::stringFromColumnIndex($kol + 1).' "'.$label.'"',
                    array_keys($kolomLain), $kolomLain));
                $this->isu($barisKepala, 'kolom_tidak_dikenali', "Kolom tidak dikenali, isinya ditempel ke uraian apa adanya: {$daftar}.");
            }
        });

        return new ImportHasil(isu: $this->isu, kas: $this->kas);
    }

    /** Nama kategori dari kata kunci uraian (config import.kategori_kata_kunci, berurutan); null bila tidak ada yang cocok. */
    public static function kategori(string $uraian): ?string
    {
        $teks = self::normal($uraian);
        foreach (config('import.kategori_kata_kunci') as $kunci => $kategori) {
            if (preg_match('/(?<![\p{L}\p{N}])'.preg_quote(self::normal($kunci), '/').'(?![\p{L}\p{N}])/u', $teks)) {
                return $kategori;
            }
        }

        return null;
    }

    /**
     * Baris kepala = baris pertama (≤ 10) yang punya sel Tanggal, Uraian, Masuk dan Keluar — atau, bila kepala dipecah
     * dua baris seperti workbook asli ("Tgl | Keterangan | Uang | Uang" di atas "Masuk Rp. | Keluar Rp."), gabungan
     * teks baris itu dengan baris tepat di bawahnya; data mulai setelah baris kedua.
     * Per peran dipakai sel pertama dari kiri; sel berikutnya dengan peran sama dianggap tidak dikenali.
     *
     * @return array{int, array<string, int>, array<int, string>}|null [baris kepala terakhir, peran => indeks, indeks => teks asli]
     */
    private function kenaliKepala(array $semua): ?array
    {
        foreach ($semua as $no => $sel) {
            if ($no > self::BARIS_CARI_KEPALA) {
                return null;
            }
            $asli = $this->labelKepala($sel);
            if ($kolom = $this->cocokkanKepala($asli)) {
                return [$no, $kolom, $asli];
            }
            if (isset($semua[$no + 1])) {
                $bawah = $this->labelKepala($semua[$no + 1]);
                $gabung = [];
                foreach (array_keys($asli + $bawah) as $kol) {
                    $gabung[$kol] = trim(($asli[$kol] ?? '').' '.($bawah[$kol] ?? ''));
                }
                ksort($gabung);
                if ($kolom = $this->cocokkanKepala($gabung)) {
                    return [$no + 1, $kolom, $gabung];
                }
            }
        }

        return null;
    }

    /** @return array<int, string> */
    private function labelKepala(array $sel): array
    {
        ksort($sel);

        return array_map(fn ($v) => $this->teks($v) ?? '', $sel);
    }

    /** @return array<string, int>|null peran => indeks kolom, bila keempat kolom wajib ada */
    private function cocokkanKepala(array $label): ?array
    {
        $kolom = [];
        foreach ($label as $kol => $t) {
            foreach (self::POLA_KEPALA as $peran => $pola) {
                if (! isset($kolom[$peran]) && preg_match($pola, mb_strtolower($t))) {
                    $kolom[$peran] = $kol;

                    break;
                }
            }
        }

        return isset($kolom['tanggal'], $kolom['uraian'], $kolom['masuk'], $kolom['keluar']) ? $kolom : null;
    }

    /** @param array<int, string> $kolomLain indeks => label kolom yang tidak dikenali */
    private function imporBaris(array $semua, int $barisKepala, array $kolom, array $kolomLain): void
    {
        $sheetPertama = $this->sheet === (config('import.sheet_kas')[0] ?? null);
        $terakhir = null;       // tanggal terbaca terakhir, diwarisi baris tanpa tanggal
        $tanggalPertama = null; // untuk saldo awal
        $saldoAwal = null;      // [baris, nilai mentah]
        $adaTransaksi = false;  // saldo awal hanya dicari sebelum baris transaksi pertama
        $penutup = $this->barisPenutup($semua, $barisKepala, $kolom);

        foreach ($semua as $no => $sel) {
            if ($no <= $barisKepala) {
                continue;
            }
            $uraian = $this->teks($sel[$kolom['uraian']] ?? null) ?? '';

            if ($penutup !== null && $no > $penutup) {
                $bernominal = $this->teks($sel[$kolom['masuk']] ?? null) !== null || $this->teks($sel[$kolom['keluar']] ?? null) !== null;
                if ($bernominal && preg_match('/^(sub ?total|total|jumlah|saldo|selisih)\b/iu', $uraian)) {
                    $this->isuRingkasan($no, $sel, $kolom);
                } elseif ($bernominal) {
                    $this->isu($no, 'setelah_total', "Baris di bawah Total penutup (baris {$penutup}) dianggap ringkasan saldo, "
                        .'bukan transaksi; tidak diimpor: '.$this->ringkas($sel));
                }

                continue;
            }

            $tanggalMentah = $sel[$kolom['tanggal']] ?? null;
            $tanggal = $tanggalMentah === null ? null : IndoDate::parse($tanggalMentah);
            if ($tanggal !== null) {
                $terakhir = $tanggal;
                $tanggalPertama ??= $tanggal;
            }

            // Baris total/saldo dilewati walau bernominal. Hanya baris "Saldo…" pertama di sheet pertama, sebelum transaksi
            // pertama, yang jadi saldo_awal (workbook asli: "Saldo Kas + BSM per 31 Des 2016"). Di sheet lain itu saldo
            // bawaan tahun sebelumnya (mis. "Saldo awal tahun 2022" di sheet 2023); di bawah transaksi itu saldo akhir.
            if (preg_match('/^(sub ?total|total|jumlah|saldo)\b/iu', $uraian)) {
                if ($sheetPertama && $saldoAwal === null && ! $adaTransaksi && preg_match('/^saldo\b/iu', $uraian)) {
                    $saldoAwal = [$no, $sel[$kolom['saldo'] ?? -1] ?? $sel[$kolom['masuk']] ?? null];
                } else {
                    $this->isuRingkasan($no, $sel, $kolom);
                }

                continue;
            }

            $nominal = [];
            foreach (['masuk', 'keluar'] as $arah) {
                $mentah = $sel[$kolom[$arah]] ?? null;
                $nominal[$arah] = in_array($this->teks($mentah), [null, '-'], true) ? 0 : $this->angka($mentah);
                if ($nominal[$arah] === null || $nominal[$arah] < 0) {
                    $this->isu($no, 'nominal_tidak_terbaca', 'Kolom '.ucfirst($arah)." berisi '{$this->teks($mentah)}', bukan nominal; "
                        .'baris tidak diimpor: '.$this->ringkas($sel));

                    continue 2;
                }
            }
            ['masuk' => $masuk, 'keluar' => $keluar] = $nominal;

            if ($masuk === 0 && $keluar === 0) {
                // Judul atau catatan tanpa angka dilewati; tetapi nominal yang hanya ada di kolom tak dikenal
                // (mis. "Penyerahan infaq ke Yayasan" di kolom Infaq Yayasan sheet 2017) jangan hilang diam-diam.
                $lain = array_filter(array_intersect_key($sel, $kolomLain), fn ($v) => ($this->angka($v) ?? 0) !== 0);
                if ($lain) {
                    $this->isu($no, 'nominal_kolom_lain', 'Nominal hanya ada di kolom tak dikenal ('
                        .implode(', ', array_map(fn ($kol, $v) => "{$kolomLain[$kol]}: {$v}", array_keys($lain), $lain))
                        .'), Masuk dan Keluar kosong; baris tidak diimpor: '.$this->ringkas($sel));
                }

                continue;
            }
            $adaTransaksi = true;
            if ($masuk > 0 && $keluar > 0) {
                $this->isu($no, 'masuk_dan_keluar', 'Masuk dan Keluar sama-sama terisi; baris tidak diimpor: '.$this->ringkas($sel));

                continue;
            }
            if ($uraian === '') {
                $this->isu($no, 'uraian_kosong', 'Nominal tanpa uraian (mungkin subtotal tanpa label); baris tidak diimpor: '.$this->ringkas($sel));

                continue;
            }

            if ($tanggal === null) {
                $teksTanggal = $this->teks($tanggalMentah);
                if ($terakhir === null) {
                    $this->isu($no, $teksTanggal === null ? 'tanggal_kosong' : 'tanggal_tidak_terbaca',
                        ($teksTanggal === null ? 'Tanggal kosong' : "Tanggal '{$teksTanggal}' tidak terbaca")
                        .' dan tidak ada tanggal di atasnya; baris tidak diimpor: '.$this->ringkas($sel));

                    continue;
                }
                if ($teksTanggal !== null) {
                    $this->isu($no, 'tanggal_tidak_terbaca', "Tanggal '{$teksTanggal}' tidak terbaca; memakai tanggal baris di atasnya "
                        .$terakhir->toDateString().': '.$this->ringkas($sel));
                }
            }

            $sumber = "{$this->sheet}!{$no}";
            if (KasTransaksi::withTrashed()->where('sumber', $sumber)->exists()) {
                continue; // sudah diimpor (atau sudah dihapus pengguna — tidak dihidupkan lagi)
            }

            $arah = $masuk > 0 ? JenisKas::Masuk : JenisKas::Keluar;
            $this->periksaPecahan($no, $sel[$kolom[$arah->value]], ucfirst($arah->value));
            $kategori = $this->kategoriBaris($no, $uraian, $arah, $sel);

            $tambahan = [];
            foreach ($kolomLain as $kol => $label) {
                if (($t = $this->teks($sel[$kol] ?? null)) !== null) {
                    $tambahan[] = "{$label}: {$t}";
                }
            }

            $kas = KasTransaksi::create([
                'tanggal' => ($tanggal ?? $terakhir)->toDateString(),
                'kas_kategori_id' => $kategori->id,
                'uraian' => implode('; ', [$uraian, ...$tambahan]),
                'masuk' => $masuk,
                'keluar' => $keluar,
                'akun' => AkunKas::Lama,
                'sumber' => $sumber,
            ]);
            $this->kas++;
            if ($kategori->nama === self::PEMINDAHAN) {
                $this->imbangi($no, $kas);
            }
        }

        if ($saldoAwal !== null) {
            $this->simpanSaldoAwal($saldoAwal[0], $saldoAwal[1], $tanggalPertama);
        }
    }

    /**
     * Total penutup = baris "Total"/"Sub Total" pertama setelah baris bertanggal terakhir. Workbook asli menutup tiap
     * sheet dengan Total lalu ringkasan ("Saldo Akhir", "uang tunai", "Bank (termasuk bagi hasil)", "Anggota baru"),
     * yang tidak boleh terbaca sebagai transaksi. Sub Total di tengah (sebelum tanggal terakhir) bukan penutup.
     */
    private function barisPenutup(array $semua, int $barisKepala, array $kolom): ?int
    {
        $bertanggal = array_filter($semua, fn ($sel, $no) => $no > $barisKepala
            && IndoDate::parse($sel[$kolom['tanggal']] ?? null) !== null, ARRAY_FILTER_USE_BOTH);
        if (! $bertanggal) {
            return null;
        }
        $terakhir = max(array_keys($bertanggal));
        foreach ($semua as $no => $sel) {
            if ($no >= $terakhir && preg_match('/^(sub ?total|total)\b/iu', $this->teks($sel[$kolom['uraian']] ?? null) ?? '')) {
                return $no;
            }
        }

        return null;
    }

    /**
     * Baris Total/Sub Total/Jumlah/Saldo yang bernominal (Masuk atau Keluar) dilewati sebagai ringkasan, tetapi dicatat
     * agar terlihat: bila ternyata transaksi berlabel aneh, pengguna bisa mencatatnya manual. Kolom Saldo berjalan
     * tidak dihitung sebagai nominal (memang tidak pernah diimpor).
     */
    private function isuRingkasan(int $no, array $sel, array $kolom): void
    {
        $nominal = [];
        foreach (['masuk' => 'Masuk', 'keluar' => 'Keluar'] as $arah => $label) {
            $v = $sel[$kolom[$arah]] ?? null;
            if (! in_array($this->teks($v), [null, '-'], true) && $this->angka($v) !== 0) {
                $nominal[] = "{$label} ".($this->angka($v) ?? $this->teks($v));
            }
        }
        if ($nominal) {
            $this->isu($no, 'ringkasan_dilewati', 'Baris ringkasan (Total/Sub Total/Jumlah/Saldo) dilewati, bukan transaksi ('
                .implode(', ', $nominal).'); periksa bila sebenarnya transaksi: '.$this->ringkas($sel));
        }
    }

    /** Kategori dari kata kunci; tidak cocok → Lainnya + isu; arah bertentangan dengan kategori → Lainnya + isu. */
    private function kategoriBaris(int $no, string $uraian, JenisKas $arah, array $sel): KasKategori
    {
        $nama = self::kategori($uraian);
        if ($nama === null) {
            $this->isu($no, 'kategori_tebakan', "Uraian '{$uraian}' tidak cocok dengan kata kunci mana pun; dicatat sebagai Lainnya.");

            return KasKategori::where('nama', 'Lainnya')->firstOrFail();
        }

        // Kategori lama yang bukan kategori tetap (TPU, Bensin, ...) dibuat saat pertama muncul, searah baris itu.
        $kategori = KasKategori::firstOrCreate(['nama' => $nama], ['jenis' => $arah]);
        if ($kategori->jenis !== null && $kategori->jenis !== $arah) {
            $this->isu($no, 'arah_kategori', "Uraian '{$uraian}' cocok dengan kategori {$nama} (kas {$kategori->jenis->value}) "
                ."tetapi nominal ada di kolom {$arah->value}; dicatat sebagai Lainnya: ".$this->ringkas($sel));

            return KasKategori::where('nama', 'Lainnya')->firstOrFail();
        }

        return $kategori;
    }

    /**
     * Pemindahan antar akun di buku lama (mis. kas tunai disetor ke BSM) terjadi di dalam satu akun gabungan `lama`,
     * jadi bukan pemasukan/pengeluaran: dibuat baris penyeimbang berarah kebalikan (sumber "<sheet>!<baris>#imbang")
     * agar bersih nol, plus satu isu agar pengguna mengonfirmasi. Komponen bagi hasil tidak dipisah otomatis.
     */
    private function imbangi(int $no, KasTransaksi $kas): void
    {
        $sumber = "{$kas->sumber}#imbang";
        if (! KasTransaksi::withTrashed()->where('sumber', $sumber)->exists()) {
            KasTransaksi::create([
                'tanggal' => $kas->tanggal->toDateString(),
                'kas_kategori_id' => $kas->kas_kategori_id,
                'uraian' => "Penyeimbang pemindahan internal akun lama: {$kas->uraian}",
                'masuk' => $kas->keluar,
                'keluar' => $kas->masuk,
                'akun' => AkunKas::Lama,
                'sumber' => $sumber,
            ]);
            $this->kas++;
        }
        $nominal = max($kas->masuk, $kas->keluar);
        $this->isu($no, 'pemindahan_internal', "'{$kas->uraian}' ({$nominal}) dianggap pemindahan di dalam akun lama (mis. kas ke bank), "
            .'bukan pengeluaran/pemasukan; diberi baris penyeimbang sehingga saldo tidak berubah. Mohon konfirmasi.'
            .(preg_match('/bagi\s*hasil/iu', $kas->uraian)
                ? ' Uraian menyebut bagi hasil: bila sebagian nominal adalah bagi hasil bank (pendapatan), bagian itu perlu dicatat terpisah.'
                : ''));
    }

    /**
     * Saldo awal akun lama = saldo baris "Saldo awal" sheet pertama, bertanggal 31 Des tahun sebelum tanggal pertama sheet
     * (workbook asli: "Saldo Kas + BSM per 31 Des 2016", transaksi pertama Jan 2017), sehingga laporan tahun pertama
     * menampilkannya sebagai saldo awal. Saldo awal akun lama yang sudah ada dengan nominal sama tetapi tanggal lain
     * (impor versi lama: sehari sebelum tanggal pertama) dipindah tanggalnya, tidak digandakan.
     */
    private function simpanSaldoAwal(int $no, mixed $mentah, ?CarbonImmutable $tanggalPertama): void
    {
        $jumlah = $this->angka($mentah);
        if ($jumlah === null || $jumlah < 0 || $tanggalPertama === null) {
            $this->isu($no, 'saldo_awal_tidak_terbaca', ($jumlah === null || $jumlah < 0 ? 'Nominal saldo awal tidak terbaca' : 'Sheet tidak punya tanggal')
                .'; saldo awal tidak disimpan.');

            return;
        }
        $tanggal = CarbonImmutable::create($tanggalPertama->year - 1, 12, 31)->toDateString();

        $ada = SaldoAwal::where('akun', AkunKas::Lama->value)->first();
        if ($ada === null) {
            $this->periksaPecahan($no, $mentah, 'Saldo awal');
            SaldoAwal::create(['akun' => AkunKas::Lama, 'tanggal' => $tanggal, 'jumlah' => $jumlah]);
        } elseif ($ada->jumlah !== $jumlah) {
            $this->isu($no, 'saldo_awal_berbeda', "Saldo awal akun lama sudah ada ({$ada->jumlah} per {$ada->tanggal->toDateString()}); "
                ."nilai sheet ({$jumlah} per {$tanggal}) tidak disimpan.");
        } elseif ($ada->tanggal->toDateString() !== $tanggal) {
            $ada->update(['tanggal' => $tanggal]);
        }
    }

    /** Angka rupiah: numerik, atau teks "150000" / "150.000" / "Rp 150.000". Kosong → null; teks lain → null. */
    private function angka(mixed $v): ?int
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_int($v) || is_float($v)) {
            return (int) round($v);
        }
        if (! is_string($v)) {
            return null;
        }
        if (preg_match('/^(?:rp\.?\s*)?(-?\d{1,3}(?:[.,]\d{3})+|-?\d+)$/iu', trim($v), $m)) {
            return (int) preg_replace('/[.,]/', '', $m[1]);
        }

        return null;
    }

    /** Rupiah disimpan bulat; nominal berpecahan (mis. bagi hasil bank) dibulatkan dan dicatat agar selisihnya terlihat. */
    private function periksaPecahan(int $no, mixed $mentah, string $label): void
    {
        if (is_float($mentah) && $mentah !== round($mentah)) {
            $this->isu($no, 'nominal_pecahan', "{$label} berisi {$mentah}, dibulatkan ke ".$this->angka($mentah).' rupiah.');
        }
    }

    /** Sel berformat tanggal menjadi Y-m-d; teks dirapikan; kosong → null. */
    private function teks(mixed $v): ?string
    {
        if ($v instanceof DateTimeInterface) {
            return $v->format('Y-m-d');
        }
        $t = trim(preg_replace('/\s+/u', ' ', (string) $v));

        return $t === '' ? null : $t;
    }

    private static function normal(string $s): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s)));
    }

    private function ringkas(array $sel): string
    {
        return implode(' | ', array_map(fn ($v) => $this->teks($v) ?? '', $sel));
    }

    private function isu(?int $baris, string $jenis, string $pesan): void
    {
        $isu = ImportIssue::firstOrCreate(['sheet' => $this->sheet, 'baris' => $baris, 'jenis' => $jenis, 'pesan' => $pesan]);
        if ($isu->wasRecentlyCreated) {
            $this->isu++;
        }
    }
}
