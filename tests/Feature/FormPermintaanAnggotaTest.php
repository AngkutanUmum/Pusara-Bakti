<?php

use App\Enums\StatusAkunAnggota;
use App\Enums\StatusAnggota;
use App\Enums\StatusPermintaan;
use App\Filament\Anggota\Resources\PermintaanSayaResource\Pages\CreatePermintaanSaya;
use App\Models\AkunAnggota;
use App\Models\Anggota;
use App\Models\Keluarga;
use App\Models\PermintaanPerubahan;
use App\Models\Wilayah;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('anggota'));
    $wilayah = Wilayah::factory()->create();
    $this->kk = fn (string $wa) => Anggota::create([
        'nama' => 'Bu Uji', 'wilayah_id' => $wilayah->id,
        'status' => StatusAnggota::Aktif, 'no_wa' => $wa, 'alamat' => 'Jl. Kenanga 7',
    ]);
    $this->a = ($this->kk)('081200000001');
    $this->actingAs(AkunAnggota::create([
        'anggota_id' => $this->a->id, 'no_wa' => $this->a->no_wa, 'password' => 'rahasia123', 'status' => StatusAkunAnggota::Aktif,
    ]), 'anggota');
    $this->form = fn () => Livewire::test(CreatePermintaanSaya::class);
});

test('jenis perubahan tampil sebagai kartu berpenjelasan', function () {
    $this->get('/anggota/permintaan/buat')->assertOk()
        ->assertSee('pilihan-kartu', false)
        ->assertSeeInOrder([
            'Ganti nomor WA atau alamat', 'Nomor HP berganti',
            'Tambah anggota keluarga', 'Ada anggota keluarga',
            'Ubah data anggota keluarga', 'Nama atau hubungan',
            'Lainnya', 'Hal lain',
        ]);
});

test('ubah_kontak hanya menampilkan bidang nomor WA dan alamat', function () {
    ($this->form)()
        ->fillForm(['jenis' => 'ubah_kontak'])
        ->goToNextWizardStep()->assertHasNoFormErrors()
        ->assertFormFieldIsVisible('no_wa')->assertFormFieldIsVisible('alamat')
        ->assertFormFieldIsHidden('nama')->assertFormFieldIsHidden('hubungan')
        ->assertFormFieldIsHidden('keluarga_id');
});

test('layar periksa menampilkan isian sebelum dikirim dan tidak membuat permintaan sebelum Kirim', function () {
    ($this->form)()
        ->fillForm(['jenis' => 'ubah_kontak', 'alamat' => 'Jl. Melati 3'])
        ->goToNextWizardStep()->goToNextWizardStep()->assertHasNoFormErrors()
        ->assertSee('Periksa dulu')->assertSee('Jl. Melati 3')
        ->assertSee('Kirim')->assertSee('Ubah');

    expect(PermintaanPerubahan::count())->toBe(0);
});

test('kirim membuat permintaan dan menampilkan layar sukses', function () {
    ($this->form)()
        ->fillForm(['jenis' => 'ubah_kontak', 'alamat' => 'Jl. Melati 3'])
        ->goToNextWizardStep()->goToNextWizardStep()
        ->call('create')->assertHasNoFormErrors()
        ->assertNoRedirect()
        ->assertSee('Permintaan terkirim. Pengurus akan memeriksa, biasanya dalam beberapa hari.');

    $p = PermintaanPerubahan::sole();
    expect($p->anggota_id)->toBe($this->a->id)
        ->and($p->status)->toBe(StatusPermintaan::Menunggu)
        ->and($p->data['alamat'])->toBe('Jl. Melati 3');
});

test('permintaan keempat menampilkan pesan batas dalam bahasa sehari-hari', function () {
    foreach (range(1, 3) as $i) {
        PermintaanPerubahan::create(['anggota_id' => $this->a->id, 'jenis' => 'lainnya', 'data' => [], 'catatan' => "c{$i}", 'status' => StatusPermintaan::Menunggu]);
    }

    $this->get('/anggota/permintaan/buat')->assertOk()
        ->assertSee('Anda masih punya 3 permintaan yang belum diperiksa. Tunggu pengurus memeriksanya dulu.')
        ->assertDontSee('pilihan-kartu', false);
});

test('nomor WA ditulis 0812-3456-789 diterima dan ditampilkan dalam format ternormalisasi di layar periksa', function () {
    ($this->form)()
        ->fillForm(['jenis' => 'ubah_kontak', 'no_wa' => '0812-3456-789'])
        ->goToNextWizardStep()->goToNextWizardStep()->assertHasNoFormErrors()
        ->assertSee('+628123456789');
});

test('nomor WA yang tidak dikenali ditolak sebelum layar periksa', function () {
    ($this->form)()
        ->fillForm(['jenis' => 'ubah_kontak', 'no_wa' => '12345'])
        ->goToNextWizardStep()->goToNextWizardStep()
        ->assertHasFormErrors(['no_wa']);
});

test('keluarga milik KK lain tidak muncul sebagai pilihan', function () {
    Keluarga::create(['anggota_id' => $this->a->id, 'nama' => 'Anak Sendiri', 'hubungan' => 'anak']);
    $lain = ($this->kk)('081200000002');
    Keluarga::create(['anggota_id' => $lain->id, 'nama' => 'Anak Tetangga', 'hubungan' => 'anak']);

    ($this->form)()
        ->fillForm(['jenis' => 'ubah_keluarga'])
        ->goToNextWizardStep()
        ->assertFormFieldIsVisible('keluarga_id')
        ->assertSee('Anak Sendiri')->assertDontSee('Anak Tetangga');
});

test('daftar permintaan di HP berupa kartu dengan status teks dan ikon', function () {
    PermintaanPerubahan::create(['anggota_id' => $this->a->id, 'jenis' => 'ubah_kontak', 'data' => ['alamat' => 'X'], 'status' => StatusPermintaan::Ditolak, 'catatan_penanganan' => 'Alamat kurang lengkap']);

    $this->get('/anggota/permintaan')->assertOk()
        ->assertSee('data-kartu-permintaan', false)
        ->assertSee('data-status="ditolak"', false)
        ->assertSee('Ganti nomor WA atau alamat')
        ->assertSee('Alamat kurang lengkap');
});
