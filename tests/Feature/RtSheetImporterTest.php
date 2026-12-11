<?php

use App\Enums\StatusAnggota;
use App\Import\RtSheetImporter;
use App\Models\Anggota;
use App\Models\ImportIssue;
use App\Models\KasTransaksi;
use Database\Seeders\TarifIuranSeeder;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(function () {
    $this->seed(TarifIuranSeeder::class);
    $this->wilayah = ['kawasan' => 'Duta Indah', 'rw' => 15, 'rt' => 1, 'nama' => 'RW 15 RT 01'];
    $this->path = base_path('tests/fixtures/rt_contoh.xlsx');
    $this->hasil = (new RtSheetImporter)->impor($this->path, 'rt1', $this->wilayah);
});

function anggotaBernama(string $nama): Anggota
{
    return Anggota::where('nama', $nama)->firstOrFail();
}

function pembayaranTahun(Anggota $a, int $tahun): Collection
{
    return pembayaranUntuk(fn ($q) => $q->where('anggota_id', $a->id)->where('tahun', $tahun));
}

it('setiap_baris_menjadi_kepala_kk_sendiri_di_lokasi_sheet_dengan_jenis_kelamin_kosong_tercatat', function () {
    $a = anggotaBernama('Hendra Gunawan');
    expect($a->isKepala())->toBeTrue()
        ->and($a->labelWilayah())->toBe('Duta Indah RW 15 RT 1')
        ->and($a->jenis_kelamin)->toBeNull();

    $isu = ImportIssue::where('sheet', 'rt1')->where('jenis', 'jenis_kelamin_kosong')->sole();
    expect($isu->pesan)->toBe("6 anggota dari sheet ini belum punya jenis kelamin. Lengkapi lewat Anggota → filter 'Jenis kelamin belum diisi'.");
});

it('teks_meninggal_menjadi_tidak_aktif_dengan_isu_karena_tanggal_tidak_diketahui', function () {
    $path = tempnam(sys_get_temp_dir(), 'rt').'.xlsx';
    $ss = new Spreadsheet;
    $ss->getActiveSheet()->setTitle('wafat')->fromArray([
        ['No', 'Nama', 'Lunas 2019', 'Infaq Yysn', 'Infaq PB'],
        [1, 'Ahmad (alm)', 125000, 6000, 4000],
    ]);
    (new Xlsx($ss))->save($path);

    (new RtSheetImporter)->impor($path, 'wafat', ['kawasan' => 'Sigma', 'rw' => null, 'rt' => null, 'nama' => 'Sigma']);
    @unlink($path);

    expect(anggotaBernama('Ahmad')->status_keanggotaan)->toBe(StatusAnggota::TidakAktif)
        ->and(ImportIssue::where('sheet', 'wafat')->where('jenis', 'meninggal_tanpa_tanggal')->value('pesan'))->toContain('Ahmad');
});

it('mengimpor_semua_baris_anggota_dan_melewati_baris_jumlah', function () {
    expect(Anggota::diLokasi($this->wilayah)->count())->toBe(6)
        ->and(Anggota::where('nama', 'Jumlah')->exists())->toBeFalse()
        ->and($this->hasil->anggota)->toBe(6)
        ->and($this->hasil->pembayaran)->toBe(7)
        ->and($this->hasil->isu)->toBe(ImportIssue::count());
});

it('lebih_bayar_dari_kolom_infaq_jadi_pembayaran_tunggal', function () {
    $p = pembayaranTahun(anggotaBernama('Dadang Syarifudin Manalu'), 2019);

    expect($p)->toHaveCount(1);
    expect([$p[0]->infaq_yayasan, $p[0]->infaq_pb, $p[0]->jumlah])->toBe([6000, 144000, 150000])
        ->and($p[0]->dari_impor)->toBeTrue()
        ->and($p[0]->tagihan->nominal())->toBe(125000)
        ->and($p[0]->tagihan->lunas())->toBeTrue()
        ->and($p[0]->tanggal->toDateString())->toBe('2019-12-31');

    // Lunas 150000 > tarif 125000: tetap dicatat dengan isu kelebihan_tarif (bisa jadi gabungan anggota).
    $isu = ImportIssue::where('jenis', 'kelebihan_tarif')->get();
    expect($isu)->toHaveCount(1)
        ->and($isu[0]->baris)->toBe(4)
        ->and($isu[0]->pesan)->toContain('Dadang')->toContain('150000')->toContain('125000');
});

