<?php

namespace App\Import;

use App\Enums\StatusAnggota;
use App\Models\Anggota;
use App\Models\ImportIssue;
use App\Models\KartuKeluarga;
use App\Models\KasTransaksi;
use App\Models\Tagihan;
use App\Models\TarifIuran;
use App\Services\PembayaranService;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/**
 * Impor satu sheet per RT: satu baris = satu anggota, per tahun ≥ 2017 satu pembayaran dari_impor.
 * Tidak menebak: yang ambigu ditulis ke import_issue. Aman dijalankan ulang (lihat laporan Tugas 7).
 */
class RtSheetImporter
{
    private const TAHUN_MIN = 2017;

    private const BARIS_CARI_KEPALA = 10;

    private string $sheet;

    private int $anggota;

    private int $pembayaran;

    private int $isu;

    public function __construct(private PembayaranService $service = new PembayaranService) {}

    /** @param array{kawasan: ?string, rw: ?int, rt: ?int} $lokasi lokasi sheet dari config import.sheet_wilayah */
    public function impor(string $path, string $sheet, array $lokasi): ImportHasil
    {
        $this->sheet = $sheet;
        $this->anggota = $this->pembayaran = $this->isu = 0;
        $semua = iterator_to_array(SheetReader::baris($path, $sheet), true);

        DB::transaction(function () use ($semua, $lokasi) {
            $kepala = $this->kenaliKepala($semua);
            if ($kepala === null) {
                $this->isu(null, 'kepala_tidak_ditemukan', 'Kepala kolom "Nama" dan "Lunas YYYY" tidak ditemukan di '
                    .self::BARIS_CARI_KEPALA.' baris pertama; sheet tidak diimpor.');

                return;
            }

            $terlihat = []; // nama_normal => [nama, baris]
            $kolomLain = array_diff_key($kepala['teks'], $kepala['dikenal']); // indeks => label, termasuk kolom tanpa kepala berisi data
            $ringkasan = null; // [baris Total, [baris => isi]] selama berada di blok ringkasan di bawah Total
            foreach ($semua as $no => $sel) {
                $sel = array_filter($sel, fn ($v) => $this->teks($v) !== null); // sel berisi spasi saja = kosong
                if ($no <= $kepala['baris'] || ! $sel) {
                    continue;
                }
                if ($ringkasan !== null) {
                    // Di bawah Total hanya ada ringkasan ("Rincian pembukuan", "Jumlah anggota…", "Anggota baru"),
                    // kecuali bila muncul kepala baru: blok anggota kedua di sheet yang sama (mis. Cilepuk 2 di "clp. gab").
                    $baru = $this->kepalaBaris($no, $sel);
                    if ($baru === null) {
                        $ringkasan[1][$no] = $this->ringkas($sel);

                        continue;
                    }
                    $this->isuRingkasan($ringkasan);
                    $this->isuKolomLain($kepala['baris'], $kolomLain);
                    [$kepala, $ringkasan] = [$baru, null];
                    $kolomLain = array_diff_key($kepala['teks'], $kepala['dikenal']);

                    continue;
                }
                if (preg_match('/^(sub ?total|total|jumlah)\b/iu', $this->teks($sel[$kepala['nama']] ?? null) ?? '')) {
                    $ringkasan = [$no, []]; // baris total, bukan anggota; yang di bawahnya ringkasan

                    continue;
                }
                foreach (array_diff_key($sel, $kepala['dikenal']) as $kol => $_) {
                    $kolomLain[$kol] ??= null;
                }
                $this->imporBaris($no, $sel, $kepala, $this->labelKolom($kolomLain), $lokasi, $terlihat);
            }
            if ($ringkasan !== null) {
                $this->isuRingkasan($ringkasan);
            }
            $this->isuKolomLain($kepala['baris'], $kolomLain);
            $this->periksaNamaMirip($terlihat);
            if ($this->pembayaran > 0) {
                $this->isu(null, 'akun_kosong', "{$this->pembayaran} pembayaran dari sheet ini dicatat tanpa akun kas. "
                    ."Lengkapi lewat Kas → filter 'Akun belum diisi'.");
            }
            if ($this->anggota > 0) {
                $this->isu(null, 'jenis_kelamin_kosong', "{$this->anggota} anggota dari sheet ini belum punya jenis kelamin. "
                    ."Lengkapi lewat Anggota → filter 'Jenis kelamin belum diisi'.");
            }
        });

        return new ImportHasil($this->anggota, $this->pembayaran, $this->isu);
    }

