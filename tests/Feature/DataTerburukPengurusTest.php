<?php

use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Enums\StatusAkunAnggota;
use App\Enums\StatusAnggota;
use App\Models\AkunAnggota;
use App\Models\Anggota;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\Kasus;
use App\Models\Keluarga;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\PersetujuanService;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\PengaturanSeeder;

// Fase 4c Tugas 7 (Fokus Review 4): data terburuk tidak boleh membuat halaman pengurus galat.
// Kas sengaja 0 transaksi; kasus dibuat langsung tanpa paket; aset berjumlah 0.
beforeEach(function () {
    $this->seed([PengaturanSeeder::class, KasKategoriSeeder::class]);
    $this->nama = mb_substr('Ñúñez 李小龍 Сергей 👵🏽 '.str_repeat('Sriwahyuningsih ', 10), 0, 120);
    $w = Wilayah::create(['rw' => '15', 'rt' => '07', 'nama' => 'RW 15 RT 07 Gang Mawar 🌺 '.str_repeat('Kenanga ', 8), 'korwil_nama' => 'Pak Korwil']);
    $this->anggota = Anggota::create([
        'nama' => $this->nama, 'wilayah_id' => $w->id, 'status' => StatusAnggota::Aktif, 'no_wa' => '+628120000001',
        'alamat' => mb_substr(str_repeat('Jl. Kenanga Gang Mawar 🌺 RT 07/RW 12 ', 10), 0, 300),
    ]);
    Keluarga::create(['anggota_id' => $this->anggota->id, 'nama' => 'Anak '.str_repeat('Wijayakusuma', 9), 'hubungan' => 'anak']);
    foreach (range(now()->year - 29, now()->year) as $tahun) {
        $t = Tagihan::create(['anggota_id' => $this->anggota->id, 'tahun' => $tahun, 'jumlah' => 1250000]);
        if ($tahun % 3 === 0) {
            Pembayaran::create(['tagihan_id' => $t->id, 'tanggal' => now()->toDateString(), 'iuran' => 250000]);
        }
    }
    AkunAnggota::create(['anggota_id' => $this->anggota->id, 'no_wa' => '+628120000001', 'password' => 'rahasia123', 'status' => StatusAkunAnggota::Menunggu]);
    $this->kasus = Kasus::create(kasusDasarFase3([
        'jenis_almarhum' => 'anggota_utama', 'anggota_id' => $this->anggota->id, 'wilayah_id' => $w->id,
        'nama_almarhum' => $this->nama, 'lokasi_makam' => str_repeat('TPU Pondok Ranggon Blok AA ', 6),
    ]));
    $this->aset = Aset::create(['nama' => 'Tenda '.str_repeat('Lipat Besar ', 6), 'jumlah' => 0]);
    $this->bahan = Bahan::create(['nama' => 'Kain kafan 🧵 '.str_repeat('Mori Primissima ', 5), 'satuan' => 'lembar', 'stok_minimum' => 0]);
    app(PersetujuanService::class)->ajukan(JenisPersetujuan::UangDuka, 999999999999, str_repeat('Uang duka untuk keluarga besar ', 8),
        User::factory()->create(['peran' => Peran::Staff, 'name' => $this->nama]), $this->kasus, $this->kasus->id);
});

test('setiap halaman daftar dan detail terbentuk untuk data terburuk', function (Peran $peran, array $halaman) {
    $this->actingAs(User::factory()->create(['peran' => $peran, 'name' => $this->nama]));

    foreach ($halaman as $url) {
        $url = strtr($url, ['{anggota}' => $this->anggota->id, '{kasus}' => $this->kasus->id, '{aset}' => $this->aset->id, '{bahan}' => $this->bahan->id]);
        $res = $this->get($url);
        expect($res->status())->toBe(200, "{$url} status {$res->status()}");
    }
})->with([
    'Admin/Bendahara' => [Peran::AdminBendahara, [
        '/admin', '/admin/anggotas', '/admin/anggotas/{anggota}/edit', '/admin/akun-anggota', '/admin/permintaan-perubahan',
        '/admin/tagihans', '/admin/pembayarans', '/admin/kas-transaksis', '/admin/kas-transaksis?tableFilters[jenis][value]=keluar',
        '/admin/laporan-keuangan', '/admin/kepatuhan-iuran', '/admin/kasuses', '/admin/kasuses/{kasus}', '/admin/kasuses/{kasus}/edit',
        '/admin/kasuses/{kasus}/penutupan', '/admin/rekap-kasus', '/admin/asets', '/admin/asets/{aset}/edit', '/admin/pemakaian-asets',
        '/admin/bahans', '/admin/bahans/{bahan}/edit', '/admin/mutasi-stoks', '/admin/perbaikans', '/admin/persetujuan',
        '/admin/wilayahs', '/admin/audits',
    ]],
    'Staff' => [Peran::Staff, ['/admin', '/admin/anggotas', '/admin/kasuses', '/admin/kasuses/{kasus}', '/admin/asets', '/admin/bahans', '/admin/persetujuan']],
    'Pimpinan' => [Peran::Pimpinan, ['/admin', '/admin/persetujuan', '/admin/kasuses/{kasus}', '/admin/laporan-keuangan']],
]);

test('nama 120 karakter dan nominal 12 digit tampil utuh di kartu persetujuan Pimpinan', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::Pimpinan]));

    $this->get('/admin/persetujuan')->assertOk()
        ->assertSee('Rp 999.999.999.999')
        ->assertSee(e($this->nama), false);
});

test('sel kosong di tabel tidak menjadi tautan tanpa teks', function () {
    Wilayah::factory()->create(['korwil_nama' => '', 'korwil_telepon' => null, 'rt' => null]);
    $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));

    $html = $this->get('/admin/wilayahs')->assertOk()->getContent();
    preg_match_all('#<a\s[^>]*href="[^"]*/wilayahs/\d+/edit"[^>]*>(.*?)</a>#s', $html, $m);

    expect($m[1])->not->toBeEmpty();
    foreach ($m[1] as $isi) {
        expect(trim(strip_tags($isi)))->not->toBe('');
    }
});
