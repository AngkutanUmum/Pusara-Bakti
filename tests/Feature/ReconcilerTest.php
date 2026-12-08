<?php

use App\Enums\AkunKas;
use App\Import\Reconciler;
use App\Models\Anggota;
use App\Models\ImportIssue;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Pembayaran;
use App\Models\SaldoAwal;
use App\Models\Tagihan;
use App\Models\Wilayah;
use Database\Seeders\KasKategoriSeeder;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/*
 * Fixture sintetis meniru sheet Resume asli: judul, baris kosong, kepala di baris 3, satu baris per wilayah
 * (Cilepuk dipecah dua baris yang sama-sama berasal dari sheet "clp. gab"), sel #REF!, lalu Total.
 */
function buatResume(array $baris, array $kepalaTambahan = []): string
{
    $book = new Spreadsheet;
    $ws = $book->getActiveSheet()->setTitle('Resume');
    $ws->setCellValue('A1', 'RESUME JUMLAH ANGGOTA PB DAN STATUS PEMBAYARAN INFQ 2017');
    $kepala = ['RT/RW', 'Jumlah Anggota terdaftar', 'yang lunas 2017', '%', 'Infaq ke Yysn 2017', 'yang lunas 2018', '%', 'Infaq ke Yysn 2018', ...$kepalaTambahan];
    foreach ($kepala as $i => $t) {
        $ws->setCellValue([$i + 1, 3], $t);
    }
    foreach ($baris as $r => $sel) {
        foreach ($sel as $i => $v) {
            if ($v === '#REF!') {
                $ws->setCellValueExplicit([$i + 1, $r + 4], $v, DataType::TYPE_ERROR);
            } elseif ($v !== null) {
                $ws->setCellValue([$i + 1, $r + 4], $v);
            }
        }
    }
    $path = tempnam(sys_get_temp_dir(), 'resume').'.xlsx';
    (new Xlsx($book))->save($path);

    return $path;
}

function wilayahUji(string $rw, ?string $rt, string $nama): Wilayah
{
    return Wilayah::factory()->create(['rw' => $rw, 'rt' => $rt, 'nama' => $nama]);
}

/** Anggota dengan tagihan tahun itu yang lunas (pembayaran ≥ jumlah). */
function anggotaLunas(Wilayah $w, array $tahun = []): Anggota
{
    $a = Anggota::factory()->create(['wilayah_id' => $w->id]);
    foreach ($tahun as $t) {
        $tagihan = Tagihan::create(['anggota_id' => $a->id, 'tahun' => $t, 'jumlah' => 100000]);
        Pembayaran::create(['tagihan_id' => $tagihan->id, 'tanggal' => "{$t}-06-01", 'iuran' => 90000,
            'infaq_yayasan' => 6000, 'infaq_pb' => 4000, 'dari_impor' => true]);
    }

    return $a;
}

function saldoKas(int $awal, int $masuk2023, int $masuk2024 = 0): void
{
    $kategori = KasKategori::where('nama', 'Lainnya')->firstOrFail();
    SaldoAwal::create(['akun' => AkunKas::Lama, 'tanggal' => '2017-01-06', 'jumlah' => $awal]);
    KasTransaksi::create(['tanggal' => '2023-12-31', 'kas_kategori_id' => $kategori->id, 'uraian' => 'x', 'masuk' => $masuk2023, 'keluar' => 0, 'akun' => AkunKas::Lama]);
    if ($masuk2024) {
        KasTransaksi::create(['tanggal' => '2024-01-01', 'kas_kategori_id' => $kategori->id, 'uraian' => 'y', 'masuk' => $masuk2024, 'keluar' => 0, 'akun' => AkunKas::Lama]);
    }
}

