<?php

use App\Enums\AkunKas;
use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Exceptions\PersetujuanDiperlukanException;
use App\Filament\Concerns\TawarkanPersetujuan;
use App\Filament\Resources\KasTransaksiResource\Pages\CreateKasTransaksi;
use App\Filament\Resources\KasTransaksiResource\Pages\EditKasTransaksi;
use App\Filament\Resources\KasusResource\Pages\ViewKasus;
use App\Filament\Resources\KasusResource\RelationManagers\BiayaRelationManager;
use App\Filament\Resources\PersetujuanResource\Pages\ListPersetujuan;
use App\Filament\Resources\TagihanResource\Pages\ListTagihan;
use App\Filament\Support\FormPengurus;
use App\Models\Anggota;
use App\Models\Bahan;
use App\Models\KasKategori;
use App\Models\KasTransaksi;
use App\Models\Kasus;
use App\Models\MutasiStok;
use App\Models\Tagihan;
use App\Models\User;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\TarifIuranSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([KasKategoriSeeder::class, TarifIuranSeeder::class]);
    KasKategori::create(['nama' => 'Honor', 'jenis' => 'keluar']); // kategori buatan pengguna (tidak lagi bawaan seeder)
    $this->actingAs(User::factory()->create(['peran' => Peran::AdminBendahara]));
});

function fpKeluar(array $o = []): array
{
    return $o + ['bukti' => buktiUji(), 'tanggal' => '2026-12-05', 'kas_kategori_id' => KasKategori::where('nama', 'Honor')->value('id'),
        'uraian' => 'Pengadaan kain kafan', 'akun' => 'bsi', 'masuk' => 0, 'keluar' => '1.250.000'];
}

function fpNotifTerakhir(): array
{
    return collect(session('filament.notifications', []))->last() ?? [];
}

it('rupiah menerima 1.250.000 dan 1250000 sebagai 1250000', function (string $ketikan) {
    Livewire::test(CreateKasTransaksi::class)->fillForm(fpKeluar(['keluar' => $ketikan]))
        ->call('create')->assertHasNoFormErrors();

    expect(KasTransaksi::sole()->keluar)->toBe(1250000);
})->with(['1.250.000', '1250000']);

it('1,250,000 dan huruf ditolak dengan pesan jelas', function (string $ketikan) {
    Livewire::test(CreateKasTransaksi::class)->fillForm(fpKeluar(['keluar' => $ketikan]))
        ->call('create')
        ->assertHasFormErrors(['keluar'])
        ->assertSee('Tulis angka saja');

    expect(KasTransaksi::count())->toBe(0);
})->with(['1,250,000', 'abc', '12a']);

it('nol dan negatif ditolak pada isian jumlah wajib', function (string $ketikan) {
    $a = Anggota::factory()->create();

    Livewire::test(ListTagihan::class)
        ->callAction('catatPembayaran', ['bukti' => buktiUji(), 'kartu_keluarga_id' => $a->kartu_keluarga_id,
            'jumlah' => $ketikan, 'tanggal' => '2026-12-05', 'akun' => 'bsi'])
        ->assertHasActionErrors(['jumlah']);
    expect(jumlahPembayaran())->toBe(0);
})->with(['0', '-5']);
it('rupiah memakai awalan Rp dan papan angka', function () {
    $f = FormPengurus::rupiah('x');
    expect($f->getPrefixLabel())->toBe('Rp')->and($f->getInputMode())->toBe('numeric');
});

it('tanggal bawaan adalah hari ini', function () {
    expect(FormPengurus::tanggalHariIni('tanggal')->getDefaultState())->toBe(today()->toDateString());
});

it('aksi uang menampilkan modal konfirmasi dengan nominal terformat sebelum memanggil service', function () {
    Livewire::test(CreateKasTransaksi::class)->fillForm(fpKeluar())
        ->mountAction('create')
        ->assertSee('Catat uang keluar Rp1.250.000 untuk Pengadaan kain kafan pada 5 Des 2026?')
        ->assertSee('Ya, catat')
        ->assertSee('Periksa lagi');
});

