<?php

use App\Models\Anggota;
use App\Models\Aset;
use App\Models\Kasus;
use App\Models\PemakaianAset;
use App\Models\Tagihan;
use App\Services\DasborService;
use App\Services\TunggakanService;
use Illuminate\Support\Facades\DB;

/** Nominal mengikuti tarif latih (2017–2018 100.000, selanjutnya 125.000). */
function tagihanUji(Anggota $a, int $tahun, int $bayar = 0): Tagihan
{
    $t = Tagihan::factory()->create(['anggota_id' => $a->id, 'tahun' => $tahun]);
    if ($bayar > 0) {
        kasIuranUji(['tagihan_id' => $t->id, 'jumlah' => $bayar]);
    }

    return $t;
}

it('penunggak hanya anggota aktif dengan tagihan tahun lalu atau sebelumnya yang belum lunas', function () {
    $tahun = now()->year;
    $aktif = Anggota::factory()->create(['nama' => 'Aktif Nunggak']);
    tagihanUji($aktif, $tahun - 1);
    tagihanUji($aktif, $tahun - 3, 50000);
    $lunas = Anggota::factory()->create();
    tagihanUji($lunas, $tahun - 1, 125000);
    $putih = Anggota::factory()->create();
    tagihanUji($putih, $tahun - 1)->update(['diputihkan_pada' => now()]);
    $nonaktif = Anggota::factory()->create(['tanggal_meninggal' => '2025-01-01']);
    tagihanUji($nonaktif, $tahun - 1);

    $hasil = app(DasborService::class)->penunggak();

    expect($hasil)->toHaveCount(1)
        ->and($hasil[0]['anggota']->id)->toBe($aktif->id)
        ->and($hasil[0]['tahun'])->toBe(2)
        ->and($hasil[0]['sisa'])->toBe(125000 + 75000);
});

it('penunggak urut jumlah tahun terbanyak', function () {
    $tahun = now()->year;
    $a = Anggota::factory()->create();
    $b = Anggota::factory()->create();
    tagihanUji($a, $tahun - 1);
    tagihanUji($b, $tahun - 1);
    tagihanUji($b, $tahun - 2);

    expect(app(DasborService::class)->penunggak()->pluck('anggota.id')->all())->toBe([$b->id, $a->id]);
});

it('tunggakan tahun berjalan tidak dihitung', function () {
    $a = Anggota::factory()->create();
    tagihanUji($a, now()->year);

    expect(app(DasborService::class)->penunggak())->toHaveCount(0)
        ->and(app(TunggakanService::class)->dariTagihan($a->tagihan()->get()))->toBe(['tahun' => 0, 'sisa' => 0, 'berpotensiHilangHak' => false]);
});

it('berpotensiHilangHak mengikuti aturan 24 bulan', function () {
    $svc = app(TunggakanService::class);
    $a = Anggota::factory()->create();
    tagihanUji($a, 2024);
    tagihanUji($a, 2025, 10000);
    expect($svc->dariTagihan($a->tagihan()->get(), 2026)['berpotensiHilangHak'])->toBeFalse();   // 2025 terbayar sebagian

    $b = Anggota::factory()->create();
    tagihanUji($b, 2024);
    tagihanUji($b, 2025);
    $h = $svc->dariTagihan($b->tagihan()->get(), 2026);
    expect($h)->toBe(['tahun' => 2, 'sisa' => 250000, 'berpotensiHilangHak' => true]);

    $c = Anggota::factory()->create();
    tagihanUji($c, 2025);   // 2024 tidak ada tagihannya
    expect($svc->dariTagihan($c->tagihan()->get(), 2026)['berpotensiHilangHak'])->toBeFalse();

    expect(TunggakanService::berpotensiHilangHak(Tagihan::where('anggota_id', $b->id)->get(), 2026))->toBeTrue();
});

