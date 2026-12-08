<?php

use App\Enums\AkunKas;
use App\Enums\JenisPersetujuan;
use App\Enums\StatusEkonomi;
use App\Models\Anggota;
use App\Models\KasTransaksi;
use App\Models\Kasus;
use App\Services\KasusBiayaService;
use App\Services\KasusService;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\PengaturanSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed([PengaturanSeeder::class, KasKategoriSeeder::class]);
});

function svcBiaya(): KasusBiayaService
{
    return app(KasusBiayaService::class);
}

function kasusBiayaUji(array $o = []): Kasus
{
    return Kasus::create(kasusDasarFase3($o));
}

function kasusAnggotaBiayaUji(StatusEkonomi $se = StatusEkonomi::Biasa, array $o = []): Kasus
{
    $a = Anggota::factory()->create(['status_ekonomi' => $se]);

    return app(KasusService::class)->buat(dataKasusAnggotaBiayaUji($a, $o));
}

function dataKasusAnggotaBiayaUji(Anggota $a, array $o = []): array
{
    $w = $a->wilayah_id;

    return $o + [
        'jenis_almarhum' => 'anggota_utama', 'anggota_id' => $a->id, 'wilayah_id' => $w,
        'jenis_kelamin' => 'L', 'tanggal_meninggal' => '2026-12-01', 'tanggal_lapor' => '2026-12-01',
        'pelapor_nama' => 'P', 'pelapor_kontak' => '0800', 'lokasi_wafat' => 'rumah',
        'lokasi_pemandian' => 'rumah_duka', 'makam_jenis' => 'tpu_rekanan', 'lokasi_makam' => 'TPU',
    ];
}

it('bayarUangDuka_membuat_satu_kas_keluar_kategori_uang_duka_senilai_nominal', function () {
    $k = kasusAnggotaBiayaUji();
    setujuiBayarKasusUji($k);
    $kas = svcBiaya()->bayarUangDuka($k, Carbon::parse('2026-12-02'), AkunKas::Tunai);

    expect($kas->keluar)->toBe(1100000)->and($kas->masuk)->toBe(0)
        ->and($kas->kasus_id)->toBe($k->id)
        ->and($kas->kategori->nama)->toBe('Uang Duka')
        ->and($kas->uraian)->toBe("Uang duka {$k->nama_almarhum} ({$k->nomor})")
        ->and($k->fresh()->uangDukaDibayar())->toBeTrue();
});

it('bayarUangDuka_dua_kali_ditolak_dan_hanya_satu_kas', function () {
    $k = kasusAnggotaBiayaUji();
    setujuiBayarKasusUji($k);
    svcBiaya()->bayarUangDuka($k, today(), AkunKas::Tunai);

    expect(fn () => svcBiaya()->bayarUangDuka($k, today(), AkunKas::Tunai))->toThrow(LogicException::class);
    expect(KasTransaksi::where('kasus_id', $k->id)->count())->toBe(1);
});

it('bayarUangDuka_bukan_anggota_ditolak', function () {
    $k = kasusBiayaUji();
    expect(fn () => svcBiaya()->bayarUangDuka($k, today(), AkunKas::Tunai))->toThrow(ValidationException::class);
});

it('bayarUangDuka_nominal_nol_ditolak', function () {
    $k = kasusBiayaUji(['jenis_almarhum' => 'anggota_utama', 'uang_duka_nominal' => 0]);
    expect(fn () => svcBiaya()->bayarUangDuka($k, today(), AkunKas::Tunai))->toThrow(ValidationException::class);
});

it('bayarSantunan_hanya_untuk_tidak_mampu', function () {
    $k = kasusAnggotaBiayaUji();
    expect(fn () => svcBiaya()->bayarSantunan($k, today(), AkunKas::Tunai))->toThrow(ValidationException::class);
});

it('bayarSantunan_tanpa_nominal_ditolak', function () {
    $k = kasusAnggotaBiayaUji(StatusEkonomi::TidakMampu);
    $k->update(['santunan_nominal' => null]);
    expect(fn () => svcBiaya()->bayarSantunan($k, today(), AkunKas::Tunai))->toThrow(ValidationException::class);
    $k->update(['santunan_nominal' => 0]);
    expect(fn () => svcBiaya()->bayarSantunan($k, today(), AkunKas::Tunai))->toThrow(ValidationException::class);
});

it('bayarSantunan_dua_kali_ditolak', function () {
    $k = kasusAnggotaBiayaUji(StatusEkonomi::TidakMampu);
    $k->update(['santunan_nominal' => 500000]);
    setujuiBayarKasusUji($k);
    $kas = svcBiaya()->bayarSantunan($k, today(), AkunKas::Bsi);

    expect($kas->keluar)->toBe(500000)->and($kas->kategori->nama)->toBe('Santunan Tidak Mampu');
    expect(fn () => svcBiaya()->bayarSantunan($k, today(), AkunKas::Bsi))->toThrow(LogicException::class);
    expect(KasTransaksi::where('kasus_id', $k->id)->count())->toBe(1);
});

it('anggota_tidak_mampu_menghasilkan_dua_kas_uang_duka_dan_santunan', function () {
    $k = kasusAnggotaBiayaUji(StatusEkonomi::TidakMampu);
    $k->update(['santunan_nominal' => 500000]);
    setujuiBayarKasusUji($k);
    svcBiaya()->bayarUangDuka($k, today(), AkunKas::Tunai);
    svcBiaya()->bayarSantunan($k, today(), AkunKas::Tunai);

    expect(KasTransaksi::where('kasus_id', $k->id)->count())->toBe(2);
});

