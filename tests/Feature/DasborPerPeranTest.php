<?php

use App\Enums\JenisPersetujuan;
use App\Enums\JenisPerubahan;
use App\Enums\Peran;
use App\Enums\StatusAkunAnggota;
use App\Enums\StatusPerbaikan;
use App\Enums\StatusPermintaan;
use App\Enums\StatusPersetujuan;
use App\Filament\Pages\Beranda;
use App\Filament\Resources\AkunAnggotaResource;
use App\Filament\Resources\PermintaanPerubahanResource;
use App\Filament\Widgets\AmbulansWidget;
use App\Filament\Widgets\AsetPerbaikanWidget;
use App\Filament\Widgets\BahanWidget;
use App\Filament\Widgets\DukaWidget;
use App\Filament\Widgets\KepatuhanWidget;
use App\Filament\Widgets\PenunggakWidget;
use App\Filament\Widgets\PerluTindakanWidget;
use App\Filament\Widgets\PersetujuanWidget;
use App\Filament\Widgets\SaldoKasWidget;
use App\Filament\Widgets\TitipanYayasanWidget;
use App\Models\AkunAnggota;
use App\Models\Anggota;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\Kasus;
use App\Models\PaketItem;
use App\Models\PemakaianAset;
use App\Models\Perbaikan;
use App\Models\PermintaanPerubahan;
use App\Models\Tagihan;
use App\Models\User;
use App\Services\PersetujuanService;
use Database\Seeders\KasKategoriSeeder;
use Filament\Widgets\FilamentInfoWidget;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

function masukPeran(Peran $peran): User
{
    $u = User::factory()->create(['peran' => $peran]);
    test()->actingAs($u);

    return $u;
}

/** Kelas widget yang tampil di Beranda (komposisi tampilan), urut seperti di layar. */
function widgetBeranda(): array
{
    return collect((new Beranda)->getVisibleWidgets())->map(fn ($w) => is_string($w) ? $w : $w::class)->values()->all();
}

function akunMenunggu(): AkunAnggota
{
    $a = Anggota::factory()->create();

    return AkunAnggota::create(['anggota_id' => $a->id, 'no_wa' => $a->no_wa, 'password' => 'rahasia123', 'status' => StatusAkunAnggota::Menunggu]);
}

it('perlu tindakan tampil paling atas untuk Admin, Staff, dan Pimpinan', function () {
    foreach ([Peran::AdminBendahara, Peran::Staff, Peran::Pimpinan] as $peran) {
        masukPeran($peran);
        expect(widgetBeranda()[0])->toBe(PerluTindakanWidget::class);
        test()->get('/admin')->assertOk()->assertSee('Daftar yang harus di follow-up');
    }
});

it('urutan widget Admin dan Staff mengikuti rencana dan Filament info/akun tidak tampil', function () {
    masukPeran(Peran::Staff);

    $urutan = widgetBeranda();
    expect(array_slice($urutan, 0, 9))->toBe([
        PerluTindakanWidget::class, SaldoKasWidget::class, KepatuhanWidget::class, TitipanYayasanWidget::class,
        DukaWidget::class, PenunggakWidget::class, BahanWidget::class, AsetPerbaikanWidget::class, AmbulansWidget::class,
    ])->and($urutan)->not->toContain(FilamentInfoWidget::class);
});

it('Pimpinan hanya melihat widget yang diizinkan dan tanpa input kas', function () {
    masukPeran(Peran::Pimpinan);

    expect(widgetBeranda())->toBe([PerluTindakanWidget::class, SaldoKasWidget::class, KepatuhanWidget::class, DukaWidget::class, AmbulansWidget::class]);

    test()->get('/admin')->assertOk()
        ->assertDontSee('Titipan Yayasan')->assertDontSee('Catat uang keluar')->assertDontSee('Catat uang masuk');
});

it('staff melihat jumlah akun dan permintaan menunggu dengan tautan benar', function () {
    masukPeran(Peran::Staff);
    akunMenunggu();
    akunMenunggu();
    $a = Anggota::factory()->create();
    PermintaanPerubahan::create(['anggota_id' => $a->id, 'jenis' => JenisPerubahan::Lainnya->value, 'data' => [], 'catatan' => 'x', 'status' => StatusPermintaan::Menunggu]);

    Livewire::test(PerluTindakanWidget::class)
        ->assertSee('2 akun anggota menunggu persetujuan')
        ->assertSee('1 permintaan perubahan menunggu')
        ->assertSeeHtml('href="'.AkunAnggotaResource::getUrl('index', ['tableFilters' => ['status' => ['value' => 'menunggu']]]).'"')
        ->assertSeeHtml('href="'.PermintaanPerubahanResource::getUrl('index', ['tableFilters' => ['status' => ['value' => 'menunggu']]]).'"')
        ->assertDontSee('Tidak ada yang perlu dikerjakan sekarang');
});

