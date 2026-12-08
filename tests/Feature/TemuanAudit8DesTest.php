<?php

use App\Enums\AkunKas;
use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Exceptions\PersetujuanDiperlukanException;
use App\Filament\Concerns\TawarkanPersetujuan;
use App\Filament\Resources\KasTransaksiResource\Pages\CreateKasTransaksi;
use App\Filament\Resources\KasTransaksiResource\Pages\ListKasTransaksi;
use App\Filament\Resources\PembayaranResource\Pages\ListPembayaran;
use App\Filament\Resources\PersetujuanResource;
use App\Livewire\AjukanPersetujuan;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Persetujuan;
use App\Models\Tagihan;
use App\Models\User;
use App\Services\KasService;
use App\Services\PembayaranService;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\TarifIuranSeeder;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([KasKategoriSeeder::class, TarifIuranSeeder::class]);
    $this->admin = User::factory()->create(['peran' => Peran::AdminBendahara]);
    $this->actingAs($this->admin);
});

function kasUji8(int $keluar = 200000): KasTransaksi
{
    return KasTransaksi::create(['tanggal' => '2026-12-01', 'kas_kategori_id' => KasKategori::where('nama', 'Lainnya')->value('id'),
        'uraian' => 'Beli ATK', 'masuk' => 0, 'keluar' => $keluar, 'akun' => AkunKas::Tunai]);
}

// Temuan 1: foto dari HP dikecilkan di peramban sebelum diunggah.
it('bukti diperkecil di peramban sebelum diunggah', function () {
    Livewire::test(CreateKasTransaksi::class)->assertFormFieldExists('bukti', fn ($f) => $f->getImageResizeTargetWidth() === '1600'
        && $f->getImageResizeTargetHeight() === '1600' && $f->getImageResizeMode() === 'contain'
        && $f->getMaxSize() === 10240); // batas diperiksa pada foto asli sebelum diperkecil
});

// Temuan 2: berkas bukti ikut dicadangkan.
it('cadangan memuat folder bukti kas', function () {
    expect(config('backup.backup.source.files.include'))->toContain(storage_path('app/private/bukti-kas'));
});

// Temuan 3: persetujuan koreksi kas terikat pada tindakannya.
it('persetujuan koreksi kas untuk ubah tidak bisa dipakai untuk hapus, dan sebaliknya', function () {
    $kas = app(KasService::class);
    $t = kasUji8();
    persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 200000, $t, 'ubah');

    $e = null;
    try {
        $kas->hapus($t, $this->admin);
    } catch (PersetujuanDiperlukanException $x) {
        $e = $x;
    }
    expect($e?->tindakan)->toBe('hapus')->and($t->fresh()->trashed())->toBeFalse();

    expect($kas->koreksi($t, ['uraian' => 'Beli ATK kantor'], $this->admin)->uraian)->toBe('Beli ATK kantor');

    $u = kasUji8(30000);
    persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 30000, $u, 'hapus');
    expect(fn () => $kas->koreksi($u, ['uraian' => 'x'], $this->admin))->toThrow(PersetujuanDiperlukanException::class);
    $kas->hapus($u, $this->admin);
    expect($u->fresh()->trashed())->toBeTrue();
});

it('pengajuan koreksi kas menyimpan tindakan dan kartu pimpinan menyebutnya', function () {
    $t = kasUji8();
    Livewire::test(AjukanPersetujuan::class)
        ->dispatch('ajukan-persetujuan', jenis: 'koreksi_kas', jumlah: 200000, uraian: 'x', subjekType: KasTransaksi::class, subjekId: $t->id, tindakan: 'hapus');

    $p = Persetujuan::sole();
    expect($p->tindakan)->toBe('hapus')
        ->and(PersetujuanResource::judulKartu($p))->toBe('Hapus catatan kas')
        ->and($p->uraian)->toStartWith('Hapus');

    Livewire::test(AjukanPersetujuan::class)
        ->dispatch('ajukan-persetujuan', jenis: 'koreksi_kas', jumlah: 200000, uraian: 'x', subjekType: KasTransaksi::class, subjekId: $t->id, tindakan: 'lain')
        ->assertStatus(422);
    expect(Persetujuan::count())->toBe(1);
});

it('notifikasi butuh persetujuan membawa tindakan ke tombol ajukan', function () {
    $t = kasUji8();
    try {
        app(KasService::class)->hapus($t, $this->admin);
    } catch (PersetujuanDiperlukanException $e) {
        TawarkanPersetujuan::kirim($e);
    }
    $aksi = collect(session()->get('filament.notifications')[0]['actions'] ?? [])->firstWhere('name', 'ajukan');
    expect($aksi['eventData']['tindakan'] ?? null)->toBe('hapus');
});

// Temuan 4: bukti hanya bisa dibuka pengurus yang masuk.
it('bukti dibuka lewat rute yang mewajibkan login pengurus', function () {
    Storage::disk('local')->put('bukti-kas/nota.jpg', 'isi-gambar');
    $t = KasTransaksi::factory()->create(['bukti' => 'bukti-kas/nota.jpg']);
    $url = route('bukti-kas', $t);

    Livewire::test(ListKasTransaksi::class)->assertTableColumnStateSet('bukti', 'bukti-kas/nota.jpg', $t);
    expect(collect(Livewire::test(ListKasTransaksi::class)->instance()->getTable()->getColumn('bukti')->record($t)->getUrl()))->first()
        ->toBe($url);

    $this->get($url)->assertOk()->assertStreamedContent('isi-gambar');
    auth()->logout();
    $this->get($url)->assertRedirect();
});

// Temuan 5: daftar pembayaran iuran menautkan bukti baris kasnya.
it('daftar pembayaran menampilkan tautan bukti dari baris kasnya', function () {
    $p = app(PembayaranService::class)->catat(Tagihan::factory()->create(['tahun' => 2025, 'jumlah' => 125000]), now(),
        ['iuran' => 115000, 'infaq_yayasan' => 6000, 'infaq_pb' => 4000], AkunKas::Tunai, bukti: 'bukti-kas/iuran.jpg');

    Livewire::test(ListPembayaran::class)->assertTableColumnFormattedStateSet('bukti', 'Lihat bukti', $p);
});
