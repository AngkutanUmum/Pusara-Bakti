<?php

use App\Enums\StatusAnggota;
use App\Enums\StatusEkonomi;
use App\Enums\StatusKasus;
use App\Enums\StatusKeluarga;
use App\Models\Anggota;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Kasus;
use App\Models\Keluarga;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\KasusService;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\PengaturanSeeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->seed([PengaturanSeeder::class, KasKategoriSeeder::class]);
});

function dataKasusUji(array $o = []): array
{
    $w = Wilayah::first() ?? Wilayah::factory()->create();

    return $o + [
        'jenis_almarhum' => 'bukan_anggota',
        'nama_almarhum' => 'Almarhum Uji',
        'jenis_kelamin' => 'L',
        'tanggal_meninggal' => '2026-12-01',
        'tanggal_lapor' => '2026-12-01',
        'pelapor_nama' => 'Pelapor',
        'pelapor_kontak' => '0800',
        'wilayah_id' => $w->id,
        'lokasi_wafat' => 'rumah',
        'lokasi_pemandian' => 'rumah_duka',
        'makam_jenis' => 'tpu_rekanan',
        'lokasi_makam' => 'TPU',
    ];
}

function dataKasusAnggotaUji(Anggota $a, array $o = []): array
{
    return dataKasusUji($o + ['nama_almarhum' => null, 'jenis_almarhum' => 'anggota_utama', 'anggota_id' => $a->id, 'wilayah_id' => $a->wilayah_id]);
}

function svcKasus(): KasusService
{
    return app(KasusService::class);
}

it('buat_anggota_utama_menyalin_status_ekonomi_anggota', function () {
    $a = Anggota::factory()->create(['status_ekonomi' => StatusEkonomi::TidakMampu, 'nama' => 'Pak Budi']);

    $k = svcKasus()->buat(dataKasusAnggotaUji($a));

    expect($k->status_ekonomi)->toBe(StatusEkonomi::TidakMampu)
        ->and($k->status)->toBe(StatusKasus::Dilaporkan)
        ->and($k->nama_almarhum)->toBe('Pak Budi')
        ->and($k->nomor)->toBe('KS-2026-001')
        ->and($k->statusLog)->toHaveCount(1)
        ->and($k->statusLog->first()->status)->toBe(StatusKasus::Dilaporkan);
});

it('uang_duka_1100000_di_tpu_rekanan_dan_1500000_di_luar_tpu', function () {
    $a = Anggota::factory()->create();
    $b = Anggota::factory()->create();

    $k1 = svcKasus()->buat(dataKasusAnggotaUji($a, ['makam_jenis' => 'tpu_rekanan']));
    $k2 = svcKasus()->buat(dataKasusAnggotaUji($b, ['makam_jenis' => 'di_luar_tpu']));

    expect($k1->uang_duka_nominal)->toBe(1100000)
        ->and($k2->uang_duka_nominal)->toBe(1500000)
        ->and($k1->biaya_non_anggota_nominal)->toBe(0);
});

it('bukan_anggota_uang_duka_nol_dan_biaya_non_anggota_1500000', function () {
    $k = svcKasus()->buat(dataKasusUji());

    expect($k->uang_duka_nominal)->toBe(0)
        ->and($k->biaya_non_anggota_nominal)->toBe(1500000)
        ->and($k->status_ekonomi)->toBe(StatusEkonomi::Biasa);
});

it('nomor_berurutan_per_tahun', function () {
    $n = fn (string $lapor) => svcKasus()->buat(dataKasusUji(['tanggal_lapor' => $lapor]))->nomor;

    expect($n('2026-12-01'))->toBe('KS-2026-001')
        ->and($n('2026-12-02'))->toBe('KS-2026-002')
        ->and($n('2027-01-02'))->toBe('KS-2027-001');
});

