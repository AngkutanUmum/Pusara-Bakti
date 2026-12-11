<?php

use App\Enums\AkunKas;
use App\Import\ImporIuran;
use App\Models\Anggota;
use App\Models\KasTransaksi;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use App\Services\KasService;
use App\Services\PembayaranService;
use Database\Seeders\TarifIuranSeeder;

beforeEach(function () {
    $this->seed(TarifIuranSeeder::class);
    // Anggota bawaan untuk fixture Task 1 (RW 15 / RT 01).
    foreach (['Budi Uji', 'Sari Uji', 'A Uji', 'B Uji', 'C Uji', 'D Uji'] as $nama) {
        anggotaIuranUji($nama);
    }
});

function periksaIuranUji(array $baris, ?array $kepala = null, array $judul = [], AkunKas $akun = AkunKas::Tunai)
{
    return ImporIuran::periksa(xlsxIuranUji($baris, $kepala, $judul), $akun);
}

it('kata_kunci_wajib_hilang_disebut_semua', function () {
    $hasil = periksaIuranUji([['Budi Uji', '15', 125000]], ['Nama', 'RW', 'Jumlah']);

    expect($hasil->galat)->toHaveCount(1)
        ->and($hasil->galat[0])->toContain('RT')->toContain('Tahun')->toContain('Tanggal')
        ->and($hasil->bisaImpor())->toBeFalse();
});

it('kepala_tabel_tidak_harus_di_baris_pertama', function () {
    $hasil = periksaIuranUji([
        ['Budi Uji', '15', '01', 2025, '2025-03-01', 125000],
        [],
        ['Sari Uji', '15', '01', 2025, '2025-03-02', 125000],
    ], judul: [['Laporan iuran'], []]);

    expect($hasil->galat)->toBe([])->and($hasil->baris)->toHaveCount(1)
        ->and($hasil->baris[0]['baris'])->toBe(4)
        ->and($hasil->bisaImpor())->toBeTrue();
});

it('jumlah_teks_bertitik_dan_angka_excel_sama', function () {
    $hasil = periksaIuranUji([
        ['A Uji', '15', '01', 2025, '2025-03-01', 125000],
        ['B Uji', '15', '01', 2025, '2025-03-01', '125.000'],
        ['C Uji', '15', '01', 2025, '2025-03-01', 'Rp 125.000'],
        ['D Uji', '15', '01', 2025, '2025-03-01', '1,25'],
    ]);

    expect($hasil->baris)->toHaveCount(3)
        ->and(array_map(fn ($b) => array_sum($b['pecahan']), $hasil->baris))->toBe([125000, 125000, 125000])
        ->and($hasil->galat)->toHaveCount(1)->and($hasil->galat[0])->toStartWith('Baris 5: Jumlah');
});

it('tanggal_tidak_terbaca_atau_masa_depan_ditolak', function () {
    $hasil = periksaIuranUji([
        ['A Uji', '15', '01', 2025, 'besok lusa', 125000],
        ['B Uji', '15', '01', 2025, now()->addDays(2)->format('Y-m-d'), 125000],
    ]);

    expect($hasil->galat)->toHaveCount(2)
        ->and($hasil->galat[0])->toStartWith('Baris 2: Tanggal')
        ->and($hasil->galat[1])->toStartWith('Baris 3: Tanggal');
});

it('infaq_dari_kolom_bila_ada_dan_tidak_melebihi_jumlah', function () {
    $kepala = ['Nama', 'RW', 'RT', 'Tahun', 'Tanggal', 'Jumlah', 'Infaq Yayasan', 'Infaq PB'];
    $hasil = periksaIuranUji([
        ['A Uji', '15', '01', 2025, '2025-03-01', 125000, 6000, 4000],
        ['B Uji', '15', '01', 2025, '2025-03-01', 10000, 6000, 6000],
    ], $kepala);

    expect($hasil->baris)->toHaveCount(1)
        ->and($hasil->baris[0]['pecahan'])->toBe(['iuran' => 115000, 'infaq_yayasan' => 6000, 'infaq_pb' => 4000])
        ->and($hasil->galat)->toHaveCount(1)->and($hasil->galat[0])->toStartWith('Baris 3: ');
});

