<?php

use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Enums\StatusAkunAnggota;
use App\Enums\StatusAnggota;
use App\Filament\Widgets\PerluTindakanWidget;
use App\Models\AkunAnggota;
use App\Models\Anggota;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\Kasus;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\PersetujuanService;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\PengaturanSeeder;

// Fase 4c Tugas 7: pemeriksaan struktur dasar panel pengurus yang bisa diuji tanpa peramban (pola Fase 4b).
beforeEach(function () {
    $this->seed([PengaturanSeeder::class, KasKategoriSeeder::class]);
    $this->periksaHtml = function (string $html): array {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();
        $x = new DOMXPath($dom);
        $galat = [];

        if ($x->evaluate('string(/html/@lang)') !== 'id') {
            $galat[] = 'html tanpa lang="id"';
        }
        if (($h1 = $x->query('//h1')->length) !== 1) {
            $galat[] = "jumlah h1 = {$h1}";
        }
        $vp = $x->evaluate('string(//meta[@name="viewport"]/@content)');
        if ($vp === '' || preg_match('/user-scalable\s*=\s*no|maximum-scale\s*=\s*1(\.0)?\b/i', $vp)) {
            $galat[] = "viewport = '{$vp}'";
        }
        // Label lewat for=id, pembungkus <label>, aria, atau pasangan Alpine x-bind:for/x-bind:id (pencarian global Filament).
        $berlabel = function (DOMElement $el) use ($x): bool {
            $id = $el->getAttribute('id');
            $xid = $el->getAttribute('x-bind:id');

            return $el->getAttribute('aria-label') !== '' || $el->getAttribute('aria-labelledby') !== ''
                || ($id !== '' && $x->query("//label[@for='{$id}']")->length > 0)
                || ($xid !== '' && $x->query("ancestor::*[.//label[@*[name()='x-bind:for']=\"{$xid}\"]]", $el)->length > 0)
                || $x->query('ancestor::label', $el)->length > 0;
        };
        foreach ($x->query('//input[not(@type="hidden")] | //select | //textarea') as $el) {
            if (! $berlabel($el)) {
                $galat[] = "{$el->nodeName}#{$el->getAttribute('id')} name={$el->getAttribute('name')} tanpa label";
            }
        }
        foreach ($x->query('//button | //a[@href]') as $el) {
            $teks = trim(preg_replace('/\s+/u', ' ', $el->textContent));
            if ($teks === '' && ! $berlabel($el)) {
                $galat[] = "{$el->nodeName} tanpa teks: ".mb_substr($dom->saveHTML($el), 0, 160);
            }
        }
        foreach ($x->query('//*[@tabindex]') as $el) {
            if ((int) $el->getAttribute('tabindex') > 0) {
                $galat[] = "tabindex positif pada {$el->nodeName}";
            }
        }

        return $galat;
    };
    // Dikecualikan (vendor, tercatat "belum diperbaiki" di audit): tombol ikon "Hapus semua filter" Filament tanpa nama,
    // muncul hanya saat filter aktif (mis. Permintaan perubahan berfilter "menunggu" bawaan).
    $this->periksa = fn (string $url): array => array_values(array_filter(
        ($this->periksaHtml)($this->get($url)->assertOk()->getContent()),
        fn (string $g) => ! str_contains($g, "content: 'Hapus semua filter'"),
    ));
    $this->data = function (): array {
        $w = Wilayah::factory()->create();
        $a = Anggota::create(['nama' => 'Bu Uji', 'wilayah_id' => $w->id, 'status' => StatusAnggota::Aktif, 'no_wa' => '+628120000001', 'alamat' => 'Jl. Kenanga 7']);

        return [
            '{anggota}' => $a->id,
            '{kasus}' => Kasus::create(kasusDasarFase3(['jenis_almarhum' => 'anggota_utama', 'anggota_id' => $a->id, 'wilayah_id' => $w->id]))->id,
            '{aset}' => Aset::create(['nama' => 'Tenda', 'jumlah' => 5])->id,
            '{bahan}' => Bahan::create(['nama' => 'Kain kafan', 'satuan' => 'lembar', 'stok_minimum' => 2])->id,
            '{wilayah}' => $w->id,
        ];
    };
});

test('pemeriksa menangkap setiap jenis pelanggaran', function () {
    $buruk = '<html><head><meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no"></head>'
        .'<body><h1>A</h1><h1>B</h1><input id="x" name="x"><a href="/"><svg></svg></a><button tabindex="2">Ok</button>'
        .'<button role="switch" id="t"></button><div><label x-bind:for="lain">Cari</label><input x-bind:id="$id(\'input\')"></div></body></html>';

    expect(($this->periksaHtml)($buruk))->toHaveCount(8)
        ->and(($this->periksaHtml)('<html lang="id"><head><meta name="viewport" content="width=device-width, initial-scale=1"></head>'
            .'<body><h1>A</h1><label for="x">Nama</label><input id="x"><a href="/" aria-label="Beranda"><svg></svg></a><button>Ok</button>'
            .'<label for="t">Aktif</label><button role="switch" id="t"></button><div><label x-bind:for="$id(\'input\')">Cari</label><input x-bind:id="$id(\'input\')"></div></body></html>'))->toBe([]);
});

test('halaman masuk pengurus memenuhi aksesibilitas dasar', function () {
    expect(($this->periksa)('/admin/login'))->toBe([]);
});