it('kasus berjalan tanpa pembaruan lebih dari 3 hari muncul, kurang dari itu tidak', function () {
    masukPeran(Peran::Staff);
    $basi = Kasus::create(kasusDasarFase3(['nomor' => 'KS-B']));
    $basi->statusLog()->create(['status' => 'dilaporkan', 'waktu' => now()->subDays(4)]);
    $segar = Kasus::create(kasusDasarFase3(['nomor' => 'KS-S']));
    $segar->statusLog()->create(['status' => 'dilaporkan', 'waktu' => now()->subDays(2)]);
    $tutup = Kasus::create(kasusDasarFase3(['nomor' => 'KS-T', 'status' => 'ditutup']));
    $tutup->statusLog()->create(['status' => 'ditutup', 'waktu' => now()->subDays(9)]);

    Livewire::test(PerluTindakanWidget::class)->assertSee('1 kasus berjalan belum diperbarui lebih dari 3 hari');

    $basi->statusLog()->update(['waktu' => now()->subDays(2)]);
    Livewire::test(PerluTindakanWidget::class)->assertDontSee('belum diperbarui');
});

it('persetujuan ditolak milik sendiri dalam 7 hari muncul, milik orang lain atau lama tidak', function () {
    $svc = app(PersetujuanService::class);
    $saya = masukPeran(Peran::Staff);
    $lain = User::factory()->create(['peran' => Peran::Staff]);
    $pimpinan = User::factory()->create(['peran' => Peran::Pimpinan]);

    $a = $svc->ajukan(JenisPersetujuan::UangDuka, 1, 'A', $saya);
    $svc->tolak($a, $pimpinan, 'salah');
    $b = $svc->ajukan(JenisPersetujuan::UangDuka, 1, 'B', $saya);
    $svc->tolak($b, $pimpinan, 'salah');
    $b->update(['diputuskan_pada' => now()->subDays(8)]);
    $c = $svc->ajukan(JenisPersetujuan::UangDuka, 1, 'C', $lain);
    $svc->tolak($c, $pimpinan, 'salah');

    Livewire::test(PerluTindakanWidget::class)->assertSee('1 pengajuan ditolak perlu ditindaklanjuti');
});

it('semua menunggu nol menampilkan pesan ramah', function () {
    foreach ([Peran::Staff, Peran::Pimpinan] as $peran) {
        masukPeran($peran);
        Livewire::test(PerluTindakanWidget::class)->assertSee('Tidak ada yang perlu dikerjakan sekarang');
    }
});

it('Pimpinan menyetujui dan menolak langsung dari perlu tindakan, tolak wajib alasan', function () {
    $staff = User::factory()->create(['peran' => Peran::Staff]);
    $svc = app(PersetujuanService::class);
    $a = $svc->ajukan(JenisPersetujuan::UangDuka, 1100000, 'Uang duka A', $staff);
    $b = $svc->ajukan(JenisPersetujuan::UangDuka, 1, 'B', $staff);
    masukPeran(Peran::Pimpinan);

    Livewire::test(PerluTindakanWidget::class)->callAction('tolak', ['catatan' => ''], ['id' => $b->id])->assertHasActionErrors(['catatan' => 'required']);
    expect($b->fresh()->status)->toBe(StatusPersetujuan::Menunggu);

    Livewire::test(PerluTindakanWidget::class)
        ->assertSee('Uang duka A')->assertSee('Rp1.100.000')->assertSee('Setujui')->assertSee('Tolak')
        ->callAction('setujui', ['catatan' => null], ['id' => $a->id])
        ->callAction('tolak', ['catatan' => 'tidak'], ['id' => $b->id]);

    expect($a->fresh()->status)->toBe(StatusPersetujuan::Disetujui)->and($b->fresh()->status)->toBe(StatusPersetujuan::Ditolak);
});

it('staff tidak melihat tombol keputusan di perlu tindakan', function () {
    $staff = masukPeran(Peran::Staff);
    app(PersetujuanService::class)->ajukan(JenisPersetujuan::UangDuka, 1, 'Milik saya', $staff);

    Livewire::test(PerluTindakanWidget::class)->assertDontSee('Setujui')->assertDontSee('Milik saya');
});

