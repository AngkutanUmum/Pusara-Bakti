<?php

use App\Models\Anggota;
use App\Models\KartuKeluarga;

it('buatDengan menjadikan orang pertama kepala KK', function () {
    $kepala = KartuKeluarga::buatDengan(['nama' => 'Budi', 'jenis_kelamin' => 'L', 'kawasan' => 'Duta Indah', 'rw' => 15, 'rt' => 3]);

    expect($kepala->isKepala())->toBeTrue()
        ->and($kepala->kartuKeluarga->kepala_id)->toBe($kepala->id)
        ->and($kepala->hubungan)->toBe('kepala');
});

it('tanggungan bukan kepala dan alamat kosong ikut kepala', function () {
    $kepala = KartuKeluarga::buatDengan(['nama' => 'Budi', 'alamat' => 'Jl. Mawar', 'kawasan' => 'Duta Indah', 'rw' => 15, 'rt' => 3]);
    $istri = Anggota::factory()->tanggungan($kepala)->create(['nama' => 'Ani']);

    expect($istri->isKepala())->toBeFalse()
        ->and($istri->alamatLengkap())->toBe('Jl. Mawar, Duta Indah RW 15 RT 3')
        ->and($kepala->alamatLengkap())->toBe('Jl. Mawar, Duta Indah RW 15 RT 3');
});

it('alamat tanpa RT/RW tidak menampilkan bagian kosong', function () {
    $a = KartuKeluarga::buatDengan(['nama' => 'Siti', 'kawasan' => 'Sigma']);

    expect($a->alamatLengkap())->toBe('Sigma');
});

it('factory default membuat KK sendiri dengan anggota sebagai kepala', function () {
    $a = Anggota::factory()->create();

    expect($a->isKepala())->toBeTrue();
});