test('halaman Admin/Bendahara memenuhi aksesibilitas dasar', function (string $url) {
    $ids = ($this->data)();
    $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));

    expect(($this->periksa)(strtr($url, array_map('strval', $ids))))->toBe([]);
})->with([
    '/admin', '/admin/anggotas', '/admin/anggotas/create', '/admin/anggotas/{anggota}/edit', '/admin/akun-anggota',
    '/admin/permintaan-perubahan', '/admin/tagihans', '/admin/pembayarans', '/admin/pembayarans/create',
    '/admin/kas-transaksis', '/admin/kas-transaksis/create', '/admin/laporan-keuangan', '/admin/kepatuhan-iuran',
    '/admin/kasuses', '/admin/kasuses/create', '/admin/kasuses/{kasus}', '/admin/kasuses/{kasus}/edit', '/admin/rekap-kasus',
    '/admin/asets', '/admin/asets/{aset}/edit', '/admin/pemakaian-asets', '/admin/bahans', '/admin/bahans/{bahan}/edit',
    '/admin/mutasi-stoks', '/admin/perbaikans', '/admin/persetujuan', '/admin/pengaturan-persetujuan',
    '/admin/wilayahs', '/admin/import-issues', '/admin/audits', '/admin/profile',
]);

test('halaman Pimpinan memenuhi aksesibilitas dasar', function (string $url) {
    app(PersetujuanService::class)->ajukan(JenisPersetujuan::UangDuka, 1250000, 'Uang duka uji', User::factory()->create(['peran' => Peran::Staff]));
    $this->actingAs(User::factory()->create(['peran' => Peran::Pimpinan]));

    expect(($this->periksa)($url))->toBe([]);
})->with(['/admin', '/admin/persetujuan']);

// Temuan audit peramban (docs/design/audit-ui-pengurus.md).

test('huruf dasar panel pengurus tidak di bawah 16px', function () {
    $css = file_get_contents(resource_path('css/filament/admin/theme.css'));
    preg_match_all('/font-size:\s*([\d.]+)rem/', $css, $m);
    expect(array_filter(array_map('floatval', $m[1]), fn ($rem) => $rem < 1))->toBe([]);

    // Filament memakai text-sm untuk isi tabel, tombol, label, dan menu; di panel pengurus text-sm = 1rem.
    $tw = file_get_contents(resource_path('css/filament/admin/tailwind.config.js'));
    expect($tw)->toMatch("/sm:\s*\['1rem'/");
});

test('Pimpinan melihat kartu, bukan kartu dan tabel bersamaan; kelas tema tidak mengalahkan hidden', function () {
    app(PersetujuanService::class)->ajukan(JenisPersetujuan::UangDuka, 1250000, 'Uang duka uji', User::factory()->create(['peran' => Peran::Staff]));
    $this->actingAs(User::factory()->create(['peran' => Peran::Pimpinan]));
    $css = file_get_contents(resource_path('css/filament/admin/theme.css'));

    $html = $this->get('/admin/persetujuan')->assertOk()->getContent();
    // Kartu tanpa kelas penyembunyi responsif; tabel disembunyikan untuk Pimpinan.
    expect($html)->toMatch('/class="kartu-persetujuan"/')
        ->and($html)->toContain('<div class="kp-tabel-tersembunyi">')
        ->and($css)->toMatch('/\.kp-tabel-tersembunyi\s+\.fi-ta-ctn\s*\{[^}]*display\s*:\s*none/');
    preg_match_all('/class="([^"]*(?<![\w-])(?:[a-z]+:)?hidden\b[^"]*)"/', $html, $m);
    foreach ($m[1] as $kelas) {
        foreach (preg_split('/\s+/', $kelas) as $k) {
            // Kelas tema yang menetapkan display mengalahkan hidden/md:hidden (CSS tema di luar @layer utilities).
            expect(preg_match('/\.'.preg_quote($k, '/').'\s*\{[^}]*display\s*:/', $css))->toBe(0, "kelas {$k} bersama hidden");
        }
    }
});

test('setiap sel tabel membawa label kolom untuk tampilan bertumpuk di HP', function () {
    ($this->data)();
    $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));

    $this->get('/admin/kasuses')->assertOk()
        ->assertSee('data-label="Almarhum"', false)
        ->assertSee('data-label="Uang duka"', false);
});

test('menu samping selalu bertuliskan kata (tidak diciutkan menjadi ikon)', function () {
    expect(filament()->getPanel('admin')->isSidebarCollapsibleOnDesktop())->toBeFalse();
});

test('tanggal di beranda Pimpinan memakai bulan bahasa Indonesia', function () {
    $this->travelTo('2026-12-05 09:30');
    app(PersetujuanService::class)->ajukan(JenisPersetujuan::Pengadaan, 3500000, 'Beli tenda', User::factory()->create(['peran' => Peran::Staff, 'name' => 'Bu Staf']));
    $this->actingAs(User::factory()->create(['peran' => Peran::Pimpinan]));

    Livewire\Livewire::test(PerluTindakanWidget::class)
        ->assertSee('Diajukan Bu Staf, 5 Des 2026 09:30')
        ->assertDontSee('Dec')
        ->assertDontSee('-, diajukan');
});

test('aksi akun anggota bertuliskan Kelola, bukan ikon tanpa nama', function () {
    ($this->data)();
    $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    AkunAnggota::create(['anggota_id' => Anggota::value('id'), 'no_wa' => '+628120000001', 'password' => 'rahasia123', 'status' => StatusAkunAnggota::Menunggu]);

    expect(($this->periksa)('/admin/akun-anggota'))->toBe([]);
    $this->get('/admin/akun-anggota')->assertSee('Kelola');
});

test('laci menu di HP tidak terbuka sendiri saat halaman dibuka', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::Pimpinan]));

    $this->get('/admin')->assertOk()
        ->assertSee('matchMedia("(max-width: 1023.98px)").matches)window.Alpine.store("sidebar")?.close()', false);
});
