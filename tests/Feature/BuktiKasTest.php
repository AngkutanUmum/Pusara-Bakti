<?php

use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Enums\StatusPerbaikan;
use App\Filament\Resources\BahanResource\Pages\ListBahan;
use App\Filament\Resources\KasTransaksiResource\Pages\CreateKasTransaksi;
use App\Filament\Resources\KasTransaksiResource\Pages\ListKasTransaksi;
use App\Filament\Resources\KasusResource\Pages\ViewKasus;
use App\Filament\Resources\KasusResource\RelationManagers\BiayaRelationManager;
use App\Filament\Resources\PembayaranResource\Pages\CreatePembayaran;
use App\Filament\Resources\PerbaikanResource\Pages\ListPerbaikan;
use App\Models\Anggota;
use App\Models\Aset;
use App\Models\Bahan;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Perbaikan;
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
    $t = Tagihan::factory()->create(['tahun' => 2025, 'jumlah' => 125000]);
    $isi = ['tagihan_id' => $t->id, 'iuran' => 115000, 'infaq_yayasan' => 6000, 'infaq_pb' => 4000, 'tanggal' => '2025-03-01', 'akun' => 'tunai'];

    Livewire::test(CreatePembayaran::class)->fillForm($isi)->call('create')->assertHasFormErrors(['bukti' => 'required']);
    Livewire::test(CreatePembayaran::class)->fillForm($isi + ['bukti' => buktiUji()])->call('create')->assertHasNoFormErrors();
    buktiKasDisimpan(KasTransaksi::sole());
});

it('biaya di halaman kasus wajib bukti', function () {
    $a = Anggota::factory()->create(['tahun_gabung' => 2010]);
    $k = app(KasusService::class)->buat([
        'jenis_almarhum' => 'anggota_utama', 'anggota_id' => $a->id, 'wilayah_id' => $a->wilayah_id,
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

it('stok masuk yang dicatat ke kas wajib bukti, tanpa kas tidak', function () {
    nonaktifkanPersetujuanUji(JenisPersetujuan::Pengadaan);
    $b = Bahan::create(['nama' => 'Kain kafan', 'satuan' => 'meter']);
    $dasar = ['jumlah' => 5, 'tanggal' => '2026-12-02'];

    Livewire::test(ListBahan::class)->callTableAction('masuk', $b, $dasar + ['harga_total' => 400000, 'catat_kas' => true, 'akun' => 'bsi'])
        ->assertHasTableActionErrors(['bukti' => 'required']);
    Livewire::test(ListBahan::class)->callTableAction('masuk', $b, $dasar + ['harga_total' => 400000, 'catat_kas' => true, 'akun' => 'bsi', 'bukti' => buktiUji()])
        ->assertHasNoTableActionErrors();
    buktiKasDisimpan(KasTransaksi::sole());

    Livewire::test(ListBahan::class)->callTableAction('masuk', $b, $dasar + ['catat_kas' => false])->assertHasNoTableActionErrors();
    expect(KasTransaksi::count())->toBe(1);
});

it('perbaikan selesai yang dicatat ke kas wajib bukti', function () {
    nonaktifkanPersetujuanUji(JenisPersetujuan::Perbaikan);
    $aset = Aset::create(['nama' => 'Tandu', 'jumlah' => 2, 'jumlah_rusak' => 1]);
    $p = Perbaikan::create(['aset_id' => $aset->id, 'tanggal' => '2026-12-01', 'uraian' => 'Ganti roda', 'jumlah_unit' => 1, 'biaya' => 150000, 'status' => StatusPerbaikan::Direncanakan]);

    Livewire::test(ListPerbaikan::class)->callTableAction('selesaikan', $p, ['catat_kas' => true, 'akun' => 'tunai'])
        ->assertHasTableActionErrors(['bukti' => 'required']);
    Livewire::test(ListPerbaikan::class)->callTableAction('selesaikan', $p, ['catat_kas' => true, 'akun' => 'tunai', 'bukti' => buktiUji()])
        ->assertHasNoTableActionErrors();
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
