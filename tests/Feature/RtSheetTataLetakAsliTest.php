<?php

use App\Import\RtSheetImporter;
use App\Models\Anggota;
use App\Models\ImportIssue;
use Database\Seeders\TarifIuranSeeder;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/*
 * Tata letak sheet RT asli (sintetis): kepala tahun berupa angka tahun saja ("2016", 2018), kolom status yang
 * berlabel "Lunas YYYY" atau bertahun salah ("Status byr 2017" di kelompok 2018), "Infaq ke PB"/"nfaq ke PB",
 * "Bayar 2019", kolom tahun polos yang ternyata catatan karena "Lunas 2020" eksplisit muncul belakangan,
 * blok ringkasan di bawah Total ("Rincian pembukuan", "Stor Yayasan", "Anggota baru", tahun), dan blok
 * anggota kedua dengan kepala sendiri di sheet yang sama (seperti "clp. gab").
 */
function buatRtAsli(): string
{
    $baris = [
        1 => ['B' => 'DATA NAMA ANGGOTA PB'],
        4 => ['A' => 'No', 'B' => 'Nama anggota', 'C' => 2016, 'D' => 'Lunas 2017', 'E' => 'Status byr 2017', 'F' => 'Infaq ke yysn',
            'G' => 'nfaq ke PB', 'H' => '2018', 'I' => 'Status byr 2017', 'J' => 'Infaq Yysn', 'K' => 'Infaq PB', 'L' => 'Keterangsn',
            'M' => 'Bayar 2019', 'N' => 'Lunas 2019', 'O' => 'Infaq yysn', 'P' => 'Infaq PB', 'Q' => '2020', 'R' => 'RT',
            'S' => 'Lunas 2020', 'T' => 'Status 2020', 'U' => 'Infaq yysn', 'V' => 'Infaq PB'],
        5 => ['A' => 1, 'B' => 'Anggota Satu', 'C' => 50000, 'D' => 100000, 'E' => 1, 'F' => 6000, 'G' => 4000, 'H' => 100000, 'I' => 1,
            'J' => 6000, 'K' => 4000, 'L' => '3 Juli 18', 'M' => 125000, 'N' => 1, 'O' => 6000, 'P' => 4000, 'Q' => 'lunas2019', 'R' => 3,
            'S' => 125000, 'T' => 1, 'U' => 6000, 'V' => 4000],
        6 => ['A' => 2, 'B' => 'Anggota Dua', 'D' => ' ', 'F' => ' ', 'M' => 150000, 'N' => 1, 'O' => 6000, 'P' => 29000], // sel berisi spasi = kosong
        7 => ['B' => 'Total', 'D' => 100000, 'E' => 1, 'H' => 100000, 'M' => 275000],
        9 => ['B' => 'Rincian pembukuan', 'C' => '2017', 'D' => '2017'],
        10 => ['B' => 'Stor Yayasan ', 'C' => 12000, 'D' => 1],
        11 => ['B' => '  '],
        12 => ['B' => 'Jumlah anggota yang terdaftar saat ini', 'C' => 2],
        14 => ['B' => 'Anggota baru'],
        15 => ['B' => 2017, 'C' => 1],
        17 => ['B' => 'DATA NAMA ANGGOTA PB'],
        19 => ['A' => 'No', 'B' => 'Nama anggota', 'D' => 'Lunas 2017', 'E' => 'Status byr 2017', 'F' => 'Infaq Yysn', 'G' => 'Infaq PB'],
        20 => ['A' => 1, 'B' => 'Anggota Tiga', 'D' => 100000, 'E' => 1, 'F' => 6000, 'G' => 4000],
        21 => ['B' => 'Sisa pembukuan 2016', 'C' => 330000, 'M' => 200000],
        22 => ['B' => 'Total', 'D' => 100000],
    ];
    $book = new Spreadsheet;
    $ws = $book->getActiveSheet()->setTitle('rtx');
    foreach ($baris as $r => $sel) {
        foreach ($sel as $kol => $v) {
            $ws->setCellValueExplicit("{$kol}{$r}", $v, is_string($v) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC);
        }
    }
    $path = tempnam(sys_get_temp_dir(), 'rtasli').'.xlsx';
    (new Xlsx($book))->save($path);

    return $path;
}

function bayarTahun(string $nama, int $tahun): object
{
    return pembayaranUntuk(fn ($q) => $q->where('tahun', $tahun)
        ->whereHas('anggota', fn ($a) => $a->where('nama', $nama)))->firstOrFail();
}

beforeEach(function () {
    $this->seed(TarifIuranSeeder::class);
    $this->wilayah = ['kawasan' => 'Duta Indah', 'rw' => 15, 'rt' => 1, 'nama' => 'RW 15 RT 01'];
    $this->path = buatRtAsli();
    $this->hasil = (new RtSheetImporter)->impor($this->path, 'rtx', $this->wilayah);
});

