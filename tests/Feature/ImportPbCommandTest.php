<?php

use App\Models\Anggota;
use App\Models\ImportIssue;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Pembayaran;
use App\Models\TarifIuran;
use App\Models\Wilayah;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/* Workbook sintetis kecil: Resume, satu sheet RT, satu buku kas, dan satu sheet yang tidak ada di config. */
beforeEach(function () {
    config(['import.saldo_akhir.jumlah' => 205400000]); // contoh; angka asli hanya di .env server
    $book = new Spreadsheet;
    $book->getActiveSheet()->setTitle('Resume')->fromArray([
        ['RT/RW', 'Jumlah Anggota terdaftar', 'yang lunas 2017', '%', 'Infaq ke Yysn 2017', 'yang lunas 2018'],
        ['01/15', 2, 1, 50, 6000, 0],
        ['02/15', 0, 0, 0, 0, 0],
    ]);
    $book->createSheet()->setTitle('rt1')->fromArray([
        ['No', 'Nama anggota', 'Lunas 2017', 'Status byr 2017', 'Infaq Yysn', 'Infaq PB'],
        [1, 'Anggota Satu', 100000, 1, 6000, 4000],
        [2, 'Anggota Dua'],
        [null, 'Total', 100000, 1],
    ]);
    $book->createSheet()->setTitle('PB 2017 updated')->fromArray([
        ['Tgl', 'Keterangan', 'Uang Masuk', 'Uang Keluar'],
        ['', 'Saldo Kas + BSM per 31 Des 2016', 205000000],
        ["07-01-'17", 'Terima Iuran RT 1', 100000],
        ['', 'Total', 100000, 0],
    ]);
    $book->createSheet()->setTitle('Sheet1')->setCellValue('A1', 'coretan');
    $this->path = tempnam(sys_get_temp_dir(), 'pb').'.xlsx';
    (new Xlsx($book))->save($this->path);

    config([
        'import.sheet_wilayah' => [
            'rt1' => ['rw' => '15', 'rt' => '01', 'nama' => 'RW 15 RT 01'],
            'rt2' => ['rw' => '15', 'rt' => '02', 'nama' => 'RW 15 RT 02'], // tidak ada di workbook
        ],
        'import.sheet_kas' => ['PB 2017 updated'],
        'import.sheet_dilewati' => ['Resume', 'THR 21,22,23,24'], // THR tidak ada di workbook uji
        'import.resume_wilayah' => ['01/15' => 'rt1', '02/15' => 'rt2'],
    ]);
});

afterEach(fn () => @unlink($this->path));

it('perintah_import_pb_mengimpor_merekonsiliasi_dan_mencetak_ringkasan', function () {
    $this->artisan('import:pb', ['path' => $this->path])
        ->expectsOutputToContain('Anggota: 2')
        ->expectsOutputToContain('Pembayaran: 1')
        ->expectsOutputToContain('Baris kas: 1')
        ->expectsOutputToContain('rekonsiliasi')
        ->assertSuccessful();

    expect(Wilayah::orderBy('rt')->pluck('nama')->all())->toBe(['RW 15 RT 01', 'RW 15 RT 02'])
        ->and(TarifIuran::count())->toBeGreaterThan(0)
        ->and(KasKategori::where('nama', 'Lainnya')->exists())->toBeTrue() // kategori tetap ikut dibuat
        ->and(ImportIssue::where('jenis', 'sheet_tidak_dikenal')->pluck('sheet')->all())->toBe(['Sheet1'])
        ->and(ImportIssue::where('jenis', 'sheet_tidak_ada')->pluck('sheet')->all())->toBe(['rt2'])
        // Saldo 205.000.000 + 100.000 ≠ 205.400.000 → satu isu rekonsiliasi; Resume rt1 cocok (2 anggota, 1 lunas 2017).
        ->and(ImportIssue::where('jenis', 'rekonsiliasi')->count())->toBe(1);
});

it('perintah_import_pb_dua_kali_tidak_menambah_apa_pun', function () {
    $this->artisan('import:pb', ['path' => $this->path])->assertSuccessful();
    $jumlah = fn () => [Wilayah::count(), Anggota::count(), Pembayaran::count(), KasTransaksi::count(), ImportIssue::count()];
    $sebelum = $jumlah();

    $this->artisan('import:pb', ['path' => $this->path])->assertSuccessful();

    expect($jumlah())->toBe($sebelum);
});

it('perintah_import_pb_gagal_rapi_bila_berkas_tidak_ada', function () {
    $this->artisan('import:pb', ['path' => '/tidak/ada.xlsx'])->assertFailed();

    expect(Wilayah::count())->toBe(0);
});

it('sheet_dilewati_yang_ada_di_workbook_jadi_satu_isu_informasi', function () {
    $this->artisan('import:pb', ['path' => $this->path])->assertSuccessful();
    $this->artisan('import:pb', ['path' => $this->path])->assertSuccessful();

    $isu = ImportIssue::where('jenis', 'sheet_dilewati')->get();
    expect($isu->pluck('sheet')->all())->toBe(['Resume'])
        ->and($isu[0]->pesan)->toContain('sheet_dilewati');
});

it('impor_ulang_setelah_wilayah_diganti_nama_tidak_membuat_wilayah_atau_anggota_baru', function () {
    $this->artisan('import:pb', ['path' => $this->path])->assertSuccessful();
    Wilayah::where('rt', '01')->update(['nama' => 'RT 01 Melati']);
    $sebelum = [Wilayah::count(), Anggota::count(), Pembayaran::count()];

    $this->artisan('import:pb', ['path' => $this->path])->assertSuccessful();

    expect([Wilayah::count(), Anggota::count(), Pembayaran::count()])->toBe($sebelum)
        ->and(Wilayah::where('rt', '01')->value('nama'))->toBe('RT 01 Melati');
});
