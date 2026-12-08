<?php

use App\Enums\JenisPersetujuan;
use App\Enums\Peran;
use App\Enums\StatusPersetujuan;
use App\Filament\Resources\PersetujuanResource\Pages\ListPersetujuan;
use App\Models\Anggota;
use App\Models\Kasus;
use App\Models\Persetujuan;
use App\Models\User;
use App\Services\KasusService;
use App\Services\PersetujuanService;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\PengaturanSeeder;
use Livewire\Livewire;

beforeEach(fn () => $this->seed([PengaturanSeeder::class, KasKategoriSeeder::class]));

function ppUser(Peran $peran): User
{
    return User::factory()->create(['peran' => $peran]);
}

function ppAjukan(int $jumlah = 1250000, string $uraian = 'Uang duka kasus uji', ?Kasus $kasus = null): Persetujuan
{
    return app(PersetujuanService::class)->ajukan(
        JenisPersetujuan::UangDuka, $jumlah, $uraian, ppUser(Peran::Staff), $kasus, $kasus?->id,
    );
}

function ppKasus(string $nama): Kasus
{
    $a = Anggota::factory()->create(['tahun_gabung' => 2010]);

    return app(KasusService::class)->buat([
        'jenis_almarhum' => 'anggota_utama', 'anggota_id' => $a->id, 'wilayah_id' => $a->wilayah_id,
        'nama_almarhum' => $nama, 'jenis_kelamin' => 'L', 'tanggal_meninggal' => '2026-12-01', 'tanggal_lapor' => '2026-12-01',
        'pelapor_nama' => 'P', 'pelapor_kontak' => '0800', 'lokasi_wafat' => 'rumah',
        'lokasi_pemandian' => 'rumah_duka', 'makam_jenis' => 'tpu_rekanan', 'lokasi_makam' => 'TPU',
    ]);
}

it('Pimpinan melihat antrean sebagai kartu dengan nominal terformat dan tombol Setujui dan Tolak', function () {
    $p = ppAjukan();
    $this->actingAs(ppUser(Peran::Pimpinan));

    Livewire::test(ListPersetujuan::class)
        ->assertSeeHtml('kartu-persetujuan')
        ->assertSee('Rp 1.250.000')
        ->assertSee('Uang duka untuk')
        ->assertSee('Uang duka kasus uji')
        ->assertSee('Setujui')
        ->assertSee('Tolak')
        ->assertSeeHtml('wire:key="kartu-'.$p->id.'"');
});

it('judul kartu memakai nama almarhum bila pengajuan terkait kasus', function () {
    $kasus = ppKasus("B' Sri");
    ppAjukan(500000, 'x', $kasus);
    $this->actingAs(ppUser(Peran::Pimpinan));

    Livewire::test(ListPersetujuan::class)->assertSee("Uang duka untuk keluarga almarhum B' Sri");
});

it('Tolak tanpa alasan gagal dan menampilkan pesan jelas', function () {
    $p = ppAjukan();
    $this->actingAs(ppUser(Peran::Pimpinan));

    Livewire::test(ListPersetujuan::class)
        ->callAction('tolak', ['catatan' => ''], ['id' => $p->id])
        ->assertHasActionErrors(['catatan' => 'required']);
    expect($p->fresh()->status)->toBe(StatusPersetujuan::Menunggu);
});

it('setelah Setujui kartu tidak lagi di antrean dan muncul di riwayat', function () {
    $p = ppAjukan(777000, 'Uang duka yang disetujui');
    $this->actingAs(ppUser(Peran::Pimpinan));

    $c = Livewire::test(ListPersetujuan::class)
        ->callAction('setujui', ['catatan' => null], ['id' => $p->id])
        ->assertNotified('Disetujui. Pengurus sudah bisa melanjutkan.')
        ->assertDontSee('Uang duka yang disetujui');
    expect($p->fresh()->status)->toBe(StatusPersetujuan::Disetujui);

    $c->set('activeTab', 'riwayat')->assertSee('Uang duka yang disetujui')->assertSee('Rp 777.000');
});

it('filter status dari tautan dasbor tetap bekerja', function () {
    $p = ppAjukan();
    $this->actingAs(ppUser(Peran::Pimpinan));

    Livewire::test(ListPersetujuan::class, ['tableFilters' => ['status' => ['value' => 'menunggu']]])
        ->assertCanSeeTableRecords([$p]);
});