it('akun_per_baris_menimpa_akun_bawaan', function () {
    $kepala = ['Nama', 'RW', 'RT', 'Tahun', 'Tanggal', 'Jumlah', 'Akun'];
    $hasil = periksaIuranUji([
        ['A Uji', '15', '01', 2025, '2025-03-01', 125000, 'BSI'],
        ['B Uji', '15', '01', 2025, '2025-03-01', 125000, 'Lama'],
    ], $kepala);

    expect($hasil->baris)->toHaveCount(1)->and($hasil->baris[0]['akun'])->toBe(AkunKas::Bsi)
        ->and($hasil->galat)->toHaveCount(1)->and($hasil->galat[0])->toStartWith('Baris 3: Akun');
});

it('tahun_tanpa_tarif_dilaporkan_bukan_error_fatal', function () {
    $hasil = periksaIuranUji([['A Uji', '15', '01', 2099, '2025-03-01', 125000]]);

    expect($hasil->galat)->toBe(['Baris 2: Tahun 2099 belum punya tarif iuran.']);
});

it('lebih_dari_2000_baris_ditolak', function () {
    $baris = array_fill(0, 2001, ['A Uji', '15', '01', 2025, '2025-03-01', 125000]);
    $hasil = periksaIuranUji($baris);

    expect($hasil->galat)->toHaveCount(1)->and($hasil->galat[0])->toContain('2000')
        ->and($hasil->baris)->toBe([]);
});

it('jumlah_dengan_titik_desimal_ditolak_dan_tahun_bertitik_ditolak', function () {
    $hasil = periksaIuranUji([
        ['A Uji', '15', '01', 2025, '2025-03-01', '125.5'],
        ['B Uji', '15', '01', 2025, '2025-03-01', '12.50'],
        ['C Uji', '15', '01', '2.025', '2025-03-01', 125000],
    ]);

    expect($hasil->baris)->toBe([])->and($hasil->galat)->toHaveCount(3)
        ->and($hasil->galat[0])->toStartWith('Baris 2: Jumlah')
        ->and($hasil->galat[1])->toStartWith('Baris 3: Jumlah')
        ->and($hasil->galat[2])->toStartWith('Baris 4: Tahun');
});

it('berkas_bukan_excel_menghasilkan_galat_bukan_error', function () {
    $path = tempnam(sys_get_temp_dir(), 'iuran').'.xlsx';
    file_put_contents($path, 'ini hanya teks biasa');
    $hasil = ImporIuran::periksa($path, AkunKas::Tunai);

    expect($hasil->galat)->toHaveCount(1)->and($hasil->galat[0])->toContain('.xlsx')
        ->and($hasil->baris)->toBe([])->and($hasil->bisaImpor())->toBeFalse();
});

function anggotaIuranUji(string $nama, string $rw = '15', ?string $rt = '01', array $extra = [])
{
    // RW bernomor = Duta Indah; RW berupa nama (mis. "Sigma") = kawasan tanpa RW/RT.
    $lokasi = ctype_digit($rw)
        ? ['kawasan' => 'Duta Indah', 'rw' => (int) $rw, 'rt' => $rt === null ? null : (int) $rt]
        : ['kawasan' => $rw, 'rw' => null, 'rt' => null];

    return Anggota::factory()->create(['nama' => $nama, ...$lokasi, ...$extra]);
}

it('wilayah_tidak_ada_ditolak', function () {
    anggotaIuranUji('Budi Contoh');
    $hasil = periksaIuranUji([['Budi Contoh', '99', '01', 2025, '2025-03-01', 125000]]);

    expect($hasil->galat)->toHaveCount(1)->and($hasil->galat[0])->toStartWith('Baris 2: Wilayah RW 99 RT 01 tidak ditemukan');
});

it('wilayah_tanpa_rt_cocok_dengan_sel_rt_kosong', function () {
    $a = anggotaIuranUji('Budi Contoh', 'Sigma', null);
    $hasil = periksaIuranUji([['Budi Contoh', 'Sigma', '', 2025, '2025-03-01', 125000]]);

    expect($hasil->galat)->toBe([])->and($hasil->baris[0]['anggota_id'])->toBe($a->id);
});

it('nama_dicocokkan_dengan_normalisasi_dalam_wilayah', function () {
    $a = anggotaIuranUji('Siti Contoh');
    anggotaIuranUji('Siti Contoh', '15', '02');
    $hasil = periksaIuranUji([
        ['siti  contoh', '15', '01', 2025, '2025-03-01', 125000],
        ['Siti C', '15', '01', 2025, '2025-03-01', 125000],
    ]);

    expect($hasil->baris)->toHaveCount(1)->and($hasil->baris[0]['anggota_id'])->toBe($a->id)
        ->and($hasil->galat)->toHaveCount(1)->and($hasil->galat[0])->toContain('Nama Siti C tidak ditemukan');
});

