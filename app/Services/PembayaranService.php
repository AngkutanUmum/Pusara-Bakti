<?php

namespace App\Services;

use App\Enums\AkunKas;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use App\Models\TarifIuran;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PembayaranService
{
    /**
     * Alokasi: Infaq Yayasan, lalu Infaq PB, lalu Iuran; kelebihan di atas tarif masuk Infaq PB.
     *
     * @return array{iuran:int, infaq_yayasan:int, infaq_pb:int}
     */
    public function pecah(TarifIuran $tarif, int $jumlah): array
    {
        $sisa = max(0, $jumlah);

        $yayasan = min($sisa, (int) $tarif->infaq_yayasan);
        $sisa -= $yayasan;
        $pb = min($sisa, (int) $tarif->infaq_pb);
        $sisa -= $pb;
        $iuran = min($sisa, (int) $tarif->iuran);
        $sisa -= $iuran;

        return [
            'iuran' => $iuran,
            'infaq_yayasan' => $yayasan,
            'infaq_pb' => $pb + $sisa,
        ];
    }

    /** @param array{iuran:int, infaq_yayasan:int, infaq_pb:int} $pecahan */
    public function catat(
        Tagihan $tagihan,
        CarbonInterface $tanggal,
        array $pecahan,
        AkunKas $akun,
        ?int $tahap = null,
        ?string $keterangan = null,
        bool $dariImpor = false,
        ?string $bukti = null,
    ): Pembayaran {
        // Sama dengan impor iuran: tagihan yang sudah diputihkan tidak menerima pembayaran.
        if ($tagihan->diputihkan()) {
            throw ValidationException::withMessages(['tagihan_id' => "Tagihan tahun {$tagihan->tahun} sudah diputihkan, jadi tidak bisa dibayar."]);
        }

        return DB::transaction(function () use ($tagihan, $tanggal, $pecahan, $akun, $tahap, $keterangan, $dariImpor, $bukti) {
            $pembayaran = Pembayaran::create([
                'tagihan_id' => $tagihan->id,
                'tanggal' => $tanggal,
                'iuran' => (int) ($pecahan['iuran'] ?? 0),
                'infaq_yayasan' => (int) ($pecahan['infaq_yayasan'] ?? 0),
                'infaq_pb' => (int) ($pecahan['infaq_pb'] ?? 0),
                'tahap' => $tahap,
                'keterangan' => $keterangan,
                'dari_impor' => $dariImpor,
            ]);

            if (! $dariImpor) {
                KasTransaksi::create([
                    'tanggal' => $tanggal,
                    'kas_kategori_id' => KasKategori::firstOrCreate(['nama' => 'Iuran'], ['jenis' => 'masuk'])->id,
                    'uraian' => $pembayaran->uraianKas(),
                    'masuk' => $pembayaran->jumlah,
                    'keluar' => 0,
                    'akun' => $akun,
                    'pembayaran_id' => $pembayaran->id,
                    'anggota_id' => $tagihan->anggota_id,
                    'bukti' => $bukti,
                ]);
            }

            return $pembayaran;
        });
    }

    /** Hapus pembayaran beserta baris kasnya; kas yang ikut terhapus memakai persetujuan koreksi_kas (KasService::hapusTurunan). */
    public function hapus(Pembayaran $p, ?int $persetujuanId = null): void
    {
        DB::transaction(function () use ($p, $persetujuanId) {
            $p = Pembayaran::whereKey($p->id)->lockForUpdate()->first();
            if ($p === null) {
                return;
            }
            foreach ($p->kas()->get() as $kas) {
                app(KasService::class)->hapusTurunan($kas, $persetujuanId);
            }
            $p->delete();
        });
    }
}