it('penunggak tidak N+1', function () {
    $tahun = now()->year;
    $buat = function (int $n) use ($tahun) {
        for ($i = 0; $i < $n; $i++) {
            $a = Anggota::factory()->create();
            tagihanUji($a, $tahun - 1);
            tagihanUji($a, $tahun - 2, 1000);
        }
    };
    $hitung = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        app(DasborService::class)->penunggak();

        return count(DB::getQueryLog());
    };
    $buat(2);
    $sedikit = $hitung();
    $buat(8);

    expect($hitung())->toBe($sedikit);
});

it('ambulans menampilkan dipakai beserta nomor kasus saat ada pemakaian aktif', function () {
    $amb = Aset::create(['nama' => 'Ambulans', 'jumlah' => 1, 'lacak_kondisi' => false]);
    $svc = app(DasborService::class);
    expect($svc->ambulans()['status'])->toBe('tersedia');

    $k = Kasus::create(kasusDasarFase3());
    $p = PemakaianAset::create(['aset_id' => $amb->id, 'jumlah' => 1, 'pemakai' => 'PB', 'keperluan' => 'Jenazah',
        'tanggal_mulai' => now()->toDateString()]);
    $k->items()->create(['aset_id' => $amb->id, 'sumber' => 'gudang', 'jumlah' => 1, 'pemakaian_aset_id' => $p->id]);
    PemakaianAset::create(['aset_id' => $amb->id, 'jumlah' => 1, 'pemakai' => 'X', 'keperluan' => 'Nanti',
        'tanggal_mulai' => now()->addDays(3)->toDateString()]);

    $a = $svc->ambulans();
    expect($a['status'])->toBe('dipakai')
        ->and($a['kasusNomor'])->toBe($k->nomor)
        ->and($a['riwayat'])->toHaveCount(2)
        ->and($a['jadwal'])->toHaveCount(1);
});

it('asetPerbaikan merangkum rusak, dipinjam, dan perbaikan', function () {
    $a = Aset::create(['nama' => 'Tenda', 'jumlah' => 5, 'jumlah_rusak' => 2]);
    PemakaianAset::create(['aset_id' => $a->id, 'jumlah' => 1, 'pemakai' => 'W', 'keperluan' => 'K', 'tanggal_mulai' => now()->toDateString()]);
    foreach (['sedang_diperbaiki', 'sedang_diperbaiki', 'selesai'] as $s) {
        $a->perbaikan()->create(['tanggal' => now()->toDateString(), 'uraian' => $s, 'status' => $s]);
    }

    $r = app(DasborService::class)->asetPerbaikan();
    expect($r['rusak'])->toHaveCount(1)
        ->and($r['dipinjam'])->toHaveCount(1)
        ->and($r['perbaikanAktif'])->toHaveCount(2)
        ->and($r['selesai'])->toHaveCount(1);
});

it('duka merangkum kasus berjalan, 30 hari, dan uang yang belum dibayar', function () {
    Kasus::create(kasusDasarFase3(['almarhum_id' => Anggota::factory()->create()->id, 'uang_duka_nominal' => 1100000, 'tanggal_lapor' => now()->toDateString()]));
    Kasus::create(kasusDasarFase3(['status' => 'ditutup', 'tanggal_lapor' => now()->subDays(60)->toDateString(), 'uang_duka_nominal' => 0]));
    Kasus::create(kasusDasarFase3(['status_ekonomi' => 'tidak_mampu', 'santunan_nominal' => 500000, 'tanggal_lapor' => now()->subDays(5)->toDateString()]));

    $d = app(DasborService::class)->duka();
    expect($d['berjalan'])->toHaveCount(2)
        ->and($d['baru'])->toHaveCount(2)
        ->and($d['uangDukaBelum'])->toBe(['jumlah' => 1, 'total' => 1100000])
        ->and($d['santunanBelum'])->toBe(['jumlah' => 1, 'total' => 500000]);
});
