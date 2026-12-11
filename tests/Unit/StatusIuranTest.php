<?php

use App\Enums\StatusAnggota;
use App\Models\Anggota;
use App\Models\Tagihan;
use App\Services\StatusIuranService;
use App\Services\TagihanService;
use Database\Seeders\TarifIuranSeeder;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->seed(TarifIuranSeeder::class);
    Carbon::setTestNow('2026-02-01');
});

it('menunggak di dua tahun berbeda menjadi tidak aktif dan tidak ditagih lagi; lunas mengaktifkan kembali', function () {
    $a = Anggota::factory()->create(['tahun_gabung' => 2020]);
    $t24 = Tagihan::create(['anggota_id' => $a->id, 'tahun' => 2024]);
    $t25 = Tagihan::create(['anggota_id' => $a->id, 'tahun' => 2025]);

    (new TagihanService)->buatUntukTahun(2026);

    expect($a->fresh()->status_keanggotaan)->toBe(StatusAnggota::TidakAktif)
        ->and(Tagihan::where('tahun', 2026)->exists())->toBeFalse();

    bayarTagihanUji($t24, tanggal: '2026-02-01');
    expect($a->fresh()->status_keanggotaan)->toBe(StatusAnggota::Aktif); // tinggal satu tahun menunggak
});

it('satu tahun menunggak tetap aktif; diputihkan dihitung lunas', function () {
    $a = Anggota::factory()->create();
    Tagihan::create(['anggota_id' => $a->id, 'tahun' => 2024, 'diputihkan_pada' => now()]);
    Tagihan::create(['anggota_id' => $a->id, 'tahun' => 2025]);

    app(StatusIuranService::class)->perbarui([$a]);

    expect($a->fresh()->status_keanggotaan)->toBe(StatusAnggota::Aktif);
});

it('tidak aktif manual tidak diaktifkan saat orang lain di KK membayar', function () {
    $kepala = Anggota::factory()->create();
    $pindah = Anggota::factory()->tanggungan($kepala)->create(['status_keanggotaan' => StatusAnggota::TidakAktif]);
    Tagihan::create(['anggota_id' => $pindah->id, 'tahun' => 2023]); // lunas di bawah, sebelum pindah
    bayarTagihanUji(Tagihan::first(), tanggal: '2023-06-01');
    $pindah->fresh()->update(['status_keanggotaan' => StatusAnggota::TidakAktif]);

    bayarTagihanUji(Tagihan::create(['anggota_id' => $kepala->id, 'tahun' => 2025]), tanggal: '2026-02-01');

    expect($pindah->fresh()->status_keanggotaan)->toBe(StatusAnggota::TidakAktif);
});
