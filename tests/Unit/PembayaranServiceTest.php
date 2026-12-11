<?php

use App\Enums\AkunKas;
use App\Enums\JenisPersetujuan;
use App\Exceptions\PersetujuanDiperlukanException;
use App\Models\Anggota;
use App\Models\KasTransaksi;
use App\Models\Tagihan;
use App\Models\TarifIuran;
use App\Services\PembayaranService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    foreach ([2024, 2025] as $th) {
        TarifIuran::updateOrCreate(['tahun' => $th], ['nominal' => 125000, 'infaq_yayasan' => 6000]);
    }
    $this->kepala = Anggota::factory()->create();
    $this->istri = Anggota::factory()->tanggungan($this->kepala)->create();
    $this->kk = $this->kepala->kartuKeluarga;
    // Dibuat acak urutannya: alokasi harus mengurutkan sendiri.
    $this->t = [];
    foreach ([[2025, 'istri'], [2024, 'istri'], [2025, 'kepala'], [2024, 'kepala']] as [$th, $siapa]) {
        $this->t["{$siapa}{$th}"] = Tagihan::create(['anggota_id' => $this->{$siapa}->id, 'tahun' => $th]);
    }
});

function bayarUji(int $jumlah, ...$opsi): string
{
    return app(PembayaranService::class)->bayar(test()->kk, Carbon::parse('2026-03-01'), $jumlah, AkunKas::Bsi, ...$opsi);
}

it('melunasi tahun tertua dulu, kepala dulu, dan bagian yayasan dulu dalam satu tagihan', function () {
    $kode = bayarUji(300000);

    expect($kode)->toBe('P-0001')
        ->and($this->t['kepala2024']->fresh()->lunas())->toBeTrue()
        ->and($this->t['istri2024']->fresh()->lunas())->toBeTrue()
        ->and($this->t['kepala2025']->fresh()->terbayar())->toBe(50000)
        ->and($this->t['istri2025']->fresh()->terbayar())->toBe(0);

    $baris = KasTransaksi::where('kode_pembayaran', $kode)->orderBy('id')->get();
    expect($baris)->toHaveCount(3)
        ->and($baris->pluck('tagihan_id')->all())->toBe([$this->t['kepala2024']->id, $this->t['istri2024']->id, $this->t['kepala2025']->id])
        ->and($baris->map(fn ($b) => [$b->infaq_yayasan, $b->infaq_pb, $b->masuk])->all())
        ->toBe([[6000, 119000, 125000], [6000, 119000, 125000], [6000, 44000, 50000]])
        ->and($baris->pluck('anggota_id')->unique()->all())->toBe([$this->kepala->id])
        ->and($baris->first()->kategori->nama)->toBe('Iuran');

    // Pembayaran berikutnya melanjutkan sisa: yayasan tagihan itu sudah lunas, jadi semuanya bagian PB.
    $kode2 = bayarUji(10000);
    expect($kode2)->toBe('P-0002')
        ->and(KasTransaksi::where('kode_pembayaran', $kode2)->sole()->only(['infaq_yayasan', 'infaq_pb']))->toBe(['infaq_yayasan' => 0, 'infaq_pb' => 10000]);
});

it('kelebihan bayar menjadi satu baris Infaq berkode sama tanpa tagihan', function () {
    $kode = bayarUji(520000);

    $infaq = KasTransaksi::where('kode_pembayaran', $kode)->whereNull('tagihan_id')->sole();
    expect($infaq->masuk)->toBe(20000)->and($infaq->kategori->nama)->toBe('Infaq')
        ->and(Tagihan::all()->every->lunas())->toBeTrue();
});

it('tagihan yang dipilih (impor) dibayar langsung, bukan yang tertua', function () {
    bayarUji(125000, tagihan: collect([$this->t['istri2025']]));

    expect($this->t['istri2025']->fresh()->lunas())->toBeTrue()
        ->and($this->t['kepala2024']->fresh()->terbayar())->toBe(0);
});

it('tagihan diputihkan dilewati dan jumlah tidak positif ditolak', function () {
    $this->t['kepala2024']->update(['diputihkan_pada' => now()]);
    bayarUji(125000);

    expect($this->t['kepala2024']->kas()->count())->toBe(0)->and($this->t['istri2024']->fresh()->lunas())->toBeTrue();
    expect(fn () => bayarUji(0))->toThrow(ValidationException::class);
});

it('hapus pembayaran menghapus semua baris berkode sama dengan satu persetujuan koreksi kas', function () {
    $kode = bayarUji(300000);
    $pertama = KasTransaksi::where('kode_pembayaran', $kode)->orderBy('id')->first();

    expect(fn () => app(PembayaranService::class)->hapus($kode))->toThrow(PersetujuanDiperlukanException::class);

    $p = persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 300000, $pertama, 'hapus');
    app(PembayaranService::class)->hapus($kode, $p->id);

    expect(KasTransaksi::where('kode_pembayaran', $kode)->count())->toBe(0)
        ->and($this->t['kepala2024']->fresh()->terbayar())->toBe(0);
});
