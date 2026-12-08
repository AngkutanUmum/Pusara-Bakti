<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Vite;
use Illuminate\Support\HtmlString;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    // Tema anggota memakai Vite; tes tidak boleh bergantung pada public/build (penanda teks, bukan manifest).
    ->beforeEach(fn () => app()->instance(Vite::class, new class extends Vite
    {
        public function __invoke($entrypoints, $buildDirectory = null)
        {
            return new HtmlString('<!-- vite:'.implode(',', (array) $entrypoints).' -->');
        }
    }))
    ->in('Feature', 'Unit');

use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Models\Kasus;
use App\Models\PengaturanPersetujuan;
use App\Models\Persetujuan;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\PersetujuanService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

function kasusDasarFase3(array $o = []): array
{
    $w = Wilayah::first() ?? Wilayah::create(['rw' => '15', 'rt' => '01', 'nama' => 'RW 15 RT 01', 'korwil_nama' => 'X']);

    return $o + [
        'nomor' => 'KS-2026-'.str_pad((string) (Kasus::withTrashed()->count() + 1), 3, '0', STR_PAD_LEFT),
        'jenis_almarhum' => 'bukan_anggota',
        'nama_almarhum' => 'Almarhum Uji',
        'jenis_kelamin' => 'L',
        'tanggal_meninggal' => '2026-12-01',
        'tanggal_lapor' => '2026-12-01',
        'pelapor_nama' => 'Pelapor',
        'pelapor_kontak' => '0800',
        'wilayah_id' => $w->id,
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
