<?php

use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Enums\StatusPersetujuan;
use App\Exports\PenunggakExport;
use App\Filament\Widgets\AmbulansWidget;
use App\Filament\Widgets\AsetPerbaikanWidget;
use App\Filament\Widgets\BahanWidget;
use App\Filament\Widgets\DukaWidget;
use App\Filament\Widgets\PenunggakWidget;
use App\Filament\Widgets\PersetujuanWidget;
use App\Models\Anggota;
use App\Models\Tagihan;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\DasborService;
use App\Services\PersetujuanService;
use Livewire\Livewire;

function masukDasbor(Peran $peran): User
{
    $u = User::factory()->create(['peran' => $peran]);
    test()->actingAs($u);

    return $u;
}

it('semua widget baru tampil untuk ketiga peran dan dasbor terbuka', function () {
    foreach ([Peran::AdminBendahara, Peran::Staff, Peran::Pimpinan] as $peran) {
        masukDasbor($peran);
        foreach ([PersetujuanWidget::class, PenunggakWidget::class, AmbulansWidget::class, AsetPerbaikanWidget::class, BahanWidget::class, DukaWidget::class] as $w) {
            expect($w::canView())->toBeTrue();
            Livewire::test($w)->assertOk();
        }
        test()->get('/admin')->assertOk();
    }
    expect(Filament\Facades\Filament::getPanel('admin')->getWidgets())->toContain(PersetujuanWidget::class, DukaWidget::class);
});

it('widget persetujuan menampilkan tombol keputusan hanya untuk Pimpinan', function () {
    $staff = User::factory()->create(['peran' => Peran::Staff]);
    $p = app(PersetujuanService::class)->ajukan(JenisPersetujuan::UangDuka, 1100000, 'Uang duka uji', $staff);

    test()->actingAs($staff);
    Livewire::test(PersetujuanWidget::class)->assertSee('Uang duka uji')->assertDontSee('Setujui')->assertDontSee('Tolak');

    masukDasbor(Peran::Pimpinan);
    Livewire::test(PersetujuanWidget::class)->assertSee('Uang duka uji')->assertSee('Setujui')->assertSee('Tolak');
});

it('staff hanya melihat pengajuan sendiri di widget persetujuan', function () {
    $svc = app(PersetujuanService::class);
    $s1 = User::factory()->create(['peran' => Peran::Staff]);
    $s2 = User::factory()->create(['peran' => Peran::Staff]);
    $svc->ajukan(JenisPersetujuan::UangDuka, 1, 'Milik saya', $s1);
    $svc->ajukan(JenisPersetujuan::UangDuka, 1, 'Milik orang', $s2);

    test()->actingAs($s1);
    Livewire::test(PersetujuanWidget::class)->assertSee('Milik saya')->assertDontSee('Milik orang');
});

it('pimpinan menyetujui dan menolak dari widget', function () {
    $staff = User::factory()->create(['peran' => Peran::Staff]);
    $svc = app(PersetujuanService::class);
    $a = $svc->ajukan(JenisPersetujuan::UangDuka, 1, 'A', $staff);
    $b = $svc->ajukan(JenisPersetujuan::UangDuka, 1, 'B', $staff);
    masukDasbor(Peran::Pimpinan);

    Livewire::test(PersetujuanWidget::class)
        ->callAction('setujui', ['catatan' => 'ok'], ['id' => $a->id])
        ->callAction('tolak', ['catatan' => 'tidak'], ['id' => $b->id]);

    expect($a->fresh()->status)->toBe(StatusPersetujuan::Disetujui)
        ->and($b->fresh()->status)->toBe(StatusPersetujuan::Ditolak);
});

it('staff tidak bisa memutuskan lewat widget', function () {
    $staff = masukDasbor(Peran::Staff);
    $p = app(PersetujuanService::class)->ajukan(JenisPersetujuan::UangDuka, 1, 'A', $staff);

    try {
        Livewire::test(PersetujuanWidget::class)->callAction('setujui', ['catatan' => null], ['id' => $p->id]);
    } catch (Throwable) {
        // 403 dari abort_unless
    }

    expect($p->fresh()->status)->toBe(StatusPersetujuan::Menunggu);
});

it('ekspor penunggak berisi kolom nama, wilayah, jumlah tahun, total sisa', function () {
    $w = Wilayah::factory()->create(['nama' => 'RW 01 RT 02']);
    $a = Anggota::factory()->create(['nama' => 'Budi', 'wilayah_id' => $w->id]);
    Tagihan::factory()->create(['anggota_id' => $a->id, 'tahun' => now()->year - 1, 'jumlah' => 125000]);

    $baris = (new PenunggakExport(app(DasborService::class)->penunggak()))->array();

    expect($baris[0])->toBe(['Nama', 'Wilayah', 'Jumlah Tahun', 'Total Sisa', 'Berpotensi Kehilangan Hak'])
        ->and($baris[1])->toBe(['Budi', 'RW 01 RT 02', 1, 125000, 'Tidak']);
});

it('widget penunggak mengunduh ekspor', function () {
    masukDasbor(Peran::Staff);
    Livewire::test(PenunggakWidget::class)->call('ekspor')->assertFileDownloaded();
});
