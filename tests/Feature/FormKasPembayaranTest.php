<?php

use App\Enums\AkunKas;
use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Filament\Resources\KasTransaksiResource\Pages\CreateKasTransaksi;
use App\Filament\Resources\KasTransaksiResource\Pages\EditKasTransaksi;
use App\Filament\Resources\PembayaranResource\Pages\CreatePembayaran;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use App\Models\User;
use App\Services\KasService;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\TarifIuranSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([KasKategoriSeeder::class, TarifIuranSeeder::class]);
    KasKategori::create(['nama' => 'Honor', 'jenis' => 'keluar']); // kategori buatan pengguna (tidak lagi bawaan seeder)
});

function adminKas(): void
{
    test()->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
}

// Fase 4c Tugas 5: titik ribuan kini dikenali (dibuang sebelum validasi), jadi "150.000" tersimpan 150000, bukan 150.
it('nominal_kas_dengan_titik_ribuan_tersimpan_utuh_bukan_sebagai_desimal', function (string $arah) {
    adminKas();
    $kategori = KasKategori::where('nama', $arah === 'masuk' ? 'Infaq' : 'Honor')->first();
    $nol = $arah === 'masuk' ? 'keluar' : 'masuk';

    Livewire::test(CreateKasTransaksi::class)
        ->fillForm(['bukti' => buktiUji(), 'tanggal' => '2024-03-01', 'kas_kategori_id' => $kategori->id, 'uraian' => 'x', 'akun' => 'bsi',
            $arah => '150.000', $nol => 0])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(KasTransaksi::sole()->{$arah})->toBe(150000);
})->with(['masuk', 'keluar']);

it('nominal_pembayaran_dengan_titik_ribuan_dipecah_dan_tersimpan_utuh', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::Staff]));
    $tagihan = Tagihan::factory()->create(['tahun' => 2019, 'jumlah' => 125000]);

    Livewire::test(CreatePembayaran::class)
        ->fillForm(['bukti' => buktiUji(), 'tagihan_id' => $tagihan->id])
        ->set('data.jumlah_input', '125.000')
        ->assertFormSet(['iuran' => 115000, 'infaq_yayasan' => 6000, 'infaq_pb' => 4000])
        ->fillForm(['tanggal' => '2024-03-01', 'akun' => 'bsi'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Pembayaran::sole()->iuran)->toBe(115000);
});

it('nominal_pembayaran_dengan_koma_ditolak', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::Staff]));
    $tagihan = Tagihan::factory()->create(['tahun' => 2019, 'jumlah' => 125000]);

    Livewire::test(CreatePembayaran::class)
        ->fillForm(['bukti' => buktiUji(), 'tagihan_id' => $tagihan->id, 'iuran' => '115,000', 'infaq_yayasan' => 6000, 'infaq_pb' => 4000, 'tanggal' => '2024-03-01', 'akun' => 'bsi'])
        ->call('create')
        ->assertHasFormErrors(['iuran']);

    expect(Pembayaran::count())->toBe(0);
});

it('pembayaran_dengan_total_komponen_nol_ditolak', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::Staff]));
    $tagihan = Tagihan::factory()->create(['tahun' => 2019, 'jumlah' => 125000]);

    Livewire::test(CreatePembayaran::class)
        ->fillForm(['bukti' => buktiUji(), 'tagihan_id' => $tagihan->id, 'iuran' => 0, 'infaq_yayasan' => 0, 'infaq_pb' => 0, 'tanggal' => '2024-03-01', 'akun' => 'bsi'])
        ->call('create')
        ->assertHasFormErrors(['iuran']);

    expect(Pembayaran::count())->toBe(0);
});

it('kas_manual_tidak_boleh_berkategori_iuran', function () {
    $iuran = KasKategori::where('nama', 'Iuran')->first();
    $kas = app(KasService::class);

    expect($kas->validasi(100, 0, $iuran))->toContain('menu Pembayaran')
        ->and($kas->validasi(100, 0, $iuran, pembayaranId: 7))->toBeNull()
        ->and(fn () => $kas->catat(['tanggal' => '2024-03-01', 'kas_kategori_id' => $iuran->id, 'uraian' => 'x',
            'masuk' => 100, 'keluar' => 0, 'akun' => AkunKas::Bsi]))->toThrow(InvalidArgumentException::class);

    adminKas();
    Livewire::test(CreateKasTransaksi::class)
        ->assertFormFieldExists('kas_kategori_id', fn ($f) => ! in_array('Iuran', $f->getOptions(), true))
        ->fillForm(['bukti' => buktiUji(), 'tanggal' => '2024-03-01', 'kas_kategori_id' => $iuran->id, 'uraian' => 'x', 'akun' => 'bsi', 'masuk' => 100, 'keluar' => 0])
        ->call('create')
        ->assertHasFormErrors();

    expect(KasTransaksi::count())->toBe(0);
});

it('baris_iuran_hasil_impor_masih_bisa_diubah', function () {
    adminKas();
    $iuran = KasKategori::where('nama', 'Iuran')->first();
    $baris = KasTransaksi::create(['tanggal' => '2019-02-01', 'kas_kategori_id' => $iuran->id, 'uraian' => 'Terima Iuran RT 1',
        'masuk' => 875000, 'keluar' => 0, 'akun' => AkunKas::Lama, 'sumber' => '2019!8']);
    persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 875000, $baris, 'ubah');

    Livewire::test(EditKasTransaksi::class, ['record' => $baris->id])
        ->assertFormFieldExists('kas_kategori_id', fn ($f) => in_array('Iuran', $f->getOptions(), true))
        ->fillForm(['tanggal' => '2019-02-03'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($baris->fresh()->tanggal->toDateString())->toBe('2019-02-03');
});
