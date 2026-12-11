<?php

namespace App\Services;

use App\Enums\AkunKas;
use App\Enums\JenisKas;
use App\Enums\JenisPersetujuan;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\MutasiStok;
use App\Models\Perbaikan;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use LogicException;

class KasService
{
    /** Kategori yang hanya boleh dicatat dari halaman kasus (baris kas ber-kasus_id). */
    public const KATEGORI_KASUS = ['Uang Duka', 'Santunan Tidak Mampu', 'Biaya Pemakaman Non-Anggota'];

    /** Kategori yang hanya dicatat lewat jalurnya sendiri (Catat pembayaran, tombol kasus, impor pemindahan), bukan sebagai biaya bebas. */
    public const KATEGORI_JALUR_KHUSUS = ['Iuran', ...self::KATEGORI_KASUS, 'Pemindahan Antar Akun'];

    /**
     * Kas keluar berkategori ini wajib melewati persetujuan Pimpinan (Fase 4). Satu-satunya titik pemeriksaan
     * untuk kas baru ada di catat(), jadi semua jalur (halaman kasus, stok, perbaikan, form kas) ikut tercakup.
     */
    public const JENIS_PERSETUJUAN = [
        'Uang Duka' => JenisPersetujuan::UangDuka,
        'Santunan Tidak Mampu' => JenisPersetujuan::Santunan,
        'Pengadaan' => JenisPersetujuan::Pengadaan,
        'Perbaikan' => JenisPersetujuan::Perbaikan,
        'Setoran Yayasan' => JenisPersetujuan::SetoranYayasan,
    ];

    public function __construct(private PersetujuanService $persetujuan = new PersetujuanService) {}

    public function saldo(?AkunKas $akun = null, ?CarbonInterface $sampai = null): int
    {
        // Tanpa saldo awal: kas mulai dari nol. Baris berakun kosong (impor) hanya ikut saldo total.
        $kas = KasTransaksi::query()
            ->when($akun, fn ($q) => $q->where('akun', $akun->value))
            ->when($sampai, fn ($q) => $q->whereDate('tanggal', '<=', $sampai->toDateString()))
            ->selectRaw('COALESCE(SUM(masuk), 0) as masuk, COALESCE(SUM(keluar), 0) as keluar')
            ->first();

        return (int) $kas->masuk - (int) $kas->keluar;
    }

    /** Pesan galat bila masuk/keluar tidak sah untuk kategori itu; null bila sah. */
    public function validasi(int $masuk, int $keluar, ?KasKategori $kategori = null, ?string $kodePembayaran = null, bool $izinkanIuran = false, ?int $kasusId = null, bool $izinkanKategoriKasus = false): ?string
    {
        if ($masuk < 0 || $keluar < 0 || ($masuk > 0) === ($keluar > 0)) {
            return 'Isi salah satu saja, masuk atau keluar, dengan angka lebih dari 0. Isi 0 di kolom lainnya.';
        }
        if ($kategori?->jenis === JenisKas::Keluar && $masuk > 0) {
            return "Kategori {$kategori->nama} hanya untuk kas keluar.";
        }
        if ($kategori?->jenis === JenisKas::Masuk && $keluar > 0) {
            return "Kategori {$kategori->nama} hanya untuk kas masuk.";
        }
        // Satu sumber kebenaran: iuran hanya lewat Catat pembayaran (PembayaranService). $izinkanIuran hanya untuk
        // mengubah baris Iuran hasil impor yang sudah ada.
        if ($kategori?->nama === 'Iuran' && $kodePembayaran === null && ! $izinkanIuran) {
            return 'Iuran tidak dicatat di sini. Catat lewat tombol Catat pembayaran di menu Iuran dan tagihan.';
        }
        // Sama untuk uang duka/santunan/biaya bukan anggota: hanya dari halaman kasus, agar status "sudah dibayar"
        // kasus tidak bisa dibuat/dihilangkan dari menu Kas. $izinkanKategoriKasus hanya untuk mengubah baris
        // hasil impor buku kas lama (sumber terisi) yang sudah ada.
        if ($kategori !== null && in_array($kategori->nama, self::KATEGORI_KASUS, true) && $kasusId === null && ! $izinkanKategoriKasus) {
            return "Kategori {$kategori->nama} tidak dicatat di sini. Catat dari halaman kasus, di tab Biaya.";
        }

        return null;
    }

