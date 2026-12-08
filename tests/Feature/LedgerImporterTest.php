<?php

use App\Enums\AkunKas;
use App\Import\LedgerImporter;
use App\Models\ImportIssue;
use App\Models\KasTransaksi;
use App\Models\Pembayaran;
use App\Models\SaldoAwal;
use Database\Seeders\KasKategoriSeeder;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(function () {
    $this->seed(KasKategoriSeeder::class);
    $this->path = base_path('tests/fixtures/kas_contoh.xlsx');
    $this->hasil = (new LedgerImporter)->impor($this->path, '2023');
});

function kasBaris(int $baris, string $sheet = '2023'): KasTransaksi
{
    return KasTransaksi::with('kategori')->where('sumber', "{$sheet}!{$baris}")->firstOrFail();
}

function isuJenis(string $jenis, string $sheet = '2023')
{
    return ImportIssue::where('sheet', $sheet)->where('jenis', $jenis)->get();
}

it('baris_honor_jadi_kas_keluar_dengan_tanggal_teks', function () {
    $k = kasBaris(6);

    expect([$k->tanggal->toDateString(), $k->masuk, $k->keluar, $k->kategori->nama])
        ->toBe(['2023-07-03', 0, 500000, 'Honor'])
        ->and($k->uraian)->toStartWith('Honor Darto');
});

it('baris_tanpa_tanggal_mewarisi_tanggal_di_atasnya_dan_terima_iuran_jadi_masuk', function () {
    $k = kasBaris(7);

    expect([$k->tanggal->toDateString(), $k->masuk, $k->keluar, $k->kategori->nama, $k->uraian])
        ->toBe(['2023-07-03', 875000, 0, 'Iuran', 'Terima Iuran 2023 RT13 RW 15 tahap 2']);
});

it('infaq_ke_yauasan_salah_ketik_jadi_setoran_yayasan', function () {
    $k = kasBaris(8);

    expect([$k->tanggal->toDateString(), $k->keluar, $k->kategori->nama])
        ->toBe(['2023-07-12', 2000000, 'Setoran Yayasan']);
});

it('format_tanggal_campur_terbaca_semua', function () {
    expect(kasBaris(6)->tanggal->toDateString())->toBe('2023-07-03')   // "3 Juli 23"
        ->and(kasBaris(8)->tanggal->toDateString())->toBe('2023-07-12') // "2023-07-12"
        ->and(kasBaris(9)->tanggal->toDateString())->toBe('2023-12-15') // "15 Des23"
        ->and(kasBaris(10)->tanggal->toDateString())->toBe('2023-10-13') // "13 Okt   23"
        ->and(kasBaris(11)->tanggal->toDateString())->toBe('2023-10-20'); // sel tanggal Excel
});

it('kategori_dari_kata_kunci_lain', function () {
    expect(kasBaris(9)->kategori->nama)->toBe('Pengadaan')
        ->and(kasBaris(11)->kategori->nama)->toBe('Uang Duka')
        ->and(kasBaris(13)->kategori->nama)->toBe('Infaq')
        ->and(kasBaris(17)->kategori->nama)->toBe('THR')
        ->and(kasBaris(17)->keluar)->toBe(400000);
});

