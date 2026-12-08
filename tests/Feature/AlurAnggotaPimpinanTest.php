<?php

use App\Enums\AkunKas;
use App\Enums\JenisPersetujuan;
use App\Enums\JenisPerubahan;
use App\Enums\Peran;
use App\Enums\StatusAkunAnggota;
use App\Enums\StatusAnggota;
use App\Enums\StatusPersetujuan;
use App\Exceptions\AkunAnggotaException;
use App\Exceptions\PersetujuanDiperlukanException;
use App\Exceptions\PersetujuanException;
use App\Filament\Anggota\Pages\Masuk;
use App\Models\Anggota;
use App\Models\KasTransaksi;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\AkunAnggotaService;
use App\Services\KasusBiayaService;
use App\Services\KasusService;
use App\Services\PermintaanPerubahanService;
use App\Services\PersetujuanService;
use App\Support\NomorWa;
use Database\Seeders\KasKategoriSeeder;
use Database\Seeders\PengaturanSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([PengaturanSeeder::class, KasKategoriSeeder::class]);
});

it('alur anggota: daftar, disetujui, masuk, ganti sandi, ubah kontak lalu nomor login berubah', function () {
    Filament::setCurrentPanel(Filament::getPanel('anggota'));
    $staff = User::factory()->create(['peran' => Peran::Staff]);
    $kk = Anggota::create([
        'nama' => 'Bapak Alur', 'wilayah_id' => Wilayah::factory()->create()->id,
        'status' => StatusAnggota::Aktif, 'no_wa' => '081234500001', 'alamat' => 'Jl. Alur 1',
    ]);
    $akunSvc = app(AkunAnggotaService::class);

    // Mendaftar: menunggu, belum bisa masuk.
    $akun = $akunSvc->daftar('0812-3450-0001', 'sandiawal1');
    expect($akun->status)->toBe(StatusAkunAnggota::Menunggu);
    Livewire::test(Masuk::class)
        ->fillForm(['no_wa' => '081234500001', 'password' => 'sandiawal1'])
        ->call('authenticate')->assertHasFormErrors(['no_wa']);
    expect(Auth::guard('anggota')->check())->toBeFalse();

    // Staff menyetujui, anggota masuk lewat halaman Masuk.
    $akunSvc->setujui($akun, $staff);
    Livewire::test(Masuk::class)
        ->fillForm(['no_wa' => '081234500001', 'password' => 'sandiawal1'])
        ->call('authenticate')->assertHasNoFormErrors();
    expect(Auth::guard('anggota')->id())->toBe($akun->id);
    Auth::guard('anggota')->logout();

    // Ganti sandi.
    $akunSvc->gantiSandi($akun->fresh(), 'sandibaru99');
    expect(fn () => $akunSvc->masuk('081234500001', 'sandiawal1'))->toThrow(AkunAnggotaException::class);
    expect($akunSvc->masuk('081234500001', 'sandibaru99')->id)->toBe($akun->id);

    // Ajukan ubah kontak, Staff menyetujui.
    $svc = app(PermintaanPerubahanService::class);
    $p = $svc->ajukan($kk, JenisPerubahan::UbahKontak, ['no_wa' => '081234599999']);
    $svc->setujui($p, $staff);
    expect($kk->fresh()->no_wa)->toBe(NomorWa::normalisasi('081234599999'));

    // Nomor lama gagal, nomor baru berhasil (via halaman Masuk).
    Livewire::test(Masuk::class)
        ->fillForm(['no_wa' => '081234500001', 'password' => 'sandibaru99'])
        ->call('authenticate')->assertHasFormErrors(['no_wa']);
    expect(Auth::guard('anggota')->check())->toBeFalse();

    Livewire::test(Masuk::class)
        ->fillForm(['no_wa' => '081234599999', 'password' => 'sandibaru99'])
        ->call('authenticate')->assertHasNoFormErrors();
    expect(Auth::guard('anggota')->id())->toBe($akun->id);
});

it('alur uang duka: Staff mengajukan, Pimpinan menyetujui, bayar sekali, ulangi gagal, Admin tidak bisa menyetujui', function () {
    $staff = User::factory()->create(['peran' => Peran::Staff]);
    $admin = User::factory()->create(['peran' => Peran::AdminBendahara]);
    $pimpinan = User::factory()->create(['peran' => Peran::Pimpinan]);
    $a = Anggota::factory()->create(['tahun_gabung' => 2010]);
    $k = app(KasusService::class)->buat([
        'jenis_almarhum' => 'anggota_utama', 'anggota_id' => $a->id, 'wilayah_id' => $a->wilayah_id,
        'jenis_kelamin' => 'L', 'tanggal_meninggal' => '2026-12-01', 'tanggal_lapor' => '2026-12-01',
        'pelapor_nama' => 'P', 'pelapor_kontak' => '0800', 'lokasi_wafat' => 'rumah',
        'lokasi_pemandian' => 'rumah_duka', 'makam_jenis' => 'tpu_rekanan', 'lokasi_makam' => 'TPU',
    ]);
    $nominal = (int) $k->fresh()->uang_duka_nominal;
    expect($nominal)->toBeGreaterThan(0);
    $biaya = app(KasusBiayaService::class);
    $tgl = Carbon::parse('2026-12-02');

    // Tanpa persetujuan: gagal.
    expect(fn () => $biaya->bayarUangDuka($k->fresh(), $tgl, AkunKas::Bsi))->toThrow(PersetujuanDiperlukanException::class);

    $ps = app(PersetujuanService::class);
    $p = $ps->ajukan(JenisPersetujuan::UangDuka, $nominal, 'Uang duka', $staff, $k->fresh());

    // Admin tidak boleh menyetujui.
    expect(fn () => $ps->setujui($p, $admin))->toThrow(PersetujuanException::class);
    expect($p->fresh()->status)->toBe(StatusPersetujuan::Menunggu);

    $ps->setujui($p, $pimpinan);

    $kas = $biaya->bayarUangDuka($k->fresh(), $tgl, AkunKas::Bsi);
    expect($kas->keluar)->toBe($nominal)
        ->and($p->fresh()->status)->toBe(StatusPersetujuan::Terpakai)
        ->and(KasTransaksi::count())->toBe(1);

    // Ulangi: gagal dan kas tidak bertambah.
    expect(fn () => $biaya->bayarUangDuka($k->fresh(), $tgl, AkunKas::Bsi))->toThrow(LogicException::class);
    expect(KasTransaksi::count())->toBe(1);
});