it('menolak_anggota_meninggal', function () {
    $a = Anggota::factory()->create(['status' => StatusAnggota::Meninggal]);

    expect(fn () => svcKasus()->buat(dataKasusAnggotaUji($a)))->toThrow(ValidationException::class);
    expect(Kasus::count())->toBe(0);
});

it('menolak_keluarga_meninggal', function () {
    $a = Anggota::factory()->create();
    $kel = Keluarga::create(['anggota_id' => $a->id, 'nama' => 'Ibu', 'hubungan' => 'istri', 'status' => StatusKeluarga::Meninggal]);

    expect(fn () => svcKasus()->buat(dataKasusUji(['jenis_almarhum' => 'keluarga', 'anggota_id' => $a->id, 'keluarga_id' => $kel->id])))
        ->toThrow(ValidationException::class);
});

it('menolak_kasus_kedua_untuk_almarhum_yang_sama', function () {
    $a = Anggota::factory()->create();
    $k = svcKasus()->buat(dataKasusAnggotaUji($a));

    try {
        svcKasus()->buat(dataKasusAnggotaUji($a));
        $this->fail('Harus ditolak');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('anggota_id')
            ->and($e->errors()['anggota_id'][0])->toContain($k->nomor);
    }
});

it('kasus_almarhum_yang_kasusnya_dihapus_boleh_dibuat_lagi', function () {
    $a = Anggota::factory()->create();
    $k = svcKasus()->buat(dataKasusAnggotaUji($a));
    $k->delete();

    $baru = svcKasus()->buat(dataKasusAnggotaUji($a));

    expect($baru->nomor)->toBe('KS-2026-002');
});

it('menolak_tanggal_meninggal_masa_depan', function () {
    expect(fn () => svcKasus()->buat(dataKasusUji(['tanggal_meninggal' => now()->addDay()->toDateString()])))
        ->toThrow(ValidationException::class);
});

it('menolak_jenis_kelamin_kosong', function () {
    expect(fn () => svcKasus()->buat(dataKasusUji(['jenis_kelamin' => null])))
        ->toThrow(ValidationException::class);
});

it('menolak_keluarga_milik_anggota_lain', function () {
    $a = Anggota::factory()->create();
    $lain = Anggota::factory()->create();
    $kel = Keluarga::create(['anggota_id' => $lain->id, 'nama' => 'Anak', 'hubungan' => 'anak']);

    expect(fn () => svcKasus()->buat(dataKasusUji(['jenis_almarhum' => 'keluarga', 'anggota_id' => $a->id, 'keluarga_id' => $kel->id])))
        ->toThrow(ValidationException::class);
});

it('salinan_status_ekonomi_tidak_berubah_saat_anggota_diubah', function () {
    $a = Anggota::factory()->create(['status_ekonomi' => StatusEkonomi::Biasa]);
    $k = svcKasus()->buat(dataKasusAnggotaUji($a));

    $a->update(['status_ekonomi' => StatusEkonomi::TidakMampu]);

    expect($k->fresh()->status_ekonomi)->toBe(StatusEkonomi::Biasa);
});

it('perbarui_makam_jenis_mengisi_ulang_uang_duka_selama_belum_dibayar', function () {
    $k = svcKasus()->buat(dataKasusAnggotaUji(Anggota::factory()->create()));

    $k = svcKasus()->perbarui($k, ['makam_jenis' => 'di_luar_tpu']);

    expect($k->fresh()->uang_duka_nominal)->toBe(1500000);
});

it('perbarui_makam_jenis_setelah_dibayar_tidak_mengubah_nominal', function () {
    $k = svcKasus()->buat(dataKasusAnggotaUji(Anggota::factory()->create()));
    KasTransaksi::factory()->create([
        'kasus_id' => $k->id,
        'kas_kategori_id' => KasKategori::where('nama', 'Uang Duka')->value('id'),
        'masuk' => 0,
        'keluar' => 1100000,
    ]);
    expect($k->uangDukaDibayar())->toBeTrue();

    $k = svcKasus()->perbarui($k, ['makam_jenis' => 'di_luar_tpu']);

    expect($k->fresh()->uang_duka_nominal)->toBe(1100000)
        ->and($k->fresh()->makam_jenis->value)->toBe('di_luar_tpu');
});

