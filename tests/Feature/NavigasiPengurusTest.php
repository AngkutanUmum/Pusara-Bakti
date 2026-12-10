<?php

use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Enums\StatusAkunAnggota;
use App\Enums\StatusAnggota;
use App\Filament\Concerns\KembaliKeDaftar;
use App\Filament\Resources\AnggotaResource;
use App\Filament\Resources\AnggotaResource\Pages\CreateAnggota;
use App\Filament\Resources\AnggotaResource\Pages\EditAnggota;
use App\Filament\Resources\BahanResource\Pages\ListBahan;
use App\Filament\Resources\KasTransaksiResource;
use App\Filament\Resources\KasusResource\Pages\CreateKasus;
use App\Filament\Resources\KasusResource\Pages\EditKasus;
use App\Filament\Resources\PersetujuanResource;
use App\Filament\Resources\WilayahResource\Pages\EditWilayah;
use App\Models\AkunAnggota;
use App\Models\Anggota;
use App\Models\Bahan;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\PersetujuanService;
use Filament\Facades\Filament;
use Illuminate\Support\Str;

function navigasiUntuk(Peran $peran): array
{
    $u = User::factory()->create(['peran' => $peran]);
    test()->actingAs($u);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    // grup (null = tanpa grup) => label item berurutan
    return collect(Filament::getNavigation())
        ->mapWithKeys(fn ($g) => [(string) $g->getLabel() => collect($g->getItems())->map->getLabel()->values()->all()])
        ->all();
}

test('menu dikelompokkan dan berurutan sesuai kelompok', function () {
    expect(navigasiUntuk(Peran::AdminBendahara))->toBe([
        '' => ['Beranda'],
        'Anggota' => ['Anggota', 'Akun anggota', 'Permintaan perubahan'],
        'Keuangan' => ['Iuran dan tagihan', 'Pembayaran iuran', 'Impor iuran', 'Uang masuk', 'Uang keluar', 'Laporan keuangan', 'Kepatuhan iuran'],
        'Layanan duka' => ['Kasus', 'Rekap kasus'],
        'Inventaris' => ['Aset', 'Pemakaian aset', 'Bahan', 'Mutasi stok', 'Perbaikan'],
        'Persetujuan' => ['Persetujuan'],
        'Pengaturan' => ['Pengaturan persetujuan', 'Wilayah', 'Masalah impor', 'Audit'],
    ]);
});

test('label menu memakai berkas bahasa, tanpa label Inggris bawaan', function () {
    $semua = collect(navigasiUntuk(Peran::AdminBendahara))->flatten()->all();
    foreach (['Dashboard', 'Kas', 'Log Audit', 'Isu Impor', 'Riwayat stok'] as $inggris) {
        expect($semua)->not->toContain($inggris);
    }
    expect(__('menu_pengurus.item.uang_masuk.label'))->toBe('Uang masuk');
});

test('Pimpinan tidak melihat input uang, Pengaturan, dan Akun anggota di menu', function () {
    $nav = navigasiUntuk(Peran::Pimpinan);

    expect($nav)->not->toHaveKey('Pengaturan')
        ->and($nav['Keuangan'])->toBe(['Iuran dan tagihan', 'Laporan keuangan', 'Kepatuhan iuran'])
        ->and($nav['Anggota'])->toBe(['Anggota', 'Permintaan perubahan']);
});

test('URL input yang disembunyikan dari Pimpinan tetap 403', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::Pimpinan]));

    $this->get('/admin/kas-transaksis/create')->assertForbidden();
    $this->get('/admin/pembayarans/create')->assertForbidden();
    $this->get('/admin/pengaturan-persetujuan')->assertForbidden();
});

test('Staff tidak melihat Pengaturan persetujuan', function () {
    expect(navigasiUntuk(Peran::Staff)['Pengaturan'])->not->toContain('Pengaturan persetujuan');
});

test('Uang masuk dan Uang keluar membuka daftar kas dengan filter jenis', function () {
    $u = User::factory()->create(['peran' => Peran::AdminBendahara]);
    $this->actingAs($u);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $urls = collect(Filament::getNavigation())->flatMap->getItems()
        ->mapWithKeys(fn ($i) => [$i->getLabel() => $i->getUrl()]);

    expect(urldecode($urls['Uang masuk']))->toContain('tableFilters[jenis][value]=masuk')
        ->and(urldecode($urls['Uang keluar']))->toContain('tableFilters[jenis][value]=keluar');
    $this->get($urls['Uang masuk'])->assertOk();
});

function badgeMenu(string $label): ?string
{
    return collect(Filament::getNavigation())->flatMap->getItems()
        ->first(fn ($i) => $i->getLabel() === $label)?->getBadge();
}

test('lencana Akun anggota menghitung status menunggu', function () {
    $w = Wilayah::factory()->create();
    foreach ([StatusAkunAnggota::Menunggu, StatusAkunAnggota::Menunggu, StatusAkunAnggota::Aktif] as $i => $status) {
        $a = Anggota::create(['nama' => "A$i", 'wilayah_id' => $w->id, 'status' => StatusAnggota::Aktif, 'no_wa' => "08120000010$i", 'alamat' => 'Jl']);
        AkunAnggota::create(['anggota_id' => $a->id, 'no_wa' => $a->no_wa, 'password' => 'rahasia123', 'status' => $status]);
    }
    navigasiUntuk(Peran::AdminBendahara);

    expect(badgeMenu('Akun anggota'))->toBe('2')
        ->and(collect(Filament::getNavigation())->flatMap->getItems()->first(fn ($i) => $i->getLabel() === 'Akun anggota')->getBadgeColor())->toBe('warning');
});