beforeEach(function () {
    config(['import.saldo_akhir.jumlah' => 205400000]); // contoh; angka asli hanya di .env server
    $this->seed(KasKategoriSeeder::class);
    config([
        'import.sheet_wilayah' => [
            'rt1' => ['rw' => '15', 'rt' => '01', 'nama' => 'RW 15 RT 01'],
            'RW021 BlokM' => ['rw' => '21', 'rt' => null, 'nama' => 'Blok M'],
            'clp. gab' => ['rw' => 'Cilepuk', 'rt' => null, 'nama' => 'Cilepuk'],
        ],
        'import.resume_wilayah' => ['01/15' => 'rt1', 'rw 021 blok m' => 'RW021 BlokM', 'cilepuk 1' => 'clp. gab', 'cilepuk 2' => 'clp. gab'],
    ]);
    $this->rt1 = wilayahUji('15', '01', 'RW 15 RT 01');
    $this->blokM = wilayahUji('21', null, 'Blok M');
    $this->cilepuk = wilayahUji('Cilepuk', null, 'Cilepuk');

    // rt1: 4 anggota (Resume 3), lunas 2017 = 2 (Resume 2), lunas 2018 = 1 (Resume 2).
    anggotaLunas($this->rt1, [2017, 2018]);
    anggotaLunas($this->rt1, [2017]);
    anggotaLunas($this->rt1);
    anggotaLunas($this->rt1);
    // Cilepuk: 2 anggota = 1 + 1 di Resume; lunas 2017 = 1 = 1 + 0; lunas 2018 = 0.
    anggotaLunas($this->cilepuk, [2017]);
    anggotaLunas($this->cilepuk);
    // Blok M: 2 anggota (Resume 2); kolom lunas berisi #REF!.
    anggotaLunas($this->blokM, [2017]);
    anggotaLunas($this->blokM);

    $this->path = buatResume([
        ['01/15', 3, 2, 66.7, 12000, 2, 66.7, 12000],                 // baris 4
        ['RW 021 blok M', 2, '#REF!', null, 6000, '#REF!', null, 0],  // baris 5
        ['Cilepuk 1', 1, 1, 100, 6000, 0, 0, 0],                       // baris 6
        ['Cilepuk 2', 1, 0, 0, 0, 0, 0, 0],                            // baris 7
        ['Duta Indah', 5, 5, 100, 30000, 5, 100, 30000],               // baris 8: tidak ada di peta
        ['Total', 12, 8, null, 54000, 7, null, 42000],                 // baris 9
    ]);
});

afterEach(fn () => @unlink($this->path));

it('selisih_anggota_masuk_import_issue', function () {
    saldoKas(205400000, 0);

    $selisih = (new Reconciler)->bandingkan($this->path);

    $isu = ImportIssue::where('jenis', 'rekonsiliasi')->orderBy('id')->get();
    $pesan = $isu->pluck('pesan')->implode("\n");
    expect($selisih)->toBe(3)
        ->and($isu)->toHaveCount(3)
        ->and($isu->where('baris', 4)->count())->toBe(2)
        ->and($pesan)->toContain('RW 15 RT 01')
        ->and($pesan)->toMatch('/anggota terdaftar.*Resume 3.*impor 4/u')
        ->and($pesan)->toMatch('/lunas 2018.*Resume 2.*impor 1/u')
        ->and($pesan)->not->toContain('lunas 2017: Resume 2') // rt1 lunas 2017 cocok
        ->and($pesan)->not->toContain('Cilepuk')                // 1 + 1 baris Resume = 2 anggota
        ->and($pesan)->toContain('Duta Indah')                  // baris Resume tanpa wilayah
        ->and($isu->firstWhere('baris', 8)->sheet)->toBe('Resume');

    // Dijalankan ulang: tidak ada isu baru.
    expect((new Reconciler)->bandingkan($this->path))->toBe(3)
        ->and(ImportIssue::count())->toBe($isu->count() + 2); // + 2 isu sel #REF!
});

