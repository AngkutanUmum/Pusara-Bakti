<?php

use App\Enums\Peran;
use App\Filament\Resources\AnggotaResource\Pages\CreateAnggota;
use App\Models\Anggota;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    Anggota::factory()->create(['kawasan' => 'Sigma']);
    Anggota::factory()->create(['kawasan' => 'Duta Indah']);
});

it('kawasanMirip mengenali beda huruf, spasi, dan salah ketik yang mengandung nama terdaftar', function () {
    expect(Anggota::kawasanMirip('sigma '))->toBe('Sigma')
        ->and(Anggota::kawasanMirip('Sigmaa'))->toBe('Sigma')
        ->and(Anggota::kawasanMirip('duta'))->toBe('Duta Indah')
        ->and(Anggota::kawasanMirip('Bintaro'))->toBeNull();
});

it('rapikanKawasan menyamakan beda huruf/spasi ke nilai terdaftar, selain itu dipangkas saja', function () {
    expect(Anggota::rapikanKawasan('  SIGMA '))->toBe('Sigma')
        ->and(Anggota::rapikanKawasan(' Bintaro  Jaya '))->toBe('Bintaro Jaya')
        ->and(Anggota::rapikanKawasan('  '))->toBeNull();
});

function formKepala(string $kawasan): array
{
    return ['nama' => 'Budi', 'jenis_kelamin' => 'L', 'kawasan' => $kawasan, 'status_keanggotaan' => 'aktif'];
}

it('kawasan terdaftar (beda huruf saja) tersimpan tanpa konfirmasi', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::Staff]));

    Livewire::test(CreateAnggota::class)
        ->fillForm(formKepala('sigma'))
        ->callAction('create')
        ->assertHasNoFormErrors();

    expect(Anggota::where('nama', 'Budi')->value('kawasan'))->toBe('Sigma');
});

it('kawasan baru meminta konfirmasi dengan saran yang mirip, lalu tersimpan setelah dikonfirmasi', function () {
    test()->actingAs(User::factory()->create(['peran' => Peran::Staff]));

    $lw = Livewire::test(CreateAnggota::class)
        ->fillForm(formKepala('Sigmaa'))
        ->mountAction('create')
        ->assertActionMounted('create')
        ->assertSee('Kawasan "Sigmaa" belum pernah dipakai.')
        ->assertSee('Mungkin maksud Anda: Sigma?');
    expect(Anggota::where('nama', 'Budi')->exists())->toBeFalse();

    $lw->callMountedAction()->assertHasNoFormErrors();
    expect(Anggota::where('nama', 'Budi')->value('kawasan'))->toBe('Sigmaa');
});
