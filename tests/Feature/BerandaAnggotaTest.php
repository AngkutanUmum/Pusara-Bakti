<?php

use App\Enums\StatusAkunAnggota;
use App\Enums\StatusAnggota;
use App\Models\AkunAnggota;
use App\Models\Anggota;
use App\Models\Kasus;
use App\Models\Keluarga;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use App\Models\Wilayah;

beforeEach(function () {
    $wilayah = Wilayah::factory()->create();
    // Closure, bukan fungsi global: hindari bentrok nama dengan berkas tes lain.
    $this->kk = fn (string $wa, array $attr = []) => Anggota::create($attr + [
        'nama' => 'Bu Uji', 'wilayah_id' => $wilayah->id,
        'status' => StatusAnggota::Aktif, 'no_wa' => $wa, 'alamat' => 'Jl. Kenanga 7',
    ]);
    $this->masuk = fn (Anggota $a) => $this->actingAs(AkunAnggota::create([
        'anggota_id' => $a->id, 'no_wa' => $a->no_wa, 'password' => 'rahasia123', 'status' => StatusAkunAnggota::Aktif,
    ]), 'anggota');
    $this->tahun = (int) now()->year;
});

test('alamat panel anggota membuka beranda', function () {
    ($this->masuk)(($this->kk)('081200000001'));

    $this->get('/anggota')->assertOk()->assertSee('Beranda');
});

test('beranda menampilkan status iuran sebagai teks dan ikon, bukan hanya kelas warna', function () {
    $a = ($this->kk)('081200000001');
    $t = Tagihan::create(['anggota_id' => $a->id, 'tahun' => $this->tahun, 'jumlah' => 1250000]);
    ($this->masuk)($a);

    $this->get('/anggota')->assertOk()
        ->assertSee("Iuran {$this->tahun}")
        ->assertSee('Belum lunas')
        ->assertSee('data-ikon-status="belum"', false);

    Pembayaran::create(['tagihan_id' => $t->id, 'tanggal' => now()->toDateString(), 'iuran' => 250000]);
    $this->get('/anggota')->assertSee('Sebagian')->assertSee('data-ikon-status="sebagian"', false);

    Pembayaran::create(['tagihan_id' => $t->id, 'tanggal' => now()->toDateString(), 'iuran' => 1000000]);
    $this->get('/anggota')->assertSee('Lunas')->assertDontSee('Belum lunas')
        ->assertSee('data-ikon-status="lunas"', false);
});

test('beranda memakai istilah dari berkas bahasa', function () {
    $a = ($this->kk)('081200000001');
    $t = Tagihan::create(['anggota_id' => $a->id, 'tahun' => $this->tahun, 'jumlah' => 1250000]);
    Pembayaran::create(['tagihan_id' => $t->id, 'tanggal' => now()->toDateString(), 'iuran' => 250000]);
    ($this->masuk)($a);

    expect(__('istilah_anggota.sisa_tagihan'))->toBe('Sisa tagihan')
        ->and(__('istilah_anggota.sudah_dibayar'))->toBe('Sudah dibayar');

    $this->get('/anggota')->assertOk()
        ->assertSee('Sisa tagihan')->assertSee('Sudah dibayar')
        ->assertDontSee('Outstanding')->assertDontSee('Balance');
});

test('ada tepat satu tombol utama pada beranda', function () {
    $a = ($this->kk)('081200000001');
    Kasus::create(kasusDasarFase3(['jenis_almarhum' => 'anggota_utama', 'anggota_id' => $a->id, 'wilayah_id' => $a->wilayah_id]));
    ($this->masuk)($a);

    $html = $this->get('/anggota')->assertOk()->assertSee('Ajukan perubahan data')->getContent();

    expect(substr_count($html, 'fi-btn-color-primary'))->toBe(1);
});

test('anggota tanpa tagihan menampilkan "Belum ada tagihan" dan tidak galat', function () {
    ($this->masuk)(($this->kk)('081200000001'));

    $this->get('/anggota')->assertOk()->assertSee('Belum ada tagihan');
});

test('anggota tanpa kasus tidak menampilkan kartu layanan', function () {
    $a = ($this->kk)('081200000001');
    ($this->masuk)($a);
    $this->get('/anggota')->assertOk()->assertDontSee('Layanan berjalan');

    $k = Kasus::create(kasusDasarFase3(['jenis_almarhum' => 'anggota_utama', 'anggota_id' => $a->id, 'wilayah_id' => $a->wilayah_id]));
    $this->get('/anggota')->assertSee('Layanan berjalan')->assertSee($k->nomor);
});

test('KK dengan 15 anggota keluarga dan nama 120 karakter tetap terbentuk', function () {
    $panjang = mb_substr(str_repeat('Sriwahyuningsih ', 8), 0, 120);
    $a = ($this->kk)('081200000001', ['nama' => $panjang]);
    foreach (range(1, 15) as $i) {
        Keluarga::create(['anggota_id' => $a->id, 'nama' => "Anak {$i} 🌿 Ñandú", 'hubungan' => 'anak']);
    }
    ($this->masuk)($a);

    $this->get('/anggota')->assertOk()->assertSee($panjang);
    $html = $this->get('/anggota/keluarga')->assertOk()
        ->assertSee('Anak 15 🌿 Ñandú')->assertSee('break-words', false)->getContent();

    // Kartu (layar kecil) memuat semua 15 anggota, tabel hanya di layar lebar.
    expect(substr_count($html, 'data-kartu-keluarga'))->toBe(15)
        ->and($html)->toContain('md:hidden')->toContain('hidden md:block');
});

test('KeluargaSaya hanya memuat keluarga KK sendiri', function () {
    $saya = ($this->kk)('081200000001');
    $lain = ($this->kk)('081200000002');
    Keluarga::create(['anggota_id' => $saya->id, 'nama' => 'Anak Saya', 'hubungan' => 'anak']);
    Keluarga::create(['anggota_id' => $lain->id, 'nama' => 'Anak Orang Lain', 'hubungan' => 'anak']);
    ($this->masuk)($saya);

    $this->get('/anggota/keluarga')->assertOk()->assertSee('Anak Saya')->assertDontSee('Anak Orang Lain');
});

test('halaman tagihan dan layanan memakai kartu di layar kecil', function () {
    $a = ($this->kk)('081200000001');
    Tagihan::create(['anggota_id' => $a->id, 'tahun' => $this->tahun, 'jumlah' => 1250000]);
    $k = Kasus::create(kasusDasarFase3(['jenis_almarhum' => 'anggota_utama', 'anggota_id' => $a->id, 'wilayah_id' => $a->wilayah_id]));
    ($this->masuk)($a);

    $this->get('/anggota/tagihan')->assertOk()->assertSee('data-kartu-tagihan', false)->assertSee('data-ikon-status="belum"', false);
    $this->get('/anggota/kasus')->assertOk()->assertSee('data-kartu-kasus', false)->assertSee($k->nomor);
});

test('jumlah rupiah memakai format Rp 1.250.000', function () {
    $a = ($this->kk)('081200000001');
    Tagihan::create(['anggota_id' => $a->id, 'tahun' => $this->tahun, 'jumlah' => 1250000]);
    ($this->masuk)($a);

    $this->get('/anggota')->assertOk()->assertSee('Rp 1.250.000');
});
