<?php

use App\Enums\Peran;
use App\Enums\StatusAkunAnggota;
use App\Enums\StatusAnggota;
use App\Exceptions\AkunAnggotaException;
use App\Models\AkunAnggota;
use App\Models\Anggota;
use App\Models\User;
use App\Models\Wilayah;
use App\Services\AkunAnggotaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    $this->wilayah = Wilayah::factory()->create();
    $this->svc = app(AkunAnggotaService::class);
});

function anggotaWa(string $wa = '081234567890', array $attr = []): Anggota
{
    return Anggota::create(array_merge(['nama' => fake()->name(), 'wilayah_id' => test()->wilayah->id, 'status' => StatusAnggota::Aktif, 'no_wa' => $wa], $attr));
}

function staffUji(): User
{
    return User::factory()->create(['peran' => Peran::Staff]);
}

function akunAktif(string $sandi = 'rahasia123', string $wa = '081234567890'): AkunAnggota
{
    $a = anggotaWa($wa);
    $akun = test()->svc->daftar($wa, $sandi);
    test()->svc->setujui($akun, staffUji());

    return $akun->fresh();
}

const PESAN_DAFTAR = 'nomor belum terdaftar atau sudah dipakai, hubungi pengurus';

it('daftar menolak nomor yang tidak ada pada anggota aktif', function () {
    anggotaWa('081111111111', ['status' => StatusAnggota::Meninggal]);

    expect(fn () => $this->svc->daftar('082222222222', 'rahasia123'))->toThrow(AkunAnggotaException::class, PESAN_DAFTAR)
        ->and(fn () => $this->svc->daftar('081111111111', 'rahasia123'))->toThrow(AkunAnggotaException::class, PESAN_DAFTAR);
});

it('daftar menolak anggota yang sudah punya akun', function () {
    anggotaWa();
    $this->svc->daftar('081234567890', 'rahasia123');

    expect(fn () => $this->svc->daftar('081234567890', 'lainnya123'))->toThrow(AkunAnggotaException::class, PESAN_DAFTAR);
});

it('daftar menerima nomor dalam format berbeda', function () {
    $a = anggotaWa('081234567890');
    $akun = $this->svc->daftar('+62 812-3456-7890', 'rahasia123');

    expect($akun->anggota_id)->toBe($a->id)
        ->and($akun->status)->toBe(StatusAkunAnggota::Menunggu)
        ->and($akun->no_wa)->toBe('+6281234567890')
        ->and(Hash::check('rahasia123', $akun->password))->toBeTrue();
});

it('daftar menolak sandi pendek', function () {
    anggotaWa();

    expect(fn () => $this->svc->daftar('081234567890', 'pendek'))->toThrow(AkunAnggotaException::class);
    expect(AkunAnggota::count())->toBe(0);
});

it('daftar dibatasi 5 per jam per IP', function () {
    $limiter = fn (string $ip) => RateLimiter::limiter('daftar-anggota')(Request::create('/', 'POST', server: ['REMOTE_ADDR' => $ip]));
    $pakai = function (string $ip) use ($limiter) {
        $l = $limiter($ip);
        if (RateLimiter::tooManyAttempts($l->key, $l->maxAttempts)) {
            return false;
        }
        RateLimiter::hit($l->key, $l->decaySeconds);

        return true;
    };

    foreach (range(1, 5) as $i) {
        expect($pakai('10.0.0.1'))->toBeTrue();
    }
    expect($pakai('10.0.0.1'))->toBeFalse()
        ->and($pakai('10.0.0.2'))->toBeTrue();
});

it('setujui tolak blokir mengubah status dan mencatat penyetuju', function () {
    $oleh = staffUji();
    anggotaWa();
    $akun = $this->svc->daftar('081234567890', 'rahasia123');

    $this->svc->setujui($akun, $oleh);
    expect($akun->fresh()->status)->toBe(StatusAkunAnggota::Aktif)
        ->and($akun->fresh()->disetujui_oleh)->toBe($oleh->id)
        ->and($akun->fresh()->disetujui_pada)->not->toBeNull();

    $this->svc->blokir($akun);
    expect($akun->fresh()->status)->toBe(StatusAkunAnggota::Diblokir);

    $this->svc->tolak($akun);
    expect($akun->fresh()->status)->toBe(StatusAkunAnggota::Ditolak);
});

