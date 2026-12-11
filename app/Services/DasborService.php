<?php

namespace App\Services;

use App\Enums\JenisKelamin;
use App\Enums\StatusKasus;
use App\Enums\StatusPerbaikan;
use App\Models\Anggota;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\KartuKeluarga;
use App\Models\Kasus;
use App\Models\PaketItem;
use App\Models\PemakaianAset;
use App\Models\Pengaturan;
use App\Models\Perbaikan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Data tiap widget dasbor; query langsung tanpa cache. */
class DasborService
{
    public function __construct(private TunggakanService $tunggakan) {}

    /**
     * KK dengan tagihan tahun sebelum tahun berjalan yang belum lunas (semua orang di KK), jumlah tahun terbanyak dulu.
     * `anggota` = kepala KK (penerima tagihan).
     *
     * @return Collection<int, array{anggota: Anggota, wilayah: string, tahun: int, sisa: int, berpotensiHilangHak: bool}>
     */
    public function penunggak(): Collection
    {
        $acuan = (int) now()->year;

        return KartuKeluarga::query()
            ->whereHas('tagihan', fn ($q) => $q->where('tahun', '<', $acuan))
            ->whereHas('kepala', fn ($q) => $q->whereNull('tanggal_meninggal'))
            ->with(['kepala.kartuKeluarga', 'tagihan' => fn ($q) => $q->denganTerbayar()])
            ->get()
            ->map(fn (KartuKeluarga $kk) => ['anggota' => $kk->kepala, 'wilayah' => $kk->kepala->labelWilayah()] + $this->tunggakan->dariTagihan($kk->tagihan, $acuan))
            ->filter(fn (array $r) => $r['tahun'] > 0)
            ->sortBy([['tahun', 'desc'], ['sisa', 'desc']])
            ->values();
    }

    /** @return array{status:string, kasusNomor:?string, riwayat:Collection, jadwal:Collection} */
    public function ambulans(): array
    {
        $aset = Aset::where('nama', config('dasbor.ambulans_aset'))->first();
        if ($aset === null) {
            return ['status' => 'tidak_terdaftar', 'kasusNomor' => null, 'riwayat' => collect(), 'jadwal' => collect()];
        }

        $hari = now()->toDateString();
        $aktif = $this->pemakaianAktif($aset->pemakaian()->getQuery(), $hari)->with('kasus')->latest('tanggal_mulai')->first();

        return [
            'status' => $aktif ? 'dipakai' : 'tersedia',
            'kasusNomor' => $aktif?->kasus?->nomor,
            'riwayat' => $aset->pemakaian()->with('kasus')->orderByDesc('tanggal_mulai')->orderByDesc('id')->limit(10)->get(),
            'jadwal' => $aset->pemakaian()->with('kasus')->whereNull('tanggal_kembali')->whereDate('tanggal_mulai', '>', $hari)->orderBy('tanggal_mulai')->get(),
        ];
    }

    /** @return array{rusak: Collection, dipinjam: Collection, perbaikanAktif: Collection, selesai: Collection} */
    public function asetPerbaikan(): array
    {
        $hari = now()->toDateString();

        return [
            'rusak' => Aset::where('jumlah_rusak', '>', 0)->orderByDesc('jumlah_rusak')->orderBy('nama')->get(),
            'dipinjam' => $this->pemakaianAktif(PemakaianAset::query(), $hari)->with('aset')->orderBy('tanggal_mulai')->get(),
            'perbaikanAktif' => Perbaikan::with('aset')
                ->whereIn('status', [StatusPerbaikan::Direncanakan->value, StatusPerbaikan::Dikerjakan->value])
                ->orderBy('tanggal')->get(),
            'selesai' => Perbaikan::with('aset')->where('status', StatusPerbaikan::Selesai->value)
                ->orderByDesc('tanggal')->orderByDesc('id')->limit(10)->get(),
        ];
    }

