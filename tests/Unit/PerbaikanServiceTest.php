<?php

use App\Enums\AkunKas;
use App\Enums\JenisPersetujuan;
use App\Enums\StatusPerbaikan;
use App\Models\Aset;
use App\Models\KasTransaksi;
use App\Models\Perbaikan;
use App\Services\KasService;
use App\Services\PerbaikanService;
use Database\Seeders\KasKategoriSeeder;
use Illuminate\Validation\ValidationException;

beforeEach(fn () => $this->seed(KasKategoriSeeder::class));

function buatPerbaikan(array $o = [], array $aset = []): Perbaikan
{
    $a = Aset::create($aset + ['nama' => 'Tenda', 'jumlah' => 5, 'jumlah_rusak' => 2]);

    return Perbaikan::create($o + ['aset_id' => $a->id, 'tanggal' => '2026-12-01', 'uraian' => 'Ganti rangka',
        'jumlah_unit' => 1, 'biaya' => 150000, 'status' => StatusPerbaikan::Dikerjakan]);
}

it('selesai_dengan_catat_kas_membuat_satu_kas_keluar_kategori_perbaikan_senilai_biaya', function () {
    $p = buatPerbaikan();
    persetujuanDisetujuiUji(JenisPersetujuan::Perbaikan, 150000, $p);

    $p = app(PerbaikanService::class)->ubahStatus($p, StatusPerbaikan::Selesai, AkunKas::Bsi, true);

    $kas = KasTransaksi::sole();
    expect($kas->keluar)->toBe(150000)
        ->and($kas->kategori->nama)->toBe('Perbaikan')
        ->and($kas->akun)->toBe(AkunKas::Bsi)
        ->and($kas->uraian)->toBe('Perbaikan Tenda: Ganti rangka')
        ->and($kas->tanggal->toDateString())->toBe('2026-12-01')
        ->and($p->kas_transaksi_id)->toBe($kas->id)
        ->and($p->status)->toBe(StatusPerbaikan::Selesai)
        ->and($p->aset->fresh()->jumlah_rusak)->toBe(1);
});

it('selesai_dua_kali_tidak_menggandakan_kas', function () {
    $p = buatPerbaikan();
    persetujuanDisetujuiUji(JenisPersetujuan::Perbaikan, 150000, $p);
    $svc = app(PerbaikanService::class);

    $svc->ubahStatus($p, StatusPerbaikan::Selesai, AkunKas::Tunai, true);
    $svc->ubahStatus($p->fresh(), StatusPerbaikan::Selesai, AkunKas::Tunai, true);

    expect(KasTransaksi::count())->toBe(1)
        ->and($p->aset->fresh()->jumlah_rusak)->toBe(1);
});

it('selesai_tanpa_catat_kas_tidak_membuat_kas', function () {
    $p = buatPerbaikan();

    $p = app(PerbaikanService::class)->ubahStatus($p, StatusPerbaikan::Selesai);

    expect(KasTransaksi::count())->toBe(0)->and($p->kas_transaksi_id)->toBeNull();
});

it('catat_kas_tanpa_akun_ditolak', function () {
    $p = buatPerbaikan();

    expect(fn () => app(PerbaikanService::class)->ubahStatus($p, StatusPerbaikan::Selesai, null, true))
        ->toThrow(InvalidArgumentException::class);
    expect($p->fresh()->status)->toBe(StatusPerbaikan::Dikerjakan)
        ->and($p->aset->fresh()->jumlah_rusak)->toBe(2);
});

it('edit_biaya_setelah_kas_ditolak', function () {
    $p = buatPerbaikan();
    persetujuanDisetujuiUji(JenisPersetujuan::Perbaikan, 150000, $p);
    $p = app(PerbaikanService::class)->ubahStatus($p, StatusPerbaikan::Selesai, AkunKas::Bsi, true);

    expect(fn () => $p->update(['biaya' => 999]))->toThrow(LogicException::class);
    expect($p->fresh()->biaya)->toBe(150000);
});

it('selesai_mengurangi_jumlah_rusak_minimal_nol', function () {
    $p = buatPerbaikan(['jumlah_unit' => 3]);

    app(PerbaikanService::class)->ubahStatus($p, StatusPerbaikan::Selesai);

    expect($p->aset->fresh()->jumlah_rusak)->toBe(0);
});

it('keluar_dari_selesai_ditolak', function () {
    $p = app(PerbaikanService::class)->ubahStatus(buatPerbaikan(), StatusPerbaikan::Selesai);

    app(PerbaikanService::class)->ubahStatus($p, StatusPerbaikan::Dikerjakan);
})->throws(LogicException::class);

it('hapus_perbaikan_mengembalikan_saldo_kas', function () {
    $p = buatPerbaikan();
    persetujuanDisetujuiUji(JenisPersetujuan::Perbaikan, 150000, $p);
    $p = app(PerbaikanService::class)->ubahStatus($p, StatusPerbaikan::Selesai, AkunKas::Bsi, true);
    expect(app(KasService::class)->saldo())->toBe(-150000);
    persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 150000, $p->kasTransaksi, 'hapus');

    app(PerbaikanService::class)->hapus($p);

    expect(app(KasService::class)->saldo())->toBe(0)
        ->and(Perbaikan::count())->toBe(0)
        ->and(Perbaikan::withTrashed()->count())->toBe(1)
        ->and(KasTransaksi::count())->toBe(0)
        ->and(KasTransaksi::withTrashed()->count())->toBe(1);
});

it('ambulans_tidak_bisa_diperbaiki', function () {
    buatPerbaikan([], ['nama' => 'Ambulans', 'jumlah' => 1, 'jumlah_rusak' => 0, 'lacak_kondisi' => false]);
})->throws(ValidationException::class);
