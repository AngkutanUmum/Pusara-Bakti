<?php

use App\Enums\Peran;
use App\Enums\StatusAnggota;
use App\Filament\Resources\AnggotaResource\Pages\ListAnggotas;
use App\Filament\Resources\KasTransaksiResource\Pages\ListKasTransaksi;
use App\Filament\Resources\PembayaranResource\Pages\ListPembayaran;
use App\Filament\Resources\TagihanResource\Pages\ListTagihan;
use App\Filament\Support\TabelPengurus;
use App\Models\Anggota;
use App\Models\KartuKeluarga;
use App\Models\KasKategori;
use App\Models\Pembayaran;
use App\Models\Tagihan;
use App\Models\User;
use Filament\Support\Enums\Alignment;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** Insert massal n kepala KK (id anggota = id KK = $i), untuk uji jumlah query. */
function isiKepalaMassal(int $dari, int $n, callable $kolom): void
{
    $ids = range($dari, $dari + $n - 1);
    DB::table('kartu_keluarga')->insert(collect($ids)->map(fn ($i) => ['id' => $i, 'created_at' => now(), 'updated_at' => now()])->all());
    DB::table('anggota')->insert(collect($ids)->map(fn ($i) => $kolom($i) + [
        'id' => $i, 'kartu_keluarga_id' => $i, 'hubungan' => 'kepala', 'status_keanggotaan' => 'aktif', 'status_ekonomi' => 'biasa',
        'created_at' => now(), 'updated_at' => now(),
    ])->all());
    DB::table('kartu_keluarga')->whereIn('id', $ids)->update(['kepala_id' => DB::raw('id')]);
}

function masukTabel(Peran $peran = Peran::Staff): User
{
    $u = User::factory()->create(['peran' => $peran]);
    test()->actingAs($u);

    return $u;
}

/** Jumlah query saat membuka daftar (tanpa query bawaan sesi/login). */
function hitungQuery(string $halaman): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    Livewire::test($halaman)->assertSuccessful();
    $n = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $n;
}

it('rupiah memformat 1250000 menjadi Rp1.250.000 dan rata kanan', function () {
    $k = TabelPengurus::rupiah('jumlah');

    expect($k->formatState(1250000))->toBe('Rp1.250.000')
        ->and($k->getAlignment())->toBe(Alignment::End);
});

it('status menampilkan teks Lunas Belum lunas Sebagian bukan hanya warna', function () {
    $k = TabelPengurus::status('s', ['lunas' => ['Lunas', 'success'], 'sebagian' => ['Sebagian', 'warning'], 'belum' => ['Belum lunas', 'danger']]);

    expect($k->isBadge())->toBeTrue()
        ->and($k->formatState('lunas'))->toBe('Lunas')
        ->and($k->formatState('sebagian'))->toBe('Sebagian')
        ->and($k->formatState('belum'))->toBe('Belum lunas')
        ->and($k->getColor('belum'))->toBe('danger');
});

it('tanggal memakai format 5 Des 2026', function () {
    expect(TabelPengurus::tanggal('t')->formatState('2026-12-05'))->toBe('5 Des 2026');
});

it('status tagihan di daftar tertulis Lunas Sebagian Belum lunas', function () {
    masukTabel();
    $lunas = Tagihan::factory()->create(['jumlah' => 100000]);
    Pembayaran::factory()->create(['tagihan_id' => $lunas->id, 'iuran' => 100000, 'jumlah' => 100000]);
    $sebagian = Tagihan::factory()->create(['jumlah' => 100000]);
    Pembayaran::factory()->create(['tagihan_id' => $sebagian->id, 'iuran' => 40000, 'jumlah' => 40000]);
    $belum = Tagihan::factory()->create(['jumlah' => 100000]);

    Livewire::test(ListTagihan::class)
        ->assertTableColumnFormattedStateSet('status_bayar', 'Lunas', $lunas)
        ->assertTableColumnFormattedStateSet('status_bayar', 'Sebagian', $sebagian)
        ->assertTableColumnFormattedStateSet('status_bayar', 'Belum lunas', $belum);
});

it('tabel anggota dapat dicari dengan nama, nomor WA berformat berbeda, dan alamat', function () {
    masukTabel();
    $budi = KartuKeluarga::buatDengan(['nama' => 'Budi Santoso', 'status_keanggotaan' => StatusAnggota::Aktif, 'no_wa' => '+628123456789', 'alamat' => 'Jl. Kenanga 5']);
    $sri = KartuKeluarga::buatDengan(['nama' => 'Sri Wahyuni', 'status_keanggotaan' => StatusAnggota::Aktif, 'no_wa' => '+628777000111', 'alamat' => 'Gang Mawar 9']);

    foreach (['Budi', '0812-3456-789', '+62 812 3456 789', '08123456789', '0812 3456 789', 'Kenanga'] as $kata) {
        Livewire::test(ListAnggotas::class)->searchTable($kata)
            ->assertCanSeeTableRecords([$budi])->assertCanNotSeeTableRecords([$sri]);
    }
});

// Penjaga sebagian: relasi bertitik (wilayah.nama) dimuat otomatis oleh Filament, jadi tes ini tidak gagal bila with() dihapus;
// yang dijaga di sini hanya kolom/state yang menghitung per baris.
it('tabel anggota 900 baris terbuka dengan jumlah query tetap', function () {
    masukTabel();
    $isi = fn (int $dari, int $n) => isiKepalaMassal($dari, $n, fn ($i) => ['nama' => "Anggota {$i}", 'kawasan' => 'Duta Indah', 'rw' => 15, 'rt' => $i % 5 + 1]);

    $isi(1, 5);
    $kecil = hitungQuery(ListAnggotas::class);
    $isi(6, 895);
    $besar = hitungQuery(ListAnggotas::class);

    expect(Anggota::count())->toBe(900)->and($besar)->toBe($kecil);
});