it('service tidak dipanggil sebelum konfirmasi', function () {
    $t = Livewire::test(CreateKasTransaksi::class)->fillForm(fpKeluar())->mountAction('create');
    expect(KasTransaksi::count())->toBe(0);

    $t->callMountedAction();
    expect(KasTransaksi::sole()->keluar)->toBe(1250000);
});

it('notifikasi sukses memuat jenis, nominal, tanggal, dan tautan ke catatan', function () {
    Livewire::test(CreateKasTransaksi::class)->fillForm(fpKeluar())->mountAction('create')->callMountedAction();

    $n = fpNotifTerakhir();
    $url = collect($n['actions'] ?? [])->firstWhere('label', 'Lihat catatan')['url'] ?? null;
    expect($n['title'])->toContain('Uang keluar')->toContain('Rp1.250.000')->toContain('5 Des 2026')
        ->and($url)->toContain((string) KasTransaksi::sole()->id);
});

it('pembayaran iuran: langkah periksa memuat nominal, lalu tercatat dengan notifikasi bertautan', function () {
    $a = Anggota::factory()->create(['nama' => 'Pak Budi']);
    Tagihan::factory()->create(['anggota_id' => $a->id, 'tahun' => 2019]);
    $isi = ['bukti' => buktiUji(), 'kartu_keluarga_id' => $a->kartu_keluarga_id, 'jumlah' => '125.000', 'tanggal' => '2026-12-05', 'akun' => 'bsi'];

    Livewire::test(ListTagihan::class)->mountAction('catatPembayaran')->setActionData($isi)
        ->assertSee('Catat pembayaran iuran Rp125.000 dari KK Pak Budi pada 5 Des 2026?');
    expect(jumlahPembayaran())->toBe(0);

    Livewire::test(ListTagihan::class)->callAction('catatPembayaran', $isi)->assertHasNoActionErrors();
    $n = fpNotifTerakhir();
    expect(jumlahPembayaran())->toBe(1)
        ->and($n['title'])->toContain('Rp125.000')->toContain('5 Des 2026')
        ->and(collect($n['actions'])->pluck('label'))->toContain('Lihat catatan');
});
it('biaya lapangan: 1.250.000 tersimpan benar dan notifikasi memuat nominal', function () {
    $k = Kasus::create(kasusDasarFase3());
    Livewire::test(BiayaRelationManager::class, ['ownerRecord' => $k, 'pageClass' => ViewKasus::class])
        ->callTableAction('biayaLapangan', data: ['bukti' => buktiUji(), 'kategori' => 'Ambulans', 'jumlah' => '1.250.000', 'tanggal' => '2026-12-05', 'akun' => 'tunai'])
        ->assertHasNoTableActionErrors();

    expect(KasTransaksi::where('kasus_id', $k->id)->sole()->keluar)->toBe(1250000);
    expect(fpNotifTerakhir()['title'])->toContain('Rp1.250.000');
});

it('PersetujuanDiperlukanException menampilkan pesan sehari-hari dan tombol Ajukan persetujuan', function () {
    Livewire::test(CreateKasTransaksi::class)
        ->fillForm(fpKeluar(['kas_kategori_id' => KasKategori::where('nama', 'Setoran Yayasan')->value('id'), 'keluar' => 2000000]))
        ->call('create');

    $n = fpNotifTerakhir();
    expect(KasTransaksi::count())->toBe(0)
        ->and($n['title'])->toBe('Transaksi kas belum disimpan')
        ->and($n['body'])->toContain('Uang belum dicatat.')
        ->and(collect($n['actions'])->firstWhere('name', 'ajukan')['label'])->toBe('Ajukan persetujuan');
});

it('penawaran persetujuan saat hapus tidak berkata uang belum dicatat', function () {
    $e = new PersetujuanDiperlukanException('Perlu persetujuan.', JenisPersetujuan::UangDuka, 1);
    TawarkanPersetujuan::kirim($e, judul: 'Perbaikan belum dihapus', awalan: '');

    expect(fpNotifTerakhir()['title'])->toBe('Perbaikan belum dihapus')
        ->and(fpNotifTerakhir()['body'])->not->toContain('Uang belum dicatat');
});

