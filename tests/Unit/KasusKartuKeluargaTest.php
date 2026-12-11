<?php

use App\Models\Anggota;
use App\Models\Kasus;
use App\Models\Tagihan;
use App\Services\KasusService;
use Database\Seeders\PengaturanSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => $this->seed(PengaturanSeeder::class));

function dataKasusKk(Anggota $a, string $jenis): array
{
    return [
        'almarhum_id' => $a->id, 'jenis_kelamin' => 'L',
        'tanggal_meninggal' => '2026-12-01', 'tanggal_lapor' => '2026-12-01',
        'pelapor_nama' => 'Pelapor', 'pelapor_kontak' => '0800',
        'lokasi_wafat' => 'rumah', 'lokasi_pemandian' => 'rumah_duka', 'makam_jenis' => 'tpu_rekanan', 'lokasi_makam' => 'TPU',
    ];
}

/** Kasus siap ditutup: langsung berstatus dimakamkan, tanpa item. */
function kasusSiapTutup(Anggota $a, string $jenis): Kasus
{
    $k = app(KasusService::class)->buat(dataKasusKk($a, $jenis));
    $k->update(['status' => 'dimakamkan']);

    return $k;
}

it('kasus tanggungan menyalin alamat kepala dan menolak kasus kedua', function () {
    $kepala = Anggota::factory()->create(['alamat' => 'Jl. Mawar', 'kawasan' => 'Duta Indah', 'rw' => 15, 'rt' => 3]);
    $istri = Anggota::factory()->tanggungan($kepala)->create();

    $k = app(KasusService::class)->buat(dataKasusKk($istri, 'keluarga'));

    expect($k->almarhum_id)->toBe($istri->id)
        ->and([$k->alamat, $k->kawasan, $k->rw, $k->rt])->toBe(['Jl. Mawar', 'Duta Indah', 15, 3])
        ->and($k->nama_almarhum)->toBe($istri->nama);

    expect(fn () => app(KasusService::class)->buat(dataKasusKk($istri, 'keluarga')))->toThrow(ValidationException::class); // duplikat
});

it('kepala wafat dengan istri hidup: penerus wajib, kepala_id pindah, tunggakan tetap milik KK', function () {
    $kepala = Anggota::factory()->create();
    $istri = Anggota::factory()->tanggungan($kepala)->create();
    $t = Tagihan::create(['anggota_id' => $kepala->id, 'tahun' => 2025]);
    $k = kasusSiapTutup($kepala, 'anggota_utama');

    expect(fn () => app(KasusService::class)->tutup($k))
        ->toThrow(ValidationException::class, 'Pilih penerus KK');

    app(KasusService::class)->tutup($k, penerus: $istri);

    expect($kepala->fresh()->tanggal_meninggal->toDateString())->toBe('2026-12-01')
        ->and($kepala->kartuKeluarga->fresh()->kepala_id)->toBe($istri->id)
        ->and($istri->fresh()->hubungan)->toBe('kepala')
        ->and($istri->fresh()->labelWilayah())->toBe($kepala->labelWilayah())
        ->and($t->fresh()->kartu_keluarga_id)->toBe($istri->kartu_keluarga_id)->and($t->fresh()->lunas())->toBeFalse();
});

it('penerus harus anggota hidup dari KK yang sama', function () {
    $kepala = Anggota::factory()->create();
    Anggota::factory()->tanggungan($kepala)->create();
    $orangLain = Anggota::factory()->create();
    $k = kasusSiapTutup($kepala, 'anggota_utama');

    expect(fn () => app(KasusService::class)->tutup($k, penerus: $orangLain))
        ->toThrow(ValidationException::class, 'Penerus harus anggota keluarga almarhum');
});

it('tanggungan wafat: tanggal_meninggal terisi dan KK tidak berubah', function () {
    $kepala = Anggota::factory()->create();
    $anak = Anggota::factory()->tanggungan($kepala, 'anak')->create();
    $k = kasusSiapTutup($anak, 'keluarga');

    app(KasusService::class)->tutup($k);

    expect($anak->fresh()->meninggal())->toBeTrue()
        ->and($kepala->kartuKeluarga->fresh()->kepala_id)->toBe($kepala->id);
});
