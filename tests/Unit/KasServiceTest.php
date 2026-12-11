<?php

use App\Enums\AkunKas;
use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Filament\Resources\KasTransaksiResource;
use App\Filament\Resources\KasTransaksiResource\Pages\CreateKasTransaksi;
use App\Filament\Resources\KasTransaksiResource\Pages\ListKasTransaksi;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\User;
use App\Services\KasService;
use Database\Seeders\KasKategoriSeeder;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

function seedSaldoAwal(AkunKas $akun, int $jumlah, string $tanggal = '2023-12-31'): void
{
    KasTransaksi::factory()->create(['tanggal' => $tanggal, 'masuk' => $jumlah, 'akun' => $akun, 'uraian' => 'Modal awal uji']);
}

it('saldo_menjumlah_saldo_awal_masuk_dan_keluar', function () {
    seedSaldoAwal(AkunKas::Tunai, 1000);
    KasTransaksi::factory()->create(['masuk' => 500, 'akun' => AkunKas::Tunai]);
    KasTransaksi::factory()->create(['keluar' => 200, 'akun' => AkunKas::Tunai]);

    expect(app(KasService::class)->saldo())->toBe(1300);
});

it('saldo_per_akun_terpisah', function () {
    seedSaldoAwal(AkunKas::Bsi, 1000);
    seedSaldoAwal(AkunKas::Tunai, 50);
    KasTransaksi::factory()->create(['masuk' => 500, 'akun' => AkunKas::Bsi]);
    KasTransaksi::factory()->create(['keluar' => 20, 'akun' => AkunKas::Tunai, 'tanggal' => '2025-01-01']);

    $kas = app(KasService::class);
    expect($kas->saldo(AkunKas::Bsi))->toBe(1500)
        ->and($kas->saldo(AkunKas::Tunai))->toBe(30)
        ->and($kas->saldo(AkunKas::Tunai, Carbon::parse('2024-12-31')))->toBe(50);
});

it('baris_soft_delete_tidak_dihitung', function () {
    $baris = KasTransaksi::factory()->create(['masuk' => 500, 'akun' => AkunKas::Bsi]);
    $baris->delete();

    expect(app(KasService::class)->saldo())->toBe(0);
});

it('staff_hanya_bisa_lihat_kas', function () {
    $this->seed(KasKategoriSeeder::class);
    $baris = KasTransaksi::factory()->create(['masuk' => 10]);
    $this->actingAs(User::factory()->create(['peran' => Peran::Staff]));

    $this->get(KasTransaksiResource::getUrl('index'))->assertOk();
    $this->get(KasTransaksiResource::getUrl('create'))->assertForbidden();
    expect(KasTransaksiResource::canEdit($baris))->toBeFalse()
        ->and(KasTransaksiResource::canDelete($baris))->toBeFalse();
});

it('admin_bisa_tambah_kas_dan_validasi_arah', function () {
    $this->seed(KasKategoriSeeder::class);
    $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    $setoran = KasKategori::where('nama', 'Setoran Yayasan')->first();
    $base = ['bukti' => buktiUji(), 'tanggal' => '2024-03-01', 'kas_kategori_id' => $setoran->id, 'uraian' => 'x', 'akun' => 'bsi'];

    Livewire::test(CreateKasTransaksi::class)
        ->fillForm($base + ['masuk' => 100, 'keluar' => 0])->call('create')->assertHasFormErrors(['masuk']);
    Livewire::test(CreateKasTransaksi::class)
        ->fillForm($base + ['masuk' => 100, 'keluar' => 50])->call('create')->assertHasFormErrors();
    Livewire::test(CreateKasTransaksi::class)
        ->fillForm($base + ['masuk' => 0, 'keluar' => 0])->call('create')->assertHasFormErrors();
    expect(KasTransaksi::count())->toBe(0);

    persetujuanDisetujuiUji(JenisPersetujuan::SetoranYayasan, 100);
    Livewire::test(CreateKasTransaksi::class)
        ->fillForm($base + ['masuk' => 0, 'keluar' => 100])->call('create')->assertHasNoFormErrors();
    expect(KasTransaksi::count())->toBe(1);
});

it('baris_kas_dari_pembayaran_tidak_bisa_diubah_tetapi_bisa_dihapus_utuh', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    $baris = KasTransaksi::factory()->create(['masuk' => 10]);
    $turunan = kasIuranUji();

    expect(KasTransaksiResource::canEdit($baris))->toBeTrue()
        ->and(KasTransaksiResource::canEdit($turunan))->toBeFalse()
        ->and(KasTransaksiResource::canDelete($turunan))->toBeTrue();
    Livewire::test(ListKasTransaksi::class)->assertSuccessful();
});
it('akun_wajib_untuk_kas_baru_dan_koreksi_tidak_boleh_mengosongkannya', function () {
    $this->seed(KasKategoriSeeder::class);
    nonaktifkanPersetujuanUji(JenisPersetujuan::KoreksiKas);
    $kas = app(KasService::class);
    $admin = User::factory()->create(['peran' => Peran::AdminBendahara]);
    $honor = KasKategori::create(['nama' => 'Honor', 'jenis' => 'keluar'])->id; // kategori buatan pengguna
    $data = ['tanggal' => '2026-12-06', 'kas_kategori_id' => $honor, 'uraian' => 'x', 'masuk' => 0, 'keluar' => 500000];

    expect(fn () => $kas->catat($data + ['akun' => null]))->toThrow(InvalidArgumentException::class)
        ->and(KasTransaksi::count())->toBe(0);

    $baru = $kas->catat($data + ['akun' => AkunKas::Tunai]);
    expect(fn () => $kas->koreksi($baru, ['akun' => null], $admin))->toThrow(InvalidArgumentException::class)
        ->and($baru->fresh()->akun)->toBe(AkunKas::Tunai);
});
