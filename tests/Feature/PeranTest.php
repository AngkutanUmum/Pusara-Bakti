<?php

use App\Enums\Peran;
use App\Models\User;

it('pimpinan_tidak_bisa_ubah', function () {
    $u = User::factory()->make(['peran' => Peran::Pimpinan]);

    expect($u->bisaUbah())->toBeFalse()
        ->and($u->bisaHapus())->toBeFalse()
        ->and($u->bisaKelolaKas())->toBeFalse();
});

it('staff_bisa_ubah_tapi_tidak_hapus', function () {
    $u = User::factory()->make(['peran' => Peran::Staff]);

    expect($u->bisaUbah())->toBeTrue()
        ->and($u->bisaHapus())->toBeFalse()
        ->and($u->bisaKelolaKas())->toBeFalse();
});

it('admin_bisa_semua', function () {
    $u = User::factory()->make(['peran' => Peran::AdminBendahara]);

    expect($u->bisaUbah())->toBeTrue()
        ->and($u->bisaHapus())->toBeTrue()
        ->and($u->bisaKelolaKas())->toBeTrue();
});

it('tamu_diarahkan_ke_login', function () {
    $this->get('/admin')->assertRedirect('/admin/login');
});