it('masuk menerima akun aktif dan mencatat login terakhir', function () {
    akunAktif();
    $akun = $this->svc->masuk('0812 3456 7890', 'rahasia123');

    expect($akun->login_terakhir)->not->toBeNull();
});

it('masuk menolak akun menunggu, ditolak, diblokir', function () {
    anggotaWa();
    $akun = $this->svc->daftar('081234567890', 'rahasia123');
    expect(fn () => $this->svc->masuk('081234567890', 'rahasia123'))->toThrow(AkunAnggotaException::class);

    $this->svc->tolak($akun);
    expect(fn () => $this->svc->masuk('081234567890', 'rahasia123'))->toThrow(AkunAnggotaException::class);

    $this->svc->blokir($akun);
    expect(fn () => $this->svc->masuk('081234567890', 'rahasia123'))->toThrow(AkunAnggotaException::class);
});

it('masuk tidak membocorkan apakah nomor ada', function () {
    akunAktif();
    $salahNomor = $salahSandi = null;
    try {
        $this->svc->masuk('089999999999', 'rahasia123');
    } catch (AkunAnggotaException $e) {
        $salahNomor = $e->getMessage();
    }
    try {
        $this->svc->masuk('081234567890', 'salahsalah');
    } catch (AkunAnggotaException $e) {
        $salahSandi = $e->getMessage();
    }

    expect($salahNomor)->not->toBeNull()->and($salahSandi)->toBe($salahNomor);
});

it('lima sandi salah mengunci 15 menit lalu sandi benar tetap ditolak sampai waktunya lewat', function () {
    $this->travelTo(now()->startOfDay()->addHours(8));
    $akun = akunAktif();

    foreach (range(1, 5) as $i) {
        expect(fn () => $this->svc->masuk('081234567890', 'salah-salah', '10.0.0.1'))->toThrow(AkunAnggotaException::class, 'Nomor WA atau sandi salah.');
    }
    expect(fn () => $this->svc->masuk('081234567890', 'rahasia123', '10.0.0.1'))->toThrow(AkunAnggotaException::class, 'Terlalu banyak salah');

    $this->travel(14)->minutes();
    expect(fn () => $this->svc->masuk('081234567890', 'rahasia123', '10.0.0.1'))->toThrow(AkunAnggotaException::class, 'Terlalu banyak salah');

    $this->travel(2)->minutes();
    expect($this->svc->masuk('081234567890', 'rahasia123', '10.0.0.1')->id)->toBe($akun->id);
});

it('penguncian hanya untuk ip yang salah sandi; pemilik akun dari ip lain tetap bisa masuk', function () {
    $akun = akunAktif();
    foreach (range(1, 5) as $i) {
        try {
            $this->svc->masuk('081234567890', 'salah-salah', '10.0.0.66');
        } catch (AkunAnggotaException) {
        }
    }

    expect(fn () => $this->svc->masuk('081234567890', 'rahasia123', '10.0.0.66'))->toThrow(AkunAnggotaException::class, 'Terlalu banyak salah')
        ->and($this->svc->masuk('081234567890', 'rahasia123', '10.0.0.7')->id)->toBe($akun->id);
});

it('login berhasil mereset percobaan gagal', function () {
    akunAktif();
    $coba = fn (int $n) => collect(range(1, $n))->each(function () {
        try {
            $this->svc->masuk('081234567890', 'salah-salah', '10.0.0.1');
        } catch (AkunAnggotaException) {
        }
    });

    $coba(4);
    $this->svc->masuk('081234567890', 'rahasia123', '10.0.0.1');
    $coba(4); // penghitung kembali nol: 4 salah lagi belum mengunci

    expect($this->svc->masuk('081234567890', 'rahasia123', '10.0.0.1'))->toBeInstanceOf(AkunAnggota::class);
});