    /**
     * Bahan yang menipis/habis, "cukup untuk N jenazah", dan penanda perlu restock (N < batas; paket kosong tidak).
     *
     * @return array{menipis: Collection, cukup: array{L:?int, P:?int}, batas: int, perluRestock: array{L:bool, P:bool}}
     */
    public function bahan(): array
    {
        $batas = Pengaturan::nilai('batas_restock_jenazah');
        $cukup = $this->bahanCukupJenazah();

        return [
            'menipis' => Bahan::menipis()->where('aktif', true)->orderBy('nama')->get(),
            'cukup' => $cukup,
            'batas' => $batas,
            'perluRestock' => ['L' => $cukup['L'] !== null && $cukup['L'] < $batas, 'P' => $cukup['P'] !== null && $cukup['P'] < $batas],
        ];
    }

    /**
     * N = nilai terkecil dari ⌊stok / jumlah⌋ pada paket_item bahan aktif dengan jumlah > 0; null bila paket belum diisi.
     *
     * @return array{L: ?int, P: ?int}
     */
    public function bahanCukupJenazah(): array
    {
        $items = PaketItem::whereNotNull('bahan_id')->where('aktif', true)
            ->whereHas('bahan', fn ($q) => $q->where('aktif', true))
            ->with('bahan')->get();
        $stok = [];
        $hasil = [];

        foreach ([JenisKelamin::L, JenisKelamin::P] as $jk) {
            $n = $items->map(function (PaketItem $p) use ($jk, &$stok) {
                $jumlah = (int) match ($jk) {
                    JenisKelamin::L => $p->jumlah_laki ?? $p->jumlah,
                    JenisKelamin::P => $p->jumlah_perempuan ?? $p->jumlah,
                };
                if ($jumlah <= 0) {
                    return null;
                }
                $stok[$p->bahan_id] ??= max(0, $p->bahan->stok());

                return intdiv($stok[$p->bahan_id], $jumlah);
            })->filter(fn ($v) => $v !== null);

            $hasil[$jk->value] = $n->isEmpty() ? null : (int) $n->min();
        }

        return $hasil;
    }

    /** @return array{berjalan: Collection, baru: Collection, uangDukaBelum: array{jumlah:int,total:int}, santunanBelum: array{jumlah:int,total:int}} */
    public function duka(): array
    {
        $uangDuka = Kasus::where('uang_duka_nominal', '>', 0)->whereDoesntHave('kasTransaksi', fn ($q) => $q->whereHas('kategori', fn ($k) => $k->where('nama', 'Uang Duka')));
        $santunan = Kasus::where('status_ekonomi', 'tidak_mampu')->where('santunan_nominal', '>', 0)
            ->whereDoesntHave('kasTransaksi', fn ($q) => $q->whereHas('kategori', fn ($k) => $k->where('nama', 'Santunan Tidak Mampu')));

        return [
            'berjalan' => Kasus::where('status', '!=', StatusKasus::Ditutup->value)->orderByDesc('tanggal_lapor')->orderByDesc('id')->get(),
            'baru' => Kasus::whereDate('tanggal_lapor', '>=', now()->subDays(30)->toDateString())->orderByDesc('tanggal_lapor')->orderByDesc('id')->get(),
            'uangDukaBelum' => ['jumlah' => $uangDuka->count(), 'total' => (int) $uangDuka->sum('uang_duka_nominal')],
            'santunanBelum' => ['jumlah' => $santunan->count(), 'total' => (int) $santunan->sum('santunan_nominal')],
        ];
    }

    /** Jumlah kasus berjalan yang tahapnya terakhir diperbarui lebih dari $hari hari lalu (tanpa catatan tahap: sejak dibuat). */
    public function kasusTanpaPembaruan(int $hari = 3): int
    {
        return Kasus::belumDiperbarui($hari)->count();
    }

    /** Pemakaian yang sedang berjalan pada $hari (sama dengan hitungan Aset::tersedia). */
    private function pemakaianAktif(Builder $q, string $hari): Builder
    {
        return $q->whereDate('tanggal_mulai', '<=', $hari)
            ->where(fn ($w) => $w->whereNull('tanggal_kembali')->orWhereDate('tanggal_kembali', '>', $hari));
    }
}
