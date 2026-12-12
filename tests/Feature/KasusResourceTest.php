<?php

use App\Enums\Peran;
use App\Enums\StatusEkonomi;
use App\Enums\StatusKasus;
use App\Filament\Resources\KasusResource\Pages\CreateKasus;
use App\Filament\Resources\KasusResource\Pages\EditKasus;
use App\Filament\Resources\KasusResource\Pages\ListKasus;
use App\Filament\Resources\KasusResource\Pages\ViewKasus;
use App\Filament\Resources\KasusResource\Widgets\StatusStepper;
use App\Models\Anggota;
use App\Models\Aset;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Kasus;
use App\Models\KasusItem;
use App\Models\User;
use App\Services\KasusService;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\PengaturanSeeder;
use Filament\Forms\Components\Field;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([PengaturanSeeder::class, KasKategoriSeeder::class]);
});

function masukKasusSebagai(Peran $peran): User
{
    $u = User::factory()->create(['peran' => $peran]);
    test()->actingAs($u);

    return $u;
}

function dataFormKasusUi(array $o = []): array
{
    return $o + [
        'jenis_almarhum' => 'bukan_anggota', // pilihan bantu form, tidak disimpan
        'nama_almarhum' => 'Almarhum Form',
        'alamat' => 'Jl. Mawar 1',
        'jenis_kelamin' => 'L',
        'tanggal_meninggal' => '2026-12-01',
        'tanggal_lapor' => '2026-12-01',
        'pelapor_nama' => 'Pelapor',
        'pelapor_kontak' => '0800',
        'lokasi_wafat' => 'rumah',
        'lokasi_pemandian' => 'rumah_duka',
        'makam_jenis' => 'tpu_rekanan',
        'lokasi_makam' => 'TPU Jati',
    ];
}

function kasusUi(array $o = [], ?Anggota $a = null): Kasus
{
    $d = $a
        ? dataFormKasusUi($o + ['jenis_almarhum' => 'anggota', 'almarhum_id' => $a->id, 'nama_almarhum' => null])
        : dataFormKasusUi($o);

    return app(KasusService::class)->buat($d);
}

it('staff_bisa_membuat_kasus_dan_nomor_terisi', function () {
    masukKasusSebagai(Peran::Staff);

    Livewire::test(CreateKasus::class)
        ->fillForm(dataFormKasusUi())->call('create')
        ->assertHasNoFormErrors();

    $k = Kasus::first();
    expect($k->nomor)->toBe('KS-2026-001')->and($k->status)->toBe(StatusKasus::Dilaporkan);
});

it('pimpinan_tidak_bisa_membuat', function () {
    masukKasusSebagai(Peran::Pimpinan);

    Livewire::test(CreateKasus::class)->assertForbidden();
});

it('staff_tidak_bisa_menghapus_kasus', function () {
    masukKasusSebagai(Peran::Staff);
    $k = kasusUi();

    Livewire::test(ListKasus::class)->assertTableActionHidden('delete', $k);
    expect(User::factory()->make(['peran' => Peran::Staff])->can('delete', $k))->toBeFalse();
});

it('aksi_lanjut_memindahkan_status_dan_menulis_log', function () {
    masukKasusSebagai(Peran::Staff);
    $k = kasusUi();

    Livewire::test(ViewKasus::class, ['record' => $k->getKey()])
        ->assertActionVisible('lanjut')
        ->callAction('lanjut', ['catatan' => 'Sedang diurus'])
        ->assertHasNoActionErrors();

    $k->refresh();
    expect($k->status)->toBe(StatusKasus::Pengurusan)
        ->and($k->statusLog()->count())->toBe(2)
        ->and($k->statusLog()->latest('id')->first()->catatan)->toBe('Sedang diurus');
});

it('aksi_lanjut_tidak_ada_di_dimakamkan_dan_ditutup', function () {
    masukKasusSebagai(Peran::Staff);
    $k = kasusUi();
    app(KasusService::class)->ubahStatus($k, StatusKasus::Dimakamkan);

    Livewire::test(ViewKasus::class, ['record' => $k->getKey()])->assertActionHidden('lanjut');

    $k->forceFill(['status' => StatusKasus::Ditutup])->save();
    Livewire::test(ViewKasus::class, ['record' => $k->getKey()])->assertActionHidden('lanjut');
});

it('pimpinan_tidak_melihat_aksi_lanjut', function () {
    masukKasusSebagai(Peran::Pimpinan);
    $k = kasusUi();

    Livewire::test(ViewKasus::class, ['record' => $k->getKey()])->assertActionHidden('lanjut');
});

