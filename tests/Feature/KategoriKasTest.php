<?php

use App\Enums\AkunKas;
use App\Enums\Peran;
use App\Filament\Resources\KasTransaksiResource\Pages\CreateKasTransaksi;
use App\Filament\Resources\KasTransaksiResource\Pages\EditKasTransaksi;
use App\Filament\Resources\KasTransaksiResource\Pages\ListKasTransaksi;
use App\Filament\Resources\KasusResource;
use App\Filament\Widgets\SaldoKasWidget;
use App\Models\Anggota;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Kasus;
use App\Models\User;
use App\Services\KasusBiayaService;
use App\Services\LaporanService;
use App\Support\Rupiah;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\PengaturanSeeder;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(fn () => $this->seed([PengaturanSeeder::class, KasKategoriSeeder::class]));

it('biaya_lapangan_kasus_boleh_kategori_bebas_dan_membuatnya_bila_belum_ada', function () {
    $k = Kasus::create(kasusDasarFase3());

    $kas = app(KasusBiayaService::class)->catatBiayaLapangan($k, 'Parkir', 15000, today(), AkunKas::Tunai);

    expect($kas->kategori->nama)->toBe('Parkir')->and($kas->kasus_id)->toBe($k->id);
});

it('biaya_lapangan_menolak_kategori_yang_punya_jalur_sendiri', function (string $nama) {
    $k = Kasus::create(kasusDasarFase3());

    expect(fn () => app(KasusBiayaService::class)->catatBiayaLapangan($k, $nama, 15000, today(), AkunKas::Tunai))
        ->toThrow(InvalidArgumentException::class);
})->with(['Iuran', 'Uang Duka', 'Santunan Tidak Mampu', 'Biaya Pemakaman Non-Anggota', 'Pemindahan Antar Akun']);

it('rekap_biaya_lapangan_menghitung_kategori_bebas', function () {
    $k = Kasus::create(kasusDasarFase3(['tanggal_lapor' => '2026-12-02']));
    app(KasusBiayaService::class)->catatBiayaLapangan($k, 'Parkir', 15000, Carbon::parse('2026-12-03'), AkunKas::Tunai);

    $rekap = app(LaporanService::class)->rekapKasus(Carbon::parse('2026-12-01'), Carbon::parse('2026-12-31'));

    expect($rekap['biaya_lapangan'])->toBe(15000);
});

it('form_kas_bisa_membuat_kategori_baru', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));

    Livewire::test(CreateKasTransaksi::class)
        ->callFormComponentAction('kas_kategori_id', 'createOption', data: ['nama' => 'Parkir'])
        ->assertHasNoFormComponentActionErrors();

    expect(KasKategori::where('nama', 'Parkir')->exists())->toBeTrue();
});

it('uang_duka_dari_form_kas_membayar_kasus_yang_dipilih', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    $k = Kasus::create(kasusDasarFase3([
        'jenis_almarhum' => 'anggota_utama', 'anggota_id' => Anggota::factory()->create()->id, 'uang_duka_nominal' => 1100000,
    ]));
    setujuiBayarKasusUji($k);

    Livewire::test(CreateKasTransaksi::class)
        ->fillForm(['kas_kategori_id' => KasKategori::where('nama', 'Uang Duka')->value('id')])
        ->fillForm(['kasus_id' => $k->id])
        ->assertFormSet(['keluar' => 1100000])
        ->fillForm(['bukti' => buktiUji(), 'akun' => 'bsi', 'tanggal' => today()->toDateString()])
        ->call('create')
        ->assertHasNoFormErrors();

    expect($k->fresh()->uangDukaDibayar())->toBeTrue()
        ->and(KasTransaksi::where('kasus_id', $k->id)->sum('keluar'))->toBe(1100000);
});

it('migrasi_merapikan_hanya_menghapus_kategori_lama_yang_tidak_terpakai', function () {
    KasKategori::create(['nama' => 'Bensin', 'jenis' => 'keluar']);
    $dipakai = KasKategori::create(['nama' => 'Ambulans', 'jenis' => 'keluar']);
    KasTransaksi::create(['tanggal' => today(), 'kas_kategori_id' => $dipakai->id, 'uraian' => 'x', 'masuk' => 0, 'keluar' => 1000, 'akun' => 'tunai']);

    (require database_path('migrations/2026_12_13_000001_rapikan_kas_kategori.php'))->up();

    expect(KasKategori::where('nama', 'Bensin')->exists())->toBeFalse()
        ->and(KasKategori::where('nama', 'Ambulans')->exists())->toBeTrue()
        ->and(KasKategori::where('nama', 'Uang Duka')->exists())->toBeTrue();
});

it('nama_kategori_dicocokkan_tanpa_beda_huruf_besar_dan_spasi', function () {
    $k = Kasus::create(kasusDasarFase3());
    $svc = app(KasusBiayaService::class);

    expect(fn () => $svc->catatBiayaLapangan($k, ' uang duka ', 15000, today(), AkunKas::Tunai))->toThrow(InvalidArgumentException::class);

    $svc->catatBiayaLapangan($k, 'Parkir', 15000, today(), AkunKas::Tunai);
    $kas = $svc->catatBiayaLapangan($k, 'parkir ', 5000, today(), AkunKas::Tunai);
    expect($kas->kategori->nama)->toBe('Parkir')->and(KasKategori::whereRaw('lower(nama) = ?', ['parkir'])->count())->toBe(1);
});