it('dua_anggota_bernama_sama_ditolak', function () {
    anggotaIuranUji('Ahmad Contoh');
    anggotaIuranUji('Ahmad Contoh');
    $hasil = periksaIuranUji([['Ahmad Contoh', '15', '01', 2025, '2025-03-01', 125000]]);

    expect($hasil->galat)->toHaveCount(1)->and($hasil->galat[0])->toContain('Ada lebih dari satu anggota bernama Ahmad Contoh');
});

it('anggota_tidak_aktif_diterima_dan_ditandai', function () {
    anggotaIuranUji('Joko Contoh', '15', '01', ['tanggal_meninggal' => '2025-01-01']);
    $hasil = periksaIuranUji([['Joko Contoh', '15', '01', 2025, '2025-03-01', 125000]]);

    expect($hasil->galat)->toBe([])->and($hasil->nonAktif)->toHaveCount(1)
        ->and($hasil->nonAktif[0])->toContain('Joko Contoh')->toContain('Meninggal');
});

it('tahun_sebelum_2025_tanpa_tarif_atau_sebelum_gabung_ditolak', function () {
    anggotaIuranUji('Budi Contoh');
    anggotaIuranUji('Dewi Contoh', '15', '01', ['tahun_gabung' => 2026]);
    $hasil = periksaIuranUji([
        ['Budi Contoh', '15', '01', 2024, '2025-03-01', 125000],
        ['Budi Contoh', '15', '01', 2030, '2025-03-01', 125000],
        ['Dewi Contoh', '15', '01', 2025, '2025-03-01', 125000],
    ]);

    expect($hasil->galat)->toHaveCount(3)->and($hasil->baris)->toBe([]);
});

it('tagihan_diputihkan_ditolak', function () {
    $a = anggotaIuranUji('Budi Contoh');
    Tagihan::factory()->create(['anggota_id' => $a->id, 'tahun' => 2025, 'diputihkan_pada' => now()]);
    $hasil = periksaIuranUji([['Budi Contoh', '15', '01', 2025, '2025-03-01', 125000]]);

    expect($hasil->galat)->toHaveCount(1)->and($hasil->galat[0])->toContain('diputihkan');
});

it('duplikat_di_basis_data_dan_di_berkas_ditolak', function () {
    $a = anggotaIuranUji('Budi Contoh');
    $t = Tagihan::factory()->create(['anggota_id' => $a->id, 'tahun' => 2025]);
    $buat = fn (array $x = []) => Pembayaran::factory()->create([
        'tagihan_id' => $t->id, 'tanggal' => '2025-03-01', 'iuran' => 115000, 'infaq_yayasan' => 6000, 'infaq_pb' => 4000, ...$x]);
    $buat(['tahap' => 1]);
    $buat(['tanggal' => '2025-05-01', 'tahap' => 2])->delete();

    $hasil = periksaIuranUji([
        ['Budi Contoh', '15', '01', 2025, '2025-03-01', 125000, 1],   // duplikat DB
        ['Budi Contoh', '15', '01', 2025, '2025-03-01', 125000, 2],   // tahap beda
        ['Budi Contoh', '15', '01', 2025, '2025-03-01', 125000, 2],   // duplikat berkas
        ['Budi Contoh', '15', '01', 2025, '2025-05-01', 125000, 2],   // terhapus lunak
    ], ['Nama', 'RW', 'RT', 'Tahun', 'Tanggal', 'Jumlah', 'Tahap']);

    expect($hasil->galat)->toHaveCount(2)
        ->and($hasil->galat[0])->toStartWith('Baris 2:')->and($hasil->galat[1])->toStartWith('Baris 4:')
        ->and($hasil->baris)->toHaveCount(2);
});

it('lebih_bayar_diperingatkan_bukan_ditolak', function () {
    $a = anggotaIuranUji('Budi Contoh');
    $t = Tagihan::factory()->create(['anggota_id' => $a->id, 'tahun' => 2025, 'jumlah' => 125000]);
    Pembayaran::factory()->create(['tagihan_id' => $t->id, 'tanggal' => '2025-02-01']);
    $hasil = periksaIuranUji([['Budi Contoh', '15', '01', 2025, '2025-03-01', 125000]]);

    expect($hasil->galat)->toBe([])->and($hasil->lebihBayar)->toHaveCount(1);
});