it('kata_kunci_kategori_paling_spesifik_dulu', function (string $uraian, ?string $kategori) {
    expect(LedgerImporter::kategori($uraian))->toBe($kategori);
})->with([
    ['Bayar infaq ke Yayasan Jan', 'Setoran Yayasan'],
    ['bayar  INFAQ KE yauasan', 'Setoran Yayasan'],
    ['Penggantian biaya pemakaman alm. X', 'Uang Duka'],
    ["Pembayran penggantian biaya pemakaman b' Bety", 'Uang Duka'],
    ['Bayar TPU Bp. Y', 'TPU'],
    ['Sewa ambulance', 'Ambulans'],
    ['Angkut peralatan ke rumah duka', 'Angkut Peralatan'],
    ['Honor penggali', 'Honor'],
    ['THR 2023', 'THR'],
    ['Laundry kain', 'Laundry'],
    ['Terima Iuran RT 2', 'Iuran'],
    ['Terima infaq hamba Allah', 'Infaq'],
    ['Beli kain kafan', 'Pengadaan'],
    ['Beli masker', 'Pengadaan'],
    ['Beli parfum', 'Pengadaan'],
    ['Sewa tenda', null],
    ['Bayar Arthritis', null], // "thr" di dalam kata tidak cocok
    // Pola dari uraian workbook asli (Tugas 9), termasuk salah ketiknya.
    ['Setor  BSM + Bagi Hasil', 'Pemindahan Antar Akun'],
    ['Penyerahan infaq dari anggota PB ke Yayasan', 'Setoran Yayasan'],
    ['Infaq PB ke Yayasan', 'Setoran Yayasan'],
    ['Setoran RT 009', 'Iuran'],
    ['Setoran Intan Lestari', 'Iuran'],
    ['Setoran anggt Cilepuk', 'Iuran'],
    ['Terima Iuaran PB RT 01 RW 15', 'Iuran'],
    ['Terima Iuraqn PB RT 04 RW 15', 'Iuran'],
    ['Teima Iuran RT 04/ RW 15', 'Iuran'],
    ['Terima pembayaran iuran PB dari Rt 04', 'Iuran'],
    ['Infaq RT 09 u PB (20)', 'Infaq'],
    ['Infaq Cilepuk u PB (13)', 'Infaq'],
    ['Kumpulan Infaq anggota u/ PB', 'Infaq'],
    ['Biaya penggantian pemakaman jenasah X', 'Uang Duka'],
    ['Bayar biaya pemakaman a/n X', 'Uang Duka'],
    ['Penggantian biaya pemakamam p" X', 'Uang Duka'],
    ['Jasa bongkar+pasang tenda u/jenasah X', 'Angkut Peralatan'],
    ['Bayar Jasa pasang dan bongkar Tenda di rumah X', 'Angkut Peralatan'],
    ['Jasa pasang/bongkar tenda u/ jenasah X', 'Angkut Peralatan'],
    ['Jasa pemasangan tenda di rumah duka X', 'Angkut Peralatan'],
    ['Jasa angkut alat pemandian jenasah', 'Angkut Peralatan'],
    ['Bayar 4 dus air mineral', 'Pengadaan'],
    ['Beli Tikar 30 pcs', 'Pengadaan'],
    ['Beli Kapas', 'Pengadaan'],
    ['belanja tali kafan', 'Pengadaan'],
    ['Beli bensin motor PB', 'Bensin'],
    ['Fotokopi lap keu PB 2017', 'Administrasi'],
    ['Laoundry bon 2567', 'Laundry'],
    ['Bagi hasil BSM', null],                       // tidak ada kategori pendapatan bank: keputusan pengguna
    ['Terima penggantian perlengkapan PB X', null], // pemasukan penggantian: keputusan pengguna
    ['Talangan ke Yayasan Al Ikhlas', null],
]);

it('baris_judul_sub_total_total_dan_saldo_tidak_membuat_kas', function () {
    expect(KasTransaksi::count())->toBe(9)
        ->and(KasTransaksi::whereIn('sumber', ['2023!4', '2023!5', '2023!12', '2023!18'])->exists())->toBeFalse()
        ->and(KasTransaksi::where('uraian', 'like', '%Total%')->exists())->toBeFalse()
        ->and(SaldoAwal::count())->toBe(0)
        // Judul (5) dan saldo bawaan di kolom Saldo saja (4) tanpa isu; Sub Total/Total bernominal tercatat sebagai ringkasan_dilewati.
        ->and(ImportIssue::whereIn('baris', [4, 5])->exists())->toBeFalse()
        ->and(ImportIssue::whereIn('baris', [12, 18])->pluck('jenis')->unique()->all())->toBe(['ringkasan_dilewati'])
        ->and([$this->hasil->kas, $this->hasil->pembayaran, $this->hasil->anggota])->toBe([9, 0, 0]);
});

it('ringkasan_setelah_total_penutup_tidak_jadi_kas', function () {
    // Workbook asli menutup tiap sheet dengan Total lalu ringkasan "Saldo Akhir", "Tunai", "Bank…": itu saldo, bukan transaksi.
    expect(KasTransaksi::whereIn('sumber', ['2023!19', '2023!20'])->exists())->toBeFalse()
        ->and(ImportIssue::where('baris', 19)->pluck('jenis')->all())->toBe(['ringkasan_dilewati']);

    $isu = isuJenis('setelah_total');
    expect($isu)->toHaveCount(1)
        ->and($isu[0]->baris)->toBe(20)
        ->and($isu[0]->pesan)->toContain('Tunai')->toContain('400000');
});