it('tombol simpan nonaktif selama proses', function () {
    // Tombol "Ya, catat" di modal konfirmasi adalah tombol yang benar-benar menyimpan.
    $html = Livewire::test(CreateKasTransaksi::class)->fillForm(fpKeluar())->mountAction('create')->html();
    $tombol = collect(explode('<button', $html))->first(fn ($c) => str_contains($c, 'Ya, catat'));

    expect($tombol)->not->toBeNull()
        ->and(strstr($tombol, 'Ya, catat', true))->toContain('wire:loading.attr="disabled"');
});

it('Buat dan buat lagi tidak ada pada halaman catat uang', function (string $halaman) {
    expect($halaman::canCreateAnother())->toBeFalse();
    expect(Livewire::test($halaman)->html())->not->toContain('createAnother');
})->with([[CreateKasTransaksi::class]]);

it('masker rupiah mematikan diri bila ada koma sehingga server menolak, bukan memotong jadi 1', function () {
    expect(FormPengurus::MASKER)->toContain("/[^0-9.]/.test(\$input) ? 'false'")
        ->and(FormPengurus::MASKER)->not->toContain("\$money(\$input, ','");
    expect(FormPengurus::rupiah('x')->getMask()->toHtml())->toBe(FormPengurus::MASKER);

    // perilaku dijalankan di Node bila tersedia: koma tidak memotong digit
    if (! trim((string) shell_exec('command -v node'))) {
        return;
    }
    $js = <<<'JS'
const f=(input,d,t)=>{const add=(i,x)=>{let o="",c=0;for(let k=i.length-1;k>=0;k--){if(i[k]===x)continue;if(c===3){o=i[k]+x+o;c=0}else o=i[k]+o;c++}return o};
const s=input.replaceAll(new RegExp(`[^0-9\\${d}]`,"g"),"");return add("9".repeat(s.split(d)[0].length),t)};
const $money=f;for(const $input of ["1,250,000","1250000","1.250.000"]) console.log(eval(process.argv[1]));
JS;
    $hasil = array_filter(explode("\n", (string) shell_exec('node -e '.escapeshellarg($js).' '.escapeshellarg(FormPengurus::MASKER))));
    expect(array_values($hasil))->toBe(['false', '9.999.999', '9.999.999']);
});

it('langkah dua modal aksi tabel: isi data tidak menulis, ringkasan terformat muncul, konfirmasi menulis', function () {
    $k = Kasus::create(kasusDasarFase3());
    $t = Livewire::test(BiayaRelationManager::class, ['ownerRecord' => $k, 'pageClass' => ViewKasus::class])
        ->mountTableAction('biayaLapangan')
        ->setTableActionData(['bukti' => buktiUji(), 'kategori' => 'Ambulans', 'jumlah' => '1.250.000', 'tanggal' => '2026-12-05', 'akun' => 'tunai'])
        ->assertSee('Lanjut, periksa dulu')->assertSee('Periksa lagi')->assertSee('Ya, catat')
        ->assertSee('Catat biaya lapangan Rp1.250.000 pada 5 Des 2026');
    expect(KasTransaksi::count())->toBe(0);

    $t->callMountedTableAction()->assertHasNoTableActionErrors();
    expect(KasTransaksi::sole()->keluar)->toBe(1250000);
});

it('Lihat catatan dari halaman kasus membuka halaman yang boleh dibuka', function () {
    $k = Kasus::create(kasusDasarFase3());
    Livewire::test(BiayaRelationManager::class, ['ownerRecord' => $k, 'pageClass' => ViewKasus::class])
        ->callTableAction('biayaLapangan', data: ['bukti' => buktiUji(), 'kategori' => 'Ambulans', 'jumlah' => 250000, 'tanggal' => '2026-12-05', 'akun' => 'tunai']);

    $url = collect(fpNotifTerakhir()['actions'])->firstWhere('label', 'Lihat catatan')['url'];
    $this->get($url)->assertOk();
});

