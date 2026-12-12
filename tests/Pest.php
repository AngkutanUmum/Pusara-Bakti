<?php

use Database\Seeders\TarifIuranSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Vite;
use Illuminate\Support\HtmlString;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    // Tema anggota memakai Vite; tes tidak boleh bergantung pada public/build (penanda teks, bukan manifest).
    ->beforeEach(function () {
        app()->instance(Vite::class, new class extends Vite
        {
            public function __invoke($entrypoints, $buildDirectory = null)
            {
                return new HtmlString('<!-- vite:'.implode(',', (array) $entrypoints).' -->');
            }
        });
        // Nominal tagihan dihitung dari tarif: setiap tes punya tarif latih 2017–2027 (2017–2018 100.000, lalu 125.000).
        (new TarifIuranSeeder)->run();
    })
    ->in('Feature', 'Unit');

use App\Enums\AkunKas;
use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Kasus;
use App\Models\PengaturanPersetujuan;
use App\Models\Persetujuan;
use App\Models\Tagihan;
use App\Models\User;
use App\Services\PembayaranService;
use App\Services\PengadaanService;
use App\Services\PersetujuanService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

function kasusDasarFase3(array $o = []): array
{
    return $o + [
        'nomor' => 'KS-2026-'.str_pad((string) (Kasus::withTrashed()->count() + 1), 3, '0', STR_PAD_LEFT),
        'nama_almarhum' => 'Almarhum Uji',
        'jenis_kelamin' => 'L',
        'tanggal_meninggal' => '2026-12-01',
        'tanggal_lapor' => '2026-12-01',
        'pelapor_nama' => 'Pelapor',
        'pelapor_kontak' => '0800',
        'lokasi_wafat' => 'rumah',
        'lokasi_pemandian' => 'rumah_duka',
        'makam_jenis' => 'tpu_rekanan',
        'lokasi_makam' => 'TPU',
        'status' => 'dilaporkan',
        'status_ekonomi' => 'biasa',
        'uang_duka_nominal' => 0,
        'biaya_non_anggota_nominal' => 1500000,
    ];
}

/**
 * Pengganti fixture Pembayaran lama: satu baris kas Iuran untuk tagihan (dibuat bila tidak ada). jumlah = iuran +
 * infaq_yayasan + infaq_pb atau 'jumlah'; yayasan = infaq_yayasan bila ada, selain itu min(6.000, jumlah).
 */
function kasIuranUji(array $o = []): KasTransaksi
{
    $jumlah = $o['jumlah'] ?? (($o['iuran'] ?? 115000) + ($o['infaq_yayasan'] ?? 6000) + ($o['infaq_pb'] ?? 4000));
    $yayasan = $o['infaq_yayasan'] ?? min(6000, $jumlah);
    $t = isset($o['tagihan_id']) ? Tagihan::findOrFail($o['tagihan_id']) : Tagihan::factory()->create();

    return KasTransaksi::create([
        'tanggal' => $o['tanggal'] ?? '2024-03-01', 'uraian' => "Iuran {$t->tahun}", 'masuk' => $jumlah, 'keluar' => 0,
        'kas_kategori_id' => KasKategori::firstOrCreate(['nama' => 'Iuran'], ['jenis' => 'masuk'])->id,
        'akun' => $o['akun'] ?? 'tunai', 'tagihan_id' => $t->id, 'anggota_id' => $t->anggota_id,
        'infaq_yayasan' => $yayasan, 'infaq_pb' => $jumlah - $yayasan, 'dari_impor' => $o['dari_impor'] ?? false,
        'kode_pembayaran' => 'U-'.Str::random(8),
    ]);
}

/**
 * Ringkasan pembayaran (satu kode) yang menyentuh tagihan tertentu: jumlah = semua baris kode itu (termasuk kelebihan
 * Infaq), infaq_pb = bagian PB + kelebihan. Untuk tes impor yang dulu membaca model Pembayaran.
 *
 * @return Collection<int, object>
 */
function pembayaranUntuk(Closure $tagihan): Collection
{
    $kode = KasTransaksi::whereHas('tagihan', $tagihan)->pluck('kode_pembayaran')->unique();

    return $kode->map(function (string $k) {
        $baris = KasTransaksi::where('kode_pembayaran', $k)->get();
        $utama = $baris->firstWhere('tagihan_id', '!=', null);

        return (object) [
            'kode' => $k, 'jumlah' => (int) $baris->sum('masuk'), 'infaq_yayasan' => (int) $baris->sum('infaq_yayasan'),
            'infaq_pb' => (int) $baris->sum('masuk') - (int) $baris->sum('infaq_yayasan'), 'tanggal' => $utama->tanggal,
            'dari_impor' => $utama->dari_impor, 'tagihan' => $utama->tagihan, 'akun' => $utama->akun,
            // PembayaranService menulis keterangan dalam kurung di akhir uraian.
            'keterangan' => preg_match('/\((.*)\)$/u', $utama->uraian, $m) ? $m[1] : null,
        ];
    })->values();
}