    /** @param array{int, array<int, string>} $ringkasan */
    private function isuRingkasan(array $ringkasan): void
    {
        [$total, $isi] = $ringkasan;
        if ($isi) {
            $this->isu($total, 'ringkasan_dilewati', "Baris di bawah Total (baris {$total}) dianggap ringkasan, bukan anggota; tidak diimpor: "
                .implode('; ', array_map(fn ($no, $t) => "{$no}: {$t}", array_keys($isi), $isi)));
        }
    }

    private function isuKolomLain(int $barisKepala, array $kolomLain): void
    {
        if ($kolomLain) {
            ksort($kolomLain);
            $daftar = implode(', ', array_map(fn ($kol, $label) => Coordinate::stringFromColumnIndex($kol + 1).' "'.$label.'"',
                array_keys($kolomLain), $this->labelKolom($kolomLain)));
            $this->isu($barisKepala, 'kolom_tidak_dikenali', "Kolom tidak dikenali, isinya disalin ke catatan anggota apa adanya: {$daftar}.");
        }
    }

    /** Kepala pertama dalam 10 baris pertama. */
    private function kenaliKepala(array $semua): ?array
    {
        foreach ($semua as $no => $sel) {
            if ($no > self::BARIS_CARI_KEPALA) {
                return null;
            }
            if ($kepala = $this->kepalaBaris($no, $sel)) {
                return $kepala;
            }
        }

        return null;
    }

    /**
     * Baris kepala = punya sel "Nama…" dan minimal satu kolom nominal tahun. Workbook asli tidak rapi, jadi kelompok
     * tahun ditentukan oleh kolom NOMINAL, bukan oleh tahun di label kolom lain:
     * - kolom nominal: "Lunas YYYY" / "Bayar YYYY" (kuat) atau hanya angka tahun "2018" (lemah);
     * - kolom status/infaq/keterangan ikut kolom nominal terakhir di kirinya, walau labelnya bertahun lain
     *   ("Status byr 2017" di kelompok 2018 adalah salah label yang nyata di workbook);
     * - kolom nominal bertahun sama tepat di kanan kolom nominal kelompoknya = kolom status ("Lunas 2018 | Lunas 2018",
     *   "Bayar 2021 | Lunas 2021", "2021 | Lunas 2021" — isinya angka 1);
     * - kolom tahun polos kalah dari "Lunas YYYY" eksplisit yang muncul belakangan (bukan bersebelahan): itu catatan;
     * - kolom yang tidak dikenali (termasuk peran ganda) tidak dibuang: isinya disalin ke catatan anggota.
     *
     * @return array{baris:int, nama:int, no:?int, tahun:array<int, array<string, int>>, dikenal:array<int, true>, teks:array<int, string>}|null
     */
    private function kepalaBaris(int $no, array $sel): ?array
    {
        ksort($sel);
        $asli = array_map(fn ($v) => $this->teks($v) ?? '', $sel);
        $nominal = []; // indeks => [tahun, kuat]
        $peran = [];
        $kolomNama = $kolomNo = null;
        foreach ($asli as $kol => $label) {
            $t = mb_strtolower($label);
            if ($kolomNama === null && preg_match('/^nama\b/u', $t)) {
                $kolomNama = $kol;
            } elseif ($kolomNo === null && preg_match('/^(no\.?|nomor|#)$/u', $t)) {
                $kolomNo = $kol;
            } elseif (preg_match('/^(lunas|bayar)\b.*?\b((?:19|20)\d{2})\b/u', $t, $m)) {
                $nominal[$kol] = [(int) $m[2], true];
            } elseif (preg_match('/^((?:19|20)\d{2})$/', $t, $m)) {
                $nominal[$kol] = [(int) $m[1], false];
            } elseif ($p = match (true) {
                str_starts_with($t, 'status') => 'status',
                (bool) preg_match('/^i?nfaq ?(ke )?y/u', $t) => 'yayasan',
                (bool) preg_match('/^i?nfaq ?(ke )?pb/u', $t) => 'pb',
                str_starts_with($t, 'ket') => 'ket',
                default => null,
            }) {
                $peran[$kol] = $p;
            }
        }
        if ($kolomNama === null || ! $nominal) {
            return null;
        }

        $kolomTahun = [];
        $dikenal = [$kolomNama => true] + ($kolomNo !== null ? [$kolomNo => true] : []);
        $tahun = null;
        foreach ($asli as $kol => $_) {
            if (isset($nominal[$kol])) {
                [$y, $kuat] = $nominal[$kol];
                if ($tahun === $y && ($kolomTahun[$y]['lunas'] ?? null) === $kol - 1 && ! isset($kolomTahun[$y]['status'])) {
                    $kolomTahun[$y]['status'] = $kol;
                } elseif (! $kuat && array_filter($nominal, fn ($n, $k) => $n === [$y, true] && $k > $kol + 1, ARRAY_FILTER_USE_BOTH)) {
                    continue; // tahun polos yang kalah dari "Lunas YYYY" eksplisit di kanan
                } elseif (isset($kolomTahun[$y]['lunas'])) {
                    continue; // nominal ganda untuk tahun yang sama
                } else {
                    $kolomTahun[$y]['lunas'] = $kol;
                    $tahun = $y;
                }
                $dikenal[$kol] = true;
            } elseif (isset($peran[$kol]) && $tahun !== null && ! isset($kolomTahun[$tahun][$peran[$kol]])) {
                $kolomTahun[$tahun][$peran[$kol]] = $kol;
                $dikenal[$kol] = true;
            }
        }

        return ['baris' => $no, 'nama' => $kolomNama, 'no' => $kolomNo, 'tahun' => $kolomTahun, 'dikenal' => $dikenal, 'teks' => $asli];
    }