    /**
     * Mencatat satu baris kas. Kas keluar berkategori JENIS_PERSETUJUAN memakai persetujuan Pimpinan di
     * transaksi yang sama (aman bila dipanggil di dalam transaksi pemanggil). $subjek: objek yang disetujui
     * (Kasus, Bahan, Perbaikan) atau null untuk kas manual.
     *
     * @param  array<string, mixed>  $data
     */
    public function catat(array $data, ?int $persetujuanId = null, ?Model $subjek = null): KasTransaksi
    {
        if (blank($data['akun'] ?? null)) {
            throw new InvalidArgumentException('Pilih akun: BSI atau tunai.');
        }

        return DB::transaction(function () use ($data, $persetujuanId, $subjek) {
            // Query pertama di transaksi = pembacaan terkunci (MySQL REPEATABLE READ).
            $kategori = KasKategori::whereKey($data['kas_kategori_id'])->sharedLock()->first();
            $keluar = (int) $data['keluar'];

            $galat = $this->validasi((int) $data['masuk'], $keluar, $kategori,
                $data['kode_pembayaran'] ?? null,
                kasusId: isset($data['kasus_id']) ? (int) $data['kasus_id'] : null);
            if ($galat) {
                throw new InvalidArgumentException($galat);
            }

            $jenis = $kategori ? (self::JENIS_PERSETUJUAN[$kategori->nama] ?? null) : null;
            if ($jenis !== null && $keluar > 0) {
                $this->persetujuan->pakai($jenis, $keluar, $persetujuanId, $subjek);
            }

            return KasTransaksi::create($data);
        });
    }

    public function catatKeluar(CarbonInterface $tanggal, string $kategori, string $uraian, int $jumlah, AkunKas $akun, ?int $kasusId = null, ?int $persetujuanId = null, ?Model $subjek = null, ?string $bukti = null): KasTransaksi
    {
        return $this->catatSatuArah(JenisKas::Keluar, $tanggal, $kategori, $uraian, $jumlah, $akun, $kasusId, $persetujuanId, $subjek, $bukti);
    }

    public function catatMasuk(CarbonInterface $tanggal, string $kategori, string $uraian, int $jumlah, AkunKas $akun, ?int $kasusId = null, ?string $bukti = null): KasTransaksi
    {
        return $this->catatSatuArah(JenisKas::Masuk, $tanggal, $kategori, $uraian, $jumlah, $akun, $kasusId, bukti: $bukti);
    }

    private function catatSatuArah(JenisKas $arah, CarbonInterface $tanggal, string $kategori, string $uraian, int $jumlah, AkunKas $akun, ?int $kasusId, ?int $persetujuanId = null, ?Model $subjek = null, ?string $bukti = null): KasTransaksi
    {
        $kata = $arah === JenisKas::Masuk ? 'masuk' : 'keluar';
        if ($jumlah <= 0) {
            throw new InvalidArgumentException("Jumlah kas {$kata} harus lebih dari 0.");
        }
        $kat = KasKategori::where('nama', $kategori)->first()
            ?? throw new InvalidArgumentException("Kategori kas \"{$kategori}\" tidak dikenal.");

        return $this->catat([
            'tanggal' => $tanggal->toDateString(),
            'kas_kategori_id' => $kat->id,
            'uraian' => $uraian,
            'masuk' => $arah === JenisKas::Masuk ? $jumlah : 0,
            'keluar' => $arah === JenisKas::Keluar ? $jumlah : 0,
            'akun' => $akun,
            'kasus_id' => $kasusId,
            'bukti' => $bukti,
        ], $persetujuanId, $subjek);
    }