it('masuk menolak anggota berstatus meninggal/pindah/nonaktif', function (StatusAnggota $status) {
    $akun = akunAktif();
    $akun->anggota->update(['status' => $status]);

    expect(fn () => $this->svc->masuk('081234567890', 'rahasia123'))->toThrow(AkunAnggotaException::class);
})->with([StatusAnggota::Meninggal, StatusAnggota::Pindah, StatusAnggota::Nonaktif]);

it('resetSandi menghasilkan sandi sementara dan wajib_ganti_sandi', function () {
    $akun = akunAktif();
    $akun->update(['minta_reset_pada' => now()]);

    $hasil = $this->svc->resetSandi($akun, staffUji());

    expect($hasil['sandi'])->toHaveLength(10)
        ->and($hasil['tautan'])->toStartWith('https://wa.me/6281234567890?text=')
        ->and($akun->fresh()->wajib_ganti_sandi)->toBeTrue()
        ->and($akun->fresh()->minta_reset_pada)->toBeNull()
        ->and(Hash::check($hasil['sandi'], $akun->fresh()->password))->toBeTrue();
});

it('gantiSandi menolak sandi pendek dan menurunkan wajib_ganti_sandi', function () {
    $akun = akunAktif();
    $this->svc->resetSandi($akun, staffUji());

    expect(fn () => $this->svc->gantiSandi($akun->fresh(), 'pendek'))->toThrow(AkunAnggotaException::class);

    $this->svc->gantiSandi($akun->fresh(), 'sandibaru123');
    expect($akun->fresh()->wajib_ganti_sandi)->toBeFalse()
        ->and(Hash::check('sandibaru123', $akun->fresh()->password))->toBeTrue();
});

it('buatAkun membuat akun aktif dengan sandi sementara', function () {
    $a = anggotaWa('085555555555');
    $hasil = $this->svc->buatAkun($a, staffUji());
    $akun = AkunAnggota::where('anggota_id', $a->id)->first();

    expect($akun->status)->toBe(StatusAkunAnggota::Aktif)
        ->and($akun->wajib_ganti_sandi)->toBeTrue()
        ->and($akun->no_wa)->toBe('+6285555555555')
        ->and($hasil['sandi'])->toHaveLength(10)
        ->and($hasil['tautan'])->toContain('wa.me/6285555555555');
    expect(fn () => $this->svc->buatAkun($a, staffUji()))->toThrow(AkunAnggotaException::class);
});

it('buatAkun menolak anggota tanpa no_wa', function () {
    $a = Anggota::create(['nama' => 'Tanpa WA', 'wilayah_id' => $this->wilayah->id]);

    expect(fn () => $this->svc->buatAkun($a, staffUji()))->toThrow(AkunAnggotaException::class);
});

it('penerus KK mendaftar dengan nomornya sendiri', function () {
    $akunLama = akunAktif('rahasia123', '081234567890');
    $lama = $akunLama->anggota;
    $lama->update(['status' => StatusAnggota::Meninggal]);
    $penerus = anggotaWa('087777777777', ['pewaris_dari_id' => $lama->id]);

    $akunBaru = $this->svc->daftar('087777777777', 'sandipenerus1');

    expect($akunBaru->anggota_id)->toBe($penerus->id);
    expect(fn () => $this->svc->masuk('081234567890', 'rahasia123'))->toThrow(AkunAnggotaException::class);
});

it('akun anggota diaudit tanpa kata sandi', function () {
    anggotaWa();
    $akun = $this->svc->daftar('081234567890', 'rahasia123');

    $audit = $akun->audits()->first();
    expect($audit)->not->toBeNull()
        ->and(array_key_exists('password', $audit->new_values))->toBeFalse();
});

it('masuk_dengan_nomor_tak_terdaftar_tetap_menjalankan_bcrypt_agar_waktu_jawab_sama', function () {
    Hash::spy();

    expect(fn () => $this->svc->masuk('089999999999', 'rahasia123'))->toThrow(AkunAnggotaException::class, 'Nomor WA atau sandi salah.');
    Hash::shouldHaveReceived('check')->once();
    expect(password_verify('rahasia123', (new ReflectionClassConstant(AkunAnggotaService::class, 'HASH_PALSU'))->getValue()))->toBeFalse();
});