it('Admin tetap tidak bisa menyetujui, dan tidak melihat kartu keputusan', function () {
    $p = ppAjukan();
    $this->actingAs(ppUser(Peran::AdminBendahara));

    Livewire::test(ListPersetujuan::class)
        ->assertDontSeeHtml('kartu-persetujuan')
        ->assertTableActionHidden('setujui', $p)
        ->call('mountAction', 'setujui', ['id' => $p->id])
        ->call('callMountedAction')
        ->assertStatus(403);
    expect($p->fresh()->status)->toBe(StatusPersetujuan::Menunggu);
});

it('Pimpinan tidak melihat tombol Kirim pengingat; Admin dan Staff tetap', function () {
    $this->actingAs(ppUser(Peran::Pimpinan));
    Livewire::test(ListPersetujuan::class)->assertActionHidden('pengingat');

    foreach ([Peran::AdminBendahara] as $peran) {
        $this->actingAs(ppUser($peran));
        Livewire::test(ListPersetujuan::class)->assertActionVisible('pengingat');
    }
});

it('tombol keputusan memiliki area sentuh sesuai konfigurasi (kelas ukuran Pimpinan)', function () {
    $p = ppAjukan();
    $px = config('tema_staff.ukuran.sentuh_pimpinan_px');
    $this->actingAs(ppUser(Peran::Pimpinan));

    Livewire::test(ListPersetujuan::class)->assertSeeHtml('kp-tombol');
    $css = file_get_contents(resource_path('css/filament/admin/theme.css'));
    expect($css)->toMatch('/\.kp-tombol[^{]*\{[^}]*min-height:\s*var\(--ukuran-sentuh-pimpinan[,)]/s');

    $this->get('/admin/persetujuan')->assertOk()
        ->assertSee('--ukuran-sentuh-pimpinan:'.($px / 16).'rem', false);
});

it('antrean kosong menampilkan kalimat ramah', function () {
    $this->actingAs(ppUser(Peran::Pimpinan));

    Livewire::test(ListPersetujuan::class)->assertSee('Tidak ada pengajuan yang menunggu keputusan. Terima kasih, Bapak/Ibu.');
});

it('lebih dari satu halaman: kartu di HP punya tautan ke halaman berikutnya', function () {
    foreach (range(1, 12) as $i) {
        ppAjukan(1000 * $i, "Pengajuan ke-{$i}");
    }
    $this->actingAs(ppUser(Peran::Pimpinan));

    Livewire::test(ListPersetujuan::class)
        ->set('tableRecordsPerPage', 10)
        ->assertSeeHtml('kp-halaman')
        ->assertSeeHtml('wire:click="gotoPage(2')
        ->call('gotoPage', 2, 'page')
        ->assertSee('Pengajuan ke-1');
});

it('modal aksi tidak berada di dalam elemen yang disembunyikan untuk Pimpinan, tabelnya tetap tersembunyi', function () {
    ppAjukan();
    $this->actingAs(ppUser(Peran::Pimpinan));

    $html = Livewire::test(ListPersetujuan::class)->html();
    $dom = new DOMDocument;
    @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
    $xpath = new DOMXPath($dom);
    $token = fn (string $kelas) => "contains(concat(' ', normalize-space(@class), ' '), ' {$kelas} ')";

    $modal = $xpath->query("//*[@*[name()='x-on:open-modal.window'][contains(., '-action')]]");
    expect($modal->length)->toBeGreaterThan(0);
    // Tidak ada leluhur modal yang disembunyikan: kelas hidden atau .fi-ta-ctn (yang disembunyikan CSS lewat pembungkus).
    expect($xpath->query("ancestor::*[{$token('hidden')} or {$token('fi-ta-ctn')}]", $modal->item(0))->length)->toBe(0);
    // Tabel tetap tersembunyi untuk Pimpinan.
    expect($xpath->query("//*[{$token('kp-tabel-tersembunyi')}]//*[{$token('fi-ta-ctn')}]")->length)->toBe(1);

    $this->actingAs(ppUser(Peran::AdminBendahara));
    $htmlAdmin = Livewire::test(ListPersetujuan::class)->html();
    expect($htmlAdmin)->not->toContain('kp-tabel-tersembunyi');
});
