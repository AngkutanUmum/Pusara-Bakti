<?php

use App\Enums\AkunKas;
use App\Enums\Peran;
use App\Filament\Pages\KepatuhanIuran;
use App\Filament\Pages\LaporanKeuangan;
use App\Models\Anggota;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Pembayaran;
use App\Models\SaldoAwal;
use App\Models\Tagihan;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\KasService;
use App\Services\LaporanService;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

function kas(string $kategori, int $masuk, int $keluar, string $tanggal = '2024-03-10', AkunKas $akun = AkunKas::Tunai): KasTransaksi
{
    $k = KasKategori::firstOrCreate(['nama' => $kategori]);

    return KasTransaksi::factory()->create(['kas_kategori_id' => $k->id, 'masuk' => $masuk, 'keluar' => $keluar, 'tanggal' => $tanggal, 'akun' => $akun]);
}

function periode(): array
{
    return [Carbon::parse('2024-03-01'), Carbon::parse('2024-03-31')];
}

it('ringkasan_mengelompokkan_per_kategori', function () {
    kas('Iuran', 100, 0);
    kas('Iuran', 50, 0);
    kas('Honor', 0, 30);
    kas('Iuran', 999, 0, '2024-04-02'); // di luar periode
    kas('Honor', 0, 999, '2024-03-10')->delete(); // terhapus

    $r = app(LaporanService::class)->ringkasan(...periode());

    expect($r['pemasukan'])->toBe(['Iuran' => 150])
        ->and($r['pengeluaran'])->toBe(['Honor' => 30])
        ->and($r['total_masuk'])->toBe(150)
        ->and($r['total_keluar'])->toBe(30);
});

it('pemindahan_antar_akun_tidak_masuk_laporan', function () {
    kas('Iuran', 100, 0);
    kas('Pemindahan Antar Akun', 500, 0, '2024-03-05', AkunKas::Bsi);
    kas('Pemindahan Antar Akun', 0, 500, '2024-03-05', AkunKas::Lama);

    $r = app(LaporanService::class)->ringkasan(...periode());

    expect($r['pemasukan'])->toBe(['Iuran' => 100])
        ->and($r['pengeluaran'])->toBe([])
        ->and($r['total_masuk'])->toBe(100)
        ->and($r['total_keluar'])->toBe(0);
});

it('saldo_akhir_sama_dengan_KasService_saldo', function () {
    SaldoAwal::create(['akun' => AkunKas::Tunai, 'tanggal' => '2023-12-31', 'jumlah' => 1000]);
    kas('Iuran', 400, 0, '2024-02-10');
    kas('Iuran', 100, 0);
    kas('Honor', 0, 30);
    kas('Pemindahan Antar Akun', 500, 0, '2024-03-05', AkunKas::Bsi);
    kas('Pemindahan Antar Akun', 0, 500, '2024-03-05', AkunKas::Lama);

    [$dari, $sampai] = periode();
    $r = app(LaporanService::class)->ringkasan($dari, $sampai);

    expect($r['saldo_akhir'])->toBe(app(KasService::class)->saldo(null, $sampai))->toBe(1470)
        ->and($r['saldo_awal'])->toBe(1400)
        ->and($r['saldo_awal'] + $r['total_masuk'] - $r['total_keluar'])->toBe($r['saldo_akhir']);
});

it('titipan_sisa_adalah_diterima_dikurangi_setoran', function () {
    SaldoAwal::create(['akun' => AkunKas::Tunai, 'tanggal' => '2023-12-31', 'jumlah' => 100000]);
    Pembayaran::factory()->create(['tanggal' => '2024-01-10', 'infaq_yayasan' => 6000])->delete();
    Pembayaran::factory()->create(['tanggal' => '2024-01-10', 'infaq_yayasan' => 6000]);
    Pembayaran::factory()->create(['tanggal' => '2024-03-10', 'infaq_yayasan' => 6000]);
    Pembayaran::factory()->create(['tanggal' => '2024-05-10', 'infaq_yayasan' => 6000]); // setelah periode
    kas('Setoran Yayasan', 0, 5000, '2024-02-01');

    $r = app(LaporanService::class)->ringkasan(...periode());

    expect($r['titipan_yayasan'])->toBe(['diterima' => 12000, 'disetor' => 5000, 'sisa' => 7000])
        ->and($r['saldo_bersih_pb'])->toBe($r['saldo_akhir'] - 7000);
});