it('uraian_tak_dikenali_jadi_lainnya_dengan_satu_isu', function () {
    expect(kasBaris(10)->kategori->nama)->toBe('Lainnya');

    $isu = isuJenis('kategori_tebakan');
    expect($isu)->toHaveCount(1)
        ->and($isu[0]->baris)->toBe(10)
        ->and($isu[0]->pesan)->toContain('Sewa tenda');
});

it('arah_bertentangan_dengan_kategori_jadi_lainnya_dengan_isu', function () {
    $k = kasBaris(15);

    expect([$k->kategori->nama, $k->keluar, $k->masuk])->toBe(['Lainnya', 100000, 0]);
    $isu = isuJenis('arah_kategori');
    expect($isu)->toHaveCount(1)->and($isu[0]->baris)->toBe(15)->and($isu[0]->pesan)->toContain('Iuran');
});

it('masuk_dan_keluar_terisi_jadi_isu_tanpa_kas', function () {
    expect(KasTransaksi::where('sumber', '2023!14')->exists())->toBeFalse();
    $isu = isuJenis('masuk_dan_keluar');
    expect($isu)->toHaveCount(1)->and($isu[0]->baris)->toBe(14);
});

it('tanggal_tak_terbaca_jadi_isu_dan_memakai_tanggal_di_atasnya', function () {
    expect(kasBaris(13)->tanggal->toDateString())->toBe('2023-10-20');
    $isu = isuJenis('tanggal_tidak_terbaca');
    expect($isu)->toHaveCount(1)->and($isu[0]->baris)->toBe(13)
        ->and($isu[0]->pesan)->toContain('awal Nov')->toContain('2023-10-20');
});

it('nominal_tanpa_uraian_jadi_isu_tanpa_kas', function () {
    expect(KasTransaksi::where('sumber', '2023!16')->exists())->toBeFalse();
    $isu = isuJenis('uraian_kosong');
    expect($isu)->toHaveCount(1)->and($isu[0]->baris)->toBe(16)->and($isu[0]->pesan)->toContain('25000');
});

it('kolom_tak_dikenal_ditempel_ke_uraian_dengan_satu_isu', function () {
    expect(kasBaris(6)->uraian)->toBe('Honor Darto; No. Bukti: BK-01')
        ->and(kasBaris(17)->uraian)->toBe('Bayar THR petugas; Kolom H: lihat nota')
        ->and(kasBaris(7)->uraian)->not->toContain('1375000'); // kolom Saldo diabaikan

    $isu = isuJenis('kolom_tidak_dikenali');
    expect($isu)->toHaveCount(1)
        ->and($isu[0]->baris)->toBe(3)
        ->and($isu[0]->pesan)->toContain('G "No. Bukti"')->toContain('H "Kolom H"')->not->toContain('Saldo');
});

it('jumlah_isu_sesuai_dan_semua_kas_akun_lama_tanpa_pembayaran', function () {
    expect($this->hasil->isu)->toBe(10) // 7 + 3 ringkasan_dilewati (Sub Total, Total, Saldo Akhir)
        ->and(ImportIssue::count())->toBe(10)
        ->and(KasTransaksi::where('akun', AkunKas::Lama->value)->whereNull('pembayaran_id')->count())->toBe(9)
        ->and(Pembayaran::count())->toBe(0);
});

it('impor_dua_kali_tidak_menggandakan_dan_baris_yang_dihapus_tidak_kembali', function () {
    kasBaris(10)->delete();

    $kedua = (new LedgerImporter)->impor($this->path, '2023');

    expect(KasTransaksi::withTrashed()->count())->toBe(9)
        ->and(KasTransaksi::count())->toBe(8)
        ->and(ImportIssue::count())->toBe(10)
        ->and([$kedua->kas, $kedua->isu])->toBe([0, 0]);
});