it('kelebihan_di_atas_tarif_menjadi_infaq_pb_bukan_iuran', function () {
    $path = tempnam(sys_get_temp_dir(), 'rt').'.xlsx';
    $ss = new Spreadsheet;
    $ss->getActiveSheet()->setTitle('lebih')->fromArray([
        ['No', 'Nama', 'Lunas 2019', 'Infaq Yysn', 'Infaq PB'],
        [1, 'Ahmad', 150000, 6000, 4000],
        [2, 'Budi', 125000, 6000, 4000],
    ]);
    (new Xlsx($ss))->save($path);
    $wilayah = ['kawasan' => 'Sigma', 'rw' => null, 'rt' => null, 'nama' => 'Sigma'];

    (new RtSheetImporter)->impor($path, 'lebih', $wilayah);
    $ulang = (new RtSheetImporter)->impor($path, 'lebih', $wilayah);
    @unlink($path);

    $ahmad = pembayaranTahun(anggotaBernama('Ahmad'), 2019);
    $budi = pembayaranTahun(anggotaBernama('Budi'), 2019);
    $isu = ImportIssue::where('sheet', 'lebih')->where('jenis', 'kelebihan_tarif')->get();
    expect([$ahmad[0]->infaq_yayasan, $ahmad[0]->infaq_pb, $ahmad[0]->jumlah])->toBe([6000, 144000, 150000])
        ->and([$budi[0]->infaq_yayasan, $budi[0]->infaq_pb])->toBe([6000, 119000])
        ->and($isu)->toHaveCount(1)
        ->and($isu[0]->baris)->toBe(2)
        ->and($isu[0]->pesan)->toContain('Ahmad')->toContain('25000')
        ->and($ulang->isu)->toBe(0);
});

it('kolom_2016_tidak_jadi_pembayaran_tetapi_masuk_catatan', function () {
    $dadang = anggotaBernama('Dadang Syarifudin Manalu');

    expect(pembayaranTahun($dadang, 2016))->toHaveCount(0)
        ->and($dadang->tagihan()->where('tahun', 2016)->exists())->toBeFalse()
        ->and($dadang->catatan)->toContain('2016')->toContain('100000')->toContain('bayar tunai')
        ->and($dadang->tahun_gabung)->toBe(2017);
});

it('nominal_kelipatan_tarif_disimpan_apa_adanya_dengan_isu_multi_tahun', function () {
    $hendra = anggotaBernama('Hendra Gunawan');
    $p = pembayaranTahun($hendra, 2018);

    expect($p)->toHaveCount(1);
    expect([$p[0]->infaq_yayasan, $p[0]->infaq_pb, $p[0]->jumlah])->toBe([6000, 194000, 200000])
        ->and($p[0]->keterangan)->toBe('byr 2017+2018')
        ->and(pembayaranTahun($hendra, 2017))->toHaveCount(0);

    $isu = ImportIssue::where('jenis', 'multi_tahun')->get();
    expect($isu)->toHaveCount(1)
        ->and($isu[0]->sheet)->toBe('rt1')
        ->and($isu[0]->baris)->toBe(5)
        ->and($isu[0]->pesan)->toContain('Hendra Gunawan')->toContain('200000');
});

it('teks_lunas_tanpa_angka_jadi_isu_tanpa_pembayaran', function () {
    $joko = anggotaBernama('Joko Susanto');

    expect(pembayaranTahun($joko, 2019))->toHaveCount(0)
        ->and($joko->tagihan()->count())->toBe(0);

    $isu = ImportIssue::where('jenis', 'nominal_tidak_terbaca')->get();
    expect($isu)->toHaveCount(1)
        ->and($isu[0]->baris)->toBe(8)
        ->and($isu[0]->pesan)->toContain('2019')->toContain('lunas');
});

it('nama_mirip_tetap_dua_anggota_dengan_satu_isu', function () {
    expect(Anggota::where('nama', 'Joko S')->count())->toBe(1)
        ->and(Anggota::where('nama', 'Joko Susanto')->count())->toBe(1);

    $isu = ImportIssue::where('jenis', 'nama_mirip')->get();
    expect($isu)->toHaveCount(1)
        ->and($isu[0]->pesan)->toContain('Joko S')->toContain('Joko Susanto');
});

it('catatan_pindah_menjadi_tidak_aktif', function () {
    $s = anggotaBernama('Warsini');

    expect($s->status_keanggotaan)->toBe(StatusAnggota::TidakAktif)
        ->and($s->catatan)->toContain('pindah ke Taman Mini')
        ->and($s->legacy_name)->toBe('Warsini( pindah ke Taman Mini )')
        ->and(anggotaBernama('Hendra Gunawan')->status_keanggotaan)->toBe(StatusAnggota::Aktif);
});

it('tahun_gabung_dan_tanggal_dari_teks', function () {
    $rina = anggotaBernama('Rina Kusumawati');
    $p = pembayaranTahun($rina, 2018);

    expect($rina->tahun_gabung)->toBe(2017)
        ->and($p)->toHaveCount(1)
        ->and($p[0]->jumlah)->toBe(100000)
        ->and($p[0]->tanggal->toDateString())->toBe('2018-07-03');
});

