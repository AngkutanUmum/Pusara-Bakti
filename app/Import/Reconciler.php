<?php

namespace App\Import;

use App\Models\Anggota;
use App\Models\ImportIssue;
use App\Models\Tagihan;
use App\Models\Wilayah;
use App\Services\KasService;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

/**
 * Membandingkan hasil impor dengan angka pembanding workbook: (a) jumlah anggota per wilayah dan (b) jumlah lunas
 * per wilayah untuk setiap tahun yang punya kolom "lunas YYYY" di sheet Resume, serta (c) saldo buku kas lama per tanggal penutup di config.
 * Setiap selisih menjadi satu import_issue `rekonsiliasi` dengan kedua angka; tidak ada yang diperbaiki otomatis.
 * Sel galat Excel (#REF! dll.) di Resume menjadi satu isu `sel_error` per sel dan perbandingannya dilewati.
 */
class Reconciler
{
    private const GALAT = '/^#(REF!|N\/A|VALUE!|DIV\/0!|NAME\?|NUM!|NULL!)$/';

    /** @var list<string> ringkasan hasil perbandingan untuk dicetak perintah import:pb */
    public array $catatan = [];

    /** @var array<string, int> metrik => jumlah wilayah yang berselisih */
    private array $selisihMetrik = [];

    public function __construct(private KasService $kas = new KasService) {}

    /** @return int jumlah selisih (masing-masing tercatat sebagai import_issue jenis `rekonsiliasi`) */
    public function bandingkan(string $path): int
    {
        $this->catatan = [];
        $this->selisihMetrik = [];

        return $this->bandingkanResume($path) + $this->bandingkanSaldo();
    }

    private function bandingkanResume(string $path): int
    {
        $sheet = config('import.sheet_resume', 'Resume');
        $semua = iterator_to_array(SheetReader::baris($path, $sheet), true);

        foreach ($semua as $no => $sel) {
            foreach ($sel as $kol => $v) {
                if (is_string($v) && preg_match(self::GALAT, trim($v))) {
                    $this->isu($sheet, $no, 'sel_error', 'Sel '.Coordinate::stringFromColumnIndex($kol + 1)."{$no} berisi {$v}; "
                        .'nilai ini dilewati dalam rekonsiliasi.');
                }
            }
        }

        $kepala = $this->kenaliKepala($semua);
        if ($kepala === null) {
            $this->isu($sheet, null, 'rekonsiliasi', 'Kepala Resume ("Jumlah Anggota terdaftar" dan minimal satu "lunas YYYY") '
                .'tidak ditemukan; jumlah anggota dan lunas tidak dibandingkan.');

            return 1;
        }
        [$barisKepala, $kolom] = $kepala;
        // Metrik = jumlah anggota + setiap tahun lunas yang ada kolomnya di Resume (kunci "lunasYYYY").
        $metrik = ['terdaftar' => 'jumlah anggota terdaftar'];
        foreach (array_keys($kolom) as $peran) {
            if (preg_match('/^lunas(\d{4})$/', $peran, $m)) {
                $metrik[$peran] = "lunas {$m[1]}";
            }
        }

        $petaLabel = [];
        foreach (config('import.resume_wilayah', []) as $label => $sheetWilayah) {
            $petaLabel[$this->normal($label)] = $sheetWilayah;
        }

        // Kumpulkan per sheet wilayah; satu wilayah boleh punya beberapa baris Resume (Cilepuk 1 + Cilepuk 2).
        $resume = [];
        $selisih = 0;
        foreach ($semua as $no => $sel) {
            if ($no <= $barisKepala) {
                continue;
            }
            $label = trim(preg_replace('/\s+/u', ' ', (string) ($sel[$kolom['label']] ?? '')));
            if ($label === '' || preg_match('/^(sub ?total|total|jumlah)\b/iu', $label)) {
                continue; // baris kosong atau Total (jumlah dari baris wilayah, sudah diperiksa per wilayah)
            }
            $sheetWilayah = $petaLabel[$this->normal($label)] ?? null;
            if ($sheetWilayah === null || ! isset(config('import.sheet_wilayah')[$sheetWilayah])) {
                $this->isu($sheet, $no, 'rekonsiliasi', "Baris Resume '{$label}' tidak dipetakan ke wilayah mana pun "
                    .'(config import.resume_wilayah); angkanya tidak dibandingkan: '.$this->ringkas($sel));
                $selisih++;

                continue;
            }
            $resume[$sheetWilayah]['baris'] ??= $no;
            $resume[$sheetWilayah]['label'][] = $label;
            foreach (array_keys($metrik) as $m) {
                $v = $sel[$kolom[$m]] ?? null;
                $angka = is_int($v) || is_float($v) ? (int) round($v) : ($v === null ? 0 : null); // kosong = 0; teks/galat = tak terbaca
                $sebelum = array_key_exists($m, $resume[$sheetWilayah]) ? $resume[$sheetWilayah][$m] : 0;
                $resume[$sheetWilayah][$m] = $sebelum === null || $angka === null ? null : $sebelum + $angka;
            }
        }

        $totalResume = 0;
        foreach (config('import.sheet_wilayah') as $sheetWilayah => $w) {
            $wilayah = Wilayah::where('rw', $w['rw'])->where('rt', $w['rt'])->first(); // nama boleh sudah diubah di aplikasi
            if (! isset($resume[$sheetWilayah])) {
                $this->isu($sheet, null, 'rekonsiliasi', "Wilayah {$w['nama']} (sheet '{$sheetWilayah}') tidak punya baris di Resume; tidak dibandingkan.");
                $selisih++;

                continue;
            }
            $r = $resume[$sheetWilayah];
            $hasil = ['terdaftar' => $wilayah ? Anggota::where('wilayah_id', $wilayah->id)->count() : 0];
            foreach (array_keys($metrik) as $m) {
                if ($m !== 'terdaftar') {
                    $hasil[$m] = $wilayah ? $this->jumlahLunas($wilayah, (int) substr($m, 5)) : 0;
                }
            }
            $totalResume += (int) $r['terdaftar'];
            foreach ($metrik as $m => $nama) {
                if ($r[$m] === null || $r[$m] === $hasil[$m]) {
                    continue; // null = sel galat/teks, sudah jadi isu sel_error
                }
                $beda = $hasil[$m] - $r[$m];
                $this->selisihMetrik[$m] = ($this->selisihMetrik[$m] ?? 0) + 1;
                $this->isu($sheet, $r['baris'], 'rekonsiliasi', "Wilayah {$w['nama']} (Resume: ".implode(' + ', $r['label'])."): {$nama}: "
                    ."Resume {$r[$m]}, hasil impor {$hasil[$m]}, selisih ".($beda > 0 ? '+' : '').$beda.'.');
                $selisih++;
            }
        }
        $this->catatan[] = 'Anggota terdaftar: Resume (wilayah terpetakan) '.$totalResume.', hasil impor '.Anggota::count();
        foreach ($metrik as $m => $nama) {
            if ($m !== 'terdaftar') {
                $this->catatan[] = ucfirst($nama).': selisih di '.($this->selisihMetrik[$m] ?? 0).' wilayah';
            }
        }

        return $selisih;
    }

