<?php

use App\Enums\StatusAkunAnggota;
use App\Enums\StatusAnggota;
use App\Models\AkunAnggota;
use App\Models\Anggota;
use App\Models\Kasus;
use App\Models\Keluarga;
use App\Models\Tagihan;
use App\Models\Wilayah;

// Fokus Review 1 dan 5: pemeriksaan struktur dasar yang bisa diuji tanpa peramban.
beforeEach(function () {
    $this->periksa = fn (string $url): array => ($this->periksaHtml)($this->get($url)->assertOk()->getContent());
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
        if ($vp !== 'width=device-width, initial-scale=1') {
            $galat[] = "viewport = '{$vp}'";
        }
        foreach ($x->query('//input[not(@type="hidden")] | //select | //textarea') as $el) {
            $id = $el->getAttribute('id');
            $berlabel = $el->getAttribute('aria-label') !== '' || $el->getAttribute('aria-labelledby') !== ''
                || ($id !== '' && $x->query("//label[@for='{$id}']")->length > 0)
                || $x->query('ancestor::label', $el)->length > 0;
            if (! $berlabel) {
                $galat[] = "{$el->nodeName}#{$id} name={$el->getAttribute('name')} tanpa label";
            }
        }
        foreach ($x->query('//button | //a[@href]') as $el) {
            $teks = trim(preg_replace('/\s+/u', ' ', $el->textContent));
            if ($teks === '' && trim($el->getAttribute('aria-label')) === '') {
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
});

test('pemeriksa menangkap setiap jenis pelanggaran', function () {
    $buruk = '<html><head><meta name="viewport" content="width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no"></head>'
        .'<body><h1>A</h1><h1>B</h1><input id="x" name="x"><a href="/"><svg></svg></a><button tabindex="2">Ok</button></body></html>';

    expect(($this->periksaHtml)($buruk))->toHaveCount(6)
        ->and(($this->periksaHtml)('<html lang="id"><head><meta name="viewport" content="width=device-width, initial-scale=1"></head>'
            .'<body><h1>A</h1><label for="x">Nama</label><input id="x"><a href="/" aria-label="Beranda"><svg></svg></a><button>Ok</button></body></html>'))->toBe([]);
});

test('halaman tamu memenuhi aksesibilitas dasar', function (string $url) {
    expect(($this->periksa)($url))->toBe([]);
})->with(['/anggota/login', '/anggota/register', '/anggota/lupa-sandi']);

test('halaman anggota memenuhi aksesibilitas dasar', function (string $url) {
    $a = Anggota::create([
        'nama' => 'Bu Uji', 'wilayah_id' => Wilayah::factory()->create()->id,
        'status' => StatusAnggota::Aktif, 'no_wa' => '081200000001', 'alamat' => 'Jl. Kenanga 7',
    ]);
    $ids = [
        'tagihan' => Tagihan::create(['anggota_id' => $a->id, 'tahun' => now()->year, 'jumlah' => 1250000])->id,
        'keluarga' => Keluarga::create(['anggota_id' => $a->id, 'nama' => 'Anak', 'hubungan' => 'anak'])->id,
        'kasus' => Kasus::create(kasusDasarFase3(['jenis_almarhum' => 'anggota_utama', 'anggota_id' => $a->id, 'wilayah_id' => $a->wilayah_id]))->id,
    ];
    $this->actingAs(AkunAnggota::create([
        'anggota_id' => $a->id, 'no_wa' => $a->no_wa, 'password' => 'rahasia123', 'status' => StatusAkunAnggota::Aktif,
    ]), 'anggota');

    expect(($this->periksa)(strtr($url, array_map(fn ($v) => (string) $v, ['{tagihan}' => $ids['tagihan'], '{keluarga}' => $ids['keluarga'], '{kasus}' => $ids['kasus']]))))->toBe([]);
})->with([
    '/anggota', '/anggota/profil', '/anggota/ganti-sandi', '/anggota/tagihan', '/anggota/tagihan/{tagihan}',
    '/anggota/keluarga', '/anggota/keluarga/{keluarga}', '/anggota/kasus', '/anggota/kasus/{kasus}',
    '/anggota/permintaan', '/anggota/permintaan/buat',
]);

// Halaman detail (tagihan/keluarga/kasus) memakai Section infolist Filament yang judulnya h3 tetap; dicatat di audit.
test('tingkat judul tidak melompat pada halaman kartu anggota', function (string $url) {
    $a = Anggota::create([
        'nama' => 'Bu Uji', 'wilayah_id' => Wilayah::factory()->create()->id,
        'status' => StatusAnggota::Aktif, 'no_wa' => '081200000001', 'alamat' => 'Jl. Kenanga 7',
    ]);
    Tagihan::create(['anggota_id' => $a->id, 'tahun' => now()->year, 'jumlah' => 1250000]);
    Keluarga::create(['anggota_id' => $a->id, 'nama' => 'Anak', 'hubungan' => 'anak']);
    Kasus::create(kasusDasarFase3(['jenis_almarhum' => 'anggota_utama', 'anggota_id' => $a->id, 'wilayah_id' => $a->wilayah_id]));
    $this->actingAs(AkunAnggota::create([
        'anggota_id' => $a->id, 'no_wa' => $a->no_wa, 'password' => 'rahasia123', 'status' => StatusAkunAnggota::Aktif,
    ]), 'anggota');

    preg_match_all('/<h([1-6])\b/', $this->get($url)->assertOk()->getContent(), $m);
    $sebelum = 0;
    foreach (array_map('intval', $m[1]) as $tingkat) {
        expect($tingkat)->toBeLessThanOrEqual($sebelum + 1, "{$url}: h{$tingkat} setelah h{$sebelum}");
        $sebelum = $tingkat;
    }
})->with(['/anggota', '/anggota/profil', '/anggota/tagihan', '/anggota/keluarga', '/anggota/kasus', '/anggota/permintaan', '/anggota/permintaan/buat']);
