<?php

use App\Enums\Peran;
use App\Filament\Pages\ImporIuran as HalamanImporIuran;
use App\Import\ImporIuran;
use App\Models\Anggota;
use App\Models\Pembayaran;
use App\Models\User;
use App\Models\Wilayah;
use Database\Seeders\TarifIuranSeeder;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;

beforeEach(function () {
    $this->seed(TarifIuranSeeder::class);
    $w = Wilayah::factory()->create(['rw' => '15', 'rt' => '01']);
    Anggota::factory()->create(['nama' => 'Budi Uji', 'wilayah_id' => $w->id]);
});

function masuk(Peran $peran = Peran::AdminBendahara): void
{
    test()->actingAs(User::factory()->create(['peran' => $peran]));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
}

function berkasUji(array $baris): UploadedFile
{
    return UploadedFile::fake()->createWithContent('iuran.xlsx', file_get_contents(xlsxIuranUji($baris)));
}

function halamanUji(array $baris, bool $periksa = true)
{
    masuk();
    $h = Livewire::test(HalamanImporIuran::class)
        ->set('data.berkas', [berkasUji($baris)])->set('data.akun', 'tunai');

    return $periksa ? $h->call('periksa') : $h;
}

const BARIS_SAH = [['Budi Uji', '15', '01', 2025, '2025-03-01', 125000]];

it('hanya_bendahara_yang_bisa_membuka', function () {
    masuk();
    $this->get('/admin/impor-iuran')->assertOk();
});

it('staff_dan_pimpinan_tidak_bisa_membuka_dan_tidak_melihat_menu', function (Peran $peran) {
    masuk($peran);
    $this->get('/admin/impor-iuran')->assertForbidden();
    $semua = collect(Filament::getNavigation())->flatMap->getItems()->map->getLabel();
    expect($semua)->not->toContain('Impor iuran');
})->with([Peran::Staff, Peran::Pimpinan]);

it('halaman_menyebut_semua_kata_kunci', function () {
    masuk();
    $html = $this->get('/admin/impor-iuran')->assertOk()->getContent();
    foreach ([...ImporIuran::KATA_KUNCI_WAJIB, ...ImporIuran::KATA_KUNCI_OPSIONAL, '2 MB', '2.000 baris'] as $k) {
        expect($html)->toContain($k);
    }
});

it('kalimat_pembagian_infaq_sesuai_aturan', function () {
    masuk();
    $this->get('/admin/impor-iuran')->assertOk()
        ->assertSee('Bila kolom Infaq Yayasan dan Infaq PB kosong, pembagian dihitung otomatis memakai tarif terbaru. Bila salah satu diisi, nilai yang diisi dipakai dan yang kosong dihitung 0.')
        ->assertDontSee('tarif 2025');
});

it('template_berisi_kepala_kata_kunci', function () {
    masuk();
    $tanggapan = Livewire::test(HalamanImporIuran::class)->call('unduhTemplate')->effects['download'];
    $isi = base64_decode($tanggapan['content']);
    $path = tempnam(sys_get_temp_dir(), 'tpl').'.xlsx';
    file_put_contents($path, $isi);
    $baris = IOFactory::load($path)->getActiveSheet()->toArray()[0];

    expect($tanggapan['name'])->toBe('template-impor-iuran.xlsx')
        ->and(array_filter($baris))->toBe([...ImporIuran::KATA_KUNCI_WAJIB, ...ImporIuran::KATA_KUNCI_OPSIONAL]);
});

it('periksa_lalu_impor_mencatat', function () {
    halamanUji(BARIS_SAH)->assertSee('125.000')->call('impor')
        ->assertNotified()->assertSet('data.berkas', [])->assertSet('hasil', null);

    expect(Pembayaran::count())->toBe(1);
});

it('impor_tanpa_periksa_ditolak', function () {
    halamanUji(BARIS_SAH, false)->call('impor')->assertNotified('Periksa dulu sebelum mengimpor');

    expect(Pembayaran::count())->toBe(0);
});

it('ganti_berkas_setelah_periksa_mewajibkan_periksa_ulang', function () {
    halamanUji(BARIS_SAH)
        ->set('data.berkas', [berkasUji([['Budi Uji', '15', '01', 2025, '2025-03-02', 125000]])])
        ->call('impor')->assertNotified('Periksa dulu sebelum mengimpor');

    expect(Pembayaran::count())->toBe(0);
});

it('berkas_bermasalah_menampilkan_galat_dan_tombol_impor_mati', function () {
    halamanUji([['Orang Tak Ada', '15', '01', 2025, '2025-03-01', 125000]])
        ->assertSee('Baris 2:')->call('impor');

    expect(Pembayaran::count())->toBe(0);
});

it('berkas_baru_menghapus_berkas_lama_dan_hasil_periksa', function () {
    $h = halamanUji(BARIS_SAH);
    $lama = $h->get('data.berkas');
    $lama = reset($lama)->getRealPath();
    expect(file_exists($lama))->toBeTrue();

    $h->set('data.berkas', [berkasUji(BARIS_SAH)])
        ->assertSet('hasil', null)->assertSet('hashDiperiksa', null)
        ->call('impor')->assertNotified('Periksa dulu sebelum mengimpor');

    expect(file_exists($lama))->toBeFalse()->and(Pembayaran::count())->toBe(0);
});

it('impor_berhasil_menyebut_jumlah_dan_total', function () {
    halamanUji([...BARIS_SAH, ['Budi Uji', '15', '01', 2026, '2026-01-02', 125000]])->call('impor')
        ->assertNotified('Impor iuran: 2 pembayaran, total Rp 250.000 dicatat');
});

it('path_berkas_tidak_bisa_diubah_dari_peramban', function () {
    masuk();
    Livewire::test(HalamanImporIuran::class)->set('namaBerkas', '/some/other/path');
})->throws(CannotUpdateLockedPropertyException::class);

it('hapus_sementara_menolak_berkas_di_luar_livewire_tmp', function () {
    $sentinel = tempnam(sys_get_temp_dir(), 'sentinel');
    $hapus = new ReflectionMethod(HalamanImporIuran::class, 'hapusSementara');
    foreach ([$sentinel, '../../../..'.$sentinel] as $nama) {
        $hapus->invoke(null, $nama);
    }

    expect(file_exists($sentinel))->toBeTrue();
    unlink($sentinel);
});

it('menghapus berkas dengan tombol silang membuang hasil periksa lama', function () {
    $h = halamanUji(BARIS_SAH)->assertSet('hasil.total', 125000);
    $kunci = array_key_first($h->get('data.berkas'));

    $h->call('deleteUploadedFile', 'data.berkas', $kunci)
        ->assertSet('data.berkas', [])->assertSet('hasil', null)->assertSet('hashDiperiksa', null)
        ->assertDontSee('Hasil pemeriksaan');
});
