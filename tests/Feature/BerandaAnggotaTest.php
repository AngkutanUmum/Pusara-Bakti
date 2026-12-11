<?php

use App\Enums\StatusAkunAnggota;
use App\Enums\StatusAnggota;
use App\Models\AkunAnggota;
use App\Models\Anggota;
use App\Models\KartuKeluarga;
use App\Models\Kasus;
use App\Models\Tagihan;
use App\Models\TarifIuran;

beforeEach(function () {
    // Closure, bukan fungsi global: hindari bentrok nama dengan berkas tes lain.
    $this->kk = fn (string $wa, array $attr = []) => KartuKeluarga::buatDengan($attr + [
        'nama' => 'Bu Uji',
        'status_keanggotaan' => StatusAnggota::Aktif, 'no_wa' => $wa, 'alamat' => 'Jl. Kenanga 7',
    ]);
    $this->masuk = fn (Anggota $a) => $this->actingAs(AkunAnggota::create([
        'anggota_id' => $a->id, 'no_wa' => $a->no_wa, 'password' => 'rahasia123', 'status' => StatusAkunAnggota::Aktif,
    ]), 'anggota');
    $this->tahun = (int) now()->year;
    // Tarif besar agar pembayaran 250.000 masih "sebagian" dan format Rp1.250.000 teruji.
    TarifIuran::updateOrCreate(['tahun' => $this->tahun], ['nominal' => 1250000, 'infaq_yayasan' => 6000]);
});

test('alamat panel anggota membuka beranda', function () {
    ($this->masuk)(($this->kk)('081200000001'));

    $this->get('/anggota')->assertOk()->assertSee('Beranda');
});

test('beranda menampilkan status iuran sebagai teks dan ikon, bukan hanya kelas warna', function () {
    $a = ($this->kk)('081200000001');
    $t = Tagihan::create(['anggota_id' => $a->id, 'tahun' => $this->tahun]);
    ($this->masuk)($a);

    $this->get('/anggota')->assertOk()
        ->assertSee("Iuran {$this->tahun}")
        ->assertSee('Belum lunas')
        ->assertSee('data-ikon-status="belum"', false);

    kasIuranUji(['tagihan_id' => $t->id, 'tanggal' => now()->toDateString(), 'jumlah' => 250000]);
    $this->get('/anggota')->assertSee('Sebagian')->assertSee('data-ikon-status="sebagian"', false);

    kasIuranUji(['tagihan_id' => $t->id, 'tanggal' => now()->toDateString(), 'jumlah' => 1000000]);
    $this->get('/anggota')->assertSee('Lunas')->assertDontSee('Belum lunas')
        ->assertSee('data-ikon-status="lunas"', false);
});

test('beranda memakai istilah dari berkas bahasa', function () {
    $a = ($this->kk)('081200000001');
    $t = Tagihan::create(['anggota_id' => $a->id, 'tahun' => $this->tahun]);
    kasIuranUji(['tagihan_id' => $t->id, 'tanggal' => now()->toDateString(), 'jumlah' => 250000]);
    ($this->masuk)($a);

    expect(__('istilah_anggota.sisa_tagihan'))->toBe('Sisa tagihan')
        ->and(__('istilah_anggota.sudah_dibayar'))->toBe('Sudah dibayar');

    $this->get('/anggota')->assertOk()
        ->assertSee('Sisa tagihan')->assertSee('Sudah dibayar')
        ->assertDontSee('Outstanding')->assertDontSee('Balance');
});

test('ada tepat satu tombol utama pada beranda', function () {
    $a = ($this->kk)('081200000001');
    Kasus::create(kasusDasarFase3(['jenis_almarhum' => 'anggota_utama', 'anggota_id' => $a->id]));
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

    $k = Kasus::create(kasusDasarFase3(['jenis_almarhum' => 'anggota_utama', 'anggota_id' => $a->id]));
    $this->get('/anggota')->assertSee('Layanan berjalan')->assertSee($k->nomor);
});

test('KK dengan 15 anggota keluarga dan nama 120 karakter tetap terbentuk', function () {
    $panjang = mb_substr(str_repeat('Sriwahyuningsih ', 8), 0, 120);
    $a = ($this->kk)('081200000001', ['nama' => $panjang]);
    foreach (range(1, 15) as $i) {
        Anggota::factory()->tanggungan($a, 'anak')->create(['nama' => "Anak {$i} 🌿 Ñandú"]);
    }
    ($this->masuk)($a);

    $this->get('/anggota')->assertOk()->assertSee($panjang);
    $html = $this->get('/anggota/keluarga')->assertOk()
        ->assertSee('Anak 15 🌿 Ñandú')->assertSee('break-words', false)->getContent();

    // Kartu (layar kecil) memuat seluruh isi KK (kepala + 15 anggota), tabel hanya di layar lebar.
    expect(substr_count($html, 'data-kartu-keluarga'))->toBe(16)
        ->and($html)->toContain('md:hidden')->toContain('hidden md:block');
});

test('KeluargaSaya hanya memuat keluarga KK sendiri', function () {
    $saya = ($this->kk)('081200000001');
    $lain = ($this->kk)('081200000002');
    Anggota::factory()->tanggungan($saya, 'anak')->create(['nama' => 'Anak Saya']);
    Anggota::factory()->tanggungan($lain, 'anak')->create(['nama' => 'Anak Orang Lain']);
    ($this->masuk)($saya);

    $this->get('/anggota/keluarga')->assertOk()->assertSee('Anak Saya')->assertDontSee('Anak Orang Lain');
});

test('halaman tagihan dan layanan memakai kartu di layar kecil', function () {
    $a = ($this->kk)('081200000001');
    Tagihan::create(['anggota_id' => $a->id, 'tahun' => $this->tahun]);
    $k = Kasus::create(kasusDasarFase3(['jenis_almarhum' => 'anggota_utama', 'anggota_id' => $a->id]));
    ($this->masuk)($a);

    $this->get('/anggota/tagihan')->assertOk()->assertSee('data-kartu-tagihan', false)->assertSee('data-ikon-status="belum"', false);
    $this->get('/anggota/kasus')->assertOk()->assertSee('data-kartu-kasus', false)->assertSee($k->nomor);
});

test('jumlah rupiah memakai format Rp1.250.000', function () {
    $a = ($this->kk)('081200000001');
    Tagihan::create(['anggota_id' => $a->id, 'tahun' => $this->tahun]);
    ($this->masuk)($a);

    $this->get('/anggota')->assertOk()->assertSee('Rp1.250.000');
});