    /** @param array<int, string> $kolomLain indeks => label kolom yang tidak dikenali */
    private function imporBaris(int $no, array $sel, array $kepala, array $kolomLain, array $lokasi, array &$terlihat): void
    {
        ['nama' => $kolomNama, 'tahun' => $kolomTahun] = $kepala;
        $mentah = trim(preg_replace('/\s+/u', ' ', (string) ($sel[$kolomNama] ?? '')));

        if (preg_match('/^(sub ?total|total|jumlah)\b/iu', $mentah)) {
            return; // baris total, bukan anggota
        }

        if (preg_match('/^sisa\b/iu', $mentah)) {
            // "Sisa buku 2016" / "Sisa pembukuan 2016": saldo bawaan RT, bukan orang. Isinya tetap terlihat di isu.
            $this->isu($no, 'bukan_anggota', "Baris '{$mentah}' dianggap saldo/catatan, bukan anggota; tidak diimpor: ".$this->ringkas($sel));

            return;
        }

        $n = NameNormalizer::pisah($mentah);
        if ($n['nama'] === '') {
            $lain = array_diff_key($sel, [$kolomNama => true, $kepala['no'] ?? 0 => true]);
            if ($lain) {
                $this->isu($no, 'baris_tanpa_nama', 'Baris berisi data tetapi nama kosong: '.$this->ringkas($sel).'; tidak diimpor.');
            }

            return;
        }

        $kunci = NameNormalizer::normal($n['nama']);
        if (isset($terlihat[$kunci])) {
            $this->isu($no, 'nama_ganda', "Nama '{$n['nama']}' sudah ada di baris {$terlihat[$kunci][1]} sheet ini; "
                .'baris ini tidak diimpor: '.$this->ringkas($sel));

            return;
        }
        $terlihat[$kunci] = [$n['nama'], $no];

        $catatan = $n['catatan'] !== null ? [$n['catatan']] : [];
        $teksStatus = [$mentah];
        $rencana = [];

        ksort($kolomTahun);
        foreach ($kolomTahun as $tahun => $kol) {
            $nilai = array_map(fn ($k) => $sel[$k] ?? null, $kol);
            $status = $this->teks($nilai['status'] ?? null);
            $ket = $this->teks($nilai['ket'] ?? null);
            array_push($teksStatus, $status, $ket);

            $bayar = $tahun >= self::TAHUN_MIN ? $this->rencanaBayar($no, $n['nama'], $tahun, $nilai, $status, $ket) : null;
            if ($bayar !== null) {
                $rencana[$tahun] = $bayar;
            } elseif ($ringkas = $this->ringkasTahun($nilai)) {
                $catatan[] = "Data {$tahun}: {$ringkas}";
            }
        }

        foreach ($kolomLain as $kol => $label) {
            if (($t = $this->teks($sel[$kol] ?? null)) !== null) {
                $catatan[] = "{$label}: {$t}";
            }
        }

        // Anggota yang sudah ada tidak diubah, jadi catatan tidak pernah ditambahkan dua kali.
        $anggota = Anggota::diLokasi($lokasi)->where('nama_normal', $kunci)->first();
        if ($anggota === null) {
            $wafat = $this->wafat(implode(' ', array_filter($teksStatus)));
            if ($wafat) {
                $this->isu($no, 'meninggal_tanpa_tanggal', "'{$n['nama']}' ditandai meninggal di workbook tetapi tanggalnya tidak "
                    .'diketahui; dicatat Tidak aktif. Bila perlu, catat lewat kasus kematian.');
            }
            // Satu baris workbook = satu KK; jenis kelamin tidak ada di workbook (dilaporkan sekali per sheet).
            $anggota = KartuKeluarga::buatDengan([
                'nama' => $n['nama'],
                'nama_normal' => $kunci,
                'kawasan' => $lokasi['kawasan'], 'rw' => $lokasi['rw'], 'rt' => $lokasi['rt'],
                'status_keanggotaan' => $wafat || $this->pindah(implode(' ', array_filter($teksStatus))) ? StatusAnggota::TidakAktif : StatusAnggota::Aktif,
                'tahun_gabung' => $n['tahun_gabung'] ?? ($rencana ? min(array_keys($rencana)) : null),
                'catatan' => $catatan ? implode("\n", $catatan) : null,
                'legacy_name' => $mentah,
            ]);
            $this->anggota++;
        }

        foreach ($rencana as $tahun => $b) {
            // Workbook hanya mengenal kepala KK; tagihan historis dibuat untuknya saja.
            $tagihan = Tagihan::firstOrCreate(['anggota_id' => $anggota->id, 'tahun' => $tahun], ['kartu_keluarga_id' => $anggota->kartu_keluarga_id]);
            $sumber = "{$this->sheet}!{$anggota->id}!{$tahun}"; // kunci idempoten: satu pembayaran per orang per tahun per sheet
            if (KasTransaksi::withTrashed()->where('sumber', 'like', $sumber.'#%')->exists()) {
                continue; // sudah diimpor (atau sudah dihapus pengguna — tidak dihidupkan lagi)
            }
            $this->service->bayar($anggota->kartuKeluarga, $b['tanggal'], $b['jumlah'], null, $b['keterangan'],
                dariImpor: true, tagihan: collect([$tagihan]), sumber: $sumber);
            $this->pembayaran++;
        }
    }

