<?php

use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Filament\Resources\KasTransaksiResource\Pages\CreateKasTransaksi;
use App\Filament\Resources\KasTransaksiResource\Pages\ListKasTransaksi;
use App\Filament\Resources\KasusResource\Pages\ViewKasus;
use App\Filament\Resources\KasusResource\RelationManagers\BiayaRelationManager;
use App\Filament\Resources\PersetujuanResource\Pages\ListPersetujuan;
use App\Filament\Resources\TagihanResource\Pages\ListTagihan;
use App\Models\Anggota;
use App\Models\Bahan;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Tagihan;
use App\Models\User;
use App\Services\KasusService;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\PengaturanSeeder;
use Database\Seeders\TarifIuranSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('local', ['serve' => true]);
    $this->seed([KasKategoriSeeder::class, PengaturanSeeder::class, TarifIuranSeeder::class]);
    $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
});

function buktiKasDisimpan(KasTransaksi $kas): void
{
    expect($kas->bukti)->toStartWith('bukti-kas/');
    Storage::disk('local')->assertExists($kas->bukti);
}

it('uang masuk dari form kas wajib bukti dan buktinya tersimpan di baris kas', function () {
    $isi = ['tanggal' => '2026-12-02', 'kas_kategori_id' => KasKategori::where('nama', 'Infaq')->value('id'),
        'uraian' => 'Infaq jamaah', 'akun' => 'tunai', 'masuk' => 50000, 'keluar' => 0];

    Livewire::test(CreateKasTransaksi::class)->fillForm($isi)->call('create')->assertHasFormErrors(['bukti' => 'required']);
    expect(KasTransaksi::count())->toBe(0);

    Livewire::test(CreateKasTransaksi::class)->fillForm($isi + ['bukti' => buktiUji()])->call('create')->assertHasNoFormErrors();
    buktiKasDisimpan(KasTransaksi::sole());
});

it('bukti boleh gambar atau pdf, berkas lain ditolak', function () {
    $isi = ['tanggal' => '2026-12-02', 'kas_kategori_id' => KasKategori::where('nama', 'Infaq')->value('id'),
        'uraian' => 'Infaq', 'akun' => 'bsi', 'masuk' => 10000, 'keluar' => 0];

    Livewire::test(CreateKasTransaksi::class)
        ->fillForm($isi + ['bukti' => UploadedFile::fake()->create('nota.txt', 10, 'text/plain')])->call('create')
        ->assertHasFormErrors(['bukti']);
    Livewire::test(CreateKasTransaksi::class)
        ->fillForm($isi + ['bukti' => UploadedFile::fake()->create('transfer.pdf', 50, 'application/pdf')])->call('create')
        ->assertHasNoFormErrors();
    buktiKasDisimpan(KasTransaksi::sole());
});

it('pembayaran iuran wajib bukti dan buktinya ada di baris kas iuran', function () {
    $a = Anggota::factory()->create();
    Tagihan::factory()->create(['anggota_id' => $a->id, 'tahun' => 2025]);
    $isi = ['kartu_keluarga_id' => $a->kartu_keluarga_id, 'jumlah' => 125000, 'tanggal' => '2025-03-01', 'akun' => 'tunai'];

    Livewire::test(ListTagihan::class)->callAction('catatPembayaran', $isi)->assertHasActionErrors(['bukti' => 'required']);
    Livewire::test(ListTagihan::class)->callAction('catatPembayaran', $isi + ['bukti' => buktiUji()])->assertHasNoActionErrors();
    buktiKasDisimpan(KasTransaksi::sole());
});
it('biaya di halaman kasus wajib bukti', function () {
    $a = Anggota::factory()->create(['tahun_gabung' => 2010]);
    $k = app(KasusService::class)->buat([
        'almarhum_id' => $a->id,
        'jenis_kelamin' => 'L', 'tanggal_meninggal' => '2026-12-01', 'tanggal_lapor' => '2026-12-01',
        'pelapor_nama' => 'P', 'pelapor_kontak' => '0800', 'lokasi_wafat' => 'rumah',
        'lokasi_pemandian' => 'rumah_duka', 'makam_jenis' => 'tpu_rekanan', 'lokasi_makam' => 'TPU',
    ]);
    $this->actingAs(User::factory()->create(['peran' => Peran::Staff]));
    $rm = fn () => Livewire::test(BiayaRelationManager::class, ['ownerRecord' => $k, 'pageClass' => ViewKasus::class]);
    $isi = ['kategori' => 'Ambulans', 'jumlah' => 250000, 'tanggal' => '2026-12-02', 'akun' => 'tunai'];

    $rm()->callTableAction('biayaLapangan', data: $isi)->assertHasTableActionErrors(['bukti' => 'required']);
    expect(KasTransaksi::count())->toBe(0);
    $rm()->callTableAction('biayaLapangan', data: $isi + ['bukti' => buktiUji()])->assertHasNoTableActionErrors();
    buktiKasDisimpan(KasTransaksi::sole());
});

it('belanja pengadaan dan perbaikan wajib bukti di baris kasnya', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
    $b = Bahan::create(['nama' => 'Kain kafan', 'satuan' => 'meter']);
    $p = persetujuanDisetujuiUji(JenisPersetujuan::Pengadaan, 400000, $b);
    $p->update(['jumlah_barang' => 5]);
    $isi = ['nominal' => 400000, 'tanggal' => '2026-12-02', 'akun' => 'bsi'];
    $list = fn () => Livewire::test(ListPersetujuan::class);

    $list()->callTableAction('catatBelanja', $p, $isi)->assertHasTableActionErrors(['bukti' => 'required']);
    $list()->callTableAction('catatBelanja', $p, $isi + ['bukti' => buktiUji()])->assertHasNoTableActionErrors();
    buktiKasDisimpan(KasTransaksi::sole());
});

it('daftar kas menautkan bukti, baris tanpa bukti tidak', function () {
    Storage::disk('local')->put('bukti-kas/nota.jpg', 'x');
    $dengan = KasTransaksi::factory()->create(['bukti' => 'bukti-kas/nota.jpg']);
    $tanpa = KasTransaksi::factory()->create(['bukti' => null]);

    Livewire::test(ListKasTransaksi::class)
        ->assertTableColumnExists('bukti')
        ->assertTableColumnFormattedStateSet('bukti', 'Lihat bukti', $dengan)
        ->assertTableColumnStateNotSet('bukti', 'Lihat bukti', $tanpa);
});