it('staff_tidak_bisa_mengubah_salinan_status_ekonomi_admin_bisa', function () {
    masukKasusSebagai(Peran::Staff);
    $k = kasusUi();

    Livewire::test(ViewKasus::class, ['record' => $k->getKey()])->assertActionHidden('koreksiStatusEkonomi');
    Livewire::test(EditKasus::class, ['record' => $k->getKey()])->assertFormFieldDoesNotExist('status_ekonomi');

    masukKasusSebagai(Peran::AdminBendahara);
    Livewire::test(ViewKasus::class, ['record' => $k->getKey()])
        ->assertActionVisible('koreksiStatusEkonomi')
        ->callAction('koreksiStatusEkonomi', ['status_ekonomi' => 'tidak_mampu'])
        ->assertHasNoActionErrors();

    expect($k->fresh()->status_ekonomi)->toBe(StatusEkonomi::TidakMampu);
});

it('filter_uang_duka_belum_dibayar', function () {
    masukKasusSebagai(Peran::Staff);
    $belum = kasusUi([], Anggota::factory()->create());
    $sudah = kasusUi([], Anggota::factory()->create());
    $bukan = kasusUi();
    KasTransaksi_uangDuka($sudah);

    Livewire::test(ListKasus::class)
        ->filterTable('uang_duka_belum_dibayar', true)
        ->assertCanSeeTableRecords([$belum])
        ->assertCanNotSeeTableRecords([$sudah, $bukan]);
});

function KasTransaksi_uangDuka(Kasus $k): void
{
    KasTransaksi::create([
        'tanggal' => '2026-12-02',
        'kas_kategori_id' => KasKategori::where('nama', 'Uang Duka')->value('id'),
        'uraian' => 'Uang duka',
        'masuk' => 0,
        'keluar' => 1100000,
        'akun' => 'tunai',
        'kasus_id' => $k->id,
    ]);
}

it('filter_tidak_mampu', function () {
    masukKasusSebagai(Peran::Staff);
    $mampu = kasusUi([], Anggota::factory()->create());
    $tm = kasusUi([], Anggota::factory()->create(['status_ekonomi' => StatusEkonomi::TidakMampu]));

    Livewire::test(ListKasus::class)
        ->filterTable('tidak_mampu', true)
        ->assertCanSeeTableRecords([$tm])
        ->assertCanNotSeeTableRecords([$mampu]);
});

it('bukan_anggota_form_menampilkan_alamat_dan_kontak_pelapor', function () {
    masukKasusSebagai(Peran::Staff);

    Livewire::test(CreateKasus::class)
        ->fillForm(['jenis_almarhum' => 'bukan_anggota'])
        ->assertFormFieldExists('alamat', fn (Field $f) => $f->isVisible())
        ->assertFormFieldExists('pelapor_kontak', fn (Field $f) => $f->isVisible())
        ->assertFormFieldExists('nama_almarhum', fn (Field $f) => $f->isVisible())
        ->assertFormFieldExists('almarhum_id', fn (Field $f) => ! $f->isVisible())
        ->fillForm(['jenis_almarhum' => 'anggota'])
        ->assertFormFieldExists('almarhum_id', fn (Field $f) => $f->isVisible())
        ->assertFormFieldExists('alamat', fn (Field $f) => ! $f->isVisible())
        ->assertFormFieldExists('kawasan', fn (Field $f) => ! $f->isVisible())
        ->assertFormFieldExists('pelapor_kontak', fn (Field $f) => $f->isVisible())
        ->fillForm(['jenis_almarhum' => 'anggota'])
        ->assertFormFieldExists('almarhum_id', fn (Field $f) => $f->isVisible());
});

it('form_menolak_kasus_kedua_untuk_almarhum_yang_sama_dengan_pesan_jelas', function () {
    masukKasusSebagai(Peran::Staff);
    $a = Anggota::factory()->create();
    $pertama = kasusUi([], $a);

    Livewire::test(CreateKasus::class)
        ->fillForm(dataFormKasusUi(['jenis_almarhum' => 'anggota', 'almarhum_id' => $a->id, 'nama_almarhum' => null]))
        ->call('create')
        ->assertHasFormErrors(['almarhum_id' => "Almarhum ini sudah punya kasus {$pertama->nomor}."]);

    expect(Kasus::count())->toBe(1);
});