function jumlahPembayaran(): int
{
    return KasTransaksi::whereNotNull('kode_pembayaran')->distinct()->count('kode_pembayaran');
}

/** Lunasi (atau bayar sebagian) satu tagihan lewat PembayaranService; tarif tahun itu harus ada. */
function bayarTagihanUji(Tagihan $t, ?int $jumlah = null, string $tanggal = '2024-06-01'): string
{
    return app(PembayaranService::class)->bayar($t->kartuKeluarga, Carbon::parse($tanggal),
        $jumlah ?? $t->sisa(), AkunKas::Tunai, tagihan: collect([$t]));
}

/** Pengadaan/perbaikan berbiaya lengkap (ajukan, setujui, catat belanja oleh bendahara); mengembalikan baris kasnya. */
function belanjaUji(JenisPersetujuan $jenis, Model $barang, int $rupiah, int $jumlahBarang): KasTransaksi
{
    $p = persetujuanDisetujuiUji($jenis, $rupiah, $barang);
    $p->update(['jumlah_barang' => $jumlahBarang]);

    return app(PengadaanService::class)->catatBelanja($p->fresh(), Carbon::parse('2026-12-02'),
        AkunKas::Tunai, $rupiah, User::factory()->create(['peran' => Peran::AdminBendahara]));
}

/** Persetujuan Pimpinan berstatus disetujui (Fase 4), untuk tes yang mencairkan uang lewat service. */
/** $tindakan wajib untuk koreksi kas: 'ubah' atau 'hapus'. */
function persetujuanDisetujuiUji(JenisPersetujuan $jenis, int $jumlah, ?Model $subjek = null, ?string $tindakan = null): Persetujuan
{
    $svc = app(PersetujuanService::class);
    $p = $svc->ajukan($jenis, $jumlah, 'uji', User::factory()->create(['peran' => Peran::Staff]), $subjek, tindakan: $tindakan);
    $svc->setujui($p, User::factory()->create(['peran' => Peran::Pimpinan]));

    return $p->fresh();
}

/** Matikan kewajiban persetujuan untuk jenis yang boleh dimatikan (bukan uang duka/santunan). */
function nonaktifkanPersetujuanUji(JenisPersetujuan ...$jenis): void
{
    PengaturanPersetujuan::whereIn('jenis', array_map(fn ($j) => $j->value, $jenis))->update(['wajib' => false]);
}

/** Persetujuan disetujui untuk uang duka dan santunan kasus ini (senilai nominal saat ini, bila > 0). */
function setujuiBayarKasusUji(Kasus $k): void
{
    $k = $k->fresh();
    if ((int) $k->uang_duka_nominal > 0) {
        persetujuanDisetujuiUji(JenisPersetujuan::UangDuka, (int) $k->uang_duka_nominal, $k);
    }
    if ((int) $k->santunan_nominal > 0) {
        persetujuanDisetujuiUji(JenisPersetujuan::Santunan, (int) $k->santunan_nominal, $k);
    }
}

/** Tulis berkas .xlsx uji untuk impor iuran: baris judul (opsional), kepala, lalu data; kembalikan path-nya. */
function xlsxIuranUji(array $baris, ?array $kepala = null, array $judul = []): string
{
    $kepala ??= ['Nama', 'RW', 'RT', 'Tahun', 'Tanggal', 'Jumlah'];
    $buku = new Spreadsheet;
    $lembar = $buku->getActiveSheet();
    foreach ([...$judul, $kepala, ...$baris] as $r => $sel) {
        foreach (array_values($sel) as $c => $isi) {
            // Teks tetap teks ("125.000" tidak boleh jadi angka 125 oleh penulis berkas).
            $lembar->setCellValueExplicit([$c + 1, $r + 1], $isi, is_string($isi) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC);
        }
    }
    $path = tempnam(sys_get_temp_dir(), 'iuran').'.xlsx';
    (new Xlsx($buku))->save($path);

    return $path;
}

/** Foto bukti palsu untuk formulir uang yang mewajibkan bukti. */
function buktiUji(): UploadedFile
{
    return UploadedFile::fake()->image('bukti.jpg');
}