it('kepatuhan_wilayah_tanpa_anggota_persen_nol_tanpa_error', function () {
    Wilayah::factory()->create();

    $baris = app(LaporanService::class)->kepatuhan(2024)->sole();

    expect($baris)->toMatchArray(['terdaftar' => 0, 'lunas' => 0, 'persen' => 0.0, 'infaq_yayasan' => 0]);
});

it('kepatuhan_menghitung_lunas_dari_tagihan_lunas', function () {
    $w = Wilayah::factory()->create();
    // lunas
    $a1 = Anggota::factory()->create(['wilayah_id' => $w->id]);
    $t1 = Tagihan::factory()->create(['anggota_id' => $a1->id, 'tahun' => 2024, 'jumlah' => 125000]);
    Pembayaran::factory()->create(['tagihan_id' => $t1->id, 'iuran' => 115000, 'infaq_yayasan' => 6000, 'infaq_pb' => 4000]);
    // bertahap, belum lunas
    $a2 = Anggota::factory()->create(['wilayah_id' => $w->id]);
    $t2 = Tagihan::factory()->create(['anggota_id' => $a2->id, 'tahun' => 2024, 'jumlah' => 125000]);
    Pembayaran::factory()->create(['tagihan_id' => $t2->id, 'iuran' => 50000, 'infaq_yayasan' => 0, 'infaq_pb' => 0]);
    // aktif tanpa tagihan: tetap terdaftar
    Anggota::factory()->create(['wilayah_id' => $w->id]);
    // aktif tapi bergabung setelah tahun: tidak terdaftar
    Anggota::factory()->create(['wilayah_id' => $w->id, 'tahun_gabung' => 2025]);
    // nonaktif tanpa tagihan: tidak terdaftar
    Anggota::factory()->create(['wilayah_id' => $w->id, 'status' => 'nonaktif']);
    // pembayaran terhapus tidak dihitung
    Pembayaran::factory()->create(['tagihan_id' => $t2->id, 'iuran' => 75000, 'infaq_yayasan' => 777, 'infaq_pb' => 0])->delete();
    // tagihan tahun lain tidak dihitung
    $t3 = Tagihan::factory()->create(['anggota_id' => $a1->id, 'tahun' => 2023, 'jumlah' => 100000]);
    Pembayaran::factory()->create(['tagihan_id' => $t3->id, 'infaq_yayasan' => 5000]);

    $baris = app(LaporanService::class)->kepatuhan(2024)->first();

    expect($baris)->toMatchArray(['terdaftar' => 3, 'lunas' => 1, 'persen' => 33.3, 'infaq_yayasan' => 6000]);
});

it('staff_tidak_bisa_buka_laporan', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::Staff]));

    $this->get(LaporanKeuangan::getUrl())->assertForbidden();
    $this->get(KepatuhanIuran::getUrl())->assertForbidden();
    $this->get(route('laporan.keuangan.excel'))->assertForbidden();
    $this->get(route('laporan.keuangan.pdf'))->assertForbidden();
});

it('pimpinan_dan_admin_bisa_buka_laporan', function (Peran $peran) {
    kas('Iuran', 100, 0);
    $this->actingAs(User::factory()->create(['peran' => $peran]));

    $this->get(LaporanKeuangan::getUrl())->assertOk();
    $this->get(KepatuhanIuran::getUrl())->assertOk();
})->with([Peran::Pimpinan, Peran::AdminBendahara]);

