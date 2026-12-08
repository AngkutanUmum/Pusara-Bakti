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

// Fokus Review 2: data terburuk tidak boleh membuat halaman anggota galat.
beforeEach(function () {
    $this->buat = function (bool $penuh): Anggota {
        $nama = $penuh ? mb_substr('Ñúñez 李小龍 Сергей 👵🏽 '.str_repeat('Sriwahyuningsih ', 10), 0, 120) : 'Pak Kosong';
        $a = Anggota::create([
            'nama' => $nama, 'wilayah_id' => Wilayah::factory()->create()->id,
            'status' => StatusAnggota::Aktif, 'no_wa' => '081200000001',
            'alamat' => $penuh ? mb_substr(str_repeat('Jl. Kenanga Gang Mawar 🌺 RT 07/RW 12 ', 10), 0, 300) : 'Jl. Pendek',
        ]);
        if ($penuh) {
            foreach (range(1, 15) as $i) {
                Keluarga::create(['anggota_id' => $a->id, 'nama' => "Anak ke-{$i} ".str_repeat('Wijayakusuma', 9), 'hubungan' => 'anak']);
            }
            foreach (range(now()->year - 29, now()->year) as $tahun) {
                $t = Tagihan::create(['anggota_id' => $a->id, 'tahun' => $tahun, 'jumlah' => 1250000]);
                if ($tahun % 3 === 0) {
                    Pembayaran::create(['tagihan_id' => $t->id, 'tanggal' => now()->toDateString(), 'iuran' => 250000]);
                }
            }
            Kasus::create(kasusDasarFase3(['jenis_almarhum' => 'anggota_utama', 'anggota_id' => $a->id, 'wilayah_id' => $a->wilayah_id]));
        }
        $this->actingAs(AkunAnggota::create([
            'anggota_id' => $a->id, 'no_wa' => $a->no_wa, 'password' => 'rahasia123', 'status' => StatusAkunAnggota::Aktif,
        ]), 'anggota');

        return $a;
    };
});

test('setiap halaman anggota terbentuk untuk data terburuk', function (bool $penuh) {
    $a = ($this->buat)($penuh);

    $halaman = ['/anggota', '/anggota/profil', '/anggota/ganti-sandi', '/anggota/tagihan', '/anggota/keluarga',
        '/anggota/kasus', '/anggota/permintaan', '/anggota/permintaan/buat'];
    if ($penuh) {
        $halaman[] = '/anggota/tagihan/'.$a->tagihan()->latest('tahun')->value('id');
        $halaman[] = '/anggota/keluarga/'.$a->keluarga()->value('id');
        $halaman[] = '/anggota/kasus/'.Kasus::where('anggota_id', $a->id)->value('id');
    }

    foreach ($halaman as $url) {
        $res = $this->get($url);
        expect($res->status())->toBe(200, "{$url} status {$res->status()}");
    }

    $this->get('/anggota/profil')->assertSee(e($a->nama), false);
})->with(['penuh: 120 karakter, non-Latin, emoji, 15 keluarga, 30 tahun tagihan' => true, 'kosong: tanpa tagihan, kasus, keluarga' => false]);

test('profil tidak mengulang nama panjang sebagai judul besar', function () {
    $a = ($this->buat)(true);

    $this->get('/anggota/profil')->assertOk()
        ->assertSee('Data keluarga')
        ->assertDontSee('Keluarga '.e($a->nama), false)
        ->assertSee('break-words', false);
});