it('sel_ref_menjadi_isu_bukan_error', function () {
    saldoKas(205400000, 0);

    (new Reconciler)->bandingkan($this->path);

    $ref = ImportIssue::where('jenis', 'sel_error')->orderBy('id')->get();
    expect($ref)->toHaveCount(2)
        ->and($ref->pluck('baris')->all())->toBe([5, 5])
        ->and($ref[0]->sheet)->toBe('Resume')
        ->and($ref[0]->pesan)->toContain('C5')->toContain('#REF!')
        ->and($ref[1]->pesan)->toContain('F5')
        // Blok M: jumlah anggota tetap dibandingkan (2 = 2), lunas dilewati karena selnya #REF!.
        ->and(ImportIssue::where('jenis', 'rekonsiliasi')->where('pesan', 'like', '%Blok M%')->exists())->toBeFalse();
});

it('saldo_cocok_tidak_membuat_isu', function () {
    saldoKas(205000000, 400000, 5000000); // transaksi 2024 tidak ikut dihitung

    (new Reconciler)->bandingkan($this->path);

    expect(ImportIssue::where('jenis', 'rekonsiliasi')->where('pesan', 'like', '%saldo%')->exists())->toBeFalse();
});

it('saldo_beda_membuat_isu_dengan_angka_kedua_sisi', function () {
    saldoKas(205000000, 0);

    $selisih = (new Reconciler)->bandingkan($this->path);

    $isu = ImportIssue::where('jenis', 'rekonsiliasi')->where('pesan', 'like', '%saldo%')->get();
    expect($selisih)->toBe(4)
        ->and($isu)->toHaveCount(1)
        ->and($isu[0]->pesan)->toContain('205.400.000')->toContain('205.000.000')->toContain('-400.000')->toContain('2023-12-31')
        ->and(SaldoAwal::sum('jumlah'))->toBe(205000000); // tidak diperbaiki otomatis
});

it('lunas_tahun_setelah_2018_ikut_dibandingkan_bila_ada_di_resume', function () {
    // rt1: satu anggota lunas 2019; Resume bilang 3. Blok M kolom 2019 #REF! dilewati.
    anggotaLunas($this->rt1, [2019]);
    $path = buatResume([
        ['01/15', 5, 2, null, 0, 1, null, 0, 'x', 3],
        ['RW 021 blok M', 2, 1, null, 0, 0, null, 0, 'x', '#REF!'],
        ['Cilepuk 1', 1, 1, null, 0, 0, null, 0, 'x', 0],
        ['Cilepuk 2', 1, 0, null, 0, 0, null, 0, 'x', 0],
    ], ['%', 'yang lunas 2019']);
    saldoKas(205400000, 0);

    $selisih = (new Reconciler)->bandingkan($path);
    @unlink($path);

    $isu = ImportIssue::where('jenis', 'rekonsiliasi')->pluck('pesan');
    expect($isu->filter(fn ($p) => str_contains($p, 'lunas 2019'))->values()->all())
        ->toHaveCount(1)
        ->and($isu->first(fn ($p) => str_contains($p, 'lunas 2019')))->toContain('RW 15 RT 01')->toContain('Resume 3')->toContain('impor 1')
        ->and(ImportIssue::where('jenis', 'sel_error')->where('pesan', 'like', 'Sel J5%')->exists())->toBeTrue()
        ->and($selisih)->toBe(1);
});

it('wilayah_dicari_dengan_rw_dan_rt_walau_namanya_diubah', function () {
    $this->rt1->update(['nama' => 'RT 01 Mawar']);
    saldoKas(205400000, 0);

    (new Reconciler)->bandingkan($this->path);

    expect(ImportIssue::where('jenis', 'rekonsiliasi')->where('pesan', 'like', '%anggota terdaftar%Resume 3%impor 4%')->exists())->toBeTrue();
});

it('tanpa_IMPOR_SALDO_AKHIR_saldo_tidak_dibandingkan', function () {
    // Saldo penutup asli hanya ada di .env server, bukan di repo.
    config(['import.saldo_akhir.jumlah' => null]);
    saldoKas(205000000, 0);

    (new Reconciler)->bandingkan($this->path);

    expect(ImportIssue::where('jenis', 'rekonsiliasi')->where('pesan', 'like', '%Saldo buku kas%')->exists())->toBeFalse();
});