it('rt_angka_excel_cocok_dengan_rt_berawalan_nol', function () {
    $a = anggotaIuranUji('Rina Contoh');
    $hasil = periksaIuranUji([['Rina Contoh', 15, 1, 2025, '2025-03-01', 125000]]);

    expect($hasil->galat)->toBe([])->and($hasil->baris[0]['anggota_id'])->toBe($a->id);
});

it('bayar_pertama_melebihi_tagihan_diperingatkan', function () {
    anggotaIuranUji('Budi Contoh');
    $hasil = periksaIuranUji([['Budi Contoh', '15', '01', 2025, '2025-03-01', 150000]]);
    expect($hasil->galat)->toBe([])->and($hasil->lebihBayar)->toHaveCount(1);

    $dua = periksaIuranUji([
        ['Budi Contoh', '15', '01', 2025, '2025-03-01', 100000, 1],
        ['Budi Contoh', '15', '01', 2025, '2025-03-01', 100000, 2],
    ], ['Nama', 'RW', 'RT', 'Tahun', 'Tanggal', 'Jumlah', 'Tahap']);
    expect($dua->galat)->toBe([])->and($dua->lebihBayar)->toHaveCount(1)->and($dua->lebihBayar[0])->toStartWith('Baris 3:');
});

it('impor_mencatat_pembayaran_dan_kas_iuran', function () {
    $saldo = app(KasService::class)->saldo(AkunKas::Bsi);
    $path = xlsxIuranUji([
        ['Budi Uji', '15', '01', 2025, '2025-03-01', 125000],
        ['Sari Uji', '15', '01', 2025, '2025-03-02', 100000, 'BSI'],
    ], ['Nama', 'RW', 'RT', 'Tahun', 'Tanggal', 'Jumlah', 'Akun']);

    $hasil = ImporIuran::impor($path, AkunKas::Tunai);

    expect($hasil->galat)->toBe([])
        ->and(Pembayaran::where('dari_impor', false)->count())->toBe(2)
        ->and(KasTransaksi::whereHas('kategori', fn ($q) => $q->where('nama', 'Iuran'))->count())->toBe(2)
        ->and(KasTransaksi::where('akun', AkunKas::Bsi)->value('masuk'))->toBe(100000)
        ->and(KasTransaksi::where('akun', AkunKas::Tunai)->value('masuk'))->toBe(125000)
        ->and(app(KasService::class)->saldo(AkunKas::Bsi))->toBe($saldo + 100000);
});

it('tagihan_yang_belum_ada_dibuat_sebesar_tarif', function () {
    expect(Tagihan::count())->toBe(0);

    ImporIuran::impor(xlsxIuranUji([['Budi Uji', '15', '01', 2025, '2025-03-01', 125000]]), AkunKas::Tunai);

    expect(Tagihan::count())->toBe(1)->and(Tagihan::first()->jumlah)->toBe(125000);
});

it('berkas_bermasalah_tidak_mencatat_apa_pun', function () {
    $hasil = ImporIuran::impor(xlsxIuranUji([
        ['Budi Uji', '15', '01', 2025, '2025-03-01', 125000],
        ['Tak Ada', '15', '01', 2025, '2025-03-01', 125000],
    ]), AkunKas::Tunai);

    expect($hasil->galat)->not->toBe([])
        ->and(Pembayaran::count())->toBe(0)->and(KasTransaksi::count())->toBe(0)->and(Tagihan::count())->toBe(0);
});

it('gagal_di_tengah_dibatalkan_semua', function () {
    app()->bind(PembayaranService::class, fn () => new class extends PembayaranService
    {
        private int $n = 0;

        public function catat(...$args): Pembayaran
        {
            if (++$this->n === 2) {
                throw new RuntimeException('gagal');
            }

            return parent::catat(...$args);
        }
    });

    expect(fn () => ImporIuran::impor(xlsxIuranUji([
        ['Budi Uji', '15', '01', 2025, '2025-03-01', 125000],
        ['Sari Uji', '15', '01', 2025, '2025-03-02', 125000],
    ]), AkunKas::Tunai))->toThrow(RuntimeException::class);

    expect(Pembayaran::count())->toBe(0)->and(KasTransaksi::count())->toBe(0)->and(Tagihan::count())->toBe(0);
});

