<?php

use App\Enums\AkunKas;
use App\Import\LedgerImporter;
use App\Models\ImportIssue;
use App\Models\KasTransaksi;
use App\Models\SaldoAwal;
use App\Services\KasService;
use Carbon\CarbonImmutable;
use Database\Seeders\KasKategoriSeeder;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/*
 * Pemindahan internal di buku kas lama (sintetis, meniru sheet 2017 asli baris 88 "Setor BSM + Bagi Hasil"):
 * kas tunai disetor ke bank, keduanya di dalam akun gabungan `lama`, jadi bukan pengeluaran.
 */
beforeEach(function () {
    $this->seed(KasKategoriSeeder::class);
    $book = new Spreadsheet;
    $ws = $book->getActiveSheet()->setTitle('PB 2017 updated');
    $ws->fromArray([
        ['Tgl', 'Keterangan', 'Uang Masuk', 'Uang Keluar'],
        ['', 'Saldo Kas + BSM per 31 Des 2016', 1000000],
        ["07-01-'17", 'Terima Iuran RT 1', 500000],
        ['', 'Setor  BSM + Bagi Hasil', null, 1300000],
        ["08-01-'17", 'Honor Yus', null, 200000],
        ['', 'Total', 1500000, 1500000],
    ]);
    $this->path = tempnam(sys_get_temp_dir(), 'kaspindah').'.xlsx';
    (new Xlsx($book))->save($this->path);
    $this->hasil = (new LedgerImporter)->impor($this->path, 'PB 2017 updated');
});

afterEach(fn () => @unlink($this->path));

it('pemindahan_internal_diimbangi_sehingga_saldo_tidak_berubah', function () {
    $asli = KasTransaksi::with('kategori')->where('sumber', 'PB 2017 updated!4')->sole();
    $imbang = KasTransaksi::with('kategori')->where('sumber', 'PB 2017 updated!4#imbang')->sole();

    expect([$asli->keluar, $asli->masuk, $asli->kategori->nama, $asli->tanggal->toDateString()])
        ->toBe([1300000, 0, 'Pemindahan Antar Akun', '2017-01-07'])
        ->and([$imbang->masuk, $imbang->keluar, $imbang->kategori->nama, $imbang->tanggal->toDateString(), $imbang->akun])
        ->toBe([1300000, 0, 'Pemindahan Antar Akun', '2017-01-07', AkunKas::Lama])
        ->and($imbang->uraian)->toContain('Setor BSM + Bagi Hasil')
        // 1.000.000 + 500.000 − 200.000; setoran ke bank tidak mengurangi saldo akun lama.
        ->and((new KasService)->saldo(null, CarbonImmutable::parse('2017-12-31')))->toBe(1300000)
        ->and($this->hasil->kas)->toBe(4);
});

it('pemindahan_internal_membuat_satu_isu_konfirmasi_dengan_catatan_bagi_hasil', function () {
    $isu = ImportIssue::where('jenis', 'pemindahan_internal')->get();

    expect($isu)->toHaveCount(1)
        ->and($isu[0]->baris)->toBe(4)
        ->and($isu[0]->pesan)->toContain('1300000')->toContain('konfirmasi')->toContain('bagi hasil')
        ->and(ImportIssue::where('jenis', 'kategori_tebakan')->where('baris', 4)->exists())->toBeFalse();
});

it('pemindahan_internal_idempoten', function () {
    $ulang = (new LedgerImporter)->impor($this->path, 'PB 2017 updated');

    expect([$ulang->kas, $ulang->isu, KasTransaksi::count(), ImportIssue::where('jenis', 'pemindahan_internal')->count(), SaldoAwal::count()])
        ->toBe([0, 0, 4, 1, 1]);
});
