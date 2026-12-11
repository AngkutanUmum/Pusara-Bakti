<?php

use App\Enums\Peran;
use App\Enums\StatusAnggota;
use App\Filament\Resources\PembayaranResource\Pages\CreatePembayaran;
use App\Filament\Resources\TagihanResource\Pages\ListTagihan;
use App\Models\Anggota;
use App\Models\KasTransaksi;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use App\Models\User;
use App\Services\TagihanService;
use Database\Seeders\TarifIuranSeeder;
use Livewire\Livewire;

beforeEach(fn () => $this->seed(TarifIuranSeeder::class));

it('buatUntukTahun_melewati_anggota_tidak_aktif_meninggal_dan_tanggungan', function () {
    $aktif = Anggota::factory()->create(['tahun_gabung' => 2017]);
    $tanpaTahun = Anggota::factory()->create(['tahun_gabung' => null]);
    Anggota::factory()->create(['tahun_gabung' => 2030]);
    Anggota::factory()->create(['status_keanggotaan' => StatusAnggota::TidakAktif, 'tahun_gabung' => 2017]);
    Anggota::factory()->create(['tanggal_meninggal' => '2024-05-01', 'tahun_gabung' => 2017]);
    Anggota::factory()->tanggungan($aktif)->create(['tahun_gabung' => 2017]); // tahap 1: hanya kepala KK ditagih

    $dibuat = (new TagihanService)->buatUntukTahun(2025);

    expect($dibuat)->toBe(2)->and(Tagihan::count())->toBe(2);
    expect(Tagihan::where('anggota_id', $aktif->id)->first()->jumlah)->toBe(125000);
    expect(Tagihan::where('anggota_id', $tanpaTahun->id)->exists())->toBeTrue();
});

it('buatUntukTahun_dua_kali_tidak_membuat_ganda', function () {
    Anggota::factory()->count(3)->create(['tahun_gabung' => 2018]);

    expect((new TagihanService)->buatUntukTahun(2025))->toBe(3);
    expect((new TagihanService)->buatUntukTahun(2025))->toBe(0);
    expect(Tagihan::count())->toBe(3);
});

it('buatUntukTahun_mencakup_semua_anggota_lebih_dari_1000', function () {
    Anggota::factory()->count(1005)->create(['tahun_gabung' => 2018]);

    expect((new TagihanService)->buatUntukTahun(2025))->toBe(1005);
    expect(Tagihan::count())->toBe(1005);
});

it('buatUntukTahun_tanpa_tarif_melempar_error_dan_tidak_membuat_tagihan', function () {
    Anggota::factory()->create();

    expect(fn () => (new TagihanService)->buatUntukTahun(2099))->toThrow(RuntimeException::class);
    expect(Tagihan::count())->toBe(0);
});

it('form_pembayaran_mengisi_pecahan_dan_membuat_kas', function () {
    $user = User::factory()->create(['peran' => Peran::Staff]);
    test()->actingAs($user);
    $tagihan = Tagihan::factory()->create(['tahun' => 2019, 'jumlah' => 125000]);

    Livewire::test(CreatePembayaran::class)
        ->fillForm(['bukti' => buktiUji(), 'tagihan_id' => $tagihan->id])
        ->set('data.jumlah_input', 150000)
        ->assertFormSet(['iuran' => 115000, 'infaq_yayasan' => 6000, 'infaq_pb' => 29000])
        ->fillForm(['tanggal' => '2024-03-01', 'akun' => 'bsi'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Pembayaran::count())->toBe(1);
    expect(KasTransaksi::first()->masuk)->toBe(150000);
});

it('hanya_bisaUbah_melihat_aksi_buat_tagihan', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::Pimpinan]));
    Livewire::test(ListTagihan::class)
        ->assertActionHidden('buatTagihan');

    test()->actingAs(User::factory()->create(['peran' => Peran::Staff]));
    Anggota::factory()->create(['tahun_gabung' => 2017]);
    Livewire::test(ListTagihan::class)
        ->assertActionVisible('buatTagihan')
        ->callAction('buatTagihan', ['tahun' => 2025]);
    expect(Tagihan::count())->toBe(1);
});

it('filter_lunas_dan_belum_lunas_di_daftar_tagihan', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::Pimpinan]));
    $lunas = Tagihan::factory()->create();
    $belum = Tagihan::factory()->create();
    Pembayaran::factory()->create(['tagihan_id' => $lunas->id]);

    Livewire::test(ListTagihan::class)
        ->filterTable('lunas')
        ->assertCanSeeTableRecords([$lunas])->assertCanNotSeeTableRecords([$belum])
        ->resetTableFilters()
        ->filterTable('belum_lunas')
        ->assertCanSeeTableRecords([$belum])->assertCanNotSeeTableRecords([$lunas]);
});
