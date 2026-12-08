<?php

use App\Enums\Peran;
use App\Models\TarifIuran;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\TarifIuranSeeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Backup\Config\Config as BackupConfig;

function aturEnv(string $kunci, ?string $nilai): void
{
    if ($nilai === null) {
        putenv($kunci);
        unset($_ENV[$kunci], $_SERVER[$kunci]);
    } else {
        putenv("{$kunci}={$nilai}");
        $_ENV[$kunci] = $_SERVER[$kunci] = $nilai;
    }
}

afterEach(function () {
    aturEnv('ADMIN_EMAIL', null);
    aturEnv('ADMIN_PASSWORD', null);
    aturEnv('BACKUP_NOTIFY_EMAIL', null);
});

it('pengguna_yang_login_bisa_membuka_halaman_profil_untuk_ganti_sandi', function () {
    $this->actingAs(User::factory()->create(['peran' => Peran::Staff]));

    $this->get(Filament\Facades\Filament::getPanel('admin')->getProfileUrl())->assertOk();
});

it('tarif_2027_tersedia_setelah_seeder', function () {
    $this->seed(TarifIuranSeeder::class);

    $t = TarifIuran::untukTahun(2027);
    expect([$t?->total, $t?->iuran, $t?->infaq_yayasan, $t?->infaq_pb])->toBe([125000, 115000, 6000, 4000]);
});

it('seeder_ulang_tidak_mereset_sandi_admin_yang_sudah_ada', function () {
    aturEnv('ADMIN_EMAIL', 'admin@contoh.test');
    aturEnv('ADMIN_PASSWORD', 'sandi-awal');
    $this->seed(DatabaseSeeder::class);
    $admin = User::where('email', 'admin@contoh.test')->sole();
    expect($admin->peran)->toBe(Peran::AdminBendahara);

    $admin->update(['password' => 'sandi-baru-pilihan-admin']);
    $this->seed(DatabaseSeeder::class);

    expect(Hash::check('sandi-baru-pilihan-admin', $admin->fresh()->password))->toBeTrue()
        ->and(User::count())->toBe(1);
});

it('email_notifikasi_backup_kosong_secara_bawaan_dan_konfigurasi_tetap_sah', function () {
    aturEnv('BACKUP_NOTIFY_EMAIL', null);
    $kosong = require config_path('backup.php');
    aturEnv('BACKUP_NOTIFY_EMAIL', 'bendahara@contoh.test');
    $terisi = require config_path('backup.php');

    expect($kosong['notifications']['mail']['to'])->toBe([])
        ->and($terisi['notifications']['mail']['to'])->toBe(['bendahara@contoh.test'])
        ->and(fn () => BackupConfig::fromArray($kosong))->not->toThrow(Throwable::class);
});
