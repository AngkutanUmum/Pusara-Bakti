<?php

namespace App\Services;

use App\Enums\AkunKas;
use App\Enums\JenisPersetujuan;
use App\Models\Anggota;
use App\Models\KartuKeluarga;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Tagihan;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pembayaran iuran dicatat per KK langsung sebagai baris kas: satu baris kategori Iuran per tagihan yang tersentuh,
 * semuanya berkode_pembayaran sama. Kelebihan = satu baris kategori Infaq berkode sama tanpa tagihan.
 */
class PembayaranService
{
    /**
     * @param  Collection<int, Tagihan>|null  $tagihan  null = semua tagihan KK yang belum lunas: tahun tertua dulu,
     *                                                  kepala KK dulu, lalu urut id. Impor mengirim tagihan tahun tertentu.
     * @return string kode pembayaran, mis. P-0001
     */
    public function bayar(
        KartuKeluarga $kk,
        CarbonInterface $tanggal,
        int $jumlah,
        ?AkunKas $akun,
        ?string $keterangan = null,
        bool $dariImpor = false,
        ?string $bukti = null,
        ?Collection $tagihan = null,
        ?string $sumber = null,
    ): string {
        if ($jumlah <= 0) {
            throw ValidationException::withMessages(['jumlah' => 'Jumlah pembayaran harus lebih dari 0.']);
        }

        return DB::transaction(function () use ($kk, $tanggal, $jumlah, $akun, $keterangan, $dariImpor, $bukti, $tagihan, $sumber) {
            $kk = KartuKeluarga::whereKey($kk->id)->lockForUpdate()->firstOrFail();
            $daftar = ($tagihan ?? Tagihan::where('kartu_keluarga_id', $kk->id)->get())
                ->map(fn (Tagihan $t) => Tagihan::denganTerbayar()->with('anggota')->find($t->id))
                ->filter(fn (Tagihan $t) => ! $t->lunas())
                ->sortBy([['tahun', 'asc'], fn ($a, $b) => ($b->anggota_id === $kk->kepala_id) <=> ($a->anggota_id === $kk->kepala_id), ['id', 'asc']])
                ->values();

            $kode = $this->kodeBerikut();
            $dasar = [
                'tanggal' => $tanggal->toDateString(), 'keluar' => 0, 'akun' => $akun, 'kode_pembayaran' => $kode,
                'anggota_id' => $kk->kepala_id, 'bukti' => $bukti, 'dari_impor' => $dariImpor,
            ];
            $iuran = KasKategori::firstOrCreate(['nama' => 'Iuran'], ['jenis' => 'masuk'])->id;
            $sisa = $jumlah;

            foreach ($daftar as $i => $t) {
                if ($sisa === 0) {
                    break;
                }
                // Bagian yayasan dulu: yang sudah dibayar ke yayasan untuk tagihan ini dikurangkan dari jatahnya.
                $yayasanDibayar = (int) $t->kas()->sum('infaq_yayasan');
                $bayar = min($sisa, $t->sisa());
                $yayasan = min($bayar, max(0, $t->tarif->infaq_yayasan - $yayasanDibayar));
                KasTransaksi::create($dasar + [
                    'kas_kategori_id' => $iuran,
                    'uraian' => trim("Iuran {$t->tahun} {$t->anggota->nama}".($keterangan ? " ({$keterangan})" : '')),
                    'masuk' => $bayar, 'infaq_yayasan' => $yayasan, 'infaq_pb' => $bayar - $yayasan, 'tagihan_id' => $t->id,
                    'sumber' => $sumber === null ? null : "{$sumber}#{$i}",
                ]);
                $sisa -= $bayar;
            }

            if ($sisa > 0) {
                KasTransaksi::create($dasar + [
                    'kas_kategori_id' => KasKategori::firstOrCreate(['nama' => 'Infaq'], ['jenis' => 'masuk'])->id,
                    'uraian' => trim("Kelebihan bayar iuran KK {$kk->kepala?->nama}".($keterangan ? " ({$keterangan})" : '')),
                    'masuk' => $sisa, 'sumber' => $sumber === null ? null : "{$sumber}#lebih",
                ]);
            }

            // Anggota yang tagihannya baru dibayar boleh aktif lagi bila tunggakannya kini di bawah batas.
            // Impor riwayat tidak mengubah status: status sudah dibaca dari berkas (mis. "pindah").
            if (! $dariImpor) {
                app(StatusIuranService::class)->perbarui($daftar->pluck('anggota')->unique('id'), bolehAktifkan: true);
            }

            return $kode;
        });
    }

    /** Hapus semua baris satu pembayaran dengan satu persetujuan koreksi_kas (hapus) senilai totalnya; subjek = baris yang dipilih (bawaan baris pertama). */
    public function hapus(string $kode, ?int $persetujuanId = null, ?KasTransaksi $subjek = null): void
    {
        DB::transaction(function () use ($kode, $persetujuanId, $subjek) {
            $baris = KasTransaksi::where('kode_pembayaran', $kode)->orderBy('id')->lockForUpdate()->get();
            if ($baris->isEmpty()) {
                return;
            }
            app(PersetujuanService::class)->pakai(JenisPersetujuan::KoreksiKas, (int) $baris->sum('masuk'), $persetujuanId, $subjek ?? $baris->first(), 'hapus');
            $baris->each->delete();
            app(StatusIuranService::class)->perbarui(Anggota::whereIn('id', Tagihan::whereIn('id', $baris->pluck('tagihan_id')->filter())->pluck('anggota_id'))->get());
        });
    }

    /**
     * Kode urut termasuk baris terhapus, agar kode lama tidak pernah dipakai ulang.
     * shortcut: dibaca tanpa kunci; dua pembayaran yang benar-benar bersamaan (SQLite menolak salah satunya, MySQL bisa
     * memberi kode sama) — pakai tabel nomor urut bila pencatat lebih dari satu orang sekaligus.
     */
    private function kodeBerikut(): string
    {
        $terakhir = KasTransaksi::withTrashed()->where('kode_pembayaran', 'like', 'P-%')
            ->orderByRaw('CAST(SUBSTR(kode_pembayaran, 3) AS INTEGER) DESC')->value('kode_pembayaran');

        return sprintf('P-%04d', $terakhir ? (int) substr($terakhir, 2) + 1 : 1);
    }
}