    /** @return array{tanggal:CarbonImmutable, jumlah:int, keterangan:?string}|null */
    private function rencanaBayar(int $no, string $nama, int $tahun, array $nilai, ?string $status, ?string $ket): ?array
    {
        $lunas = $nilai['lunas'] ?? null;
        $jumlah = $this->angka($lunas);
        $yayasan = $this->angka($nilai['yayasan'] ?? null);
        $pb = $this->angka($nilai['pb'] ?? null);

        if ($lunas === null) {
            if (($nilai['yayasan'] ?? null) !== null || ($nilai['pb'] ?? null) !== null) {
                $this->isu($no, 'nominal_tidak_terbaca', "{$nama}: Lunas {$tahun} kosong tetapi kolom infaq terisi "
                    .'('.$this->ringkasTahun($nilai).'); tidak diimpor.');
            }

            return null;
        }

        foreach (['Lunas' => [$lunas, $jumlah], 'Infaq Yysn' => [$nilai['yayasan'] ?? null, $yayasan], 'Infaq PB' => [$nilai['pb'] ?? null, $pb]] as $label => [$asli, $angka]) {
            if ($asli !== null && ($angka === null || $angka < 0)) {
                $this->isu($no, 'nominal_tidak_terbaca', "{$nama}: {$label} {$tahun} berisi '{$asli}', bukan angka; tidak diimpor.");

                return null;
            }
        }

        if ($jumlah === 0) {
            return null;
        }

        // Rincian infaq di workbook hanya diperiksa konsistensinya; pembagian yayasan/PB dihitung ulang dari tarif.
        if ($jumlah - (int) $yayasan - (int) $pb < 0) {
            $this->isu($no, 'nominal_tidak_konsisten', "{$nama}: {$tahun} Infaq Yysn {$yayasan} + Infaq PB {$pb} melebihi Lunas {$jumlah}; tidak diimpor.");

            return null;
        }

        $tarif = TarifIuran::untukTahun($tahun);
        if ($tarif === null) {
            $this->isu($no, 'tarif_tidak_ada', "{$nama}: tarif tahun {$tahun} tidak ada; Lunas {$jumlah} tidak diimpor.");

            return null;
        }

        if ($jumlah >= 2 * $tarif->nominal) {
            $this->isu($no, 'multi_tahun', "{$nama}: Lunas {$tahun} = {$jumlah} (≥ 2× tarif {$tarif->nominal}); "
                .'tagihan '.$tahun.' dilunasi dan sisanya dicatat sebagai Infaq; periksa apakah mencakup tahun lain.'
                .($ket ? " Keterangan: {$ket}" : ''));
        } elseif ($jumlah > $tarif->nominal) {
            $this->isu($no, 'kelebihan_tarif', "{$nama}: Lunas {$tahun} = {$jumlah} melebihi tarif {$tarif->nominal} sebesar "
                .($jumlah - $tarif->nominal).'; kelebihan dicatat sebagai Infaq. Periksa apakah ini gabungan beberapa anggota.'
                .($ket ? " Keterangan: {$ket}" : ''));
        }

        $statusBukanLunas = $status !== null && ! preg_match('/^(lunas|1)$/iu', $status) ? $status : null;

        return [
            'tanggal' => IndoDate::parse($ket) ?? IndoDate::parse($status) ?? CarbonImmutable::create($tahun, 12, 31),
            'jumlah' => $jumlah,
            'keterangan' => implode('; ', array_filter([$ket, $statusBukanLunas])) ?: null,
        ];
    }

