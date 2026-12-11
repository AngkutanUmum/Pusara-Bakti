<?php

use App\Enums\Peran;
use App\Enums\StatusAnggota;
use App\Filament\Resources\TagihanResource\Pages\ListTagihan;
use App\Models\Anggota;
use App\Models\KasTransaksi;
use App\Models\Tagihan;
use App\Models\User;
use App\Services\TagihanService;
use Database\Seeders\TarifIuranSeeder;
use Livewire\Livewire;

beforeEach(fn () => $this->seed(TarifIuranSeeder::class));

it('buatUntukTahun_menagih_setiap_orang_hidup_dan_aktif_termasuk_tanggungan', function () {
    $aktif = Anggota::factory()->create(['tahun_gabung' => 2017]);
    $istri = Anggota::factory()->tanggungan($aktif)->create(['tahun_gabung' => 2017]);
    $anak = Anggota::factory()->tanggungan($aktif, 'anak')->create(['tahun_gabung' => null]);
    Anggota::factory()->tanggungan($aktif, 'anak')->create(['tanggal_meninggal' => '2024-05-01']);
    Anggota::factory()->create(['tahun_gabung' => 2030]);
    Anggota::factory()->create(['status_keanggotaan' => StatusAnggota::TidakAktif, 'tahun_gabung' => 2017]);

    $dibuat = (new TagihanService)->buatUntukTahun(2025);

    expect($dibuat)->toBe(3)
        ->and(Tagihan::pluck('anggota_id')->sort()->values()->all())->toBe([$aktif->id, $istri->id, $anak->id])
        ->and(Tagihan::pluck('kartu_keluarga_id')->unique()->all())->toBe([$aktif->kartu_keluarga_id])
        ->and(Tagihan::first()->nominal())->toBe(125000);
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
    bayarTagihanUji($lunas);

    Livewire::test(ListTagihan::class)
        ->filterTable('lunas')
        ->assertCanSeeTableRecords([$lunas])->assertCanNotSeeTableRecords([$belum])
        ->resetTableFilters()
        ->filterTable('belum_lunas')
        ->assertCanSeeTableRecords([$belum])->assertCanNotSeeTableRecords([$lunas]);
});

it('catat_pembayaran_per_kk_dari_daftar_tagihan_membuat_baris_kas_berkode', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::Staff]));
    $kepala = Anggota::factory()->create(['nama' => 'Pak Budi']);
    $t = Tagihan::create(['anggota_id' => $kepala->id, 'tahun' => 2024]);

    Livewire::test(ListTagihan::class)
        ->callAction('catatPembayaran', [
            'kartu_keluarga_id' => $kepala->kartu_keluarga_id, 'jumlah' => '125.000', 'tanggal' => '2024-03-01',
            'akun' => 'bsi', 'bukti' => buktiUji(),
        ])
        ->assertHasNoActionErrors()
        ->assertNotified();

    expect($t->fresh()->lunas())->toBeTrue()
        ->and(KasTransaksi::where('tagihan_id', $t->id)->sole()->kode_pembayaran)->toBe('P-0001');

    test()->actingAs(User::factory()->create(['peran' => Peran::Pimpinan]));
    Livewire::test(ListTagihan::class)->assertActionHidden('catatPembayaran');
});