it('impor_dua_kali_ditolak_sebagai_duplikat', function () {
    $path = xlsxIuranUji([
        ['Budi Uji', '15', '01', 2025, '2025-03-01', 125000],
        ['Sari Uji', '15', '01', 2025, '2025-03-02', 125000],
    ]);
    ImporIuran::impor($path, AkunKas::Tunai);

    $hasil = ImporIuran::periksa($path, AkunKas::Tunai);
    expect($hasil->galat)->toHaveCount(2)->and($hasil->galat[0])->toContain('duplikat');

    ImporIuran::impor($path, AkunKas::Tunai);
    expect(Pembayaran::count())->toBe(2);
});

it('kolom_infaq_kosong_memakai_pembagian_otomatis', function () {
    $kepala = [...ImporIuran::KATA_KUNCI_WAJIB, ...ImporIuran::KATA_KUNCI_OPSIONAL];
    $hasil = periksaIuranUji([
        ['A Uji', '15', '01', 2025, '2025-03-01', 125000, '', '', '', '', ''],
        ['B Uji', '15', '01', 2025, '2025-03-01', 125000, 5000, '', '', '', ''],
    ], $kepala);

    expect($hasil->galat)->toBe([])
        ->and($hasil->baris[0]['pecahan'])->toBe(['iuran' => 115000, 'infaq_yayasan' => 6000, 'infaq_pb' => 4000])
        ->and($hasil->baris[1]['pecahan'])->toBe(['iuran' => 120000, 'infaq_yayasan' => 5000, 'infaq_pb' => 0]);
});

it('tanggal_serial_excel_terbaca', function () {
    $hasil = periksaIuranUji([['A Uji', '15', '01', 2025, 45717, 125000]]);

    expect($hasil->galat)->toBe([])->and($hasil->baris[0]['tanggal']->format('Y-m-d'))->toBe('2025-03-01');
});

it('kata_kunci_ganda_ditolak', function () {
    $hasil = periksaIuranUji([['A Uji', '15', '01', 2025, '1980-01-01', '2025-03-01', 125000]],
        ['Nama', 'RW', 'RT', 'Tahun', 'Tanggal Lahir', 'Tanggal bayar', 'Jumlah']);

    expect($hasil->galat)->toHaveCount(1)
        ->and($hasil->galat[0])->toBe('Kolom Tanggal ditemukan lebih dari sekali (kolom E dan F); sisakan satu kolom Tanggal.')
        ->and($hasil->bisaImpor())->toBeFalse();

    $ok = periksaIuranUji([['A Uji', '15', '01', 2025, '2025-03-01', 125000, 6000, 4000]],
        ['Nama', 'RW', 'RT', 'Tahun', 'Tanggal', 'Jumlah', 'Infaq Yayasan', 'Infaq PB']);
    expect($ok->galat)->toBe([]);
});

it('pembayaran_diketik_tanpa_tahap_dianggap_duplikat', function () {
    $a = anggotaIuranUji('Budi Contoh');
    $t = Tagihan::factory()->create(['anggota_id' => $a->id, 'tahun' => 2025]);
    Pembayaran::factory()->create(['tagihan_id' => $t->id, 'tanggal' => '2025-03-01', 'iuran' => 115000,
        'infaq_yayasan' => 6000, 'infaq_pb' => 4000, 'tahap' => null]);

    $hasil = periksaIuranUji([['Budi Contoh', '15', '01', 2025, '2025-03-01', 125000, 1]],
        ['Nama', 'RW', 'RT', 'Tahun', 'Tanggal', 'Jumlah', 'Tahap']);

    expect($hasil->galat)->toHaveCount(1)->and($hasil->galat[0])->toContain('duplikat');
});

it('data_di_bawah_baris_kosong_diperingatkan', function () {
    $hasil = periksaIuranUji([
        ['A Uji', '15', '01', 2025, '2025-03-01', 125000],
        [],
        ['B Uji', '15', '01', 2025, '2025-03-01', 125000],
    ]);

    expect($hasil->galat)->toBe([])->and($hasil->baris)->toHaveCount(1)
        ->and($hasil->peringatan)->toHaveCount(1)->and($hasil->peringatan[0])->toContain('baris kosong 3')
        ->and($hasil->bisaImpor())->toBeTrue();
});