    /** @param array<string, array{string, int}> $terlihat */
    private function periksaNamaMirip(array $terlihat): void
    {
        $daftar = array_values(array_map(fn ($k, $v) => [$k, ...$v], array_keys($terlihat), $terlihat));
        foreach ($daftar as $i => [$kunciA, $namaA, $barisA]) {
            foreach (array_slice($daftar, $i + 1) as [$kunciB, $namaB, $barisB]) {
                if (levenshtein($kunciA, $kunciB) <= 3 || $this->awalanKata($kunciA, $kunciB)) {
                    $this->isu($barisB, 'nama_mirip', "'{$namaA}' (baris {$barisA}) dan '{$namaB}' (baris {$barisB}) mirip; "
                        .'tetap dua anggota, periksa apakah orang yang sama.');
                }
            }
        }
    }

    /** "beni s" adalah awalan kata dari "beni sugiharto": tiap kata nama pendek mengawali kata yang sama posisinya. */
    private function awalanKata(string $a, string $b): bool
    {
        [$pendek, $panjang] = [explode(' ', $a), explode(' ', $b)];
        if (count($pendek) > count($panjang)) {
            [$pendek, $panjang] = [$panjang, $pendek];
        }
        foreach ($pendek as $i => $kata) {
            if (! str_starts_with($panjang[$i], $kata)) {
                return false;
            }
        }

        return true;
    }

    private function wafat(string $teks): bool
    {
        return (bool) preg_match('/meninggal|\balm(h|arhum|arhumah)?\b/u', mb_strtolower($teks));
    }

    private function pindah(string $teks): bool
    {
        return str_contains(mb_strtolower($teks), 'pindah');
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
        $t = trim((string) $v);
        if (preg_match('/^(?:rp\.?\s*)?(-?\d{1,3}(?:[.,]\d{3})+|-?\d+)$/iu', $t, $m)) {
            return (int) preg_replace('/[.,]/', '', $m[1]);
        }

        return null;
    }

    /** Sel berformat tanggal (DateTimeInterface dari SheetReader) menjadi Y-m-d; angka biasa tetap angka. */
    private function teks(mixed $v): ?string
    {
        if ($v instanceof DateTimeInterface) {
            return $v->format('Y-m-d');
        }
        $t = trim(preg_replace('/\s+/u', ' ', (string) $v));

        return $t === '' ? null : $t;
    }

    private function ringkasTahun(array $nilai): string
    {
        $label = ['lunas' => 'Lunas', 'status' => 'Status', 'yayasan' => 'Infaq Yysn', 'pb' => 'Infaq PB', 'ket' => 'Keterangan'];
        $bagian = [];
        foreach ($label as $peran => $nama) {
            if (($t = $this->teks($nilai[$peran] ?? null)) !== null) {
                $bagian[] = "{$nama} {$t}";
            }
        }

        return implode(', ', $bagian);
    }

    /** @return array<int, string> label tiap kolom; kolom tanpa kepala diberi nama hurufnya */
    private function labelKolom(array $kolom): array
    {
        foreach ($kolom as $kol => $label) {
            $kolom[$kol] = $label ?: 'Kolom '.Coordinate::stringFromColumnIndex($kol + 1);
        }

        return $kolom;
    }

    private function ringkas(array $sel): string
    {
        return implode(' | ', array_map(fn ($v) => (string) $v, $sel));
    }

    private function isu(?int $baris, string $jenis, string $pesan): void
    {
        $isu = ImportIssue::firstOrCreate(['sheet' => $this->sheet, 'baris' => $baris, 'jenis' => $jenis, 'pesan' => $pesan]);
        if ($isu->wasRecentlyCreated) {
            $this->isu++;
        }
    }
}
