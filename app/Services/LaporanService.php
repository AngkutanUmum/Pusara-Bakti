<?php

namespace App\Services;

use App\Enums\AkunKas;
use App\Enums\JenisAlmarhum;
use App\Models\Anggota;
use App\Models\KartuKeluarga;
use App\Models\KasTransaksi;
use App\Models\Kasus;
use App\Models\Tagihan;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class LaporanService
{
    public function __construct(private KasService $kas) {}

    /**
     * @return array{pemasukan: array<string,int>, pengeluaran: array<string,int>, total_masuk:int, total_keluar:int, saldo_awal:int, saldo_akhir:int, titipan_yayasan: array{diterima:int, disetor:int, sisa:int}, saldo_bersih_pb:int}
     */
    public function ringkasan(CarbonInterface $dari, CarbonInterface $sampai): array
    {
        $baris = KasTransaksi::query()
            ->join('kas_kategori', 'kas_kategori.id', '=', 'kas_transaksi.kas_kategori_id')
            ->whereDate('kas_transaksi.tanggal', '>=', $dari->toDateString())
            ->whereDate('kas_transaksi.tanggal', '<=', $sampai->toDateString())
            ->where('kas_kategori.nama', '!=', 'Pemindahan Antar Akun')
            ->groupBy('kas_kategori.nama')
            ->orderBy('kas_kategori.nama')
            ->selectRaw('kas_kategori.nama as nama, SUM(kas_transaksi.masuk) as masuk, SUM(kas_transaksi.keluar) as keluar')
            ->get();

        $pemasukan = $baris->filter(fn ($b) => $b->masuk > 0)->pluck('masuk', 'nama')->map(fn ($v) => (int) $v)->all();
        $pengeluaran = $baris->filter(fn ($b) => $b->keluar > 0)->pluck('keluar', 'nama')->map(fn ($v) => (int) $v)->all();

        $diterima = (int) KasTransaksi::query()->whereDate('tanggal', '<=', $sampai->toDateString())->sum('infaq_yayasan');
        $disetor = (int) KasTransaksi::query()
            ->whereHas('kategori', fn ($q) => $q->where('nama', 'Setoran Yayasan'))
            ->whereDate('tanggal', '<=', $sampai->toDateString())
            ->sum('keluar');
        $sisa = $diterima - $disetor;
        $saldoAkhir = $this->kas->saldo(null, $sampai);
        $saldoAwal = $this->kas->saldo(null, $dari->copy()->subDay());

        return [
            'pemasukan' => $pemasukan,
            'pengeluaran' => $pengeluaran,
            'total_masuk' => array_sum($pemasukan),
            'total_keluar' => array_sum($pengeluaran),
            'saldo_awal' => $saldoAwal,
            'saldo_akhir' => $saldoAkhir,
            'titipan_yayasan' => ['diterima' => $diterima, 'disetor' => $disetor, 'sisa' => $sisa],
            'saldo_bersih_pb' => $saldoAkhir - $sisa,
        ];
    }

    /**
     * Rekap kasus kematian: kasus menurut tanggal_lapor; angka uang dari kas ber-kasus_id bertanggal dalam periode
     * (kas dan kasus terhapus-lunak tidak dihitung).
     *
     * @return array{jumlah_per_jenis: array<string,int>, per_wilayah: array<string,int>, uang_duka:int, santunan:int, biaya_lapangan:int, penerimaan_non_anggota:int}
     */
    public function rekapKasus(CarbonInterface $dari, CarbonInterface $sampai): array
    {
        $kasus = Kasus::query()
            ->whereDate('tanggal_lapor', '>=', $dari->toDateString())
            ->whereDate('tanggal_lapor', '<=', $sampai->toDateString())
            ->get();

        $perJenis = [];
        foreach (JenisAlmarhum::cases() as $j) {
            $perJenis[$j->value] = $kasus->where('jenis_almarhum', $j)->count();
        }
        $perWilayah = $kasus->countBy(fn (Kasus $k) => ($w = Anggota::formatWilayah($k->kawasan, $k->rw, $k->rt)) !== '-' ? $w : 'Tanpa wilayah')->all();
        ksort($perWilayah);
        // "Tanpa wilayah" selalu di akhir.
        if (isset($perWilayah['Tanpa wilayah'])) {
            $t = $perWilayah['Tanpa wilayah'];
            unset($perWilayah['Tanpa wilayah']);
            $perWilayah['Tanpa wilayah'] = $t;
        }

        $kas = KasTransaksi::query()
            ->join('kasus', 'kasus.id', '=', 'kas_transaksi.kasus_id')
            ->join('kas_kategori', 'kas_kategori.id', '=', 'kas_transaksi.kas_kategori_id')
            ->whereNull('kasus.deleted_at')
            ->whereDate('kas_transaksi.tanggal', '>=', $dari->toDateString())
            ->whereDate('kas_transaksi.tanggal', '<=', $sampai->toDateString())
            ->groupBy('kas_kategori.nama')
            ->selectRaw('kas_kategori.nama as nama, SUM(kas_transaksi.masuk) as masuk, SUM(kas_transaksi.keluar) as keluar')
            ->get();
        $keluar = $kas->pluck('keluar', 'nama')->map(fn ($v) => (int) $v);
        $masuk = $kas->pluck('masuk', 'nama')->map(fn ($v) => (int) $v);

        return [
            'jumlah_per_jenis' => $perJenis,
            'per_wilayah' => $perWilayah,
            'uang_duka' => $keluar['Uang Duka'] ?? 0,
            'santunan' => $keluar['Santunan Tidak Mampu'] ?? 0,
            // Semua kas keluar kasus selain uang duka dan santunan, apa pun kategorinya.
            'biaya_lapangan' => (int) $keluar->except(['Uang Duka', 'Santunan Tidak Mampu'])->sum(),
            'penerimaan_non_anggota' => $masuk['Biaya Pemakaman Non-Anggota'] ?? 0,
        ];
    }

    public const AKUN_KOSONG = 'Belum ada akun';

    /** @return array<string,int> saldo per akun pada tanggal $sampai, kunci = nilai AkunKas (+ AKUN_KOSONG bila ada baris impor tanpa akun) */
    public function saldoPerAkun(CarbonInterface $sampai): array
    {
        $hasil = [];
        foreach (AkunKas::cases() as $akun) {
            $hasil[$akun->value] = $this->kas->saldo($akun, $sampai);
        }

        // Baris impor yang akunnya belum dilengkapi tetap tampil agar jumlah per akun selalu = saldo total.
        $kosong = $this->kas->saldo(null, $sampai) - array_sum($hasil);

        return $kosong !== 0 ? $hasil + [self::AKUN_KOSONG => $kosong] : $hasil;
    }

    /**
     * Kepatuhan per wilayah (lokasi kepala KK): terdaftar = orang yang ditagih tahun ini (punya tagihan atau
     * semestinya ditagih), lunas = tagihannya lunas/diputihkan.
     *
     * @return Collection<int, array{wilayah:string, terdaftar:int, lunas:int, persen:float, infaq_yayasan:int}>
     */
    public function kepatuhan(int $tahun): Collection
    {
        // Lokasi KK = kolom milik kepala (kepala selalu memakai alamatnya sendiri).
        $lokasi = fn (?KartuKeluarga $kk): array => [$kk?->kepala?->kawasan, $kk?->kepala?->rw, $kk?->kepala?->rt];

        $tagihan = Tagihan::where('tahun', $tahun)->denganTerbayar()->withSum('kas as yayasan', 'infaq_yayasan')
            ->with('kartuKeluarga.kepala')->get();
        $aktif = Anggota::ditagih()
            ->where(fn ($q) => $q->whereNull('tahun_gabung')->orWhere('tahun_gabung', '<=', $tahun))
            ->with('kartuKeluarga.kepala')->get(['id', 'kartu_keluarga_id']);

        $baris = [];
        foreach ($tagihan as $t) {
            $k = json_encode($lokasi($t->kartuKeluarga));
            $baris[$k]['orang'][$t->anggota_id] = true;
            $baris[$k]['lunas'] = ($baris[$k]['lunas'] ?? 0) + ($t->lunas() ? 1 : 0);
            $baris[$k]['yayasan'] = ($baris[$k]['yayasan'] ?? 0) + (int) $t->yayasan;
        }
        foreach ($aktif as $a) {
            $baris[json_encode($lokasi($a->kartuKeluarga))]['orang'][$a->id] = true;
        }

        return collect($baris)
            ->map(function (array $b, string $k) {
                $terdaftar = count($b['orang']);
                $lunas = $b['lunas'] ?? 0;

                return [
                    'kunci' => json_decode($k, true),
                    'wilayah' => Anggota::formatWilayah(...json_decode($k, true)),
                    'terdaftar' => $terdaftar,
                    'lunas' => $lunas,
                    'persen' => $terdaftar > 0 ? round($lunas / $terdaftar * 100, 1) : 0.0,
                    'infaq_yayasan' => $b['yayasan'] ?? 0,
                ];
            })
            ->sortBy([fn ($x, $y) => $x['kunci'] <=> $y['kunci']])
            ->map(fn (array $r) => array_diff_key($r, ['kunci' => true]))
            ->values();
    }
}
