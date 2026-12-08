<?php

use App\Import\InventarisImporter;
use App\Models\Aset;
use App\Models\ImportIssue;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

function fixtureInventaris(): string
{
    return base_path('tests/fixtures/inventaris_contoh.xlsx');
}

it('membuat_17_aset_dan_ambulans_total_18', function () {
    $hasil = (new InventarisImporter)->impor(fixtureInventaris());

    expect(Aset::count())->toBe(18)
        ->and($hasil->dibuat)->toBe(18)
        ->and($hasil->dilewati)->toBe(0)
        ->and($hasil->isu)->toBe(0);
});

it('kursi_dirapikan_jumlah_50', function () {
    (new InventarisImporter)->impor(fixtureInventaris());

    expect(Aset::where('nama', 'Kursi')->value('jumlah'))->toBe(50);
});

it('tenda_pb_tetap_huruf_besar_PB', function () {
    (new InventarisImporter)->impor(fixtureInventaris());

    expect(Aset::where('nama', 'Tenda PB')->exists())->toBeTrue();
});

it('impor_ulang_tidak_menggandakan', function () {
    (new InventarisImporter)->impor(fixtureInventaris());
    $hasil = (new InventarisImporter)->impor(fixtureInventaris());

    expect($hasil->dibuat)->toBe(0)
        ->and($hasil->dilewati)->toBe(17)
        ->and(Aset::count())->toBe(18);
});

it('impor_ulang_tidak_menimpa_jumlah_yang_diedit', function () {
    (new InventarisImporter)->impor(fixtureInventaris());
    Aset::where('nama', 'Kursi')->update(['jumlah' => 48]);
    (new InventarisImporter)->impor(fixtureInventaris());

    expect(Aset::where('nama', 'Kursi')->value('jumlah'))->toBe(48);
});

it('aset_yang_sudah_dihapus_dilewati_bukan_dibuat_ulang', function () {
    (new InventarisImporter)->impor(fixtureInventaris());
    Aset::where('nama', 'Kursi')->first()->delete();
    $hasil = (new InventarisImporter)->impor(fixtureInventaris());

    expect($hasil->dibuat)->toBe(0)->and(Aset::withTrashed()->count())->toBe(18);
});

it('jumlah_kosong_menjadi_import_issue_tanpa_aset', function () {
    $ss = new Spreadsheet;
    $ws = $ss->getActiveSheet()->setTitle('Sheet1');
    $ws->fromArray([['NO', 'KETERANGAN', 'JUMLAH'], [1, 'Payung', null], [2, 'Tikar', 'banyak'], [3, 'Sapu', 2.5], [4, 'Pel', 3]], null, 'B4');
    $path = tempnam(sys_get_temp_dir(), 'inv').'.xlsx';
    (new Xlsx($ss))->save($path);

    $hasil = (new InventarisImporter)->impor($path);
    unlink($path);

    expect($hasil->isu)->toBe(3)
        ->and(Aset::where('nama', 'Payung')->exists())->toBeFalse()
        ->and(Aset::where('nama', 'Pel')->exists())->toBeTrue()
        ->and(ImportIssue::where('jenis', 'jumlah_tidak_terbaca')->count())->toBe(3);
});

it('ambulans_tidak_lacak_kondisi', function () {
    (new InventarisImporter)->impor(fixtureInventaris());
    $a = Aset::where('nama', 'Ambulans')->first();

    expect($a->jumlah)->toBe(1)->and($a->lacak_kondisi)->toBeFalse();
});
