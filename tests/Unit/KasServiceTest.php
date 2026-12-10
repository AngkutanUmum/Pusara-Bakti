<?php

use App\Enums\AkunKas;
use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Filament\Resources\KasTransaksiResource;
use App\Filament\Resources\KasTransaksiResource\Pages\CreateKasTransaksi;
use App\Filament\Resources\KasTransaksiResource\Pages\ListKasTransaksi;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Pembayaran;
use App\Models\SaldoAwal;
use App\Models\User;
use App\Services\KasService;
use Database\Seeders\KasKategoriSeeder;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

function seedSaldoAwal(AkunKas $akun, int $jumlah, string $tanggal = '2023-12-31'): void
{
    SaldoAwal::create(['akun' => $akun, 'tanggal' => $tanggal, 'jumlah' => $jumlah]);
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
        ->and($kas->saldo(AkunKas::Tunai, Carbon::parse('2024-12-31')))->toBe(50)
        ->and($kas->saldo(AkunKas::Lama))->toBe(0);
});

it('baris_soft_delete_tidak_dihitung', function () {
    $baris = KasTransaksi::factory()->create(['masuk' => 500, 'akun' => AkunKas::Bsi]);
    $baris->delete();

    expect(app(KasService::class)->saldo())->toBe(0);
});

it('pindahkanSaldoLama_membagi_205400000_menjadi_160000000_dan_45400000', function () {
    seedSaldoAwal(AkunKas::Lama, 205400000);
    $kas = app(KasService::class);

    $kas->pindahkanSaldoLama(Carbon::parse('2024-01-01'), 160000000, 45400000);

    expect($kas->saldo())->toBe(205400000)
        ->and($kas->saldo(AkunKas::Lama))->toBe(0)
        ->and($kas->saldo(AkunKas::Bsi))->toBe(160000000)
        ->and($kas->saldo(AkunKas::Tunai))->toBe(45400000)
        ->and(KasTransaksi::count())->toBe(3);
});

it('pindahkanSaldoLama_menolak_jumlah_tidak_cocok', function () {
    seedSaldoAwal(AkunKas::Lama, 1000);

    expect(fn () => app(KasService::class)->pindahkanSaldoLama(Carbon::parse('2024-01-01'), 600, 300))
        ->toThrow(InvalidArgumentException::class);
    expect(KasTransaksi::count())->toBe(0);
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

it('baris_kas_dari_pembayaran_tidak_bisa_diubah', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    $baris = KasTransaksi::factory()->create(['masuk' => 10]);
    $turunan = KasTransaksi::factory()->create(['masuk' => 10, 'pembayaran_id' => Pembayaran::factory()->create()->id]);

    expect(KasTransaksiResource::canEdit($baris))->toBeTrue()
        ->and(KasTransaksiResource::canEdit($turunan))->toBeFalse()
        ->and(KasTransaksiResource::canDelete($turunan))->toBeFalse();
    Livewire::test(ListKasTransaksi::class)->assertSuccessful();
});

it('akun_lama_ditolak_untuk_kas_baru_dari_form_dan_koreksi_tetapi_baris_lama_tetap_bisa_dikoreksi', function () {
    $this->seed(KasKategoriSeeder::class);
    nonaktifkanPersetujuanUji(JenisPersetujuan::KoreksiKas);
    $kas = app(KasService::class);
    $admin = User::factory()->create(['peran' => Peran::AdminBendahara]);
    $honor = KasKategori::create(['nama' => 'Honor', 'jenis' => 'keluar'])->id; // kategori buatan pengguna
    $data = ['tanggal' => '2026-12-06', 'kas_kategori_id' => $honor, 'uraian' => 'x', 'masuk' => 0, 'keluar' => 500000];

    expect(fn () => $kas->catat($data + ['akun' => 'lama']))->toThrow(InvalidArgumentException::class)
        ->and(KasTransaksi::count())->toBe(0);

    $baru = $kas->catat($data + ['akun' => AkunKas::Tunai]);
    expect(fn () => $kas->koreksi($baru, ['akun' => 'lama'], $admin))->toThrow(InvalidArgumentException::class)
        ->and($baru->fresh()->akun)->toBe(AkunKas::Tunai);

    $impor = KasTransaksi::factory()->create(['akun' => AkunKas::Lama, 'keluar' => 1000, 'masuk' => 0, 'kas_kategori_id' => $honor]);
    expect($kas->koreksi($impor, ['uraian' => 'dikoreksi', 'akun' => 'lama'], $admin)->uraian)->toBe('dikoreksi');

    $this->actingAs($admin);
    Livewire::test(CreateKasTransaksi::class)->assertFormFieldExists('akun', fn ($f) => ! array_key_exists('lama', $f->getOptions()));
});