it('stepper_dan_riwayat_tampil_di_halaman_kasus', function () {
    masukKasusSebagai(Peran::Staff);
    $k = kasusUi();

    Livewire::test(ViewKasus::class, ['record' => $k->getKey()])->assertSuccessful();
    Livewire::test(StatusStepper::class, ['record' => $k])
        ->assertSee('Dilaporkan')->assertSee('Dimakamkan');
});

it('staff_bisa_mengubah_asesmen_lewat_halaman_ubah', function () {
    masukKasusSebagai(Peran::Staff);
    $k = kasusUi([], Anggota::factory()->create());

    Livewire::test(EditKasus::class, ['record' => $k->getKey()])
        ->fillForm(['lokasi_makam' => 'TPU Baru', 'makam_jenis' => 'di_luar_tpu'])->call('save')
        ->assertHasNoFormErrors();

    expect($k->fresh()->lokasi_makam)->toBe('TPU Baru')->and($k->fresh()->uang_duka_nominal)->toBe(1500000);
});

it('admin_menghapus_kasus_baru_lewat_halaman_dan_daftar', function () {
    masukKasusSebagai(Peran::AdminBendahara);
    $k = kasusUi();
    $k2 = kasusUi(['nama_almarhum' => 'Dua']);

    Livewire::test(ListKasus::class)->callTableAction('delete', $k)->assertHasNoTableActionErrors();
    expect(Kasus::find($k->id))->toBeNull();

    Livewire::test(ViewKasus::class, ['record' => $k2->getKey()])->callAction('delete');
    expect(Kasus::find($k2->id))->toBeNull();
});

it('hapus_ditolak_untuk_kasus_berangkat_dan_kasus_dengan_kas', function () {
    masukKasusSebagai(Peran::AdminBendahara);
    $berangkat = kasusUi();
    $aset = Aset::create(['nama' => 'Keranda', 'jumlah' => 3]);
    KasusItem::create(['kasus_id' => $berangkat->id, 'aset_id' => $aset->id, 'sumber' => 'gudang', 'jumlah' => 1]);
    app(KasusService::class)->ubahStatus($berangkat, StatusKasus::Pengiriman);
    $berkas = kasusUi([], Anggota::factory()->create());
    KasTransaksi_uangDuka($berkas);

    Livewire::test(ListKasus::class)->callTableAction('delete', $berangkat);
    Livewire::test(ListKasus::class)->callTableAction('delete', $berkas);

    expect(Kasus::find($berangkat->id))->not->toBeNull()->and(Kasus::find($berkas->id))->not->toBeNull();
    expect(fn () => app(KasusService::class)->hapus($berkas))->toThrow(ValidationException::class);
});

it('stepper_di_halaman_view_menandai_status_sekarang_dan_ikut_maju', function () {
    masukKasusSebagai(Peran::Staff);
    $k = kasusUi();
    app(KasusService::class)->ubahStatus($k, StatusKasus::Pengurusan);

    $page = Livewire::test(ViewKasus::class, ['record' => $k->getKey()]);
    $page->assertSeeLivewire(StatusStepper::class);

    $stepper = Livewire::test(StatusStepper::class, ['record' => $k->fresh()]);
    $data = fn ($c) => (function () {
        return $this->getViewData();
    })->call($c->instance())['langkah'];
    expect(collect($data($stepper))->firstWhere('sekarang', true)['label'])->toBe('Pengurusan');

    app(KasusService::class)->ubahStatus($k, StatusKasus::Pengiriman);
    $stepper->dispatch('kasus-diubah');
    expect(collect($data($stepper))->firstWhere('sekarang', true)['label'])->toBe('Pengiriman');
});

it('pencarian_almarhum_memuat_semua_anggota_hidup', function () {
    masukKasusSebagai(Peran::Staff);
    $kepala = Anggota::factory()->create(['nama' => 'Budi Kepala']);
    Anggota::factory()->tanggungan($kepala)->create(['nama' => 'Budi Istri']);
    Anggota::factory()->create(['nama' => 'Budi Wafat', 'tanggal_meninggal' => '2025-01-01']);

    $label = fn ($lw) => collect($lw->instance()->getFormSelectSearchResults('data.almarhum_id', 'Budi'))->pluck('label')->all();

    // Kepala dan anggota keluarga sama-sama bisa dipilih; yang sudah meninggal tidak.
    $lw = Livewire::test(CreateKasus::class)->fillForm(['jenis_almarhum' => 'anggota']);
    expect($label($lw))->toBe(['Budi Istri — KK Budi Kepala', 'Budi Kepala — Duta Indah RW 15 RT 1']);
});