it('form_kas_menolak_kategori_baru_yang_sudah_ada_dalam_ejaan_lain', function (string $nama) {
    test()->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    $jumlah = KasKategori::count();

    Livewire::test(CreateKasTransaksi::class)
        ->callFormComponentAction('kas_kategori_id', 'createOption', data: ['nama' => $nama])
        ->assertHasFormComponentActionErrors(['nama']);

    expect(KasKategori::count())->toBe($jumlah);
})->with(['uang duka', 'Uang Duka ', 'IURAN']);

it('uang_keluar_terkunci_dan_tautan_sukses_ke_kasus_saat_bayar_uang_duka_dari_form_kas', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    $k = Kasus::create(kasusDasarFase3([
        'jenis_almarhum' => 'anggota_utama', 'anggota_id' => Anggota::factory()->create()->id, 'uang_duka_nominal' => 1100000,
    ]));
    setujuiBayarKasusUji($k);

    Livewire::test(CreateKasTransaksi::class)
        ->fillForm(['kas_kategori_id' => KasKategori::where('nama', 'Uang Duka')->value('id')])
        ->fillForm(['kasus_id' => $k->id])
        ->assertFormFieldExists('keluar', fn ($f) => $f->isReadOnly())
        ->fillForm(['bukti' => buktiUji(), 'akun' => 'bsi', 'tanggal' => today()->toDateString()])
        ->call('create')
        ->assertHasNoFormErrors();

    $tautan = collect(session('filament.notifications'))->pluck('actions')->flatten(1)->pluck('url');
    expect($tautan)->toContain(KasusResource::getUrl('view', ['record' => $k]));
});

it('pemindahan_antar_akun_tidak_ditawarkan_di_form_kas', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    KasKategori::firstOrCreate(['nama' => 'Pemindahan Antar Akun']); // dibuat sendiri oleh pemindahan saldo lama bila perlu

    Livewire::test(CreateKasTransaksi::class)
        ->assertFormFieldExists('kas_kategori_id', fn ($f) => ! in_array('Pemindahan Antar Akun', $f->getOptions(), true));
});

it('rupiah_negatif_ditulis_dengan_minus_di_depan', function () {
    expect(Rupiah::format(-1150000))->toBe('-Rp1.150.000')
        ->and(Rupiah::format(15000))->toBe('Rp15.000');
});

it('uang_duka_tidak_ditawarkan_saat_mengubah_baris_kas', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    $t = KasTransaksi::create(['tanggal' => today(), 'kas_kategori_id' => KasKategori::where('nama', 'Lainnya')->value('id'),
        'uraian' => 'x', 'masuk' => 0, 'keluar' => 1000, 'akun' => 'tunai']);

    Livewire::test(EditKasTransaksi::class, ['record' => $t->id])
        ->assertFormFieldExists('kas_kategori_id', fn ($f) => ! in_array('Uang Duka', $f->getOptions(), true));
});

it('saran_kategori_biaya_lapangan_tanpa_kategori_masuk_dan_jalur_khusus', function () {
    KasKategori::create(['nama' => 'Bensin', 'jenis' => 'keluar']);

    $saran = app(KasusBiayaService::class)->saranKategoriLapangan();

    expect($saran)->toContain('Bensin', 'Pengadaan', 'Lainnya')
        ->not->toContain('Infaq', 'Iuran', 'Uang Duka', 'Biaya Pemakaman Non-Anggota');
});

it('daftar_kasus_belum_dibayar_uang_dukanya_sama_dengan_status_kasus', function () {
    $buat = fn () => Kasus::create(kasusDasarFase3(['jenis_almarhum' => 'anggota_utama',
        'anggota_id' => Anggota::factory()->create()->id, 'uang_duka_nominal' => 1100000]));
    $dibayar = $buat();
    $belum = $buat();
    setujuiBayarKasusUji($dibayar);
    app(KasusBiayaService::class)->bayarUangDuka($dibayar, today(), AkunKas::Bsi);

    expect(Kasus::uangDukaBelumDibayar()->pluck('id')->all())->toBe([$belum->id])
        ->and($dibayar->uangDukaDibayar())->toBeTrue()->and($belum->uangDukaDibayar())->toBeFalse();
});

it('akun_lama_tidak_tampil_bila_kosong', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));

    expect(array_keys(app(LaporanService::class)->saldoPerAkun(now())))->toBe(['bsi', 'tunai']);
    Livewire::test(SaldoKasWidget::class)->assertDontSee('LAMA');
    Livewire::test(ListKasTransaksi::class)
        ->assertDontSee('Lama')
        ->assertTableFilterExists('akun', fn ($f) => ! array_key_exists('lama', $f->getOptions()));
});

it('saldo_baris_impor_tanpa_akun_tetap_tampil_terpisah', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    KasTransaksi::factory()->create(['tanggal' => '2023-12-31', 'masuk' => 5000, 'akun' => null, 'uraian' => 'Impor tanpa akun']);

    expect(app(LaporanService::class)->saldoPerAkun(now()))->toHaveKey(LaporanService::AKUN_KOSONG, 5000);
    Livewire::test(SaldoKasWidget::class)->assertSee('BELUM ADA AKUN');
});