it('widget Fase 1 dan Fase 4 tetap boleh dilihat sesuai izin lama', function () {
    foreach ([Peran::AdminBendahara, Peran::Staff, Peran::Pimpinan] as $peran) {
        masukPeran($peran);
        foreach ([PersetujuanWidget::class, PenunggakWidget::class, AmbulansWidget::class, AsetPerbaikanWidget::class, BahanWidget::class, DukaWidget::class, SaldoKasWidget::class, KepatuhanWidget::class, TitipanYayasanWidget::class] as $w) {
            expect($w::canView())->toBeTrue();
        }
    }
});

/** Data yang dirender tiap widget Admin: $n baris per jenis, nama unik per $putaran. */
function isiDasbor(int $putaran, int $n = 2): void
{
    $staff = User::factory()->create(['peran' => Peran::Staff]);
    $ambulans = Aset::firstOrCreate(['nama' => config('dasbor.ambulans_aset')], ['jumlah' => 1]);
    for ($i = 0; $i < $n; $i++) {
        $kode = "{$putaran}-{$i}";
        $kasus = Kasus::create(kasusDasarFase3(['nomor' => "KS-Q{$kode}", 'tanggal_lapor' => now()->toDateString(), 'uang_duka_nominal' => 1000000]));
        $kasus->statusLog()->create(['status' => 'dilaporkan', 'waktu' => now()->subDays(5)]);
        PemakaianAset::create(['aset_id' => $ambulans->id, 'jumlah' => 1, 'pemakai' => 'P', 'keperluan' => 'Jenazah', 'tanggal_mulai' => now()->subDay()->toDateString(), 'kasus_id' => $kasus->id]);

        $tenda = Aset::create(['nama' => "Tenda {$kode}", 'jumlah' => 5, 'jumlah_rusak' => 2]);
        Perbaikan::create(['aset_id' => $tenda->id, 'tanggal' => now()->toDateString(), 'uraian' => 'Ganti rangka', 'jumlah_unit' => 1, 'biaya' => 1, 'status' => StatusPerbaikan::Dikerjakan]);
        PemakaianAset::create(['aset_id' => $tenda->id, 'jumlah' => 1, 'pemakai' => 'Q', 'keperluan' => 'Acara', 'tanggal_mulai' => now()->toDateString()]);

        $bahan = Bahan::create(['nama' => "Sabun {$kode}", 'satuan' => 'buah', 'stok_minimum' => 10]);
        if ($putaran === 1 && $i === 0) { // paket adalah konfigurasi kecil dan tetap, bukan data yang bertambah; dibaca DasborService::bahanCukupJenazah (stok() per item).
            PaketItem::create(['jenis' => 'bahan', 'bahan_id' => $bahan->id, 'tahap' => 'pengantaran', 'jumlah' => 1, 'aktif' => true]);
        }

        $anggota = Anggota::factory()->create();
        Tagihan::factory()->create(['anggota_id' => $anggota->id, 'tahun' => now()->year - 1]);
        AkunAnggota::create(['anggota_id' => $anggota->id, 'no_wa' => $anggota->no_wa, 'password' => 'rahasia123', 'status' => StatusAkunAnggota::Menunggu]);
        PermintaanPerubahan::create(['anggota_id' => $anggota->id, 'jenis' => JenisPerubahan::Lainnya->value, 'data' => [], 'catatan' => 'x', 'status' => StatusPermintaan::Menunggu]);
        app(PersetujuanService::class)->ajukan(JenisPersetujuan::UangDuka, 1100000, "Uang duka {$kode}", $staff, $kasus);
    }
}

/** Query satu muat dasbor Admin: halaman (Perlu tindakan tidak ditunda) + tiap widget lazy dimuat sendiri. */
function hitungQueryDasbor(): int
{
    masukPeran(Peran::AdminBendahara);
    DB::flushQueryLog();
    DB::enableQueryLog();

    test()->get('/admin')->assertOk()->assertSee('Daftar yang harus di follow-up');
    foreach (array_diff(widgetBeranda(), [PerluTindakanWidget::class]) as $w) {
        Livewire::test($w)->assertOk();
    }
    $n = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $n;
}

it('jumlah query dasbor Admin dengan data nyata terbatas dan tidak tumbuh menurut jumlah baris', function () {
    $this->seed(KasKategoriSeeder::class);
    isiDasbor(1);
    hitungQueryDasbor(); // pemanasan
    $satu = hitungQueryDasbor();

    foreach ([2, 3, 4, 5] as $putaran) {
        isiDasbor($putaran);
    }
    $lima = hitungQueryDasbor();

    // Terukur 53 query pada 1x dan 5x baris (termasuk lencana menu); batas 58 = terukur + ~10%.
    expect($lima)->toBe($satu)->and($satu)->toBeLessThanOrEqual(58);
});