    private function bandingkanSaldo(): int
    {
        $tanggal = CarbonImmutable::parse(config('import.saldo_akhir.tanggal'));
        if (config('import.saldo_akhir.jumlah') === null) {
            $this->catatan[] = 'Saldo penutup tidak diperiksa: IMPOR_SALDO_AKHIR belum diisi di .env.';

            return 0;
        }
        $harus = (int) config('import.saldo_akhir.jumlah');
        $saldo = $this->kas->saldo(null, $tanggal);
        $this->catatan[] = "Saldo per {$tanggal->toDateString()}: seharusnya ".$this->rupiah($harus).', hasil impor '.$this->rupiah($saldo);
        if ($saldo === $harus) {
            return 0;
        }

        $sheet = collect(config('import.sheet_kas'))->last() ?? 'kas';
        $this->isu($sheet, null, 'rekonsiliasi', "Saldo buku kas lama per {$tanggal->toDateString()}: seharusnya {$this->rupiah($harus)}, "
            ."hasil impor {$this->rupiah($saldo)}, selisih {$this->rupiah($saldo - $harus)}. Tidak diperbaiki otomatis.");

        return 1;
    }

    /** Tagihan tahun itu di wilayah itu yang sudah lunas (Σ pembayaran ≥ jumlah, atau diputihkan). */
    private function jumlahLunas(Wilayah $wilayah, int $tahun): int
    {
        return Tagihan::where('tahun', $tahun)
            ->whereHas('anggota', fn ($q) => $q->where('wilayah_id', $wilayah->id))
            ->withSum('pembayaran', 'jumlah')
            ->get()
            ->filter(fn (Tagihan $t) => $t->diputihkan() || (int) $t->pembayaran_sum_jumlah >= (int) $t->jumlah)
            ->count();
    }

    /** @return array{int, array<string, int>}|null [baris kepala, peran => indeks kolom] */
    private function kenaliKepala(array $semua): ?array
    {
        foreach ($semua as $no => $sel) {
            $kolom = [];
            ksort($sel);
            foreach ($sel as $kol => $v) {
                $t = $this->normal((string) $v);
                $peran = match (true) {
                    str_contains($t, 'jumlah anggota') => 'terdaftar',
                    (bool) preg_match('/lunas\s*(20\d{2})/u', $t, $m) => 'lunas'.$m[1],
                    default => null,
                };
                if ($peran !== null) {
                    $kolom[$peran] ??= $kol;
                }
            }
            if (isset($kolom['terdaftar']) && count($kolom) > 1) {
                // Kolom label wilayah = sel paling kiri di baris kepala ("RT/RW").
                $kolom['label'] = array_key_first($sel);

                return [$no, $kolom];
            }
        }

        return null;
    }

    private function normal(string $s): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/u', ' ', $s)));
    }

    private function rupiah(int $n): string
    {
        return ($n < 0 ? '-' : '').number_format(abs($n), 0, ',', '.');
    }

    private function ringkas(array $sel): string
    {
        return implode(' | ', array_map(fn ($v) => is_float($v) ? (string) round($v, 2) : (string) $v, $sel));
    }

    private function isu(string $sheet, ?int $baris, string $jenis, string $pesan): void
    {
        ImportIssue::firstOrCreate(['sheet' => $sheet, 'baris' => $baris, 'jenis' => $jenis, 'pesan' => $pesan]);
    }
}