it('Lihat catatan dari uang keluar dan pembayaran membuka halaman ubah (200)', function () {
    Livewire::test(CreateKasTransaksi::class)->fillForm(fpKeluar())->mountAction('create')->callMountedAction();
    $this->get(collect(fpNotifTerakhir()['actions'])->firstWhere('label', 'Lihat catatan')['url'])->assertOk();

    $a = Anggota::factory()->create();
    Livewire::test(ListTagihan::class)->callAction('catatPembayaran', ['bukti' => buktiUji(), 'kartu_keluarga_id' => $a->kartu_keluarga_id,
        'jumlah' => 125000, 'tanggal' => '2026-12-05', 'akun' => 'bsi']);
    $this->get(collect(fpNotifTerakhir()['actions'])->firstWhere('label', 'Lihat catatan')['url'])->assertOk();
});

it('koreksi kas di halaman ubah minta konfirmasi sebelum menulis', function () {
    $t = KasTransaksi::create(['tanggal' => '2026-12-01', 'kas_kategori_id' => KasKategori::where('nama', 'Honor')->value('id'),
        'uraian' => 'Honor lama', 'masuk' => 0, 'keluar' => 100000, 'akun' => AkunKas::Tunai]);

    persetujuanDisetujuiUji(JenisPersetujuan::KoreksiKas, 1250000, $t, 'ubah');

    $h = Livewire::test(EditKasTransaksi::class, ['record' => $t->id])
        ->fillForm(['keluar' => '1.250.000', 'uraian' => 'Honor baru'])
        ->mountAction('save')
        ->assertSee('Simpan koreksi: uang keluar Rp1.250.000 untuk Honor baru');
    expect($t->fresh()->keluar)->toBe(100000);

    $h->callMountedAction();
    expect($t->fresh()->keluar)->toBe(1250000);
});

it('belanja pengadaan: ringkasan terformat di langkah periksa, menulis hanya setelah konfirmasi dari langkah 2', function () {
    $b = Bahan::create(['nama' => 'Kain kafan', 'satuan' => 'meter']);
    $p = persetujuanDisetujuiUji(JenisPersetujuan::Pengadaan, 400000, $b);
    $p->update(['jumlah_barang' => 5]);

    $t = Livewire::test(ListPersetujuan::class)
        ->mountTableAction('catatBelanja', $p)
        ->setTableActionData(['bukti' => buktiUji(), 'nominal' => '400.000', 'tanggal' => '2026-12-05', 'akun' => 'bsi'])
        ->assertSee('Catat belanja Rp400.000 untuk Kain kafan (5)?')
        ->assertSee('Ya, catat');
    expect(MutasiStok::count())->toBe(0);

    $t->callMountedTableAction()->assertHasNoTableActionErrors();
    expect(MutasiStok::sole()->jumlah)->toBe(5)
        ->and(KasTransaksi::sole()->keluar)->toBe(400000);
});

it('Enter di langkah isi tidak mengirim modal: pegangan keydown ada pada langkah 1 aksi uang', function () {
    $k = Kasus::create(kasusDasarFase3());
    $kasus = Livewire::test(BiayaRelationManager::class, ['ownerRecord' => $k, 'pageClass' => ViewKasus::class])
        ->mountTableAction('biayaLapangan')->html();
    $b = Bahan::create(['nama' => 'Kain kafan', 'satuan' => 'meter']);
    $p = persetujuanDisetujuiUji(JenisPersetujuan::Pengadaan, 400000, $b);
    $p->update(['jumlah_barang' => 5]);
    $stok = Livewire::test(ListPersetujuan::class)
        ->mountTableAction('catatBelanja', $p)->html();

    foreach ([$kasus, $stok] as $html) {
        expect(substr_count($html, 'data-cegah-enter'))->toBe(1)           // hanya langkah 1
            ->and($html)->toContain('x-on:keydown.enter')
            ->and($html)->toContain('tagName === &#039;INPUT&#039;')        // textarea tidak dicegat
            ->and($html)->not->toContain('TEXTAREA')
            ->and($html)->toContain('wizard\\\\:\\\\:nextStep')           // klik pembungkus tombol Lanjut milik wizard
            ->and($html)->toContain('?.click()')
            ->and($html)->not->toMatch('/nextStep\(\)\s*\}/');          // bukan nextStep() Alpine polos
    }

    // selektor yang dipakai ada di tampilan wizard Filament
    expect(file_get_contents(base_path('vendor/filament/forms/resources/views/components/wizard.blade.php')))
        ->toContain("'wizard::nextStep'")->toContain("'fi-fo-wizard'");
});