it('perbarui_kasus_ditutup_ditolak', function () {
    $k = svcKasus()->buat(dataKasusUji());
    $k->update(['status' => StatusKasus::Ditutup]);

    expect(fn () => svcKasus()->perbarui($k, ['catatan' => 'x']))->toThrow(LogicException::class);
});

it('ubahStatus_maju_menulis_log', function () {
    $u = User::factory()->create();
    Auth::login($u);
    $k = svcKasus()->buat(dataKasusUji());

    $k = svcKasus()->ubahStatus($k, StatusKasus::Pengurusan, 'mulai');

    $log = $k->statusLog()->latest('id')->first();
    expect($k->status)->toBe(StatusKasus::Pengurusan)
        ->and($k->statusLog)->toHaveCount(2)
        ->and($log->status)->toBe(StatusKasus::Pengurusan)
        ->and($log->user_id)->toBe($u->id)
        ->and($log->catatan)->toBe('mulai');
});

it('ubahStatus_melompat_tahap_diizinkan', function () {
    $k = svcKasus()->buat(dataKasusUji());

    expect(svcKasus()->ubahStatus($k, StatusKasus::Pengiriman)->status)->toBe(StatusKasus::Pengiriman);
});

it('ubahStatus_mundur_ditolak', function () {
    $k = svcKasus()->ubahStatus(svcKasus()->buat(dataKasusUji()), StatusKasus::Pengiriman);

    expect(fn () => svcKasus()->ubahStatus($k, StatusKasus::Pengurusan))->toThrow(LogicException::class)
        ->and(fn () => svcKasus()->ubahStatus($k, StatusKasus::Pengiriman))->toThrow(LogicException::class);
});

it('ubahStatus_ke_ditutup_ditolak', function () {
    $k = svcKasus()->buat(dataKasusUji());

    expect(fn () => svcKasus()->ubahStatus($k, StatusKasus::Ditutup))->toThrow(LogicException::class);
});

it('ubahStatus_dimakamkan_mengisi_waktu_dimakamkan', function () {
    $k = svcKasus()->buat(dataKasusUji());

    $k = svcKasus()->ubahStatus($k, StatusKasus::Dimakamkan);

    expect($k->waktu_dimakamkan)->not->toBeNull();
});

it('buat_keluarga_menyalin_nama_dan_wilayah_dan_uang_duka', function () {
    $a = Anggota::factory()->create();
    $kel = Keluarga::create(['anggota_id' => $a->id, 'nama' => 'Ibu Siti', 'hubungan' => 'istri']);

    $k = svcKasus()->buat(dataKasusUji(['jenis_almarhum' => 'keluarga', 'anggota_id' => $a->id, 'keluarga_id' => $kel->id, 'nama_almarhum' => null]));

    expect($k->nama_almarhum)->toBe('Ibu Siti')
        ->and($k->wilayah_id)->toBe($a->wilayah_id)
        ->and($k->uang_duka_nominal)->toBe(1100000);

    expect(fn () => svcKasus()->buat(dataKasusUji(['jenis_almarhum' => 'keluarga', 'anggota_id' => $a->id, 'keluarga_id' => $kel->id])))
        ->toThrow(ValidationException::class);
});

it('dua_bukan_anggota_boleh', function () {
    svcKasus()->buat(dataKasusUji());

    expect(svcKasus()->buat(dataKasusUji())->nomor)->toBe('KS-2026-002');
});

it('menolak_makam_jenis_dan_jenis_almarhum_tidak_valid', function () {
    expect(fn () => svcKasus()->buat(dataKasusUji(['makam_jenis' => null])))->toThrow(ValidationException::class)
        ->and(fn () => svcKasus()->buat(dataKasusUji(['jenis_almarhum' => 'x'])))->toThrow(ValidationException::class);
});