afterEach(fn () => @unlink($this->path));

it('kelompok_kolom_tahun_mengikuti_kolom_nominal_bukan_label_status', function () {
    $p = fn (int $t) => [bayarTahun('Anggota Satu', $t)->jumlah, bayarTahun('Anggota Satu', $t)->infaq_yayasan, bayarTahun('Anggota Satu', $t)->infaq_pb];

    // Rincian infaq dihitung ulang dari tarif (yayasan dulu); yang diuji di sini nominal dan kolom tahunnya.
    expect($p(2017))->toBe([100000, 6000, 94000])  // "Infaq ke yysn" / "nfaq ke PB"
        ->and($p(2018))->toBe([100000, 6000, 94000])  // kepala "2018" + "Status byr 2017" salah label
        ->and(bayarTahun('Anggota Satu', 2018)->tanggal->toDateString())->toBe('2018-07-03')
        ->and($p(2019))->toBe([125000, 6000, 119000])  // "Bayar 2019" + "Lunas 2019" (= status)
        ->and($p(2020))->toBe([125000, 6000, 119000])  // "Lunas 2020" eksplisit menang atas kolom "2020" polos
        ->and([bayarTahun('Anggota Dua', 2019)->jumlah, bayarTahun('Anggota Dua', 2019)->infaq_pb])->toBe([150000, 144000]);
});

it('status_angka_satu_berarti_lunas_tidak_masuk_keterangan', function () {
    expect(bayarTahun('Anggota Satu', 2017)->keterangan)->toBeNull()
        ->and(bayarTahun('Anggota Satu', 2018)->keterangan)->toBe('3 Juli 18');
});

it('kolom_tahun_polos_yang_kalah_dan_kolom_lain_masuk_catatan', function () {
    $catatan = Anggota::where('nama', 'Anggota Satu')->value('catatan');
    $isu = ImportIssue::where('jenis', 'kolom_tidak_dikenali')->where('baris', 4)->sole();

    expect($catatan)->toContain('Data 2016: Lunas 50000')->toContain('2020: lunas2019')->toContain('RT: 3')
        ->and($isu->pesan)->toContain('Q "2020"')->toContain('R "RT"')
        ->and($isu->pesan)->not->toContain('"Lunas 2019"')->not->toContain('"Status byr 2017"');
});

it('blok_ringkasan_di_bawah_total_tidak_jadi_anggota_tetapi_jadi_satu_isu', function () {
    expect(Anggota::orderBy('id')->pluck('nama')->all())->toBe(['Anggota Satu', 'Anggota Dua', 'Anggota Tiga'])
        ->and($this->hasil->anggota)->toBe(3);

    $isu = ImportIssue::where('jenis', 'ringkasan_dilewati')->get();
    expect($isu)->toHaveCount(1)
        ->and($isu[0]->baris)->toBe(7)
        ->and($isu[0]->pesan)->toContain('9: Rincian pembukuan')->toContain('Stor Yayasan')->toContain('15: 2017 | 1')
        ->and($isu[0]->pesan)->not->toContain('Anggota Tiga')
        ->and($isu[0]->pesan)->not->toContain('11:'); // baris berisi spasi saja tidak ikut
});

it('baris_sisa_pembukuan_bukan_anggota_tetapi_jadi_isu', function () {
    $isu = ImportIssue::where('jenis', 'bukan_anggota')->sole();

    expect(Anggota::where('nama', 'like', 'Sisa%')->exists())->toBeFalse()
        ->and($isu->baris)->toBe(21)
        ->and($isu->pesan)->toContain('Sisa pembukuan 2016')->toContain('330000')->toContain('200000');
});

it('sel_berisi_spasi_dianggap_kosong', function () {
    // Satu-satunya isu baris 6 adalah kelebihan_tarif untuk Bayar 2019 = 150000 (> tarif 125000), bukan dari sel spasi.
    expect(ImportIssue::where('baris', 6)->pluck('jenis')->all())->toBe(['kelebihan_tarif'])
        ->and(pembayaranUntuk(fn ($q) => $q->where('tahun', 2017)
            ->whereHas('anggota', fn ($a) => $a->where('nama', 'Anggota Dua')))->isEmpty())->toBeTrue();
});

it('blok_kedua_dengan_kepala_sendiri_tetap_diimpor', function () {
    expect(bayarTahun('Anggota Tiga', 2017)->jumlah)->toBe(100000);

    // Dijalankan ulang: tidak ada yang bertambah.
    $isu = ImportIssue::count();
    $ulang = (new RtSheetImporter)->impor($this->path, 'rtx', $this->wilayah);
    expect([$ulang->anggota, $ulang->pembayaran, $ulang->isu, ImportIssue::count()])->toBe([0, 0, 0, $isu]);
});
