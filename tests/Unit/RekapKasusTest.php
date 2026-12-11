<?php

use App\Enums\AkunKas;
use App\Enums\Peran;
use App\Filament\Pages\RekapKasus;
use App\Models\Anggota;
use App\Models\KasTransaksi;
use App\Models\Kasus;
use App\Models\User;
use App\Services\KasusBiayaService;
use App\Services\LaporanService;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\PengaturanSeeder;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([PengaturanSeeder::class, KasKategoriSeeder::class]);
    KasTransaksi::factory()->create(['tanggal' => '2026-01-01', 'masuk' => 50000000, 'akun' => AkunKas::Bsi, 'uraian' => 'Modal awal uji']);
});

function rekapDesember(): array
{
    return app(LaporanService::class)->rekapKasus(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'));
}

function kasusRekapUji(array $o = []): Kasus
{
    return Kasus::create(kasusDasarFase3($o));
}

it('rekap_menghitung_kasus_per_jenis_almarhum', function () {
    $a = Anggota::factory()->create();
    kasusRekapUji(['jenis_almarhum' => 'anggota_utama', 'anggota_id' => $a->id]);
    kasusRekapUji(['jenis_almarhum' => 'anggota_utama', 'anggota_id' => Anggota::factory()->create()->id]);
    kasusRekapUji(['jenis_almarhum' => 'bukan_anggota']);
    kasusRekapUji(['tanggal_lapor' => '2026-11-30']); // di luar periode
    kasusRekapUji()->delete(); // terhapus-lunak tidak dihitung

    expect(rekapDesember()['jumlah_per_jenis'])->toBe(['anggota_utama' => 2, 'keluarga' => 0, 'bukan_anggota' => 1]);
});

it('rekap_menjumlah_uang_duka_santunan_biaya_lapangan_dan_penerimaan', function () {
    $svc = app(KasusBiayaService::class);
    $a = Anggota::factory()->create();
    $k = kasusRekapUji(['jenis_almarhum' => 'anggota_utama', 'anggota_id' => $a->id, 'uang_duka_nominal' => 1100000, 'status_ekonomi' => 'tidak_mampu', 'santunan_nominal' => 500000]);
    setujuiBayarKasusUji($k);
    $svc->bayarUangDuka($k, Carbon::parse('2026-12-02'), AkunKas::Bsi);
    $svc->bayarSantunan($k, Carbon::parse('2026-12-02'), AkunKas::Bsi);
    $svc->catatBiayaLapangan($k, 'TPU', 200000, Carbon::parse('2026-12-03'), AkunKas::Tunai);
    $svc->catatBiayaLapangan($k, 'Bensin', 50000, Carbon::parse('2026-12-03'), AkunKas::Tunai);
    $svc->catatBiayaLapangan($k, 'TPU', 999, Carbon::parse('2026-11-30'), AkunKas::Tunai); // di luar periode

    $b = kasusRekapUji(['jenis_almarhum' => 'bukan_anggota']);
    $svc->terimaBiayaNonAnggota($b, 1500000, Carbon::parse('2026-12-04'), AkunKas::Bsi);

    // kas terhapus-lunak dan kasus terhapus-lunak tidak dihitung
    $k2 = kasusRekapUji(['jenis_almarhum' => 'anggota_utama', 'anggota_id' => Anggota::factory()->create()->id, 'uang_duka_nominal' => 1100000]);
    setujuiBayarKasusUji($k2);
    $svc->bayarUangDuka($k2, Carbon::parse('2026-12-05'), AkunKas::Bsi);
    $k2->kasTransaksi()->first()->delete();
    $k3 = kasusRekapUji(['jenis_almarhum' => 'anggota_utama', 'anggota_id' => Anggota::factory()->create()->id, 'uang_duka_nominal' => 1100000]);
    setujuiBayarKasusUji($k3);
    $svc->bayarUangDuka($k3, Carbon::parse('2026-12-05'), AkunKas::Bsi);
    $k3->delete();

    expect(rekapDesember())->toMatchArray([
        'uang_duka' => 1100000,
        'santunan' => 500000,
        'biaya_lapangan' => 250000,
        'penerimaan_non_anggota' => 1500000,
    ]);
});

it('rekap_per_wilayah', function () {
    kasusRekapUji(['kawasan' => 'Duta Indah', 'rw' => 15, 'rt' => 1]);
    kasusRekapUji(['kawasan' => 'Duta Indah', 'rw' => 15, 'rt' => 1]);
    kasusRekapUji(['kawasan' => 'Sigma', 'rw' => null, 'rt' => null]);
    kasusRekapUji(['kawasan' => null, 'rw' => null, 'rt' => null]);

    expect(rekapDesember()['per_wilayah'])->toBe(['Duta Indah RW 15 RT 1' => 2, 'Sigma' => 1, 'Tanpa wilayah' => 1]);
});

it('rekap_periode_kosong_menghasilkan_nol_tanpa_error', function () {
    expect(rekapDesember())->toBe([
        'jumlah_per_jenis' => ['anggota_utama' => 0, 'keluarga' => 0, 'bukan_anggota' => 0],
        'per_wilayah' => [],
        'uang_duka' => 0,
        'santunan' => 0,
        'biaya_lapangan' => 0,
        'penerimaan_non_anggota' => 0,
    ]);
});

it('staff_tidak_bisa_membuka_halaman', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::Staff]));
    expect(RekapKasus::canAccess())->toBeFalse();
    $this->actingAs(User::factory()->create(['peran' => Peran::Pimpinan]));
    expect(RekapKasus::canAccess())->toBeTrue();
    Livewire::test(RekapKasus::class)->assertSee('Rekap Kasus');
    $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    expect(RekapKasus::canAccess())->toBeTrue();
    $this->actingAs(User::factory()->create(['peran' => Peran::Staff]));
    $this->get('/laporan/kasus/excel?dari=2026-12-01&sampai=2026-12-31')->assertForbidden();
});

it('ekspor_excel_dan_pdf_untuk_pimpinan', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::Pimpinan]));
    $this->get('/laporan/kasus/excel?dari=2026-12-01&sampai=2026-12-31')->assertOk();
    $this->get('/laporan/kasus/pdf?dari=2026-12-01&sampai=2026-12-31')->assertOk();
});