test('lencana Persetujuan: Pimpinan semua menunggu, Staff hanya miliknya', function () {
    $svc = app(PersetujuanService::class);
    $staff = User::factory()->create(['peran' => Peran::Staff]);
    $lain = User::factory()->create(['peran' => Peran::Staff]);
    $svc->ajukan(JenisPersetujuan::Pengadaan, 100000, 'a', $staff);
    $svc->ajukan(JenisPersetujuan::Pengadaan, 200000, 'b', $lain);
    $svc->ajukan(JenisPersetujuan::Pengadaan, 300000, 'c', $lain);

    // Langsung ke resource: navigasi panel di-cache per permintaan, jadi tidak cocok untuk berganti pengguna.
    $this->actingAs(User::factory()->create(['peran' => Peran::Pimpinan]));
    expect(PersetujuanResource::getNavigationBadge())->toBe('3');

    $this->actingAs($staff);
    expect(PersetujuanResource::getNavigationBadge())->toBe('1');

    $this->actingAs(User::factory()->create(['peran' => Peran::Staff]));
    expect(PersetujuanResource::getNavigationBadge())->toBeNull(); // nol tidak ditampilkan
    expect(PersetujuanResource::getNavigationBadgeColor())->toBe('warning');
});

test('panel pengurus memuat tema sendiri dan panel anggota tetap memakai tema anggota', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]))
        ->get('/admin/anggotas')->assertOk()
        ->assertSee('vite:resources/css/filament/admin/theme.css', false)
        ->assertSee('--warna-latar:#F2E8CF', false)
        ->assertSee('fonts.bunny.net/css?family=plus-jakarta-sans', false)
        ->assertDontSee('resources/css/filament/anggota', false);
});

test('simpan di halaman ubah anggota kembali ke daftar anggota', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    $anggota = Anggota::factory()->create();

    Livewire\Livewire::test(EditAnggota::class, ['record' => $anggota->id])
        ->fillForm(['nama' => 'Nama Baru'])->call('save')
        ->assertHasNoFormErrors()
        ->assertRedirect(AnggotaResource::getUrl('index'));

    expect($anggota->fresh()->nama)->toBe('Nama Baru');
});

test('simpan yang gagal validasi tetap di halaman ubah', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    $anggota = Anggota::factory()->create();

    Livewire\Livewire::test(EditAnggota::class, ['record' => $anggota->id])
        ->fillForm(['nama' => ''])->call('save')
        ->assertHasFormErrors(['nama'])
        ->assertNoRedirect();
});

test('semua halaman ubah kecuali kasus kembali ke daftar', function () {
    $halaman = collect(glob(app_path('Filament/Resources/*/Pages/Edit*.php')))
        ->map(fn (string $f) => 'App\\'.str_replace(['/', '.php'], ['\\', ''], Str::after($f, app_path().'/')));

    expect($halaman)->toHaveCount(9);
    foreach ($halaman as $kelas) {
        $pakai = in_array(KembaliKeDaftar::class, class_uses_recursive($kelas), true);
        expect($pakai)->toBe($kelas !== EditKasus::class, $kelas);
    }
});

test('menu uang masuk dan uang keluar memakai ikon uang tabler', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $ikon = collect(KasTransaksiResource::getNavigationItems())
        ->mapWithKeys(fn ($i) => [$i->getLabel() => $i->getIcon()]);
    expect($ikon[__('menu_pengurus.item.uang_masuk')['label']])->toBe('tabler-cash-banknote-move-back')
        ->and($ikon[__('menu_pengurus.item.uang_keluar')['label']])->toBe('tabler-cash-banknote-move')
        ->and(svg('tabler-cash-banknote-move')->toHtml())->toContain('<svg')
        ->and(svg('tabler-cash-banknote-move-back')->toHtml())->toContain('<svg');

    $this->get('/admin')->assertOk();
});

test('buat anggota baru kembali ke daftar anggota', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    $w = Wilayah::factory()->create();

    Livewire\Livewire::test(CreateAnggota::class)
        ->fillForm(['nama' => 'Anggota Baru', 'wilayah_id' => $w->id, 'status' => 'aktif'])->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect(AnggotaResource::getUrl('index'));

    expect(Anggota::where('nama', 'Anggota Baru')->exists())->toBeTrue();
});

test('semua halaman buat kecuali kasus kembali ke daftar', function () {
    $halaman = collect(glob(app_path('Filament/Resources/*/Pages/Create*.php')))
        ->map(fn (string $f) => 'App\\'.str_replace(['/', '.php'], ['\\', ''], Str::after($f, app_path().'/')));

    expect($halaman)->toHaveCount(9);
    foreach ($halaman as $kelas) {
        $pakai = in_array(KembaliKeDaftar::class, class_uses_recursive($kelas), true);
        expect($pakai)->toBe($kelas !== CreateKasus::class, $kelas);
    }
});

test('ubah wilayah tanpa nama korwil ditolak dengan pesan, bukan galat', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    $w = Wilayah::factory()->create(['korwil_nama' => '']);

    Livewire\Livewire::test(EditWilayah::class, ['record' => $w->id])
        ->call('save')
        ->assertHasFormErrors(['korwil_nama' => 'required'])
        ->assertNoRedirect();
});

test('tombol masuk dan keluar bahan memakai ikon paket untitled ui', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    $b = Bahan::create(['nama' => 'Kain kafan', 'satuan' => 'meter']);

    Livewire\Livewire::test(ListBahan::class)
        ->assertTableActionHasIcon('masuk', 'untitledui-package-plus', $b)
        ->assertTableActionHasIcon('keluar', 'untitledui-package-minus', $b);
    expect(svg('untitledui-package-plus')->toHtml())->toContain('<svg')
        ->and(svg('untitledui-package-minus')->toHtml())->toContain('<svg');
});
