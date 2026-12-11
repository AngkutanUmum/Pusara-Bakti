<?php

namespace App\Services;

use App\Enums\AkunKas;
use App\Enums\JenisAlmarhum;
use App\Models\Anggota;
use App\Models\KasTransaksi;
use App\Models\Kasus;
use App\Models\Pembayaran;
use App\Models\SaldoAwal;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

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

        $diterima = (int) Pembayaran::query()->whereDate('tanggal', '<=', $sampai->toDateString())->sum('infaq_yayasan');
        $disetor = (int) KasTransaksi::query()
            ->whereHas('kategori', fn ($q) => $q->where('nama', 'Setoran Yayasan'))
            ->whereDate('tanggal', '<=', $sampai->toDateString())
            ->sum('keluar');
        $sisa = $diterima - $disetor;
        $saldoAkhir = $this->kas->saldo(null, $sampai);
        // Saldo awal yang tanggalnya di dalam periode (mis. saldo awal akun baru yang diisi manual) dihitung sebagai
        // bagian saldo awal periode, bukan pemasukan, agar saldo awal + masuk − keluar selalu = saldo akhir.
        $saldoAwal = $this->kas->saldo(null, $dari->copy()->subDay()) + (int) SaldoAwal::query()
            ->whereDate('tanggal', '>=', $dari->toDateString())
            ->whereDate('tanggal', '<=', $sampai->toDateString())
            ->sum('jumlah');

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

    /** @return array<string,int> saldo per akun pada tanggal $sampai, kunci = nilai AkunKas */
    public function saldoPerAkun(CarbonInterface $sampai): array
    {
        $hasil = [];
        foreach (AkunKas::cases() as $akun) {
            $hasil[$akun->value] = $this->kas->saldo($akun, $sampai);
        }

        // Akun Lama (buku kas lama) hanya ditampilkan selama masih ada saldonya, agar uang tidak pernah tersembunyi.
        return $hasil[AkunKas::Lama->value] === 0 ? array_diff_key($hasil, [AkunKas::Lama->value => 0]) : $hasil;
    }

    /** @return Collection<int, array{wilayah:string, terdaftar:int, lunas:int, persen:float, infaq_yayasan:int}> */
    public function kepatuhan(int $tahun): Collection
    {
        $kunci = fn ($x) => json_encode([$x->kawasan, $x->rw === null ? null : (int) $x->rw, $x->rt === null ? null : (int) $x->rt]);

        // Satu query: tagihan tahun ini beserta total terbayar dan infaq Yayasan (pembayaran terhapus tidak ikut).
        $tagihan = DB::table('tagihan')
            ->join('anggota', 'anggota.id', '=', 'tagihan.anggota_id')
            ->leftJoin('pembayaran', function ($j) {
                $j->on('pembayaran.tagihan_id', '=', 'tagihan.id')->whereNull('pembayaran.deleted_at');
            })
            ->where('tagihan.tahun', $tahun)
            ->groupBy('tagihan.id', 'tagihan.anggota_id', 'tagihan.jumlah', 'tagihan.diputihkan_pada', 'anggota.kawasan', 'anggota.rw', 'anggota.rt')
            ->selectRaw('tagihan.anggota_id, tagihan.jumlah, tagihan.diputihkan_pada, anggota.kawasan, anggota.rw, anggota.rt, COALESCE(SUM(pembayaran.jumlah), 0) as terbayar, COALESCE(SUM(pembayaran.infaq_yayasan), 0) as yayasan')
            ->get()
            ->groupBy($kunci);

        // Yang semestinya ditagih tahun ini, walau belum punya tagihan. Kepala KK selalu punya wilayah sendiri.
        $aktif = Anggota::ditagih()
            ->where(fn ($q) => $q->whereNull('tahun_gabung')->orWhere('tahun_gabung', '<=', $tahun))
            ->get(['id', 'kawasan', 'rw', 'rt'])
            ->groupBy($kunci);

        return $tagihan->keys()->merge($aktif->keys())->unique()
            ->map(fn ($k) => json_decode($k, true))
            ->sortBy([[0, 'asc'], [1, 'asc'], [2, 'asc']])
            ->map(function (array $w) use ($tagihan, $aktif) {
                $k = json_encode($w);
                $t = $tagihan->get($k, collect());
                $terdaftar = $t->pluck('anggota_id')
                    ->merge($aktif->get($k, collect())->pluck('id'))
                    ->unique()
                    ->count();
                // Tagihan yang diputihkan (penutupan kasus tidak mampu) dihitung lunas.
                $lunas = $t->filter(fn ($x) => $x->diputihkan_pada !== null || (int) $x->terbayar >= (int) $x->jumlah)->count();

                return [
                    'wilayah' => Anggota::formatWilayah(...$w),
                    'terdaftar' => $terdaftar,
                    'lunas' => $lunas,
                    'persen' => $terdaftar > 0 ? round($lunas / $terdaftar * 100, 1) : 0.0,
                    'infaq_yayasan' => (int) $t->sum('yayasan'),
                ];
            })->values();
    }
}
