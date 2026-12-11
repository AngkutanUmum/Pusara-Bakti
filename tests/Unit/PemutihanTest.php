<?php

use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Enums\StatusKasus;
use App\Enums\StatusPersetujuan;
use App\Filament\Resources\PersetujuanResource;
use App\Models\Anggota;
use App\Models\Kasus;
use App\Models\Tagihan;
use App\Models\User;
use App\Services\KasusService;
use App\Services\PersetujuanService;
use Illuminate\Validation\ValidationException;

function kasusPemutihanUji(Anggota $a, string $ekonomi = 'tidak_mampu'): Kasus
{
    return Kasus::create(kasusDasarFase3(['almarhum_id' => $a->id, 'nama_almarhum' => $a->nama, 'status_ekonomi' => $ekonomi,
        'uang_duka_nominal' => 1100000, 'biaya_non_anggota_nominal' => 0]));
}

beforeEach(function () {
    $this->staff = User::factory()->create(['peran' => Peran::Staff]);
    $this->pimpinan = User::factory()->create(['peran' => Peran::Pimpinan]);
    $this->a = Anggota::factory()->create();
    $this->t1 = Tagihan::create(['anggota_id' => $this->a->id, 'tahun' => 2024]);
    $this->t2 = Tagihan::create(['anggota_id' => $this->a->id, 'tahun' => 2025]);
    $this->lunas = Tagihan::create(['anggota_id' => $this->a->id, 'tahun' => 2023]);
    bayarTagihanUji($this->lunas);
    bayarTagihanUji($this->t2, 25000);
});

it('ajukan pemutihan senilai sisa tunggakan almarhum dengan subjek anggota almarhum', function () {
    $p = app(KasusService::class)->ajukanPemutihan(kasusPemutihanUji($this->a), $this->staff);

    expect($p->jenis)->toBe(JenisPersetujuan::Pemutihan)
        ->and($p->status)->toBe(StatusPersetujuan::Menunggu)
        ->and($p->jumlah)->toBe(225000)
        ->and($p->subjek_type)->toBe($this->a->getMorphClass())
        ->and($p->subjek_id)->toBe($this->a->id);

    expect(fn () => app(KasusService::class)->ajukanPemutihan(kasusPemutihanUji($this->a), $this->staff))
        ->toThrow(ValidationException::class, 'sudah diajukan');
});

it('disetujui pimpinan langsung memutihkan sisa tagihan almarhum dan persetujuan terpakai', function () {
    $k = kasusPemutihanUji($this->a);
    $p = app(KasusService::class)->ajukanPemutihan($k, $this->staff);

    app(PersetujuanService::class)->setujui($p, $this->pimpinan);

    expect($p->fresh()->status)->toBe(StatusPersetujuan::Terpakai)
        ->and($this->t1->fresh()->diputihkan_persetujuan_id)->toBe($p->id)
        ->and($this->t2->fresh()->diputihkan_persetujuan_id)->toBe($p->id)
        ->and($this->t2->fresh()->terbayar())->toBe(25000)
        ->and($this->lunas->fresh()->diputihkan_pada)->toBeNull()
        ->and(app(KasusService::class)->tunggakan($k)['tagihan'])->toBeEmpty();
});

it('hanya untuk almarhum anggota berstatus tidak mampu yang masih menunggak', function () {
    expect(fn () => app(KasusService::class)->ajukanPemutihan(kasusPemutihanUji($this->a, 'biasa'), $this->staff))
        ->toThrow(ValidationException::class, 'tidak mampu');

    $bukan = Kasus::create(kasusDasarFase3(['status_ekonomi' => 'tidak_mampu']));
    expect(fn () => app(KasusService::class)->ajukanPemutihan($bukan, $this->staff))->toThrow(ValidationException::class);

    $tanpa = Anggota::factory()->create();
    expect(fn () => app(KasusService::class)->ajukanPemutihan(kasusPemutihanUji($tanpa), $this->staff))
        ->toThrow(ValidationException::class, 'tidak punya tunggakan');
});

it('kasus bisa ditutup tanpa menunggu keputusan pemutihan, dan waktu status dibaca dari log', function () {
    $k = kasusPemutihanUji($this->a);
    app(KasusService::class)->ajukanPemutihan($k, $this->staff);
    $k->update(['status' => 'dimakamkan']);
    $k->statusLog()->create(['status' => StatusKasus::Dimakamkan, 'waktu' => '2026-12-02 10:00:00']);

    app(KasusService::class)->tutup($k);

    expect($k->fresh()->status)->toBe(StatusKasus::Ditutup)
        ->and($k->fresh()->waktuStatus(StatusKasus::Dimakamkan)->toDateTimeString())->toBe('2026-12-02 10:00:00')
        ->and($k->fresh()->waktuStatus(StatusKasus::Ditutup))->not->toBeNull()
        ->and($this->a->fresh()->meninggal())->toBeTrue();
});

it('kartu pimpinan menampilkan pengajuan pemutihan dengan judul dan subjek anggota', function () {
    $p = app(KasusService::class)->ajukanPemutihan(kasusPemutihanUji($this->a), $this->staff);
    $this->actingAs($this->pimpinan);

    expect(PersetujuanResource::judulKartu($p->fresh()))->toBe('Pemutihan tunggakan iuran almarhum '.$this->a->nama)
        ->and(PersetujuanResource::subjekLabel($p->fresh()))->toBe('Anggota: '.$this->a->nama);
    $this->get('/admin/persetujuan')->assertOk()->assertSee('Pemutihan tunggakan iuran almarhum');
});
