<?php

use App\Filament\Anggota\Pages\Daftar;
use Filament\Facades\Filament;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;

// Setiap pesan bawaan Laravel harus punya terjemahan Indonesia: tanpa itu pengguna melihat kunci mentah "validation.required".
it('setiap kunci pesan validasi bawaan Laravel punya terjemahan indonesia', function () {
    $inggris = Arr::dot(require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php'));
    $indonesia = Arr::dot(require lang_path('id/validation.php'));

    // 'custom.attribute-name.rule-name' di berkas Laravel hanya contoh, bukan pesan.
    $kosong = array_keys(array_filter($inggris, fn ($v, $k) => is_string($v) && ! str_starts_with($k, 'custom.') && ! is_string($indonesia[$k] ?? null), ARRAY_FILTER_USE_BOTH));
    expect($kosong)->toBe([]);
});

it('pesan validasi tampil dalam bahasa indonesia, bukan kunci mentah', function () {
    expect(app()->getLocale())->toBe('id');
    $pesan = fn (string $aturan, mixed $nilai) => Validator::make(['sandi' => $nilai, 'lain' => 'y'], ['sandi' => $aturan], [], ['sandi' => 'Sandi'])->errors()->first('sandi');

    expect($pesan('required', ''))->toBe('Sandi wajib diisi.')
        ->and($pesan('min:8', 'abc'))->toBe('Sandi minimal 8 karakter.')
        ->and($pesan('accepted', false))->toBe('Sandi wajib dicentang.')
        ->and($pesan('same:lain', 'x'))->toBe('Sandi dan lain harus sama.');
});

it('formulir daftar anggota menampilkan pesan indonesia', function () {
    Filament::setCurrentPanel(Filament::getPanel('anggota'));

    $galat = Livewire::test(Daftar::class)
        ->fillForm(['no_wa' => '081234567890', 'password' => 'abc', 'passwordConfirmation' => 'abc', 'setuju' => false])
        ->call('register')
        ->errors()->getMessages();

    expect(collect($galat)->flatten()->filter(fn ($m) => str_starts_with($m, 'validation.'))->all())->toBe([])
        ->and($galat['data.password'][0])->toContain('minimal 8 karakter')
        ->and($galat['data.setuju'][0])->toBe('Centang kotak ini dulu untuk melanjutkan.');
});