it('impor_membuat_baris_kas_iuran_tanpa_akun_dengan_satu_isu', function () {
    expect(jumlahPembayaran())->toBe(7)
        ->and(KasTransaksi::whereNull('kode_pembayaran')->count())->toBe(0)
        ->and(KasTransaksi::whereNotNull('akun')->count())->toBe(0)
        ->and(KasTransaksi::where('dari_impor', false)->count())->toBe(0)
        ->and(ImportIssue::where('sheet', 'rt1')->where('jenis', 'akun_kosong')->sole()->pesan)->toStartWith('7 pembayaran dari sheet ini');
});

it('impor_dua_kali_tidak_menggandakan', function () {
    $sebelum = [Anggota::count(), jumlahPembayaran(), ImportIssue::count()];

    $kedua = (new RtSheetImporter)->impor($this->path, 'rt1', $this->wilayah);

    expect([Anggota::count(), jumlahPembayaran(), ImportIssue::count()])->toBe($sebelum)
        ->and([$kedua->anggota, $kedua->pembayaran, $kedua->isu])->toBe([0, 0, 0]);
});

it('sheet_tanpa_kepala_kolom_jadi_isu_bukan_error', function () {
    $path = tempnam(sys_get_temp_dir(), 'rt').'.xlsx';
    $ss = new Spreadsheet;
    $ss->getActiveSheet()->setTitle('kosong')->setCellValue('A1', 'tidak ada tabel');
    (new Xlsx($ss))->save($path);

    $hasil = (new RtSheetImporter)->impor($path, 'kosong', $this->wilayah);
    @unlink($path);

    expect($hasil->isu)->toBe(1)
        ->and(ImportIssue::where('sheet', 'kosong')->value('jenis'))->toBe('kepala_tidak_ditemukan');
});

it('nama_sama_dalam_satu_sheet_jadi_isu_nama_ganda_bukan_digabung', function () {
    $path = tempnam(sys_get_temp_dir(), 'rt').'.xlsx';
    $ss = new Spreadsheet;
    $ss->getActiveSheet()->setTitle('ganda')->fromArray([
        ['No', 'Nama', 'Lunas 2019', 'Infaq Yysn', 'Infaq PB'],
        [1, 'Ahmad', 125000, 6000, 4000],
        [2, 'ahmad ', 125000, 6000, 4000],
    ]);
    (new Xlsx($ss))->save($path);
    $wilayah = ['kawasan' => 'Sigma', 'rw' => null, 'rt' => null, 'nama' => 'Sigma'];

    $hasil = (new RtSheetImporter)->impor($path, 'ganda', $wilayah);
    @unlink($path);

    $isu = ImportIssue::where('sheet', 'ganda')->where('jenis', 'nama_ganda')->get();
    expect([$hasil->anggota, $hasil->pembayaran])->toBe([1, 1])
        ->and($isu)->toHaveCount(1)
        ->and($isu[0]->baris)->toBe(3)
        ->and($isu[0]->pesan)->toContain('baris 2')->toContain('125000');
});

it('kolom_tak_dikenal_masuk_catatan_dan_satu_isu_per_sheet', function () {
    $dadang = anggotaBernama('Dadang Syarifudin Manalu');

    expect($dadang->catatan)->toContain('Alamat: Jl. Mawar 5')->toContain('Byr 2020: 125000')
        ->and(pembayaranTahun($dadang, 2020))->toHaveCount(0);

    $isu = ImportIssue::where('jenis', 'kolom_tidak_dikenali')->get();
    expect($isu)->toHaveCount(1)
        ->and($isu[0]->baris)->toBe(3)
        ->and($isu[0]->pesan)->toContain('C "Alamat"')->toContain('X "Byr 2020"')->not->toContain('"No"');

    (new RtSheetImporter)->impor($this->path, 'rt1', $this->wilayah);

    expect(ImportIssue::where('jenis', 'kolom_tidak_dikenali')->count())->toBe(1)
        ->and(substr_count($dadang->fresh()->catatan, 'Alamat:'))->toBe(1);
});

it('keterangan_berupa_tanggal_excel_menjadi_tanggal_pembayaran', function () {
    $p = pembayaranTahun(anggotaBernama('Warsini'), 2017);

    expect($p)->toHaveCount(1)
        ->and($p[0]->tanggal->toDateString())->toBe('2017-08-17')
        ->and($p[0]->keterangan)->toBe('2017-08-17');
});

it('keterangan_angka_biasa_bukan_tanggal', function () {
    $p = pembayaranTahun(anggotaBernama('Joko S'), 2019);

    expect($p)->toHaveCount(1)
        ->and($p[0]->keterangan)->toBe('50000')
        ->and($p[0]->tanggal->toDateString())->toBe('2019-12-31');
});