    /**
     * Mengubah baris kas (menu Kas). Butuh persetujuan koreksi_kas senilai transaksi asli (bila wajib menurut
     * pengaturan); validasi sama dengan saat mencatat. Baris turunan pembayaran/kasus tidak diubah di sini.
     *
     * @param  array<string, mixed>  $perubahan
     */
    public function koreksi(KasTransaksi $t, array $perubahan, User $oleh, ?int $persetujuanId = null): KasTransaksi
    {
        $this->pastikanAdminKas($oleh);

        return DB::transaction(function () use ($t, $perubahan, $persetujuanId) {
            $t = $this->kunciBaris($t);
            if ($t->kode_pembayaran !== null) {
                throw new LogicException('Baris pembayaran iuran tidak diubah. Hapus pembayarannya, lalu catat ulang.');
            }
            if ($t->kasus_id !== null) {
                throw new LogicException('Baris kas ini milik kasus. Hapus, lalu catat ulang dari halaman kasus.');
            }

            $data = array_intersect_key($perubahan, array_flip(['tanggal', 'kas_kategori_id', 'uraian', 'masuk', 'keluar', 'akun']));
            if (array_key_exists('akun', $data) && blank($data['akun'])) {
                throw new InvalidArgumentException('Pilih akun: BSI atau tunai.');
            }
            $kategori = KasKategori::find($data['kas_kategori_id'] ?? $t->kas_kategori_id);
            // Sama dengan form Kas: baris hasil impor buku kas lama boleh tetap berkategori Iuran/kategori kasus.
            $galat = $this->validasi(
                (int) ($data['masuk'] ?? $t->masuk),
                (int) ($data['keluar'] ?? $t->keluar),
                $kategori,
                $t->kode_pembayaran,
                $t->sumber !== null && $t->kategori?->nama === 'Iuran',
                $t->kasus_id,
                $t->sumber !== null,
            );
            if ($galat) {
                throw new InvalidArgumentException($galat);
            }
            // Pindah ke kategori yang punya persetujuan sendiri (mis. Honor → Setoran Yayasan) akan melewati jenis
            // persetujuan itu; harus dicatat ulang lewat jalurnya.
            if ($kategori !== null && $kategori->id !== $t->kas_kategori_id && isset(self::JENIS_PERSETUJUAN[$kategori->nama])) {
                throw new LogicException("Baris kas tidak bisa dipindah ke kategori {$kategori->nama} lewat koreksi. Hapus baris ini, lalu catat ulang lewat jalurnya supaya memakai persetujuan ".self::JENIS_PERSETUJUAN[$kategori->nama]->label().'.');
            }

            // Jumlah persetujuan = nilai terbesar antara transaksi asli dan hasil koreksi (menaikkan nilai butuh persetujuan senilai itu).
            $jumlah = max((int) $t->masuk, (int) $t->keluar, (int) ($data['masuk'] ?? $t->masuk), (int) ($data['keluar'] ?? $t->keluar));
            $this->persetujuan->pakai(JenisPersetujuan::KoreksiKas, $jumlah, $persetujuanId, $t, 'ubah');
            $t->update($data);

            return $t;
        });
    }

    /** Menghapus (soft delete) baris kas dari menu Kas, dengan persetujuan koreksi_kas senilai transaksi. */
    public function hapus(KasTransaksi $t, User $oleh, ?int $persetujuanId = null): void
    {
        $this->pastikanAdminKas($oleh);

        DB::transaction(function () use ($t, $persetujuanId) {
            $t = $this->kunciBaris($t);
            if ($t->kode_pembayaran !== null) {
                // Satu pembayaran dihapus utuh (semua barisnya) dengan persetujuan untuk baris yang dipilih.
                app(PembayaranService::class)->hapus($t->kode_pembayaran, $persetujuanId, $t);

                return;
            }
            if (Perbaikan::where('kas_transaksi_id', $t->id)->exists() || MutasiStok::where('kas_transaksi_id', $t->id)->exists()) {
                throw new LogicException('Baris kas ini berasal dari menu Perbaikan atau Mutasi stok. Hapus lewat menu itu.');
            }

            $this->hapusTerkunci($t, $persetujuanId);
        });
    }

    /**
     * Menghapus baris kas turunan (milik MutasiStok/Perbaikan) dari service asalnya, dengan persetujuan koreksi_kas
     * yang sama. Dipanggil di dalam transaksi service asal (setelah kunci barisnya sendiri); aman bila bersarang.
     */
    public function hapusTurunan(KasTransaksi $t, ?int $persetujuanId = null): void
    {
        DB::transaction(function () use ($t, $persetujuanId) {
            $t = KasTransaksi::whereKey($t->id)->lockForUpdate()->first();
            if ($t !== null) {
                $this->hapusTerkunci($t, $persetujuanId);
            }
        });
    }

    private function hapusTerkunci(KasTransaksi $t, ?int $persetujuanId): void
    {
        $this->persetujuan->pakai(JenisPersetujuan::KoreksiKas, max((int) $t->masuk, (int) $t->keluar), $persetujuanId, $t, 'hapus');
        $t->delete();
    }

    private function kunciBaris(KasTransaksi $t): KasTransaksi
    {
        return KasTransaksi::whereKey($t->id)->lockForUpdate()->first()
            ?? throw new LogicException('Transaksi kas tidak ditemukan atau sudah dihapus.');
    }

    private function pastikanAdminKas(User $u): void
    {
        if (! $u->bisaKelolaKas()) {
            throw new LogicException('Hanya Admin yang dapat mengubah atau menghapus transaksi kas.');
        }
    }

    /** Melengkapi akun baris hasil impor yang kosong. Bukan koreksi nilai, jadi tanpa persetujuan; hanya Admin. */
    public function lengkapiAkun(KasTransaksi $t, AkunKas $akun, User $oleh): void
    {
        $this->pastikanAdminKas($oleh);

        DB::transaction(function () use ($t, $akun) {
            $t = $this->kunciBaris($t);
            if ($t->akun !== null) {
                throw new LogicException('Akun baris ini sudah terisi. Ubah lewat koreksi kas.');
            }
            $t->update(['akun' => $akun]);
        });
    }
}