it('anggota_biasa_tidak_bisa_dibayar_santunan', function () {
    $k = kasusAnggotaBiayaUji(StatusEkonomi::Biasa);
    $k->update(['santunan_nominal' => 500000]);
    expect(fn () => svcBiaya()->bayarSantunan($k, today(), AkunKas::Tunai))->toThrow(ValidationException::class);
    expect(KasTransaksi::count())->toBe(0);
});

it('catatBiayaLapangan_menerima_kategori_lapangan', function () {
    $k = kasusBiayaUji();
    // Persetujuan Pengadaan bukan pokok tes ini (lihat PenegakanPersetujuanTest).
    nonaktifkanPersetujuanUji(JenisPersetujuan::Pengadaan);
    foreach (['TPU', 'Ambulans', 'Angkut Peralatan', 'Honor', 'Pengadaan', 'Laundry', 'Bensin', 'Lainnya'] as $kat) {
        $kas = svcBiaya()->catatBiayaLapangan($k, $kat, 10000, today(), AkunKas::Tunai);
        expect($kas->keluar)->toBe(10000)->and($kas->kasus_id)->toBe($k->id)->and($kas->kategori->nama)->toBe($kat);
    }
    $kas = svcBiaya()->catatBiayaLapangan($k, 'TPU', 5000, today(), AkunKas::Tunai, 'Retribusi');
    expect($kas->uraian)->toBe('Retribusi');
    expect(KasTransaksi::first()->uraian)->toBe("TPU — {$k->nama_almarhum} ({$k->nomor})");
});

it('catatBiayaLapangan_menolak_kategori_uang_duka', function () {
    $k = kasusBiayaUji();
    expect(fn () => svcBiaya()->catatBiayaLapangan($k, 'Uang Duka', 10000, today(), AkunKas::Tunai))->toThrow(InvalidArgumentException::class);
    expect(fn () => svcBiaya()->catatBiayaLapangan($k, 'TPU', 0, today(), AkunKas::Tunai))->toThrow(InvalidArgumentException::class);
    expect(KasTransaksi::count())->toBe(0);
});

it('terimaBiayaNonAnggota_boleh_dicicil_sampai_1500000', function () {
    $k = kasusBiayaUji();
    svcBiaya()->terimaBiayaNonAnggota($k, 1000000, today(), AkunKas::Tunai);
    $kas = svcBiaya()->terimaBiayaNonAnggota($k, 500000, today(), AkunKas::Tunai);

    expect($kas->masuk)->toBe(500000)->and($kas->kategori->nama)->toBe('Biaya Pemakaman Non-Anggota')
        ->and($k->fresh()->biayaNonAnggotaTerbayar())->toBe(1500000);
});

it('terimaBiayaNonAnggota_melebihi_tarif_ditolak', function () {
    $k = kasusBiayaUji();
    svcBiaya()->terimaBiayaNonAnggota($k, 1000000, today(), AkunKas::Tunai);
    expect(fn () => svcBiaya()->terimaBiayaNonAnggota($k, 500001, today(), AkunKas::Tunai))->toThrow(ValidationException::class);
    expect(fn () => svcBiaya()->terimaBiayaNonAnggota($k, 0, today(), AkunKas::Tunai))->toThrow(ValidationException::class);
    expect(KasTransaksi::count())->toBe(1);
});

it('terimaBiayaNonAnggota_untuk_anggota_ditolak', function () {
    $k = kasusAnggotaBiayaUji();
    expect(fn () => svcBiaya()->terimaBiayaNonAnggota($k, 100000, today(), AkunKas::Tunai))->toThrow(ValidationException::class);
});

it('ringkasanBiaya_menjumlah_per_kategori', function () {
    $k = kasusBiayaUji();
    svcBiaya()->terimaBiayaNonAnggota($k, 1500000, today(), AkunKas::Tunai);
    svcBiaya()->catatBiayaLapangan($k, 'TPU', 300000, today(), AkunKas::Tunai);
    svcBiaya()->catatBiayaLapangan($k, 'TPU', 100000, today(), AkunKas::Tunai);
    $hapus = svcBiaya()->catatBiayaLapangan($k, 'Bensin', 999, today(), AkunKas::Tunai);
    $hapus->delete();

    expect($k->ringkasanBiaya())->toBe([
        'masuk' => 1500000, 'keluar' => 400000, 'selisih' => 1100000,
        'per_kategori' => ['Biaya Pemakaman Non-Anggota' => 1500000, 'TPU' => 400000],
    ]);
});

it('perubahan_status_ekonomi_anggota_setelah_kasus_tidak_mengubah_kelayakan_santunan', function () {
    $a = Anggota::factory()->create(['status_ekonomi' => StatusEkonomi::TidakMampu]);
    $k = app(KasusService::class)->buat(dataKasusAnggotaBiayaUji($a));
    $k->update(['santunan_nominal' => 500000]);
    $a->update(['status_ekonomi' => StatusEkonomi::Biasa]);
    setujuiBayarKasusUji($k);

    expect(svcBiaya()->bayarSantunan($k->fresh(), today(), AkunKas::Tunai)->keluar)->toBe(500000);
});