it('ekspor_excel_dan_pdf_bisa_diunduh_admin', function () {
    kas('Iuran', 100, 0);
    $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    $q = ['dari' => '2024-03-01', 'sampai' => '2024-03-31'];

    $excel = $this->get(route('laporan.keuangan.excel', $q))->assertOk();
    expect($excel->headers->get('content-disposition'))->toContain('attachment')->toContain('.xlsx');

    $pdf = $this->get(route('laporan.keuangan.pdf', $q))->assertOk();
    expect($pdf->headers->get('content-type'))->toContain('application/pdf')
        ->and($pdf->headers->get('content-disposition'))->toContain('attachment');
});

it('ringkasan_selalu_berimbang_untuk_periode_apa_pun', function (string $dari, string $sampai) {
    // Saldo awal akun lama per 31 Des 2016 seperti hasil impor, saldo awal manual di tengah periode, dan pemindahan antar akun.
    SaldoAwal::create(['akun' => AkunKas::Lama, 'tanggal' => '2016-12-31', 'jumlah' => 180000000]);
    SaldoAwal::create(['akun' => AkunKas::Tunai, 'tanggal' => '2024-03-15', 'jumlah' => 5000]);
    kas('Iuran', 1000000, 0, '2017-01-07', AkunKas::Lama);
    kas('Honor', 0, 200000, '2017-06-01', AkunKas::Lama);
    kas('Pemindahan Antar Akun', 0, 1300000, '2017-07-01', AkunKas::Lama);
    kas('Pemindahan Antar Akun', 1300000, 0, '2017-07-01', AkunKas::Lama);
    kas('Infaq', 300, 0, '2024-03-20');
    kas('Pemindahan Antar Akun', 0, 500, '2024-03-05', AkunKas::Lama);
    kas('Pemindahan Antar Akun', 500, 0, '2024-03-05', AkunKas::Bsi);

    $r = app(LaporanService::class)->ringkasan(Carbon::parse($dari), Carbon::parse($sampai));

    expect($r['saldo_awal'] + $r['total_masuk'] - $r['total_keluar'])->toBe($r['saldo_akhir']);
})->with([
    ['2017-01-01', '2017-12-31'], // tahun pertama buku kas lama: saldo awal harus terlihat
    ['2016-12-31', '2017-01-31'], // periode memuat tanggal saldo awal akun lama
    ['2017-07-01', '2017-07-31'],
    ['2024-03-01', '2024-03-31'], // saldo awal manual di dalam periode
    ['2010-01-01', '2030-12-31'],
]);

it('ringkasan_2017_memuat_saldo_awal_akun_lama', function () {
    SaldoAwal::create(['akun' => AkunKas::Lama, 'tanggal' => '2016-12-31', 'jumlah' => 180000000]);

    $r = app(LaporanService::class)->ringkasan(Carbon::parse('2017-01-01'), Carbon::parse('2017-12-31'));

    expect([$r['saldo_awal'], $r['saldo_akhir']])->toBe([180000000, 180000000]);
});

it('tahun_dikosongkan_tidak_error_dan_memakai_tahun_ini', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::Pimpinan]));

    $laporan = Livewire::test(LaporanKeuangan::class)
        ->set('mode', 'tahun')->set('tahun', null)->assertOk()
        ->set('tahun', '')->assertOk()
        ->set('mode', 'bulan')->set('bulan', '')->assertOk();
    [$dari, $sampai] = $laporan->instance()->periode();
    expect($dari->year)->toBe(now()->year);

    Livewire::test(KepatuhanIuran::class)->set('tahun', null)->assertOk()->set('tahun', '')->assertOk();
});

it('kepatuhan_memakai_label_wilayah_tanpa_mengulang_kode_rw_rt', function () {
    Wilayah::factory()->create(['rw' => '15', 'rt' => '02', 'nama' => 'RW 15 RT 02']);
    Wilayah::factory()->create(['rw' => 'Sigma', 'rt' => null, 'nama' => 'Sigma']);

    expect(app(LaporanService::class)->kepatuhan(2024)->pluck('wilayah')->sort()->values()->all())
        ->toBe(['RW 15 RT 02', 'RW Sigma']);
});