it('sheet_pertama_berkepala_dua_baris_dengan_saldo_awal_per_31_des_tahun_sebelumnya', function () {
    $sheet = 'PB 2017 updated';
    $hasil = (new LedgerImporter)->impor($this->path, $sheet);
    $kedua = (new LedgerImporter)->impor($this->path, $sheet);

    // Hanya saldo sebelum tanggal pertama yang jadi saldo awal; "Saldo Kas per 31 Des 2017" di bawah diabaikan.
    // Bertanggal 31 Des tahun sebelum tanggal pertama sheet (sumber: "per 31 Des 2016"), agar laporan 2017 berimbang.
    $saldo = SaldoAwal::sole();
    expect([$saldo->akun, $saldo->tanggal->toDateString(), $saldo->jumlah])->toBe([AkunKas::Lama, '2016-12-31', 5000001])
        ->and([$hasil->kas, $kedua->kas, $kedua->isu])->toBe([2, 0, 0]);

    $iuran = kasBaris(8, $sheet);
    expect([$iuran->tanggal->toDateString(), $iuran->masuk, $iuran->kategori->nama, $iuran->uraian])
        ->toBe(['2017-01-10', 1000000, 'Iuran', 'Terima Iuran 2017 RT 1; Infaq Yayasan: 60000']);

    $tpu = kasBaris(9, $sheet);
    expect([$tpu->tanggal->toDateString(), $tpu->keluar, $tpu->kategori->nama])->toBe(['2017-01-10', 200000, 'TPU'])
        ->and(KasTransaksi::where('sumber', "{$sheet}!7")->exists())->toBeFalse();

    $isu = ImportIssue::where('sheet', $sheet)->orderBy('baris')->get();
    expect($isu->map(fn ($i) => [$i->baris, $i->jenis])->all())->toBe([
        [5, 'kolom_tidak_dikenali'],
        [6, 'nominal_pecahan'],
        [7, 'tanggal_kosong'],
        [9, 'nominal_pecahan'],
        [10, 'nominal_kolom_lain'],
        [11, 'ringkasan_dilewati'], // Total penutup
        [12, 'ringkasan_dilewati'], // "Saldo Kas per 31 Des 2017" di bawah Total; saldo awal (baris 6) tidak
        [13, 'setelah_total'],
    ])
        ->and($isu[0]->pesan)->toContain('E "Infaq Yayasan"')
        ->and($isu[1]->pesan)->toContain('5000000.83')->toContain('5000001')
        ->and($isu[3]->pesan)->toContain('200000.4')->toContain('200000');
});

it('nominal_bukan_angka_dan_sheet_tanpa_kepala_jadi_isu', function () {
    $path = tempnam(sys_get_temp_dir(), 'kas').'.xlsx';
    $ss = new Spreadsheet;
    $ss->getActiveSheet()->setTitle('aneh')->fromArray([
        ['Tanggal', 'Uraian', 'Masuk', 'Keluar'],
        ['1 Jan 19', 'Honor Darto', null, 'lima ratus'],
        [null, 'Honor Budi', null, '-'],
    ]);
    $ss->createSheet()->setTitle('kosong')->setCellValue('A1', 'tidak ada tabel');
    (new Xlsx($ss))->save($path);

    $aneh = (new LedgerImporter)->impor($path, 'aneh');
    $kosong = (new LedgerImporter)->impor($path, 'kosong');
    @unlink($path);

    $isu = isuJenis('nominal_tidak_terbaca', 'aneh');
    expect([$aneh->kas, $aneh->isu])->toBe([0, 1])
        ->and($isu[0]->baris)->toBe(2)
        ->and($isu[0]->pesan)->toContain('lima ratus')
        ->and([$kosong->kas, $kosong->isu])->toBe([0, 1])
        ->and(isuJenis('kepala_tidak_ditemukan', 'kosong'))->toHaveCount(1);
});

it('saldo_awal_dari_impor_lama_dipindah_ke_31_des_bukan_digandakan', function () {
    $sheet = 'PB 2017 updated';
    SaldoAwal::create(['akun' => AkunKas::Lama, 'tanggal' => '2017-01-09', 'jumlah' => 5000001]); // tanggal impor versi lama

    (new LedgerImporter)->impor($this->path, $sheet);

    $saldo = SaldoAwal::sole();
    expect([$saldo->tanggal->toDateString(), $saldo->jumlah])->toBe(['2016-12-31', 5000001])
        ->and(ImportIssue::where('jenis', 'saldo_awal_berbeda')->exists())->toBeFalse();
});

it('baris_ringkasan_bernominal_dicatat_dengan_teks_dan_nominal_lengkap', function () {
    $isu = isuJenis('ringkasan_dilewati')->keyBy('baris');

    expect($isu->keys()->sort()->values()->all())->toBe([12, 18, 19])
        ->and($isu[12]->pesan)->toContain('Sub Total')->toContain('Masuk 875000')->toContain('Keluar 3950000')
        ->and($isu[19]->pesan)->toContain('Saldo Akhir Des 2023')->toContain('Masuk 1000000');
});