// Penjaga sebagian (lihat catatan di atas): kategori.nama dimuat otomatis.
it('tabel kas 5000 baris menampilkan halaman pertama tanpa N+1', function () {
    masukTabel();
    $kat = KasKategori::firstOrCreate(['nama' => 'Lainnya'])->id;
    $isi = fn (int $dari, int $n) => DB::table('kas_transaksi')->insert(collect(range($dari, $dari + $n - 1))->map(fn ($i) => [
        'tanggal' => '2026-03-01', 'kas_kategori_id' => $kat, 'uraian' => "Baris {$i}", 'masuk' => 1000, 'keluar' => 0, 'akun' => 'tunai',
        'created_at' => now(), 'updated_at' => now(),
    ])->all());

    $isi(1, 5);
    $kecil = hitungQuery(ListKasTransaksi::class);
    foreach (range(0, 9) as $c) {
        $isi(6 + $c * 500, 500);
    }
    $besar = hitungQuery(ListKasTransaksi::class);

    expect(DB::table('kas_transaksi')->count())->toBeGreaterThan(5000)->and($besar)->toBe($kecil);
});

it('keadaan kosong menjelaskan langkah berikutnya dan menawarkan Tambah bila diizinkan', function () {
    masukTabel(Peran::Staff);
    Livewire::test(ListAnggotas::class)
        ->assertSee('Belum ada data')
        ->assertSee('tambahkan data baru')
        ->assertSee('Tambah');

    masukTabel(Peran::Pimpinan);
    Livewire::test(ListAnggotas::class)
        ->assertSee('Belum ada data')
        ->assertDontSee('tambahkan data baru');
});

it('nama anggota 120 karakter dan emoji tidak memecah tabel', function () {
    masukTabel();
    $nama = mb_substr('Ñúñez 李小龍 Сергей 👵🏽 '.str_repeat('Sriwahyuningsih ', 10), 0, 120);
    $a = KartuKeluarga::buatDengan(['nama' => $nama, 'status_keanggotaan' => StatusAnggota::Aktif]);

    Livewire::test(ListAnggotas::class)->assertCanSeeTableRecords([$a])
        ->assertSeeHtml('break-words'); // kolom nama membungkus kata panjang
});

it('filter tahun dan kawasan bertahan setelah pindah halaman', function () {
    masukTabel();
    foreach (range(1, 30) as $i) {
        KartuKeluarga::buatDengan(['nama' => sprintf('Warga %02d', $i), 'kawasan' => 'Sigma', 'status_keanggotaan' => StatusAnggota::Aktif, 'tahun_gabung' => 2020]);
    }
    KartuKeluarga::buatDengan(['nama' => 'Luar', 'kawasan' => 'Cilepuk', 'status_keanggotaan' => StatusAnggota::Aktif, 'tahun_gabung' => 2020]);

    Livewire::test(ListAnggotas::class)
        ->filterTable('kawasan', 'Sigma')
        ->filterTable('tahun_gabung', 2020)
        ->call('gotoPage', 2)
        ->assertSet('tableFilters.kawasan.value', 'Sigma')
        ->assertSet('tableFilters.tahun_gabung.value', '2020')
        ->assertCountTableRecords(30)
        ->assertSet('paginators.page', 2);
});

/** Isi n tagihan (satu anggota tiap baris) beserta satu pembayaran sebagian per tagihan, lewat insert massal. */
function isiTagihanPembayaran(int $dari, int $n): void
{
    $ids = range($dari, $dari + $n - 1);
    isiKepalaMassal($dari, $n, fn ($i) => ['nama' => "Warga {$i}", 'kawasan' => 'Duta Indah', 'rw' => 15, 'rt' => 1]);
    DB::table('tagihan')->insert(collect($ids)->map(fn ($i) => [
        'id' => $i, 'anggota_id' => $i, 'tahun' => 2024, 'jumlah' => 125000, 'created_at' => now(), 'updated_at' => now(),
    ])->all());
    DB::table('pembayaran')->insert(collect($ids)->map(fn ($i) => [
        'tagihan_id' => $i, 'tanggal' => '2026-03-01', 'iuran' => 50000, 'infaq_yayasan' => 0, 'infaq_pb' => 0, 'jumlah' => 50000,
        'dari_impor' => false, 'created_at' => now(), 'updated_at' => now(),
    ])->all());
}

// Bagian terbayar()/sisa()/statusKartu per baris bergantung pada denganTerbayar() (withSum); tanpa itu satu query per baris.
it('tabel tagihan dan pembayaran dengan 1000 baris memakai jumlah query yang sama dengan 5 baris', function () {
    masukTabel();
    isiTagihanPembayaran(1, 5);
    $tagihanKecil = hitungQuery(ListTagihan::class);
    $pembayaranKecil = hitungQuery(ListPembayaran::class);
    isiTagihanPembayaran(6, 995);
    $tagihanBesar = hitungQuery(ListTagihan::class);
    $pembayaranBesar = hitungQuery(ListPembayaran::class);

    expect(Tagihan::count())->toBe(1000)
        ->and($tagihanBesar)->toBe($tagihanKecil)
        ->and($pembayaranBesar)->toBe($pembayaranKecil);
});
